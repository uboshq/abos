<?php

declare(strict_types=1);

namespace App\Modules\Restaurant\Models;

use App\Core\Concerns\BelongsToCompany;
use App\Core\Concerns\IsAudited;
use App\Modules\Customer\Models\Customer;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * ⭐ অনলাইন অর্ডারের চ্যানেল — Foodpanda, Pathao Food, নিজের ওয়েব/অ্যাপ।
 * ⓘ চ্যানেলের টাকা আসে একটা গ্রাহকের খাতায় (`customer_id`, যেমন "Foodpanda") — বিক্রি ঐ নামে হয়, পরে চ্যানেল টাকা দিলে আদায়।
 *   কমিশন % আর তৈরির সময় এখানে লেখা থাকে; কমিশনের দাখিলা চ্যানেলের বিলে (খরচ), এখানে নিজে বসে না।
 */
class OnlineChannel extends Model
{
    use \App\Core\Concerns\HasPublicId;
    use \App\Core\Concerns\ScopedToUserDealers;
    use BelongsToCompany;
    use IsAudited;

    public const KINDS = ['foodpanda', 'pathao_food', 'foodi', 'own_web', 'own_app', 'phone', 'other'];

    protected $table = 'rest_online_channels';

    protected $fillable = ['company_id', 'kind', 'name', 'store_ref', 'commission_pct', 'customer_id', 'prep_minutes', 'is_active', 'created_by'];

    protected $casts = ['is_active' => 'boolean', 'prep_minutes' => 'integer', 'commission_pct' => 'decimal:2'];

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }
}
