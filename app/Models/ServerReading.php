<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Concerns\HasPublicId;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * One thing the server watch read in one run — see the migration `nobody_could_see_the_server_breathe` for why it has no company.
 *
 * @property string $host
 * @property string $key
 * @property string $subject
 * @property string|null $value
 * @property string|null $unit
 * @property string $state
 * @property string|null $reason
 * @property array<string, mixed>|null $detail
 * @property \Illuminate\Support\Carbon $taken_at
 */
class ServerReading extends Model
{
    use HasPublicId;

    public $timestamps = false;

    protected $table = 'srv_readings';

    protected $fillable = ['host', 'key', 'subject', 'value', 'unit', 'state', 'reason', 'detail', 'taken_at'];

    protected function casts(): array
    {
        return [
            'value' => 'decimal:4',
            'detail' => 'array',
            'taken_at' => 'datetime',
        ];
    }

    public function scopeOfHost(Builder $query, string $host): Builder
    {
        return $query->where('host', $host);
    }

    public function number(): ?float
    {
        return $this->value === null ? null : \App\Modules\SystemAdmin\ServerWatch\Measure::of($this->value);
    }
}
