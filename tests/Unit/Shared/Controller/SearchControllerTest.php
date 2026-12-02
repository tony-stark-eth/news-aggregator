<?php

declare(strict_types=1);

namespace App\Tests\Unit\Shared\Controller;

use App\Article\Entity\Article;
use App\Article\Repository\ArticleRepositoryInterface;
use App\Shared\Controller\SearchController;
use App\Shared\Repository\CategoryRepositoryInterface;
use App\Shared\Search\Service\ArticleSearchServiceInterface;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\TestCase;
use Symfony\Bundle\FrameworkBundle\Controller\ControllerHelper;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

#[CoversNothing]
final class SearchControllerTest extends TestCase
{
    public function testSearchesWithTheCategoryAndTheResultLimit(): void
    {
        $search = $this->createMock(ArticleSearchServiceInterface::class);
        $search->expects(self::once())
            ->method('search')
            ->with('nuclear', 'science', SearchController::RESULT_LIMIT)
            ->willReturn([3, 7]);

        $article = $this->createStub(Article::class);
        $articles = $this->createMock(ArticleRepositoryInterface::class);
        $articles->expects(self::once())->method('findByIds')->with([3, 7])->willReturn([$article]);

        $categories = $this->createStub(CategoryRepositoryInterface::class);
        $categories->method('findAllOrderedByWeight')->willReturn([]);

        $response = new Response('results');
        $helper = $this->createMock(ControllerHelper::class);
        $helper->expects(self::once())
            ->method('render')
            ->with('search/_results.html.twig', [
                'query' => 'nuclear',
                'results' => [$article],
                'currentCategory' => 'science',
                'categories' => [],
                'resultLimit' => 50,
            ])
            ->willReturn($response);

        $request = new Request();
        $request->headers->set('HX-Request', 'true');

        $controller = new SearchController($helper, $articles, $search, $categories);

        self::assertSame($response, $controller($request, 'nuclear', 'science'));
    }

    public function testRendersTheStartPageWithoutSearching(): void
    {
        $search = $this->createMock(ArticleSearchServiceInterface::class);
        $search->expects(self::never())->method('search');

        $categories = $this->createStub(CategoryRepositoryInterface::class);
        $categories->method('findAllOrderedByWeight')->willReturn([]);

        $response = new Response('page');
        $helper = $this->createMock(ControllerHelper::class);
        $helper->expects(self::once())
            ->method('render')
            ->with('search/index.html.twig', [
                'query' => '',
                'results' => [],
                'currentCategory' => null,
                'categories' => [],
                'resultLimit' => 50,
            ])
            ->willReturn($response);

        $controller = new SearchController($helper, $this->createStub(ArticleRepositoryInterface::class), $search, $categories);

        self::assertSame($response, $controller(new Request()));
    }
}
