<?php

declare(strict_types=1);

namespace App\Core\Platform\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * ⓘ মডেল ছাড়া প্ল্যাটফর্মের ছোট টেবিল (ফিচার, দুইজনের সই, আইনি কাগজ) তালিকার বারে আনতে — কেবল পড়া (১৬ ডিসেম্বর ২০২৬)।
 * ⛔ এ দিয়ে লেখা নয়; লেখে নিজ নিজ কন্ট্রোলার।
 */
class PlatformRow extends Model
{
    protected $guarded = ['*'];

    /** @return Builder<self> */
    public static function of(string $table): Builder
    {
        return (new self)->setTable($table)->newQuery();
    }
}
