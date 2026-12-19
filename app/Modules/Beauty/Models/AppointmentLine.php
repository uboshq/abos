<?php

declare(strict_types=1);

namespace App\Modules\Beauty\Models;

use App\Core\Concerns\BelongsToCompany;
use App\Core\Concerns\HasPublicId;
use App\Core\Concerns\IsAudited;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * ⭐ বিউটি — বুকিংয়ের এক সেবা, কোন কর্মী, কখন।
 */
class AppointmentLine extends Model
{
    use BelongsToCompany;
    use HasPublicId;
    use IsAudited;

    protected $table = 'bw_appointment_lines';

    /** money and shares come back as exact decimal strings, never a float */
    protected function casts(): array
    {
        return ['price' => 'decimal:4'];
    }

    protected $guarded = ['id', 'public_id', 'company_id'];

    /** @return HasMany<AppointmentLineStaff, $this> */
    public function staff(): HasMany
    {
        return $this->hasMany(AppointmentLineStaff::class, 'appointment_line_id');
    }

    /**
     * ⭐ কার কত ভাগ — সারি না থাকলে লাইনের কর্মীই ১০০%। কমিশন ইঞ্জিন (Service Mgt) এটাই পড়ে।
     *
     * @return list<array{professional_id: int, share_percent: string, role: string}>
     */
    public function shares(): array
    {
        $rows = $this->staff()->orderBy('id')->get(['professional_id', 'share_percent', 'role']);

        if ($rows->isEmpty()) {
            return $this->professional_id === null ? [] : [['professional_id' => (int) $this->professional_id, 'share_percent' => '100.00', 'role' => 'main']];
        }

        return $rows->map(fn ($r): array => ['professional_id' => (int) $r->professional_id, 'share_percent' => (string) $r->share_percent, 'role' => (string) $r->role])->values()->all();
    }

    /**
     * ⛔ ভাগের যোগফল ঠিক ১০০.০০ না হলে কিছুই লেখা হয় না।
     *
     * @param  list<array{professional_id: int, share_percent: string, role?: string}>  $shares
     */
    public function setShares(array $shares): void
    {
        $sum = '0.00';
        $seen = [];
        foreach ($shares as $s) {
            // ⛔ ঘর (৫,২) গোল করে, bcadd কাটে — দুই ঘরের বেশি দশমিক আগেই ফেরানো; একই কর্মী দুবার নয় (Tab2-র review)
            if (preg_match('/^\d{1,3}(\.\d{1,2})?$/', (string) $s['share_percent']) !== 1) {
                throw new InvalidArgumentException('share_percent must have at most two decimals');
            }
            if (isset($seen[(int) $s['professional_id']])) {
                throw new InvalidArgumentException('a professional can have only one share');
            }
            $seen[(int) $s['professional_id']] = true;
            if (bccomp((string) $s['share_percent'], '0', 2) <= 0) {
                throw new InvalidArgumentException('share_percent must be above zero');
            }
            $sum = bcadd($sum, (string) $s['share_percent'], 2);
        }

        if ($shares !== [] && bccomp($sum, '100.00', 2) !== 0) {
            throw new InvalidArgumentException('shares must add up to 100');
        }

        DB::transaction(function () use ($shares): void {
            $this->staff()->delete();
            foreach ($shares as $s) {
                $this->staff()->create([
                    'professional_id' => (int) $s['professional_id'],
                    'share_percent' => (string) $s['share_percent'],
                    'role' => $s['role'] ?? 'main',
                ]);
            }
        });
    }
}
