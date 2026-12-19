<?php

declare(strict_types=1);

namespace App\Core\DemoBusiness;

use App\Core\Contracts\SetsUpABusinessKind;
use App\Core\Engines\Approval\ApprovalEngine;
use App\Core\Platform\BusinessKinds;
use App\Core\Services\CompanyProvisioner;
use App\Core\Services\PermissionSyncer;
use App\Core\Support\CompanyContext;
use App\Models\Branch;
use App\Models\Company;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Stand-in opener until BusinessKindSetup is bound ([[OpensADemoCompany]]): the company provisioner as the screen uses it
 * (branches, financial year, number series, chart, masters), plus two demo-only decisions:
 *   - its approval flows are removed, as DemoSeeder does for its demo companies - a demo story signed by nobody else would
 *     stop at the first bill (Managio runs with approvals off by the owner's order, 15 Dec);
 *   - no module switch is touched: the kind's modules are BusinessKindSetup's job.
 */
final class ProvisionedDemoCompany implements OpensADemoCompany
{
    /**
     * ⭐ ডেমো ফাইলের ধরন → প্ল্যাটফর্মের ব্যবসার ধরন ([[BusinessKinds]]; CO, ২০ ডিসেম্বর ২০২৬)।
     * ⓘ ফাইলের company.business_kind লেখা থাকলে সেটাই জেতে; না থাকলে এই তালিকা, তাও না থাকলে ফাইলের নামই।
     */
    public const KIND_MAP = [
        'mobile' => 'mobile', 'gadget' => 'gadget_shop', 'electronics' => 'electronics', 'supershop' => 'grocery',
        'pharmacy' => 'pharmacy', 'cosmetics' => 'cosmetics', 'restaurant' => 'restaurant', 'salon' => 'salon',
        'service' => 'service_centre', 'ecommerce' => 'ecommerce', 'depot' => 'distributor', 'main' => 'full',
    ];

    public function __construct(private readonly CompanyProvisioner $provisioner) {}

    public function open(BusinessFile $file): array
    {
        $data = $file->company();
        $code = strtoupper((string) $data['code']);
        $user = $this->user($file);

        $company = Company::query()->withoutGlobalScopes()->where('code', $code)->first();
        $opened = $company === null;

        if ($company === null) {
            $company = DB::transaction(function () use ($data, $code, $file): Company {
                $company = Company::create([
                    'code' => $code, 'name_en' => $data['name_en'], 'name_bn' => $data['name_bn'] ?? null,
                    'legal_name' => $data['legal_name'] ?? $data['name_en'], 'address_en' => $data['address_en'],
                    'address_bn' => $data['address_bn'] ?? null, 'phone' => $data['phone'], 'email' => $data['email'] ?? null,
                    'bin' => $data['bin'] ?? null, 'tin' => $data['tin'] ?? null, 'currency' => 'BDT', 'locale' => 'bn', 'is_active' => true,
                ]);
                $this->provisioner->setUp($company, $this->branchRows($file), $this->year($file->openingDay()));
                // ⭐ ধরন বাছলে মডিউল, মেনু, ভূমিকা আর সেটিং নিজে বসে — প্ল্যাটফর্মের নতুন-বিজনেস পর্দার একই পথ ([[SetsUpABusinessKind]])
                $kind = $this->businessKind($file);
                if ($kind !== null) {
                    app(SetsUpABusinessKind::class)->apply($company, $kind, null);
                }

                // ⓘ after the kind's own setup, so no flow it brings stops the story either
                DB::table('approval_flows')->where('company_id', $company->id)->delete();
                ApprovalEngine::flowsChanged();

                return $company;
            });
        } else {
            CompanyContext::forCompany((int) $company->id, function () use ($file): void {
                foreach ($this->branchRows($file) as $row) {
                    if (! Branch::query()->where('code', $row['code'])->exists()) {
                        Branch::create($row);
                    }
                }
            });
        }

        if (! $user->companies()->whereKey($company->id)->exists()) {
            $this->provisioner->grantAccess($company, $user, PermissionSyncer::ADMIN_ROLE);
        }
        $main = CompanyContext::forCompany((int) $company->id, fn () => Branch::query()->where('code', $file->branches()[0]['code'])->value('id'));
        $user->forceFill(['current_company_id' => $company->id, 'current_branch_id' => $main])->save();

        return ['company' => $company->fresh(), 'user' => $user->fresh(), 'opened' => $opened];
    }

    /** ফাইলের ব্যবসার ধরন — অচেনা হলে null (তখন কেবল সাধারণ প্রভিশন, আগের মতো) */
    private function businessKind(BusinessFile $file): ?string
    {
        $kind = (string) ($file->company()['business_kind'] ?? self::KIND_MAP[$file->kind] ?? $file->kind);

        return in_array($kind, BusinessKinds::keys(), true) ? $kind : null;
    }

    private function user(BusinessFile $file): User
    {
        $login = strtolower((string) $file->user()['login']);
        $email = $file->user()['email'] ?? $login.'@demo.invalid';
        $user = User::query()->where('login_id', $login)->orWhere('email', $email)->first();
        if ($user !== null) {
            // never a person's account: only a demo login is reused
            abort_unless(str_ends_with((string) $user->email, '@demo.invalid') && (int) $user->id !== 1, 500,
                "The login {$login} belongs to a real account - pick another login for this demo.");

            return $user;
        }

        return User::query()->forceCreate([
            'name' => $file->user()['name'] ?? $file->company()['name_en'],
            'email' => $email, 'login_id' => $login,
            // random and never shown; CO sets the owner's chosen password afterwards
            'password' => bcrypt(Str::random(48)),
            'locale' => 'bn', 'is_active' => true,
        ]);
    }

    /** @return list<array<string, mixed>> */
    private function branchRows(BusinessFile $file): array
    {
        $rows = [];
        foreach ($file->branches() as $i => $b) {
            $rows[] = ['code' => $b['code'], 'name_en' => $b['name_en'], 'name_bn' => $b['name_bn'] ?? null, 'address_en' => $b['address_en'] ?? null,
                'address_bn' => $b['address_bn'] ?? null, 'phone' => $b['phone'] ?? null, 'is_default' => $i === 0, 'is_active' => true, 'sort_order' => $i];
        }

        return $rows;
    }

    /** The Bangladesh financial year (July to June) holding the opening day. @return array{name: string, starts_on: string, ends_on: string} */
    private function year(CarbonImmutable $day): array
    {
        $start = $day->month >= 7 ? $day->year : $day->year - 1;

        return ['name' => $start.'-'.($start + 1), 'starts_on' => $start.'-07-01', 'ends_on' => ($start + 1).'-06-30'];
    }
}
