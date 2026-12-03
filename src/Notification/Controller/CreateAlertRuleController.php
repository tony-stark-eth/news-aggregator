<?php

declare(strict_types=1);

namespace App\Notification\Controller;

use App\Notification\Entity\AlertRule;
use App\Notification\Exception\InvalidAlertRuleException;
use App\Notification\Repository\AlertRuleRepositoryInterface;
use App\Notification\ValueObject\AlertRuleInput;
use App\User\Entity\User;
use Psr\Clock\ClockInterface;
use Symfony\Bundle\FrameworkBundle\Controller\ControllerHelper;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

final readonly class CreateAlertRuleController
{
    public function __construct(
        private ControllerHelper $controller,
        private AlertRuleRepositoryInterface $alertRuleRepository,
        private ClockInterface $clock,
        private UrlGeneratorInterface $urlGenerator,
        private RequestStack $requestStack,
    ) {
    }

    #[Route('/alerts/new', name: 'app_alerts_new', methods: ['GET', 'POST'])]
    public function __invoke(): Response
    {
        $user = $this->controller->getUser();
        if (! $user instanceof User) {
            return new RedirectResponse($this->urlGenerator->generate('app_login'));
        }

        $request = $this->requestStack->getCurrentRequest();
        if ($request instanceof Request && $request->isMethod('POST')) {
            return $this->handlePost($request, $user);
        }

        return $this->controller->render('alert/new.html.twig');
    }

    private function handlePost(
        Request $request,
        User $user,
    ): RedirectResponse {
        if (! $this->controller->isCsrfTokenValid('create_alert_rule', $request->request->getString('_token'))) {
            $this->controller->addFlash('error', 'Invalid CSRF token.');

            return new RedirectResponse($this->urlGenerator->generate('app_alerts_new'));
        }

        try {
            $input = AlertRuleInput::fromForm($request->request);
        } catch (InvalidAlertRuleException $exception) {
            $this->controller->addFlash('error', $exception->getMessage());

            return new RedirectResponse($this->urlGenerator->generate('app_alerts_new'));
        }

        $rule = new AlertRule($input->name, $input->type, $user, $this->clock->now());
        $input->applyTo($rule);

        $this->alertRuleRepository->save($rule, flush: true);

        $this->controller->addFlash('success', 'Alert rule created.');

        return new RedirectResponse($this->urlGenerator->generate('app_alerts'));
    }
}
