<?php

declare(strict_types=1);

namespace App\Source\Service;

use App\Source\Dto\OpmlImportPreviewDto;
use App\Source\Dto\OpmlImportResultDto;

interface OpmlImportServiceInterface
{
    public function import(string $opmlContent): OpmlImportResultDto;

    /**
     * Reads the file like import() but saves nothing.
     */
    public function preview(string $opmlContent): OpmlImportPreviewDto;
}
