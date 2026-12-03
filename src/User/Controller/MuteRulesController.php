<?php

declare(strict_types=1);

namespace App\User\Controller;

use App\Shared\Repository\CategoryRepositoryInterface;
use App\Source\Entity\Source;
use App\Source\Repository\SourceRepositoryInterface;
use App\User\Entity\MuteRule;
use App\User\Entity\User;
use App\User\Repository\MuteRuleRepositoryInterface;
use Symfony\Bundle\FrameworkBundle\Controller\ControllerHelper;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

/**
 * The mute rules of the signed-in user and the form to add one.
 */
final readonly class MuteRulesController
{
    public function __construct(
        private ControllerHelper $controller,
        private MuteRuleRepositoryInterface $muteRuleRepository,
        private SourceRepositoryInterface $sourceRepository,
        private CategoryRepositoryInterface $categoryRepository,
        private UrlGeneratorInterface $urlGenerator,
    ) {
    }

    #[Route('/mute-rules', name: 'app_mute_rules', methods: ['GET'])]
    public function __invoke(): Response
    {
        $user = $this->controller->getUser();
        if (! $user instanceof User) {
            return new RedirectResponse($this->urlGenerator->generate('app_login'));
        }

        $sources = $this->sourceRepository->findAll();
        usort($sources, static fn (Source $a, Source $b): int => strcasecmp($a->getName(), $b->getName()));

        return $this->controller->render('mute_rule/index.html.twig', [
            'rules' => $this->muteRuleRepository->findByUser($user),
            'sources' => $sources,
            'categories' => $this->categoryRepository->findAllOrderedByWeight(),
            'keywordMinLength' => MuteRule::KEYWORD_MIN_LENGTH,
            'keywordMaxLength' => MuteRule::KEYWORD_MAX_LENGTH,
        ]);
    }
}
