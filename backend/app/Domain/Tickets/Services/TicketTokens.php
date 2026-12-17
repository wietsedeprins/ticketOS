<?php

declare(strict_types=1);

namespace App\Domain\Tickets\Services;

use App\Domain\Tickets\Models\Ticket;
use Illuminate\Support\Facades\Log;
use RuntimeException;

/**
 * QR tokens (CLAUDE.md §8, ADR-0013 §7).
 *
 * token = "T1." + base64url(HMAC-SHA256(token_key, "ticket:<public_id>:v<version>"))
 *
 * - Unpredictable without the key, and contains no personal data.
 * - Never stored: only SHA-256(token) is, in ticket_tokens.
 * - Can be re-derived for an authorized download, so the buyer can fetch
 *   the PDF again without TicketOS keeping plaintext tokens.
 * - Bumping the version (revoke, transfer) yields a new token; the old hash
 *   is marked revoked.
 */
final class TicketTokens
{
    public function token(Ticket $ticket, ?int $version = null): string
    {
        $version ??= $ticket->current_token_version;
        $mac = hash_hmac('sha256', 'ticket:'.$ticket->public_id.':v'.$version, $this->key(), true);

        return 'T1.'.rtrim(strtr(base64_encode($mac), '+/', '-_'), '=');
    }

    public function hash(string $token): string
    {
        return hash('sha256', $token);
    }

    private function key(): string
    {
        $configured = (string) config('ticketos.tickets.token_key');
        if ($configured !== '') {
            $key = base64_decode($configured, true);
            if ($key === false || strlen($key) < 32) {
                throw new RuntimeException('TICKETOS_TICKET_TOKEN_KEY must be base64 for at least 32 bytes.');
            }

            return $key;
        }

        // Fail closed in production; local and test environments derive a
        // key so a fresh clone works without an extra secret.
        if (app()->environment('production')) {
            throw new RuntimeException('TICKETOS_TICKET_TOKEN_KEY is not configured.');
        }
        static $warned = false;
        if (! $warned) {
            $warned = true;
            Log::warning('tickets.token_key_derived', ['reason' => 'TICKETOS_TICKET_TOKEN_KEY not set; derived from APP_KEY (non-production only)']);
        }

        return hash_hmac('sha256', 'ticketos:ticket-token-key', (string) config('app.key'), true);
    }
}
