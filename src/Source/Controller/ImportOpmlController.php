<?php

declare(strict_types=1);

namespace App\Source\Controller;

use App\Source\Service\OpmlImportServiceInterface;
use Symfony\Bundle\FrameworkBundle\Controller\ControllerHelper;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

final readonly class ImportOpmlController
{
    public function __construct(
        private ControllerHelper $controller,
        private OpmlImportServiceInterface $opmlImportService,
    ) {
    }

    #[Route('/sources/import', name: 'app_sources_import_opml', methods: ['GET'])]
    public function showForm(): Response
    {
        return $this->controller->render('source/import.html.twig');
    }

    #[Route('/sources/import', name: 'app_sources_import_opml_post', methods: ['POST'])]
    public function handleImport(Request $request): Response
    {
        $token = $request->request->getString('_token');
        if (! $this->controller->isCsrfTokenValid('import_opml', $token)) {
            return $this->error($request, 'Invalid CSRF token. Please try again.');
        }

        $file = $request->files->get('opml_file');

        if (! $file instanceof UploadedFile || ! $file->isValid()) {
            return $this->error($request, 'Please select a valid OPML file.');
        }

        $content = file_get_contents($file->getPathname());

        if ($content === false || $content === '') {
            return $this->error($request, 'The uploaded file is empty.');
        }

        try {
            if ($request->request->getString('mode') === 'preview') {
                return $this->controller->render('source/_import_preview.html.twig', [
                    'preview' => $this->opmlImportService->preview($content),
                ]);
            }

            $result = $this->opmlImportService->import($content);
        } catch (\InvalidArgumentException $e) {
            return $this->error($request, $e->getMessage());
        }

        return $this->controller->render('source/_import_result.html.twig', [
            'result' => $result,
        ]);
    }

    /**
     * htmx swaps the answer into the result area, so it gets the message alone, not the whole page.
     */
    private function error(Request $request, string $message): Response
    {
        if ($request->headers->has('HX-Request')) {
            return $this->controller->render('source/_import_error.html.twig', [
                'error' => $message,
            ]);
        }

        return $this->controller->render('source/import.html.twig', [
            'error' => $message,
        ]);
    }
}
