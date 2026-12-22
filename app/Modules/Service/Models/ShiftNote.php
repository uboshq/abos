<?php

declare(strict_types=1);

namespace App\Modules\Service\Models;

use App\Core\Concerns\BelongsToCompany;
use App\Core\Concerns\HasPublicId;
use App\Core\Concerns\IsAudited;
use App\Core\Concerns\ListedInViewedBranch;
use App\Core\Concerns\ScopedToUserBranch;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** ⭐ ফাঁক ১৫৪ — শিফট শেষের হস্তান্তর নোট: কে লিখলেন, কার জন্য, কোন খোলা কাজ, কে কবে পড়লেন। */
class ShiftNote extends Model
{
    use BelongsToCompany;
    use HasPublicId;
    use IsAudited;
    use ListedInViewedBranch;
    // ⭐ শাখার দেয়াল — তালিকায় ছাঁকাই যথেষ্ট ছিল না, সরাসরি ঠিকানায় অন্য শাখার কাগজ খুলত (২২ ডিসেম্বর ২০২৬)
    use ScopedToUserBranch;

    protected $table = 'svc_shift_notes';

    protected $fillable = ['company_id', 'branch_id', 'note', 'job_ids', 'to_user_id', 'read_at', 'read_by', 'created_by'];

    protected function casts(): array
    {
        return ['job_ids' => 'array', 'read_at' => 'datetime'];
    }

    public function writer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function receiver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'to_user_id');
    }

    public function reader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'read_by');
    }

    /** ⓘ যাঁর জন্য লেখা তিনি; কারও নামে না হলে লেখক ছাড়া যে কেউ */
    public function readableBy(int $userId): bool
    {
        return $this->read_at === null && (int) $this->created_by !== $userId
            && ($this->to_user_id === null || (int) $this->to_user_id === $userId);
    }
}
