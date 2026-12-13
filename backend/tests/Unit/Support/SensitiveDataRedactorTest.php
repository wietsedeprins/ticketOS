<?php

declare(strict_types=1);

namespace Tests\Unit\Support;

use App\Support\Logging\SensitiveDataRedactor;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class SensitiveDataRedactorTest extends TestCase
{
    /**
     * @return iterable<string, array{string}>
     */
    public static function sensitiveKeys(): iterable
    {
        foreach (['password', 'password_confirmation', 'api_token', 'Authorization', 'client_secret', 'X-Api-Key', 'card_number', 'cvc', 'iban', 'refresh_token', 'qr_payload'] as $key) {
            yield $key => [$key];
        }
    }

    #[DataProvider('sensitiveKeys')]
    public function test_it_masks_sensitive_keys(string $key): void
    {
        $result = (new SensitiveDataRedactor)->redact([$key => 'super-secret-value']);

        $this->assertSame(SensitiveDataRedactor::MASK, $result[$key]);
    }

    public function test_it_keeps_non_sensitive_values_and_recurses_into_nested_arrays(): void
    {
        $result = (new SensitiveDataRedactor)->redact([
            'event' => 'Example Festival',
            'quantity' => 2,
            'payment' => ['provider' => 'test', 'card_number' => '4111111111111111'],
            'list' => [['token' => 'abc']],
        ]);

        $this->assertSame('Example Festival', $result['event']);
        $this->assertSame(2, $result['quantity']);
        $this->assertSame('test', $result['payment']['provider']);
        $this->assertSame(SensitiveDataRedactor::MASK, $result['payment']['card_number']);
        $this->assertSame(SensitiveDataRedactor::MASK, $result['list'][0]['token']);
    }

    public function test_it_truncates_excessively_deep_structures(): void
    {
        $deep = ['value' => 'x'];
        for ($i = 0; $i < 12; $i++) {
            $deep = ['level' => $deep];
        }

        $result = (new SensitiveDataRedactor)->redact($deep);

        $this->assertStringContainsString('_truncated', (string) json_encode($result));
    }
}
