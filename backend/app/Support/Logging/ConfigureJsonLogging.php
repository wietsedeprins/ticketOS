<?php

declare(strict_types=1);

namespace App\Support\Logging;

use Illuminate\Log\Logger;
use Monolog\Formatter\JsonFormatter;
use Monolog\Handler\FormattableHandlerInterface;
use Monolog\Handler\ProcessableHandlerInterface;

/**
 * Monolog "tap" that turns a channel into one-JSON-object-per-line output
 * with timestamp, severity, environment, correlation ID (via Context) and
 * redaction of sensitive fields.
 */
final class ConfigureJsonLogging
{
    public function __invoke(Logger $logger): void
    {
        $processor = new StructuredLogProcessor(
            new SensitiveDataRedactor,
            (string) config('app.name'),
            (string) config('app.env'),
        );

        foreach ($logger->getLogger()->getHandlers() as $handler) {
            if ($handler instanceof FormattableHandlerInterface) {
                $formatter = new JsonFormatter(JsonFormatter::BATCH_MODE_NEWLINES, true);
                $formatter->includeStacktraces(true);
                $formatter->setDateFormat('Y-m-d\TH:i:s.uP');
                $handler->setFormatter($formatter);
            }

            if ($handler instanceof ProcessableHandlerInterface) {
                $handler->pushProcessor($processor);
            }
        }
    }
}
