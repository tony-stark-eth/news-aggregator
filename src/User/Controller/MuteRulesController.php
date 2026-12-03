<?php

declare(strict_types=1);

namespace App\User\Controller;

use App\Article\Entity\Article;
use App\Article\Repository\ArticleRepositoryInterface;
use App\Shared\Repository\CategoryRepositoryInterface;
use App\Source\Entity\Source;
use App\Source\Repository\SourceRepositoryInterface;
use App\User\Entity\MuteRule;
use App\User\Entity\User;
use App\User\Repository\MuteRuleRepositoryInterface;
use Psr\Clock\ClockInterface;
use Symfony\Bundle\FrameworkBundle\Controller\ControllerHelper;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

/**
 * The mute rules of the signed-in user, the form to add one and the articles the rules hid lately, so a too broad
 * keyword shows up.
 */
final readonly class MuteRulesController
{
    public const int HIDDEN_DAYS = 7;

    public const int HIDDEN_LIMIT = 50;

    public function __construct(
        private ControllerHelper $controller,
        private MuteRuleRepositoryInterface $muteRuleRepository,
        private SourceRepositoryInterface $sourceRepository,
        private CategoryRepositoryInterface $categoryRepository,
        private UrlGeneratorInterface $urlGenerator,
        private ArticleRepositoryInterface $articleRepository,
        private ClockInterface $clock,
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

        $rules = $this->muteRuleRepository->findByUser($user);
        $hidden = $rules === [] ? [] : array_map(
            static fn (Article $article): array => [
                'article' => $article,
                'rule' => MuteRule::firstMatching($rules, $article),
            ],
            $this->articleRepository->findMuted(
                $user,
                $this->clock->now()->modify(\sprintf('-%d days', self::HIDDEN_DAYS)),
                self::HIDDEN_LIMIT,
            ),
        );

        return $this->controller->render('mute_rule/index.html.twig', [
            'rules' => $rules,
            'hidden' => $hidden,
            'hiddenDays' => self::HIDDEN_DAYS,
            'hiddenLimit' => self::HIDDEN_LIMIT,
            'sources' => $sources,
            'categories' => $this->categoryRepository->findAllOrderedByWeight(),
            'keywordMinLength' => MuteRule::KEYWORD_MIN_LENGTH,
            'keywordMaxLength' => MuteRule::KEYWORD_MAX_LENGTH,
        ]);
    }
}
