<?php

namespace App\Services\Ocr;

use RuntimeException;

/** A scan that produced nothing usable; the message is translated and safe to show. */
class OcrScanException extends RuntimeException
{
    public function __construct(string $message, public readonly int $status = 500)
    {
        parent::__construct($message);
    }
}
