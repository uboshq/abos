<?php

declare(strict_types=1);

namespace App\Modules\Restaurant\Models;

use App\Core\Concerns\BelongsToCompany;
use App\Core\Concerns\ListedInViewedBranch;
use App\Core\Concerns\ScopedToUserBranch;
use App\Core\Concerns\HasActiveState;
use App\Core\Concerns\IsAudited;
use App\Models\Branch;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * ⭐ রেস্টুরেন্টের টেবিল (১৭ ডিসেম্বর ২০২৬; [[TableController]], [[FloorBoard]])।
 * ⓘ বসা/সংরক্ষিত অবস্থা জমা থাকে না — খোলা অর্ডার আর বুকিং থেকে আসে; কেবল "পরিষ্কার বাকি" এখানে।
 *
 * @property int $id
 * @property int $branch_id
 * @property string $code
 * @property string|null $area
 * @property int $seats
 * @property string $shape
 * @property bool $needs_cleaning
 * @property bool $is_active
 */
class DiningTable extends Model
{
    use \App\Core\Concerns\HasPublicId;
    use ListedInViewedBranch;
    // ⭐ শাখার দেয়াল — তালিকায় ছাঁকাই যথেষ্ট ছিল না, সরাসরি ঠিকানায় অন্য শাখার কাগজ খুলত (২২ ডিসেম্বর ২০২৬)
    use ScopedToUserBranch;
    use BelongsToCompany;
    use HasActiveState;
    use IsAudited;

    /** @var list<string> */
    public const SHAPES = ['square', 'round', 'booth', 'bar'];

    protected $table = 'rest_tables';

    protected $fillable = ['company_id', 'branch_id', 'code', 'area', 'seats', 'shape', 'needs_cleaning', 'is_active', 'sort'];

    protected function casts(): array
    {
        return ['seats' => 'integer', 'needs_cleaning' => 'boolean', 'is_active' => 'boolean', 'sort' => 'integer'];
    }

    /** @return BelongsTo<Branch, $this> */
    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function label(): string
    {
        return $this->area ? $this->area.' · '.$this->code : $this->code;
    }
}
