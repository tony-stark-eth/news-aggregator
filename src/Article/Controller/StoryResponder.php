<?php

declare(strict_types=1);

namespace App\Article\Controller;

use App\Article\Cluster\CoverageComparisonInterface;
use App\Article\Entity\Article;
use App\Article\Entity\StoryCluster;
use App\Article\Repository\ArticleRepositoryInterface;
use App\Article\Repository\StoryClusterRepositoryInterface;
use App\User\Entity\User;
use App\User\Repository\UserArticleReadRepositoryInterface;
use Symfony\Bundle\FrameworkBundle\Controller\ControllerHelper;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Renders a story for StoryController and MarkStoryReadController: the whole page, or only story/_story.html.twig
 * for a script (the reader pane of the dashboard, "Mark story read").
 */
final readonly class StoryResponder
{
    public function __construct(
        private ControllerHelper $controller,
        private ArticleRepositoryInterface $articleRepository,
        private StoryClusterRepositoryInterface $storyRepository,
        private CoverageComparisonInterface $coverageComparison,
        private UserArticleReadRepositoryInterface $readRepository,
    ) {
    }

    public function respond(Request $request, StoryCluster $story, User $user): Response
    {
        $members = $this->articleRepository->findStoryMembers((int) $story->getId(), $user);
        $memberIds = array_map(static fn (Article $article): int => (int) $article->getId(), $members);
        $partial = $request->isXmlHttpRequest();

        $response = $this->controller->render($partial ? 'story/_story.html.twig' : 'story/show.html.twig', [
            'story' => $story,
            'coverage' => $this->coverageComparison->compare($story, $members),
            'hiddenCount' => \count($this->storyRepository->findMemberIds((int) $story->getId())) - \count($members),
            'readArticleIds' => $this->readRepository->findReadArticleIdsForUser($user, $memberIds),
            'inPane' => $partial,
        ]);
        // The same URL answers the page and the fragment
        $response->setVary('X-Requested-With', false);

        return $response;
    }
}
