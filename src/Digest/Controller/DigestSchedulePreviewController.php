<?php

declare(strict_types=1);

namespace App\Digest\Controller;

use App\Digest\Service\DigestScheduleDescriberInterface;
use Symfony\Bundle\FrameworkBundle\Controller\ControllerHelper;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * The digest form asks here while the schedule is typed: a sentence and the next runs.
 */
final readonly class DigestSchedulePreviewController
{
    public function __construct(
        private ControllerHelper $controller,
        private DigestScheduleDescriberInterface $describer,
    ) {
    }

    #[Route('/digests/schedule-preview', name: 'app_digests_schedule_preview', methods: ['GET'])]
    public function __invoke(Request $request): Response
    {
        return $this->controller->render('digest/_schedule_preview.html.twig', [
            'schedule' => $this->describer->describe($request->query->getString('schedule')),
        ]);
    }
}
