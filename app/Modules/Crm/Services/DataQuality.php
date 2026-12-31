<?php

declare(strict_types=1);

namespace App\Modules\Crm\Services;

use App\Core\Contracts\LeadFacts;
use App\Core\ListFilter\Standard;
use App\Core\Support\FieldFill;
use App\Models\User;
use App\Modules\Crm\Models\Activity;
use App\Modules\Crm\Models\Contact;
use App\Modules\Customer\Models\Customer;
use Carbon\CarbonImmutable;

/**
 * ⭐ CRM চতুর্থ ফাঁক ২৫ — ডেটার মান (HubSpot data quality, Dynamics data completeness, SF data health)।
 *
 * - লিড, গ্রাহক আর কন্টাক্টের পূর্ণতা: গড় %, ঘর ধরে ভরার হার, আর সবচেয়ে কম-ভরা আগে কাজের তালিকা — কোন ঘর ফাঁকা লেখা ([[FieldFill]])।
 * - চুপ পড়ে থাকা খোলা লিড: QUIET_DAYS ধরে না বদলানো আর কোনো কাজও নেই।
 *
 * ⓘ লিড বিক্রয় থেকে, Core contract দিয়ে ([[LeadFacts]]); গ্রাহক তাঁর মডিউলের দেয়ালে (দেখা শাখা, বিক্রয়কর্মীর ডিলার), কন্টাক্ট CRM-এর।
 * ⓘ কেবল মাপা আর দেখানো — কিছু নিজে থেকে বদলায় না বা মেলায় না।
 */
final class DataQuality
{
    public const QUIET_DAYS = 90;

    public const CUSTOMER_FIELDS = ['phone', 'email', 'address_en', 'location_id', 'owner_name', 'customer_type', 'party_type_id'];

    public const CONTACT_FIELDS = ['phone', 'email', 'job_title'];

    public function __construct(private readonly LeadFacts $leads) {}

    /** @return array{total: int, average: ?int, fill: array<string, ?int>, rows: \Illuminate\Pagination\LengthAwarePaginator, fields: list<string>} */
    public function of(string $object, User $user, ?int $ownerId = null): array
    {
        return match ($object) {
            'customers' => [...FieldFill::of(Customer::query()->inViewedBranch()->where('customers.is_active', true)->tap(Standard::on(dates: 'created_at')),
                self::CUSTOMER_FIELDS, ['code', 'name_en', 'name_bn']), 'fields' => self::CUSTOMER_FIELDS],
            'contacts' => [...FieldFill::of(Contact::query()->tap(Standard::on(dates: 'created_at')), self::CONTACT_FIELDS, ['name', 'customer_id', 'lead_id']), 'fields' => self::CONTACT_FIELDS],
            default => [...$this->leads->quality($user, $ownerId, 25, 'page'), 'fields' => LeadFacts::QUALITY_FIELDS],
        };
    }

    /**
     * খোলা লিড, QUIET_DAYS ধরে না বদলানো আর সেই সময়ে কোনো কাজও নেই — পুরনোটা আগে
     *
     * @return list<array{id: int, document_no: string, name: string, owner_id: ?int, updated_at: string}>
     */
    public function quietLeads(User $user, ?int $ownerId = null, ?CarbonImmutable $now = null): array
    {
        $since = ($now ?? CarbonImmutable::now())->subDays(self::QUIET_DAYS);
        $quiet = $this->leads->quietOpenLeads($user, $since->toDateTimeString(), $ownerId);
        if ($quiet === []) {
            return [];
        }
        /* ⓘ লিডের দেখার দেয়াল আগেই মানা — কাজের শাখার পাহারা এখানে কেবল লুকাত */
        $busy = Activity::query()->withoutGlobalScope('user-branch')->whereIn('lead_id', array_column($quiet, 'id'))
            ->where(fn ($q) => $q->where('created_at', '>=', $since)->orWhere('done_at', '>=', $since))
            ->distinct()->pluck('lead_id')->map(fn ($v) => (int) $v)->flip();

        return array_values(array_filter($quiet, fn ($l) => ! $busy->has($l['id'])));
    }
}
