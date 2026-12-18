<?php

declare(strict_types=1);

namespace App\Modules\Service\Services;

use App\Modules\Service\Models\JobCard;
use App\Modules\Service\Models\JobSublet;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * ⭐ সার্ভিসের ফাঁক ১১১ — যন্ত্র বাইরের মেরামতকারীর কাছে (ServiceTitan/RepairShopr sublet)।
 *   পাঠানো: কেবল খোলা কাজে, একসাথে একটাই বাইরে থাকতে পারে (যন্ত্র তো একটাই)।
 *   ফেরত: আসল খরচ লিখে — সেটাই লাভের হিসাবে যায়; পাঠানোর সময়ের খরচ শুধু আন্দাজ।
 *   ⓘ দুটোই কাজের সারিতে তালা দিয়ে, সাব-লেটের সারিও আবার পড়ে — দুই হাতে একসাথে ফেরত হয় না।
 */
final class JobSublets
{
    /** @param array{vendor_name: string, vendor_phone?: ?string, work: string, cost?: mixed, expected_on?: ?string} $data */
    public function send(JobCard $job, array $data): JobSublet
    {
        return DB::transaction(function () use ($job, $data): JobSublet {
            /** @var JobCard $locked */
            $locked = JobCard::acrossBranches()->lockForUpdate()->findOrFail($job->id);
            $out = JobSublet::query()->where('job_card_id', $locked->id)->whereNull('returned_at')->exists();
            if (! $locked->isOpen() || $out) {
                throw ValidationException::withMessages(['sublet' => __('service::validation.sublet_not_allowed')]);
            }

            return JobSublet::query()->create([
                'company_id' => $locked->company_id, 'job_card_id' => $locked->id,
                'vendor_name' => trim($data['vendor_name']), 'vendor_phone' => $data['vendor_phone'] ?? null,
                'work' => trim($data['work']), 'cost' => $this->money($data['cost'] ?? 0),
                'expected_on' => $data['expected_on'] ?? null, 'sent_at' => now(), 'sent_by' => Auth::id(),
            ]);
        });
    }

    public function back(JobCard $job, JobSublet $sublet, mixed $cost): JobSublet
    {
        return DB::transaction(function () use ($job, $sublet, $cost): JobSublet {
            JobCard::acrossBranches()->lockForUpdate()->findOrFail($job->id);
            /** @var JobSublet $row */
            $row = JobSublet::query()->lockForUpdate()->where('job_card_id', $job->id)->findOrFail($sublet->id);
            if ($row->isBack()) {
                throw ValidationException::withMessages(['sublet' => __('service::validation.sublet_already_back')]);
            }
            $row->update(['cost' => $this->money($cost), 'returned_at' => now(), 'received_by' => Auth::id()]);

            return $row;
        });
    }

    private function money(mixed $v): string
    {
        $s = is_numeric($v) ? (string) $v : '0';

        return bccomp($s, '0', 4) < 0 ? '0' : bcadd($s, '0', 4);
    }
}
