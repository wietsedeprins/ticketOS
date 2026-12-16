<?php

/*
| HTTP burst test against a running local stack (Nginx + PHP-FPM + MariaDB).
|
| Fires N reservation requests at the same moment (curl_multi) for one
| ticket type, each with its own Idempotency-Key, and prints how many were
| granted and refused plus the final availability. Use it on the demo data:
| the LAST10 ticket type of "Demo Summer Festival" has 10 tickets.
|
|   docker compose exec app php tests/Concurrency/http-burst.php --key=tkos_local_... [--n=100] [--code=LAST10]
|
| Only for local development: it refuses to run in production and talks to
| the internal "nginx" service unless --base is given. The API key needs the
| scopes events:read and orders:create.
*/

declare(strict_types=1);

$options = getopt('', ['key:', 'n::', 'code::', 'qty::', 'event::', 'base::']);
$key = $options['key'] ?? getenv('TICKETOS_API_KEY') ?: null;
$n = (int) ($options['n'] ?? 100);
$code = (string) ($options['code'] ?? 'LAST10');
$quantity = (int) ($options['qty'] ?? 1);
$eventSlug = (string) ($options['event'] ?? 'demo-summer-festival');
$base = rtrim((string) ($options['base'] ?? 'http://nginx/api/v1'), '/');

if (getenv('APP_ENV') === 'production') {
    fwrite(STDERR, "Refusing to run in production.\n");
    exit(2);
}
if ($key === null || $n < 1 || $n > 500) {
    fwrite(STDERR, "Usage: php tests/Concurrency/http-burst.php --key=<api key> [--n=100] [--code=LAST10] [--qty=1]\n");
    exit(2);
}

/** @return array{0: int, 1: array<string, mixed>} */
function call(string $method, string $url, string $key, ?array $body = null, array $headers = []): array
{
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_CUSTOMREQUEST => $method,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HTTPHEADER => array_merge(['Accept: application/json', 'Content-Type: application/json', 'X-API-Key: '.$key], $headers),
        CURLOPT_POSTFIELDS => $body === null ? null : json_encode($body),
    ]);
    $response = (string) curl_exec($ch);
    $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);

    return [$status, json_decode($response, true) ?? []];
}

[$status, $whoami] = call('GET', $base.'/integration/whoami', $key);
if ($status !== 200) {
    fwrite(STDERR, "API key rejected (HTTP {$status}).\n");
    exit(1);
}
$org = $base.'/organizations/'.$whoami['data']['organization']['id'];

[, $events] = call('GET', $org.'/events', $key);
$event = current(array_filter($events['data'] ?? [], static fn (array $e): bool => $e['attributes']['slug'] === $eventSlug));
if ($event === false) {
    fwrite(STDERR, "Event {$eventSlug} not found (seed the demo data first).\n");
    exit(1);
}
$availability = static function () use ($org, $event, $key, $code): ?array {
    [, $body] = call('GET', $org.'/events/'.$event['id'].'/availability', $key);
    $row = current(array_filter($body['data']['ticket_types'] ?? [], static fn (array $t): bool => $t['code'] === $code));

    return $row === false ? null : $row;
};
$before = $availability();
if ($before === null) {
    fwrite(STDERR, "Ticket type {$code} not found.\n");
    exit(1);
}

$run = bin2hex(random_bytes(4));
$multi = curl_multi_init();
$handles = [];
for ($i = 1; $i <= $n; $i++) {
    $ch = curl_init($org.'/reservations');
    curl_setopt_array($ch, [
        CURLOPT_POST => true,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HTTPHEADER => ['Accept: application/json', 'Content-Type: application/json', 'X-API-Key: '.$key, "Idempotency-Key: burst-{$run}-{$i}"],
        CURLOPT_POSTFIELDS => json_encode(['event_id' => $event['id'], 'items' => [['ticket_type_id' => $before['ticket_type_id'], 'quantity' => $quantity]]]),
    ]);
    curl_multi_add_handle($multi, $ch);
    $handles[] = $ch;
}

$started = microtime(true);
do {
    $status = curl_multi_exec($multi, $running);
    if ($running > 0) {
        curl_multi_select($multi, 0.05);
    }
} while ($running > 0 && $status === CURLM_OK);
$elapsed = microtime(true) - $started;

$tally = [];
foreach ($handles as $ch) {
    $http = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
    $body = json_decode((string) curl_multi_getcontent($ch), true) ?? [];
    $label = $http.' '.($body['error']['code'] ?? ($http === 201 ? 'reserved' : 'unexpected'));
    $tally[$label] = ($tally[$label] ?? 0) + 1;
    curl_multi_remove_handle($multi, $ch);
}
ksort($tally);
$after = $availability();

printf("Burst: %d parallel requests for %s x%d in %.2f s\n", $n, $code, $quantity, $elapsed);
foreach ($tally as $label => $count) {
    printf("  %-34s %d\n", $label, $count);
}
printf("Before: total %d, reserved %d, sold %d, available %d\n", $before['total'], $before['reserved'], $before['sold'], $before['available']);
printf("After:  total %d, reserved %d, sold %d, available %d\n", $after['total'], $after['reserved'], $after['sold'], $after['available']);

$granted = ($tally['201 reserved'] ?? 0) * $quantity;
$ok = $after['total'] >= $after['reserved'] + $after['sold']
    && $granted === $after['reserved'] - $before['reserved']
    && $granted <= $before['available'];
echo $ok ? "RESULT: OK (no overselling; reserved grew by exactly the granted quantity)\n" : "RESULT: FAILED\n";
exit($ok ? 0 : 1);
