<?php

namespace App\Services\Ocr\Contracts;

/**
 * What one module wants read from a scanned document. The scanner adds the shared
 * "analyse first" part (document type, issuer, language) and the layout rules; a
 * profile only describes its own fields and cleans its own result.
 */
interface DocumentProfile
{
    /** Label for AI usage tracking, e.g. "Scan Supplier Bill". */
    public function feature(): string;

    /** Document types this module expects; any other type is scanned but flagged with a warning. */
    public function expectedTypes(): array;

    /** Field instructions for the prompt (the shared rules are added by the scanner). */
    public function instructions(): string;

    /** Gemini schema properties for the module's fields: [name => schema]. */
    public function properties(): array;

    /** Required property names among properties(). */
    public function required(): array;

    /**
     * Turns the raw AI answer into the module's clean result. $warnings collects
     * messages for the user (already translated).
     */
    public function normalize(array $raw, array &$warnings): array;
}
