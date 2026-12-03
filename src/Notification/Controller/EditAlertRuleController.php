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

final readonly class EditAlertRuleController
{
    public function __construct(
        private ControllerHelper $controller,
        private AlertRuleRepositoryInterface $alertRuleRepository,
        private ClockInterface $clock,
        private UrlGeneratorInterface $urlGenerator,
        private RequestStack $requestStack,
    ) {
    }

    #[Route('/alerts/{id}/edit', name: 'app_alerts_edit', methods: ['GET', 'POST'])]
    public function __invoke(int $id): Response
    {
        $user = $this->controller->getUser();
        if (! $user instanceof User) {
            return new RedirectResponse($this->urlGenerator->generate('app_login'));
        }

        $rule = $this->alertRuleRepository->findById($id);
        if (! $rule instanceof AlertRule) {
            $this->controller->addFlash('error', 'Alert rule not found.');

            return new RedirectResponse($this->urlGenerator->generate('app_alerts'));
        }

        $request = $this->requestStack->getCurrentRequest();
        if ($request instanceof Request && $request->isMethod('POST')) {
            return $this->handlePost($request, $rule, $id);
        }

        return $this->controller->render('alert/edit.html.twig', [
            'rule' => $rule,
        ]);
    }

    private function handlePost(
        Request $request,
        AlertRule $rule,
        int $id,
    ): RedirectResponse {
        if (! $this->controller->isCsrfTokenValid('edit_alert_rule', $request->request->getString('_token'))) {
            $this->controller->addFlash('error', 'Invalid CSRF token.');

            return new RedirectResponse($this->urlGenerator->generate('app_alerts_edit', [
                'id' => $id,
            ]));
        }

        try {
            $input = AlertRuleInput::fromForm($request->request);
        } catch (InvalidAlertRuleException $exception) {
            $this->controller->addFlash('error', $exception->getMessage());

            return new RedirectResponse($this->urlGenerator->generate('app_alerts_edit', [
                'id' => $id,
            ]));
        }

        $input->applyTo($rule);
        $rule->setUpdatedAt($this->clock->now());

        $this->alertRuleRepository->save($rule, flush: true);

        $this->controller->addFlash('success', 'Alert rule updated.');

        return new RedirectResponse($this->urlGenerator->generate('app_alerts'));
    }
}
