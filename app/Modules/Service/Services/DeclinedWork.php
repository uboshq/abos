<?php

declare(strict_types=1);

namespace App\Modules\Service\Services;

use App\Core\Services\SettingsService;
use App\Core\Support\Money;
use App\Modules\Service\Models\Estimate;
use App\Modules\Service\Models\JobCard;
use App\Modules\Service\Models\QuoteVersion;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * ⭐ সার্ভিসের ফাঁক ১২১ — গ্রাহক "না" বলা কাজ (declined work): কোন কাজে, কী কী সারি, কত টাকা — প্রস্তাবের "না" পাওয়া সংস্করণ থেকে
 *   ([[QuoteVersion]], ফাঁক ১১৩)। এক ক্লিকে নতুন এস্টিমেট (একবারই — আবার চাপলে সেই এস্টিমেট)।
 */
final class DeclinedWork
{
    /** "না" বলা কাজ — নতুন আগে; হেডারের শাখা মানে (JobCard-এর নিজের দেয়াল) */
    public function query(): Builder
    {
        return JobCard::query()->where('consent_state', 'declined')->whereNotNull('consent_at')->orderByDesc('consent_at');
    }

    public function version(JobCard $job): ?QuoteVersion
    {
        return QuoteVersion::query()->where('job_card_id', $job->id)->where('consent_state', 'declined')->latest('id')->first();
    }

    public function toEstimate(JobCard $job): Estimate
    {
        return DB::transaction(function () use ($job): Estimate {
            /** @var JobCard $locked */
            $locked = JobCard::acrossBranches()->lockForUpdate()->findOrFail($job->id);
            if ($locked->declined_estimate_id !== null && ($made = Estimate::query()->find($locked->declined_estimate_id)) !== null) {
                return $made;
            }
            $version = $locked->consent_state === 'declined' ? $this->version($locked) : null;
            $lines = collect($version?->lines ?? [])->map(fn (array $l): array => ['description' => mb_substr((string) $l['description'], 0, 200),
                'amount' => Money::round((string) $l['amount'])])->filter(fn (array $l) => bccomp($l['amount'], '0', 2) > 0)->values()->all();
            if ($lines === []) {
                throw ValidationException::withMessages(['declined' => __('service::validation.declined_nothing')]);
            }
            $lines = array_slice($lines, 0, Estimate::MAX_LINES);
            $days = (int) app(SettingsService::class)->get('service.quote_valid_days', 7);
            $estimate = Estimate::query()->create([
                'branch_id' => $locked->branch_id, 'customer_name' => $locked->customer_name, 'customer_phone' => $locked->customer_phone,
                'device_type' => $locked->device_type, 'brand' => $locked->brand, 'model' => $locked->model,
                'problem' => mb_substr(__('service::field.declined_from', ['no' => $locked->document_no]).' — '.(string) $locked->problem, 0, 500),
                'lines' => $lines, 'total' => array_reduce($lines, fn (string $s, array $l) => bcadd($s, (string) $l['amount'], 4), '0'),
                'valid_until' => $days > 0 ? Carbon::today()->addDays($days) : null, 'created_by' => Auth::id(),
            ]);
            $estimate->forceFill(['document_no' => 'EST-'.str_pad((string) $estimate->id, 6, '0', STR_PAD_LEFT)])->save();
            $locked->forceFill(['declined_estimate_id' => $estimate->id])->save();
            $locked->auditAction('declined_estimate', (string) $estimate->document_no);

            return $estimate;
        });
    }
}
