<?php

declare(strict_types=1);

namespace App\Article\Mercure;

use App\Article\Event\ArticleCreated;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;

final readonly class ArticleCreatedMercureSubscriber
{
    public function __construct(
        private MercurePublisherServiceInterface $mercurePublisher,
    ) {
    }

    #[AsEventListener(event: ArticleCreated::class)]
    public function onArticleCreated(ArticleCreated $event): void
    {
        $this->mercurePublisher->publishArticleCreated($event->article);
    }
}
