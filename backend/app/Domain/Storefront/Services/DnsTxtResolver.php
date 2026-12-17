<?php

declare(strict_types=1);

namespace App\Domain\Storefront\Services;

/** Seam for DNS lookups, so domain verification is testable without network. */
interface DnsTxtResolver
{
    /** @return list<string> TXT record values of $name */
    public function txt(string $name): array;
}
