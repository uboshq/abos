<?php

declare(strict_types=1);

namespace App\Modules\Restaurant\Models;

use App\Core\Concerns\BelongsToCompany;
use App\Core\Concerns\IsAudited;
use App\Modules\Customer\Models\Customer;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * ⭐ অতিথির খাতা — গ্রাহকের খাতারই একজন, সাথে রেস্টুরেন্টের কথা: খাবারের ধরন, অ্যালার্জি, পছন্দ, কোথায় বসতে চান।
 * ⛔ নাম, ফোন, জন্মদিন, পয়েন্ট এখানে নয় — ওগুলো গ্রাহকের খাতায় আর লয়্যালটিতে; দুই জায়গায় লিখলে একদিন দুটো আলাদা হতো।
 */
class GuestProfile extends Model
{
    use \App\Core\Concerns\HasPublicId;
    use \App\Core\Concerns\ScopedToUserDealers;
    use BelongsToCompany;
    use IsAudited;

    public const DIETS = ['any', 'vegetarian', 'vegan', 'halal', 'no_beef', 'no_pork', 'diabetic', 'gluten_free'];

    protected $table = 'rest_guest_profiles';

    protected $fillable = ['company_id', 'customer_id', 'diet', 'allergies', 'likes', 'seating', 'note', 'created_by'];

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }
}
