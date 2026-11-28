<?php

namespace App\Service\Report;

/**
 * Neplatné hlásenie. `code` je stabilný identifikátor pre API (viď docs/api/reports.md),
 * `translationKey` je hláška pre web.
 */
final class ReportValidationException extends \InvalidArgumentException
{
    public function __construct(
        public readonly string $errorCode,
        public readonly string $field,
        string $message,
    ) {
        parent::__construct($message);
    }

    public function translationKey(): string
    {
        return 'report.error.' . $this->errorCode;
    }
}
