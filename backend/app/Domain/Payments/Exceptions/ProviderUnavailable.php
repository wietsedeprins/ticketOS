<?php

declare(strict_types=1);

namespace App\Domain\Payments\Exceptions;

use RuntimeException;

/** The provider could not be reached or answered with an error: status unknown. */
final class ProviderUnavailable extends RuntimeException {}
