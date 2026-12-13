<?php

declare(strict_types=1);

namespace App\Support\Logging;

use Monolog\LogRecord;
use Monolog\Processor\ProcessorInterface;

/**
 * Adds service/environment metadata and redacts sensitive keys in both the
 * record context and the shared/Context metadata ("extra").
 */
final class StructuredLogProcessor implements ProcessorInterface
{
    public function __construct(
        private readonly SensitiveDataRedactor $redactor,
        private readonly string $service,
        private readonly string $environment,
    ) {}

    public function __invoke(LogRecord $record): LogRecord
    {
        $extra = $this->redactor->redact($record->extra);
        $extra['service'] = $this->service;
        $extra['environment'] = $this->environment;

        return $record->with(
            context: $this->redactor->redact($record->context),
            extra: $extra,
        );
    }
}
