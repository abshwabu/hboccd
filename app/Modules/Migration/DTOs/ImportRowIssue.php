<?php

namespace App\Modules\Migration\DTOs;

final readonly class ImportRowIssue
{
    public const string SEVERITY_ERROR = 'error';

    public const string SEVERITY_WARNING = 'warning';

    public function __construct(
        public ?string $column,
        public string $message,
        public string $severity = self::SEVERITY_ERROR,
    ) {}
}
