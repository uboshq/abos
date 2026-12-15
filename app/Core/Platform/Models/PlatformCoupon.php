<?php

declare(strict_types=1);

namespace App\Core\Platform\Models;

use Illuminate\Database\Eloquent\Model;

/** ⭐ কুপন — কোড দিলে কয়েক মাসের ছাড় (PlatformDiscount হয়ে বসে); ব্যবহারের সীমা, মেয়াদ */
final class PlatformCoupon extends Model
{
    use \App\Core\Concerns\IsAudited;

    protected $fillable = ['code', 'kind', 'value', 'months', 'max_uses', 'used', 'expires_on', 'note', 'is_active', 'created_by'];

    protected function casts(): array
    {
        return ['value' => 'decimal:2', 'expires_on' => 'date', 'is_active' => 'boolean'];
    }

    public function usable(): bool
    {
        return $this->is_active && ($this->expires_on === null || ! $this->expires_on->isPast())
            && ($this->max_uses === null || $this->used < $this->max_uses);
    }
}
