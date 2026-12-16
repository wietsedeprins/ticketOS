<?php

declare(strict_types=1);

namespace App\Http\Requests\Catalog;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Carbon;

/**
 * Base for catalog/inventory requests. DATETIME columns hold UTC: a client
 * value with an offset ("2027-06-01T20:00:00+02:00") is converted to UTC
 * here, before it reaches a model, instead of being stored as local time.
 */
abstract class CatalogRequest extends FormRequest
{
    /** @var list<string> */
    protected const DATES = [];

    /** @var list<string> keys handled separately by the controller */
    protected const EXCLUDED = [];

    protected function isCreate(): bool
    {
        return $this->isMethod('post');
    }

    /** "required" on create, "sometimes" on update (PATCH semantics). */
    protected function presence(): string
    {
        return $this->isCreate() ? 'required' : 'sometimes';
    }

    /**
     * @return array<string, mixed>
     */
    public function payload(): array
    {
        $data = $this->validated();

        foreach (static::DATES as $key) {
            if (array_key_exists($key, $data) && $data[$key] !== null) {
                $data[$key] = Carbon::parse((string) $data[$key])->utc();
            }
        }

        return array_diff_key($data, array_flip(static::EXCLUDED));
    }

    /**
     * @return array<string, array{name: string, description?: string|null, terms_text?: string|null}>|null
     */
    public function translations(): ?array
    {
        /** @var array<string, array{name: string, description?: string|null, terms_text?: string|null}>|null $translations */
        $translations = $this->validated('translations');

        return $translations;
    }

    /**
     * @return array<string, list<mixed>>
     */
    protected function translationRules(bool $withTerms = false): array
    {
        $locales = implode(',', (array) config('ticketos.events.locales'));

        return array_filter([
            'translations' => ['sometimes', 'array:'.$locales],
            'translations.*' => ['array'],
            'translations.*.name' => ['required', 'string', 'max:200'],
            'translations.*.description' => ['nullable', 'string', 'max:10000'],
            'translations.*.terms_text' => $withTerms ? ['nullable', 'string', 'max:20000'] : null,
        ]);
    }
}
