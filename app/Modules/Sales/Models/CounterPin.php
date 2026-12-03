<?php

declare(strict_types=1);

namespace App\Modules\Sales\Models;

use App\Core\Concerns\BelongsToCompany;
use App\Core\Concerns\HasPublicId;
use App\Core\Concerns\IsAudited;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * একজন মানুষের কাউন্টার-পিন — পাসওয়ার্ড নয়; কাউন্টারের সামনে দাঁড়িয়ে চার-ছয় অঙ্কে "আমি দিলাম / আমি দেখলাম" বলার চাবি
 * ([[CounterPins]]; POS পরিকল্পনার ধাপ ২, ৪ ডিসেম্বর ২০২৬)।
 *
 * ⛔ পিন কেবল হ্যাশে — লেখা অঙ্ক কোনো টেবিল, লগ বা অডিটে নয় (`$hidden`; অডিট-খাতায় হ্যাশও নয়: [[AuditEngine::NEVER_LOGGED]])।
 *
 * @property int $id
 * @property int $user_id
 * @property string $pin_hash
 * @property int $failed_attempts
 * @property \Illuminate\Support\Carbon|null $locked_until
 * @property \Illuminate\Support\Carbon $set_at
 */
class CounterPin extends Model
{
    use BelongsToCompany;
    use HasPublicId;
    use IsAudited;

    protected $table = 'pos_counter_pins';

    protected $fillable = ['user_id', 'pin_hash', 'failed_attempts', 'locked_until', 'set_at', 'created_by', 'updated_by'];

    protected $hidden = ['pin_hash'];

    protected function casts(): array
    {
        return ['failed_attempts' => 'integer', 'locked_until' => 'datetime', 'set_at' => 'datetime'];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function isLocked(): bool
    {
        return $this->locked_until !== null && $this->locked_until->isFuture();
    }
}
