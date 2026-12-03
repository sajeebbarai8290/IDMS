<?php

namespace App\Modules\Reporting\Contracts;

interface PdfRendererInterface
{
    /**
     * Render a structured analytical report payload into raw PDF binary bytes.
     */
    public function render(array $reportPayload): string;
}
