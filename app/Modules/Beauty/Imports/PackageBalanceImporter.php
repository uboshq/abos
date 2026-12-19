<?php

declare(strict_types=1);

namespace App\Modules\Beauty\Imports;

use App\Core\Contracts\ImportNeedsKeys;
use App\Core\Contracts\RefusesAPartialImport;
use App\Core\Engines\Prepaid\Holding;
use App\Modules\Accounts\Services\OpeningBalanceService;
use App\Modules\Accounts\Services\StandardChart;
use App\Modules\Beauty\Customers\CustomerProfiles;
use App\Modules\Beauty\Models\Package;
use App\Modules\Beauty\Models\PackagePlan;
use App\Modules\Beauty\Models\Service;
use Illuminate\Support\Facades\Auth;

/**
 * ⭐ পুরনো খাতার প্যাকেজের বাকি (পরিকল্পনা §৭-১৮; ১৯ ডিসেম্বর ২০২৬) — বাকি সেশন আর বাকি টাকা নিয়ে প্যাকেজ বসে,
 *   আর বাকি টাকা খাতায় খোলা জের: ক্রেডিট ২১৫৭ আগাম প্যাকেজের দায় / ডেবিট খোলা মূলধন ([[OpeningBalanceService::forLiability()]])।
 *
 * ⓘ ফাইলটা দলিল — সব বসে, নয়তো কিছুই না ([[RefusesAPartialImport]])। অর্ধেক প্যাকেজ বসলে দায়ের খাত নীরবে কম দেখাত।
 * ⛔ একবারই — প্রতিটা সারির পুরনো নম্বর (`ref`) প্যাকেজে থাকে (কোম্পানিতে অনন্য); একই ফাইল আবার দিলে প্রতিটা সারি "আগেই আছে"।
 * ⓘ গ্রাহক আগে — অতিথির আমদানি ([[GuestImporter]]) আগে চালান; ফোন না মিললে সারি থামে।
 * ⛔ ভ্যাট (CO, ১৯ ডিসেম্বর ২০২৬): প্যাকেজের ভ্যাট পুরনো দোকানে বিক্রির দিনেই দেওয়া — তাই "বাকি টাকা" ভ্যাট বাদে নিট, আর
 *   সেশন নিলে release-এ নতুন ভ্যাট বসে না, কেবল নিট আয়ে (প্যাকেজের release ভ্যাট ভাঙে না — [[BeautyPrepaidBooks::walletVat()]])।
 * ⓘ বাকি সেশন: পরিকল্পনায় একটা সেবা হলে কেবল সংখ্যা ("3"); কয়েকটা হলে সেবার কোডসহ ("HC:2;FACIAL:1")।
 */
final class PackageBalanceImporter implements ImportNeedsKeys, RefusesAPartialImport
{
    public function __construct(
        private readonly OpeningBalanceService $openings,
        private readonly CustomerProfiles $profiles,
    ) {}

    public static function requiredPermissions(): array
    {
        return ['beauty.package.import'];
    }

    public static function label(): string
    {
        return 'beauty::import.packages';
    }

    /** @return array<string, array{label: string, required: bool}> */
    public static function columns(): array
    {
        return [
            'ref' => ['label' => 'beauty::import.col.ref', 'required' => true],
            'phone' => ['label' => 'beauty::import.col.phone', 'required' => true],
            'plan' => ['label' => 'beauty::import.col.plan', 'required' => true],
            'sessions_left' => ['label' => 'beauty::import.col.sessions_left', 'required' => true],
            'value_left_ex_vat' => ['label' => 'beauty::import.col.value_left_ex_vat', 'required' => true],
            'expires_on' => ['label' => 'beauty::import.col.expires_on', 'required' => false],
            'branch_code' => ['label' => 'beauty::import.col.branch_code', 'required' => false],
        ];
    }

    public function refusalNotice(): string
    {
        return __('beauty::import.packages_all_or_nothing');
    }

    /**
     * @param  array<string, string>  $row
     * @return list<string>
     */
    public function check(array $row): array
    {
        $errors = [];
        $ref = trim((string) ($row['ref'] ?? ''));

        if (mb_strlen($ref) > 60) {
            $errors[] = __('beauty::import.err.long', ['column' => 'ref', 'max' => 60]);
        } elseif (Package::query()->where('import_ref', $ref)->exists()) {
            $errors[] = __('beauty::import.err.ref_known', ['ref' => $ref]);
        }
        if (ImportCells::customerByPhone($row['phone'] ?? null) === null) {
            $errors[] = __('beauty::import.err.no_guest');
        }
        $plan = $this->plan((string) ($row['plan'] ?? ''));
        if ($plan === null) {
            $errors[] = __('beauty::import.err.plan');
        } elseif ($this->lines($plan, (string) ($row['sessions_left'] ?? '')) === null) {
            $errors[] = __('beauty::import.err.sessions');
        }
        $value = ImportCells::money($row['value_left_ex_vat'] ?? null);
        if ($value === null) {
            $errors[] = __('beauty::import.err.money', ['column' => 'value_left_ex_vat']);
        }
        $expires = trim((string) ($row['expires_on'] ?? ''));
        if ($expires !== '' && (($day = ImportCells::date($expires)) === null || $day->isPast())) {
            $errors[] = __('beauty::import.err.expiry');
        }
        if (ImportCells::branchId($row['branch_code'] ?? null) === null) {
            $errors[] = __('beauty::import.err.branch');
        }

        return $errors;
    }

    /** @param array<string, string> $row */
    public function import(array $row): void
    {
        $customer = ImportCells::customerByPhone($row['phone']);
        $plan = $this->plan((string) $row['plan']);
        $lines = $plan !== null ? $this->lines($plan, (string) $row['sessions_left']) : null;
        $value = ImportCells::money($row['value_left_ex_vat']);
        $branchId = ImportCells::branchId($row['branch_code'] ?? null);

        if ($customer === null || $plan === null || $lines === null || $value === null || $branchId === null) {
            throw new \RuntimeException(__('beauty::import.err.changed'));
        }

        $units = array_sum($lines);
        $expires = trim((string) ($row['expires_on'] ?? ''));
        $package = Package::query()->create([
            'plan_id' => $plan->id,
            'customer_id' => $this->profiles->current((int) $customer->id),
            'sold_branch_id' => $branchId,
            'price' => $value,
            'units_total' => $units,
            'units_left' => $units,
            'lines' => $lines,
            'branches' => $plan->branches,
            'starts_on' => now()->toDateString(),
            'expires_on' => $expires !== '' ? ImportCells::date($expires)?->toDateString() : null,
            'state' => Holding::ACTIVE,
            'created_by' => Auth::id(),
            'import_ref' => trim((string) $row['ref']),
        ]);

        $this->openings->forLiability('beauty_package', (int) $package->id, 'PKG-'.$package->id.' · '.trim((string) $row['ref']),
            $value, StandardChart::SERVICE_PACKAGES, null, $branchId);
    }

    private function plan(string $name): ?PackagePlan
    {
        $name = trim($name);

        return $name === '' ? null : PackagePlan::query()->where(fn ($q) => $q->where('name_en', $name)->orWhere('name_bn', $name))->orderBy('id')->first();
    }

    /**
     * বাকি সেশন — পরিকল্পনার সেবাগুলোর ভেতরেই, প্রতিটা পরিকল্পনার সংখ্যার বেশি নয়, মোট অন্তত একটা।
     *
     * @return array<string, int>|null
     */
    private function lines(PackagePlan $plan, string $raw): ?array
    {
        $planned = array_map('intval', (array) $plan->lines);
        $raw = trim($raw);

        if (preg_match('/^\d{1,4}$/', $raw) === 1) {
            if (count($planned) !== 1) {
                return null;
            }
            $serviceId = (string) array_key_first($planned);
            $left = [$serviceId => (int) $raw];
        } else {
            $left = [];
            foreach (array_filter(array_map('trim', explode(';', $raw))) as $part) {
                if (preg_match('/^([^:]{1,40}):(\d{1,4})$/', $part, $m) !== 1) {
                    return null;
                }
                $id = Service::query()->where('code', trim($m[1]))->value('id');
                if ($id === null || isset($left[(string) $id])) {
                    return null;
                }
                $left[(string) $id] = (int) $m[2];
            }
        }

        foreach ($left as $serviceId => $units) {
            if (! isset($planned[$serviceId]) || $units > $planned[$serviceId]) {
                return null;
            }
        }

        return array_sum($left) > 0 ? $left : null;
    }
}
