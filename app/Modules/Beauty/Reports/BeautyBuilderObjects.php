<?php

declare(strict_types=1);

namespace App\Modules\Beauty\Reports;

use App\Core\Contracts\ContributesBuilderObjects;
use App\Core\Services\DataScope;
use App\Core\Services\SettingsService;
use App\Models\Branch;
use App\Models\User;
use App\Modules\Beauty\Models\Appointment;
use App\Modules\Beauty\Models\AppointmentLine;
use App\Modules\Beauty\Models\Commission\CommissionLine;
use App\Modules\Beauty\Models\PrepaidSale;
use App\Modules\Beauty\Models\Professional;
use App\Modules\Beauty\Models\Service;
use App\Modules\Customer\Models\Customer;
use Illuminate\Database\Eloquent\Builder;

/**
 * ⭐ "নিজের রিপোর্ট"-এ বিউটির তথ্য (পরিকল্পনার সারি ৮১; ২০ ডিসেম্বর ২০২৬) — বুকিং, সেবার সারি, কমিশন, আগাম বিক্রি।
 *   CRM-এর রিপোর্ট-বানানো ([[\App\Modules\Crm\Services\ReportBuilder]]) ঘর বাছে, ভাগ করে, যোগ করে, সূচিতে পাঠায়; টেবিল চেনে এখানেই।
 *
 * ⛔ শাখার দেয়াল প্রশ্নের ভেতরে ([[DataScope::viewBranchIds()]]) — সেবার সারির শাখা তার বুকিংয়ের।
 * ⓘ বুকিংয়ের সময় খাতায় UTC — মাস ধরে ভাগে সীমার কাছের বুকিং পাশের মাসে যেতে পারে (ঢাকায় ৬ ঘণ্টা); দিনের রিপোর্ট বিউটির নিজের পাতায়।
 * ⛔ বিউটি বন্ধ থাকলে কিছুই দেয় না।
 */
final class BeautyBuilderObjects implements ContributesBuilderObjects
{
    public function __construct(private readonly SettingsService $settings, private readonly DataScope $scope) {}

    public function builderObjects(int $companyId): array
    {
        if (! (bool) $this->settings->get('beauty.enabled', false)) {
            return [];
        }
        $f = fn (string $type, bool $group, string $key): array => ['type' => $type, 'group' => $group, 'label' => (string) __('beauty::builder.field.'.$key)];

        return [
            'beauty_bookings' => ['label' => (string) __('beauty::builder.objects.bookings'), 'permission' => 'beauty.appointment.view', 'date' => 'starts_at', 'fields' => [
                'starts_at' => $f('date', true, 'starts_at'),
                'branch_id' => $f('beauty_branch', true, 'branch'),
                'customer_id' => $f('beauty_customer', true, 'customer'),
                'state' => $f('text', true, 'state'),
                'channel' => $f('text', true, 'channel'),
                'created_at' => $f('date', true, 'created_at'),
            ]],
            'beauty_service_lines' => ['label' => (string) __('beauty::builder.objects.service_lines'), 'permission' => 'beauty.report.view', 'date' => 'starts_at', 'fields' => [
                'starts_at' => $f('date', true, 'starts_at'),
                'service_id' => $f('beauty_service', true, 'service'),
                'professional_id' => $f('beauty_professional', true, 'professional'),
                'price' => $f('money', false, 'price'),
            ]],
            'beauty_commission' => ['label' => (string) __('beauty::builder.objects.commission'), 'permission' => 'beauty.commission.view', 'date' => 'created_at', 'fields' => [
                'period' => $f('text', true, 'period'),
                'professional_id' => $f('beauty_professional', true, 'professional'),
                'branch_id' => $f('beauty_branch', true, 'branch'),
                'source' => $f('text', true, 'source'),
                'state' => $f('text', true, 'state'),
                'amount' => $f('money', false, 'amount'),
                'created_at' => $f('date', true, 'created_at'),
            ]],
            'beauty_prepaid_sales' => ['label' => (string) __('beauty::builder.objects.prepaid_sales'), 'permission' => 'beauty.report.view', 'date' => 'created_at', 'fields' => [
                'created_at' => $f('date', true, 'created_at'),
                'kind' => $f('text', true, 'kind'),
                'branch_id' => $f('beauty_branch', true, 'branch'),
                'customer_id' => $f('beauty_customer', true, 'customer'),
                'total' => $f('money', false, 'total'),
                'net' => $f('money', false, 'net'),
                'vat' => $f('money', false, 'vat'),
            ]],
        ];
    }

    public function builderQuery(string $object, User $user): Builder
    {
        $reach = $this->scope->viewBranchIds($user);
        $walled = fn (Builder $q): Builder => $q->when($reach !== null, fn ($w) => $w->whereIn($w->getModel()->getTable().'.branch_id', $reach ?: [0]));

        return match ($object) {
            'beauty_bookings' => $walled(Appointment::query()),
            // ⓘ সেবার সারির শাখা নেই — তার বুকিংয়ের শাখা ধরে দেয়াল
            'beauty_service_lines' => AppointmentLine::query()->whereIn('appointment_id', $walled(Appointment::query())->select('id')),
            'beauty_commission' => $walled(CommissionLine::query()),
            'beauty_prepaid_sales' => $walled(PrepaidSale::query()),
            default => throw new \InvalidArgumentException('Unknown Beauty report object: '.$object),
        };
    }

    public function builderNames(string $type, array $ids): array
    {
        if ($ids === []) {
            return [];
        }

        return match ($type) {
            'beauty_branch' => Branch::query()->whereKey($ids)->get()->mapWithKeys(fn (Branch $b) => [$b->id => $b->name()])->all(),
            'beauty_customer' => Customer::query()->whereKey($ids)->get()->mapWithKeys(fn (Customer $c) => [$c->id => $c->name()])->all(),
            'beauty_service' => Service::query()->whereKey($ids)->get()->mapWithKeys(fn (Service $s) => [$s->id => (string) (app()->getLocale() === 'bn' ? ($s->name_bn ?: $s->name_en) : $s->name_en)])->all(),
            'beauty_professional' => Professional::query()->whereKey($ids)->pluck('display_name', 'id')->all(),
            default => [],
        };
    }
}
