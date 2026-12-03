<?php

declare(strict_types=1);

namespace App\User\Controller;

use App\Shared\Entity\Category;
use App\Shared\Repository\CategoryRepositoryInterface;
use App\Source\Entity\Source;
use App\Source\Repository\SourceRepositoryInterface;
use App\User\Entity\MuteRule;
use App\User\Entity\User;
use App\User\Repository\MuteRuleRepositoryInterface;
use App\User\ValueObject\MuteRuleKind;
use Psr\Clock\ClockInterface;
use Symfony\Bundle\FrameworkBundle\Controller\ControllerHelper;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

final readonly class CreateMuteRuleController
{
    public function __construct(
        private ControllerHelper $controller,
        private MuteRuleRepositoryInterface $muteRuleRepository,
        private SourceRepositoryInterface $sourceRepository,
        private CategoryRepositoryInterface $categoryRepository,
        private UrlGeneratorInterface $urlGenerator,
        private ClockInterface $clock,
    ) {
    }

    #[Route('/mute-rules', name: 'app_mute_rules_create', methods: ['POST'])]
    public function __invoke(Request $request): RedirectResponse
    {
        $user = $this->controller->getUser();
        if (! $user instanceof User) {
            return new RedirectResponse($this->urlGenerator->generate('app_login'));
        }

        $back = new RedirectResponse($this->urlGenerator->generate('app_mute_rules'));
        if (! $this->controller->isCsrfTokenValid('create_mute_rule', $request->request->getString('_token'))) {
            $this->controller->addFlash('error', 'Invalid CSRF token.');

            return $back;
        }

        $rule = $this->buildRule($user, $request);
        if (! $rule instanceof MuteRule) {
            return $back;
        }

        foreach ($this->muteRuleRepository->findByUser($user) as $existing) {
            if ($existing->target() === $rule->target()) {
                $this->controller->addFlash('info', \sprintf('"%s" is already muted.', $rule->label()));

                return $back;
            }
        }

        $this->muteRuleRepository->save($rule, flush: true);
        $this->controller->addFlash('success', \sprintf('Muted %s "%s".', strtolower($rule->kind()->label()), $rule->label()));

        return $back;
    }

    private function buildRule(User $user, Request $request): ?MuteRule
    {
        $now = $this->clock->now();

        switch (MuteRuleKind::tryFrom($request->request->getString('kind'))) {
            case MuteRuleKind::Keyword:
                try {
                    return MuteRule::forKeyword($user, $request->request->getString('keyword'), $now);
                } catch (\InvalidArgumentException $e) {
                    $this->controller->addFlash('error', $e->getMessage());

                    return null;
                }
            case MuteRuleKind::Source:
                $source = $this->sourceRepository->findById($request->request->getInt('source'));
                if ($source instanceof Source) {
                    return MuteRule::forSource($user, $source, $now);
                }

                break;
            case MuteRuleKind::Category:
                $category = $this->categoryRepository->findById($request->request->getInt('category'));
                if ($category instanceof Category) {
                    return MuteRule::forCategory($user, $category, $now);
                }

                break;
            case null:
                break;
        }

        $this->controller->addFlash('error', 'Choose a keyword, a source or a category to mute.');

        return null;
    }
}
