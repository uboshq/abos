<?php

declare(strict_types=1);

namespace App\Modules\Pos\Imports;

use App\Core\Contracts\ImportNeedsKeys;
use App\Core\Contracts\RefusesAPartialImport;
use App\Core\Services\DuplicateGuard;
use App\Core\Support\CompanyContext;
use App\Models\Branch;
use App\Modules\Customer\Models\Customer;
use App\Modules\Pos\Models\GiftCard;
use App\Modules\Pos\Services\GiftCardService;
use Carbon\CarbonImmutable;

/**
 * ⭐ পুরনো ব্যবস্থার গিফট কার্ড — নম্বর আর বাকি টাকা (বিউটি পরিকল্পনা §৭-১৮, যেকোনো দোকানেও চলে; ১৯ ডিসেম্বর ২০২৬)।
 * ⓘ বসায় [[GiftCardService::opening()]] — খাতায় ক্রেডিট ২১৫১ / ডেবিট খোলা মূলধন।
 * ⓘ ফাইলটা দলিল — সব, নয়তো কিছুই না; ⛔ কার্ডের নম্বর কোম্পানিতে একটাই, তাই একই ফাইল আবার দিলে প্রতিটা সারি "আগেই আছে"।
 */
final class GiftCardOpeningImporter implements ImportNeedsKeys, RefusesAPartialImport
{
    public function __construct(private readonly GiftCardService $cards) {}

    public static function requiredPermissions(): array
    {
        return ['pos.gift_card.import'];
    }

    public static function label(): string
    {
        return 'pos::gift.import_label';
    }

    /** @return array<string, array{label: string, required: bool}> */
    public static function columns(): array
    {
        return [
            'code' => ['label' => 'pos::gift.import_col.code', 'required' => true],
            'balance' => ['label' => 'pos::gift.import_col.balance', 'required' => true],
            'phone' => ['label' => 'pos::gift.import_col.phone', 'required' => false],
            'expires_on' => ['label' => 'pos::gift.import_col.expires_on', 'required' => false],
            'branch_code' => ['label' => 'pos::gift.import_col.branch_code', 'required' => false],
        ];
    }

    public function refusalNotice(): string
    {
        return __('pos::gift.import_all_or_nothing');
    }

    /**
     * @param  array<string, string>  $row
     * @return list<string>
     */
    public function check(array $row): array
    {
        $errors = [];
        $code = trim((string) ($row['code'] ?? ''));

        if (preg_match('/^[A-Za-z0-9\-]{4,24}$/', $code) !== 1) {
            $errors[] = __('pos::gift.import_err.code');
        } elseif (GiftCard::query()->where('code', $code)->exists()) {
            $errors[] = __('pos::gift.import_err.known', ['code' => $code]);
        }
        if (preg_match('/^\d{1,12}(\.\d{1,2})?$/', trim((string) ($row['balance'] ?? ''))) !== 1 || bccomp(trim((string) $row['balance']), '0', 4) <= 0) {
            $errors[] = __('pos::gift.import_err.balance');
        }
        if (trim((string) ($row['phone'] ?? '')) !== '' && $this->customer((string) $row['phone']) === null) {
            $errors[] = __('pos::gift.import_err.phone');
        }
        $expires = trim((string) ($row['expires_on'] ?? ''));
        if ($expires !== '' && (($day = $this->date($expires)) === null || $day->lt(CarbonImmutable::today()))) {
            $errors[] = __('pos::gift.import_err.expiry');
        }
        if (! $this->branchOk((string) ($row['branch_code'] ?? ''))) {
            $errors[] = __('pos::gift.import_err.branch');
        }

        return $errors;
    }

    /** @param array<string, string> $row */
    public function import(array $row): void
    {
        $phone = trim((string) ($row['phone'] ?? ''));
        $expires = trim((string) ($row['expires_on'] ?? ''));

        $this->cards->opening(
            trim((string) $row['code']),
            trim((string) $row['balance']),
            $phone !== '' ? $this->customer($phone) : null,
            $expires !== '' ? $this->date($expires)?->toDateString() : null,
            $this->branchId((string) ($row['branch_code'] ?? '')),
        );
    }

    private function customer(string $phone): ?Customer
    {
        $needle = DuplicateGuard::normalisePhone($phone);
        if (strlen($needle) < 9) {
            return null;
        }

        return Customer::query()->withoutGlobalScopes()->where('company_id', CompanyContext::id())->where('phone', 'like', '%'.substr($needle, -4)) // ⓘ শেষ ৪ অঙ্ক SQL-এ, পুরো মিল PHP-তে — "01719-000111"-এর ড্যাশ শেষ ৯ অঙ্কের ভেতরে (abos-64 68b8e0ce1)
            ->orderBy('id')->get()->first(fn (Customer $c) => DuplicateGuard::normalisePhone((string) $c->phone) === $needle);
    }

    private function branchOk(string $code): bool
    {
        return trim($code) === '' || $this->branchId($code) !== null;
    }

    /** ⛔ একটা শাখা খোলা থাকলে অন্য শাখার কোড চলে না */
    private function branchId(string $code): ?int
    {
        $code = trim($code);
        $open = CompanyContext::branchId();
        if ($code === '') {
            return $open;
        }
        $id = Branch::query()->where('company_id', CompanyContext::id())->where('code', $code)->value('id');

        return $id === null || ($open !== null && (int) $id !== (int) $open) ? null : (int) $id;
    }

    /** ⛔ কেবল 2026-12-01 বা 01/12/2026 */
    private function date(string $raw): ?CarbonImmutable
    {
        foreach (['!Y-m-d' => '/^\d{4}-\d{2}-\d{2}$/', '!d/m/Y' => '/^\d{2}\/\d{2}\/\d{4}$/'] as $format => $shape) {
            if (preg_match($shape, $raw) === 1) {
                $at = CarbonImmutable::createFromFormat($format, $raw);
                $e = CarbonImmutable::getLastErrors();

                return ($at === false || $at === null || ($e !== false && ($e['warning_count'] > 0 || $e['error_count'] > 0))) ? null : $at;
            }
        }

        return null;
    }
}
