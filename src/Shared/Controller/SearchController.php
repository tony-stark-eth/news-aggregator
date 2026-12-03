<?php

declare(strict_types=1);

namespace App\Shared\Controller;

use App\Article\Repository\ArticleRepositoryInterface;
use App\Shared\Repository\CategoryRepositoryInterface;
use App\Shared\Search\Service\ArticleSearchServiceInterface;
use App\User\Entity\User;
use Symfony\Bundle\FrameworkBundle\Controller\ControllerHelper;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapQueryParameter;
use Symfony\Component\Routing\Attribute\Route;

final readonly class SearchController
{
    /**
     * Most results one search shows; the page says so when a search reaches it.
     */
    public const int RESULT_LIMIT = 50;

    public function __construct(
        private ControllerHelper $controller,
        private ArticleRepositoryInterface $articleRepository,
        private ArticleSearchServiceInterface $searchService,
        private CategoryRepositoryInterface $categoryRepository,
    ) {
    }

    #[Route('/search', name: 'app_search')]
    public function __invoke(
        Request $request,
        #[MapQueryParameter]
        string $q = '',
        #[MapQueryParameter]
        string $category = '',
    ): Response {
        $query = $q;
        $categorySlug = $category !== '' ? $category : null;
        $results = [];

        if ($query !== '') {
            $ids = $this->searchService->search($query, $categorySlug, self::RESULT_LIMIT);

            if ($ids !== []) {
                $user = $this->controller->getUser();
                $results = $this->articleRepository->findByIds($ids, $user instanceof User ? $user : null);
            }
        }

        $template = $request->headers->has('HX-Request')
            ? 'search/_results.html.twig'
            : 'search/index.html.twig';

        return $this->controller->render($template, [
            'query' => $query,
            'results' => $results,
            'currentCategory' => $categorySlug,
            'categories' => $this->categoryRepository->findAllOrderedByWeight(),
            'resultLimit' => self::RESULT_LIMIT,
        ]);
    }
}
