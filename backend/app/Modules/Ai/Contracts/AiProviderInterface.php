<?php

namespace App\Modules\Ai\Contracts;

interface AiProviderInterface
{
    public function getProviderName(): string;

    public function getModelName(): string;

    public function getModelVersion(): string;

    public function isExternal(): bool;

    /**
     * Return provider readiness metadata without leaking credentials.
     *
     * @return array<string, mixed>
     */
    public function healthCheck(): array;

    /**
     * Synthesize bilingual narrative & analytical highlights from strictly sanitized aggregate data.
     *
     * @param array<string, mixed> $sanitizedContext
     * @return array{
     *   summary_en: string,
     *   summary_bn: string,
     *   observations_en: array<int, string>,
     *   observations_bn: array<int, string>,
     *   recommendations_en: array<int, string>,
     *   recommendations_bn: array<int, string>,
     *   confidence_score: float
     * }
     */
    public function synthesizeNarrative(array $sanitizedContext, string $reportType, string $language): array;

    /**
     * Map a sanitized natural-language question into one approved controlled query tool + safe params.
     *
     * @param array<int, string> $allowedTools
     * @return array{
     *   tool: string,
     *   confidence: float,
     *   params: array<string, mixed>
     * }
     */
    public function classifyNaturalLanguageIntent(string $sanitizedQuestion, array $allowedTools): array;
}
