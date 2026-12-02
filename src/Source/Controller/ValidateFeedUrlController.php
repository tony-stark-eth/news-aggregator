<?php

declare(strict_types=1);

namespace App\Source\Controller;

use App\Source\Exception\FeedFetchException;
use App\Source\Exception\InvalidFeedUrlException;
use App\Source\Exception\NotAFeedException;
use App\Source\Service\FeedDiscoveryServiceInterface;
use App\Source\Service\FeedValidationServiceInterface;
use App\User\Entity\User;
use Psr\Log\LoggerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\ControllerHelper;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

final readonly class ValidateFeedUrlController
{
    public function __construct(
        private ControllerHelper $controller,
        private FeedValidationServiceInterface $feedValidation,
        private FeedDiscoveryServiceInterface $feedDiscovery,
        private LoggerInterface $logger,
    ) {
    }

    #[Route('/sources/validate-url', name: 'app_sources_validate_url', methods: ['POST'])]
    public function __invoke(Request $request): Response
    {
        $user = $this->controller->getUser();
        if (! $user instanceof User) {
            return new Response('Unauthorized', Response::HTTP_UNAUTHORIZED);
        }

        if (! $this->controller->isCsrfTokenValid('validate_feed_url', (string) $request->request->get('_validate_token'))) {
            return $this->controller->render('source/_feed_preview.html.twig', [
                'error' => 'Invalid CSRF token.',
            ]);
        }

        $url = trim((string) $request->request->get('feed_url'));
        if ($url === '') {
            return $this->controller->render('source/_feed_preview.html.twig', [
                'error' => 'Please enter a feed URL.',
            ]);
        }

        try {
            $preview = $this->feedValidation->validate($url);
        } catch (InvalidFeedUrlException) {
            return $this->controller->render('source/_feed_preview.html.twig', [
                'error' => 'Invalid URL format. Please enter a valid HTTP or HTTPS URL.',
            ]);
        } catch (NotAFeedException) {
            // Usually the address of the site: offer the feeds it links to
            return $this->controller->render('source/_feed_preview.html.twig', [
                'pageUrl' => $url,
                'discovered' => $this->feedDiscovery->discover($url),
            ]);
        } catch (FeedFetchException $e) {
            $this->logger->warning('Feed validation fetch failed', [
                'url' => $url,
                'reason' => $e->getMessage(),
            ]);

            return $this->controller->render('source/_feed_preview.html.twig', [
                'error' => 'Could not fetch the feed. Please check the URL and try again.',
            ]);
        } catch (\Throwable $e) {
            $this->logger->error('Unexpected feed validation error', [
                'url' => $url,
                'exception' => $e->getMessage(),
            ]);

            return $this->controller->render('source/_feed_preview.html.twig', [
                'error' => 'An unexpected error occurred while validating the feed.',
            ]);
        }

        return $this->controller->render('source/_feed_preview.html.twig', [
            'preview' => $preview,
        ]);
    }
}
