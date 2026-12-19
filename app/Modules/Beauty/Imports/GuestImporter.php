<?php

declare(strict_types=1);

namespace App\Modules\Beauty\Imports;

use App\Core\Contracts\Importer;
use App\Core\Contracts\ImportNeedsKeys;
use App\Core\Support\CompanyContext;
use App\Models\User;
use App\Modules\Beauty\Customers\BeautyProfileCard;
use App\Modules\Beauty\Customers\CustomerProfiles;
use App\Modules\Beauty\Models\ProfileConsent;
use App\Modules\Customer\Models\Customer;
use App\Modules\Customer\Services\CustomerService;
use Illuminate\Support\Facades\Auth;

/**
 * ⭐ পুরনো সেলুনের খাতা থেকে অতিথি (পরিকল্পনা §৭-১৮, B1; ১৯ ডিসেম্বর ২০২৬) — Core-এর ইমপোর্টে: আগে দেখা, ভুল সারির তালিকা।
 *
 * ⓘ বসায় [[CustomerService::create()]] (ডেস্কের একই পথ), তারপর নিজের শাখা, জন্মদিন, পছন্দ, অ্যালার্জি ([[BeautyProfileCard::saveSensitive()]])
 *   আর SMS-এর সম্মতি ([[CustomerProfiles::consent()]], উৎস 'import')।
 * ⛔ এক মানুষ, এক প্রোফাইল — ফোনটা আগে থেকেই কোম্পানিতে থাকলে সারি থামে (একই ফাইল দুবার দিলেও দ্বিতীয়বার কেউ বসে না)।
 * ⛔ অ্যালার্জি গোপন — ঘরটা ভরা থাকলে আমদানিকারীর `beauty.consent.view_sensitive` লাগে, নইলে সারি থামে।
 */
final class GuestImporter implements Importer, ImportNeedsKeys
{
    public function __construct(
        private readonly CustomerService $customers,
        private readonly CustomerProfiles $profiles,
        private readonly BeautyProfileCard $card,
    ) {}

    public static function requiredPermissions(): array
    {
        return ['customer.create', 'beauty.view'];
    }

    public static function label(): string
    {
        return 'beauty::import.guests';
    }

    /** @return array<string, array{label: string, required: bool}> */
    public static function columns(): array
    {
        return [
            'name' => ['label' => 'beauty::import.col.name', 'required' => true],
            'phone' => ['label' => 'beauty::import.col.phone', 'required' => true],
            'email' => ['label' => 'beauty::import.col.email', 'required' => false],
            'birth_date' => ['label' => 'beauty::import.col.birth_date', 'required' => false],
            'branch_code' => ['label' => 'beauty::import.col.branch_code', 'required' => false],
            'preferences' => ['label' => 'beauty::import.col.preferences', 'required' => false],
            'allergies' => ['label' => 'beauty::import.col.allergies', 'required' => false],
            'sms_ok' => ['label' => 'beauty::import.col.sms_ok', 'required' => false],
        ];
    }

    /**
     * @param  array<string, string>  $row
     * @return list<string>
     */
    public function check(array $row): array
    {
        $errors = [];
        $name = trim((string) ($row['name'] ?? ''));

        if (mb_strlen($name) > 191) {
            $errors[] = __('beauty::import.err.name_long');
        }
        if (! ImportCells::phoneLooksRight($row['phone'] ?? null)) {
            $errors[] = __('beauty::import.err.phone');
        } elseif (($known = ImportCells::customerByPhone($row['phone'])) !== null) {
            $errors[] = __('beauty::import.err.phone_known', ['code' => (string) $known->code]);
        }
        $email = trim((string) ($row['email'] ?? ''));
        if ($email !== '' && (filter_var($email, FILTER_VALIDATE_EMAIL) === false || mb_strlen($email) > 191)) {
            $errors[] = __('beauty::import.err.email');
        }
        $birth = trim((string) ($row['birth_date'] ?? ''));
        if ($birth !== '' && (($day = ImportCells::date($birth)) === null || $day->isFuture())) {
            $errors[] = __('beauty::import.err.date', ['column' => 'birth_date']);
        }
        if (ImportCells::branchId($row['branch_code'] ?? null) === null) {
            $errors[] = __('beauty::import.err.branch');
        }
        if (trim((string) ($row['preferences'] ?? '')) !== '' && ! (Auth::user()?->can('beauty.appointment.update') ?? false)) {
            $errors[] = __('beauty::import.err.preferences_key');
        }
        if (mb_strlen(trim((string) ($row['preferences'] ?? ''))) > 500) {
            $errors[] = __('beauty::import.err.long', ['column' => 'preferences', 'max' => 500]);
        }
        $allergies = trim((string) ($row['allergies'] ?? ''));
        if ($allergies !== '' && ! (Auth::user()?->can('beauty.consent.view_sensitive') ?? false)) {
            $errors[] = __('beauty::import.err.sensitive');
        }
        if (mb_strlen($allergies) > 500) {
            $errors[] = __('beauty::import.err.long', ['column' => 'allergies', 'max' => 500]);
        }
        if (trim((string) ($row['sms_ok'] ?? '')) !== '' && self::yesNo($row['sms_ok']) === null) {
            $errors[] = __('beauty::import.err.yes_no', ['column' => 'sms_ok']);
        }

        return array_values(array_unique($errors));
    }

    /** @param array<string, string> $row */
    public function import(array $row): void
    {
        $branchId = (int) ImportCells::branchId($row['branch_code'] ?? null);
        $name = trim((string) $row['name']);
        $birth = trim((string) ($row['birth_date'] ?? ''));

        $customer = $this->customers->create([
            'name_en' => $name,
            'name_bn' => $name,
            'phone' => trim((string) $row['phone']),
            'email' => trim((string) ($row['email'] ?? '')) ?: null,
            'branch_id' => $branchId,
            'opening_balance' => '0',
            'allow_duplicate' => true,
        ]);
        $id = (int) $customer->id;

        Customer::query()->withoutGlobalScopes()->where('company_id', CompanyContext::id())->whereKey($id)->toBase()->update(array_filter([
            'home_branch_id' => $branchId,
            'birth_date' => $birth !== '' ? ImportCells::date($birth)?->toDateString() : null,
        ], fn ($v) => $v !== null));

        /** @var User $by */
        $by = Auth::user();
        $preferences = trim((string) ($row['preferences'] ?? ''));
        if ($preferences !== '') {
            $this->card->savePreferences($id, $preferences, null, $by);
        }
        $allergies = trim((string) ($row['allergies'] ?? ''));
        if ($allergies !== '') {
            $this->card->saveSensitive($id, $allergies, null, null, null, $by);
        }
        $sms = trim((string) ($row['sms_ok'] ?? ''));
        if ($sms !== '') {
            $this->profiles->consent($id, 'sms', (bool) self::yesNo($sms), ProfileConsent::IMPORT, $branchId, (int) $by->id);
        }
    }

    /** হ্যাঁ/না — yes/no, y/n, 1/0, হ্যাঁ/না; অন্য কিছু = null */
    private static function yesNo(?string $raw): ?bool
    {
        $v = mb_strtolower(trim((string) $raw));

        return match ($v) {
            'yes', 'y', '1', 'true', 'হ্যাঁ', 'হা' => true,
            'no', 'n', '0', 'false', 'না' => false,
            default => null,
        };
    }
}
