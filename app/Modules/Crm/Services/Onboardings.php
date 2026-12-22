<?php

declare(strict_types=1);

namespace App\Modules\Crm\Services;

use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Models\User;
use App\Modules\Crm\Models\Onboarding;
use App\Modules\Crm\Models\ShopVisit;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * ⭐ দোকান যাচাই → প্রস্তাব → চালু করার সারি (মালিক, ২২ ডিসেম্বর ২০২৬, সিদ্ধান্ত ৬ ক)।
 * ⓘ রাজি হলে যাচাই থেকে সারিতে ওঠে (একবারই); তারপর ধাপ একটা একটা করে এগোয়, পেছনে যায় না — প্রতিটা ধাপের তারিখ লেখা থাকে।
 */
final class Onboardings
{
    public function __construct(private readonly SettingsService $settings) {}

    /** কত দিন একই ধাপে থাকলে লাল — সেটিংস `crm.onboarding_stuck_days`, ডিফল্ট ৩ */
    public function stuckDays(): int
    {
        return max(1, (int) $this->settings->get('crm.onboarding_stuck_days', 3));
    }

    public function agree(ShopVisit $visit, User $by): Onboarding
    {
        return DB::transaction(function () use ($visit, $by): Onboarding {
            ShopVisit::acrossBranches()->whereKey($visit->id)->lockForUpdate()->first();

            $existing = Onboarding::query()->where('shop_visit_id', $visit->id)->first();
            if ($existing !== null) {
                return $existing;
            }

            return Onboarding::query()->create([
                'company_id' => CompanyContext::id(),
                'shop_visit_id' => $visit->id,
                'shop_name' => (string) $visit->shop_name,
                'step' => 1,
                'agreed_at' => now(),
                'created_by' => $by->id,
            ]);
        });
    }

    /**
     * ⓘ `$from` — পর্দায় যে ধাপ দেখে চাপা হয়েছিল। ⛔ দুজন (বা দুই ট্যাব) একই ধাপ দেখে একসাথে চাপলে দুটো চাপই এক ধাপ করে এগোত,
     *   অথচ দুজনেই একটা ধাপ সারতে চেয়েছিলেন — "টাকা পেলাম" চাপলে "কোম্পানি খোলা"-ও পার হয়ে যেত, তারিখসহ (পর্যালোচনা, ২২ ডিসেম্বর ২০২৬)।
     *   তাই তালার পরে ধাপ না মিললে কিছুই বদলায় না। না পাঠালে (পুরনো ফর্ম, API) আগের মতো।
     */
    public function advance(Onboarding $row, ?string $note, ?int $from = null): Onboarding
    {
        return DB::transaction(function () use ($row, $note, $from): Onboarding {
            $locked = Onboarding::query()->whereKey($row->id)->lockForUpdate()->firstOrFail();

            if ($locked->step >= Onboarding::LAST) {
                throw ValidationException::withMessages(['step' => __('crm::onboarding.already_live')]);
            }
            if ($from !== null && $from !== (int) $locked->step) {
                throw ValidationException::withMessages(['step' => __('crm::onboarding.moved_already', ['step' => __('crm::onboarding.step_'.$locked->step)])]);
            }

            $next = $locked->step + 1;
            $locked->forceFill([
                'step' => $next,
                Onboarding::STEPS[$next] => now(),
                'note' => filled($note) ? $note : $locked->note,
            ])->save();

            return $locked;
        });
    }
}
