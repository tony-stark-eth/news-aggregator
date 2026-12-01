<?php

declare(strict_types=1);

namespace App\Source\Controller;

use App\Source\Repository\SourceRepositoryInterface;
use Symfony\Bundle\FrameworkBundle\Controller\ControllerHelper;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

final readonly class SourceController
{
    public function __construct(
        private ControllerHelper $controller,
        private SourceRepositoryInterface $sourceRepository,
    ) {
    }

    #[Route('/sources', name: 'app_sources')]
    public function __invoke(): Response
    {
        return $this->controller->render('source/index.html.twig', [
            'sources' => $this->sourceRepository->findAll(),
        ]);
    }
}
