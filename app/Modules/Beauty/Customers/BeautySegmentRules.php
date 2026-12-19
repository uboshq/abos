<?php

declare(strict_types=1);

namespace App\Modules\Beauty\Customers;

use App\Core\Contracts\ContributesSegmentRules;
use App\Core\Services\SettingsService;
use App\Modules\Beauty\Models\QueueTicket;
use App\Modules\Beauty\Reports\BeautyReports;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * ⭐ CRM-এর ভাগে বিউটির নিয়ম (পরিকল্পনার সারি ৭১; [[\App\Modules\Crm\Services\Segments]]) — প্রচারণা এই ভাগে চলে, সম্মতি দেখে
 *   পাঠায় প্রচারণা নিজে ([[\App\Modules\Crm\Services\Campaigns]]: সম্মতি না থাকলে "no_consent", পাঠানো নয়)।
 * - শেষ N দিনে এসেছেন — সেবা হওয়া বুকিং বা শেষ হওয়া ওয়াক-ইন টোকেন;
 * - N দিন আসেননি — আগে অন্তত একবার এসেছেন, কিন্তু শেষ N দিনে নয় (হারিয়ে যাওয়া অতিথি);
 * - এই সেবা নিয়েছেন — সেবা হওয়া বুকিংয়ের কোনো লাইনে;
 * - জীবনভর খরচ অন্তত X — রিপোর্টের একই অঙ্ক ([[BeautyReports::spentAtLeast()]])।
 * ⛔ বিউটি বন্ধ = নিয়ম নেই, আর পুরনো ভাগে কেউ মেলে না।
 */
final class BeautySegmentRules implements ContributesSegmentRules
{
    public const VISITED = 'beauty_visited_within_days';

    public const LAPSED = 'beauty_not_visited_days';

    public const SERVICE = 'beauty_had_service';

    public const SPENT = 'beauty_spent_at_least';

    public function segmentRules(int $companyId): array
    {
        if (! $this->on()) {
            return [];
        }

        return [
            self::VISITED => ['label' => (string) __('beauty::segment.visited'), 'kind' => 'days'],
            self::LAPSED => ['label' => (string) __('beauty::segment.lapsed'), 'kind' => 'days'],
            self::SERVICE => ['label' => (string) __('beauty::segment.service'), 'kind' => 'choice',
                'options' => DB::table('bw_services')->where('company_id', $companyId)->orderBy('name_en')->limit(500)->pluck('name_en', 'id')
                    ->mapWithKeys(fn ($name, $id) => [(string) $id => (string) $name])->all()],
            self::SPENT => ['label' => (string) __('beauty::segment.spent'), 'kind' => 'money'],
        ];
    }

    public function applySegmentRule(Builder $customers, int $companyId, string $rule, mixed $value, CarbonImmutable $now): void
    {
        if (! $this->on()) {
            $customers->whereRaw('1 = 0');

            return;
        }

        match ($rule) {
            self::VISITED => $customers->whereIn('customers.id', $this->visitors($companyId, $now->subDays((int) $value))),
            self::LAPSED => $customers->whereIn('customers.id', $this->visitors($companyId, null))
                ->whereNotIn('customers.id', $this->visitors($companyId, $now->subDays((int) $value))),
            self::SERVICE => $customers->whereIn('customers.id', DB::table('bw_appointment_lines as l')
                ->join('bw_appointments as a', 'a.id', '=', 'l.appointment_id')
                ->where('l.company_id', $companyId)->where('a.company_id', $companyId)
                ->whereIn('a.state', BeautyReports::SERVED)->where('l.service_id', (int) $value)->whereNotNull('a.customer_id')
                ->select('a.customer_id')),
            self::SPENT => $customers->whereIn('customers.id', app(BeautyReports::class)->spentAtLeast((string) $value)),
            default => $customers->whereRaw('1 = 0'),
        };
    }

    /**
     * ⛔ বিউটির নিয়ম: বিজ্ঞাপন কেবল স্পষ্ট "হ্যাঁ"-তে — এই পথে অতিথির সবচেয়ে নতুন সম্মতি ([[CustomerProfiles::may()]]); কিছু না বলা মানে "না"।
     *   CRM-এর খাতার "না" প্রচারণা নিজে আলাদা করে দেখে।
     */
    public function mayPromote(int $customerId, string $channel): bool
    {
        return in_array($channel, \App\Modules\Beauty\Models\ProfileConsent::CHANNELS, true)
            && app(CustomerProfiles::class)->may($customerId, $channel);
    }

    /** কারা এসেছেন — `$since` থেকে (null = কখনো): সেবা হওয়া বুকিং আর শেষ হওয়া ওয়াক-ইন টোকেন */
    private function visitors(int $companyId, ?CarbonImmutable $since): \Illuminate\Database\Query\Builder
    {
        $booked = DB::table('bw_appointments')->where('company_id', $companyId)->whereIn('state', BeautyReports::SERVED)
            ->whereNotNull('customer_id')
            ->when($since !== null, fn ($q) => $q->where('starts_at', '>=', $since->utc()))
            ->select('customer_id');
        $walked = DB::table('bw_queue_tickets')->where('company_id', $companyId)->where('state', QueueTicket::DONE)
            ->whereNotNull('customer_id')
            ->when($since !== null, fn ($q) => $q->where('day', '>=', $since->toDateString()))
            ->select('customer_id');

        return $booked->union($walked);
    }

    private function on(): bool
    {
        return (bool) app(SettingsService::class)->get('beauty.enabled', false);
    }
}
