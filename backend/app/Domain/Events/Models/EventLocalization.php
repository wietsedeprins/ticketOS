<?php

declare(strict_types=1);

namespace App\Domain\Events\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property int $event_id
 * @property string $locale
 * @property string $name
 * @property string|null $description
 * @property string|null $terms_text
 */
class EventLocalization extends Model
{
    protected $guarded = ['*'];
}
