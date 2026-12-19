<?php

declare(strict_types=1);

namespace App\Modules\Beauty\Imports;

use App\Core\Services\DuplicateGuard;
use App\Core\Support\CompanyContext;
use App\Models\Branch;
use App\Modules\Customer\Models\Customer;
use Carbon\CarbonImmutable;

/**
 * ⓘ বিউটির আমদানির ঘর পড়া — তারিখ, টাকা, শাখা, ফোনে গ্রাহক; তিন আমদানিতে একই নিয়ম ([[GuestImporter]], [[PackageBalanceImporter]])।
 */
final class ImportCells
{
    /** ⛔ কেবল 2026-12-01 বা 01/12/2026 — দিন/মাস উল্টে পড়া নয় */
    public static function date(?string $raw): ?CarbonImmutable
    {
        $raw = trim((string) $raw);

        foreach (['!Y-m-d' => '/^\d{4}-\d{2}-\d{2}$/', '!d/m/Y' => '/^\d{2}\/\d{2}\/\d{4}$/'] as $format => $shape) {
            if (preg_match($shape, $raw) !== 1) {
                continue;
            }
            $at = CarbonImmutable::createFromFormat($format, $raw);
            $errors = CarbonImmutable::getLastErrors();

            if ($at === null || $at === false || ($errors !== false && ($errors['warning_count'] > 0 || $errors['error_count'] > 0))) {
                return null;
            }

            return $at;
        }

        return null;
    }

    /** সাধারণ দশমিক, দুই ঘর পর্যন্ত — "1e5", "১০০", কমা নয় */
    public static function money(?string $raw): ?string
    {
        $raw = trim((string) $raw);

        return preg_match('/^\d{1,12}(\.\d{1,2})?$/', $raw) === 1 ? bcadd($raw, '0', 4) : null;
    }

    /** শাখার কোড — খালি হলে খোলা শাখা; ⛔ একটা শাখা খোলা থাকলে অন্য শাখার কোড চলে না */
    public static function branchId(?string $code): ?int
    {
        $code = trim((string) $code);
        $open = CompanyContext::branchId();

        if ($code === '') {
            return $open;
        }

        $id = Branch::query()->where('company_id', CompanyContext::id())->where('code', $code)->value('id');

        if ($id === null || ($open !== null && (int) $id !== (int) $open)) {
            return null;
        }

        return (int) $id;
    }

    /** ফোনে গ্রাহক — পুরো কোম্পানিতে, শেষ ৯ অঙ্ক মিলিয়ে (ডেস্কের একই নিয়ম, [[CustomerByPhoneLookup]]) */
    public static function customerByPhone(?string $phone): ?Customer
    {
        $needle = DuplicateGuard::normalisePhone((string) $phone);

        if (strlen($needle) < 9) {
            return null;
        }

        return Customer::query()->withoutGlobalScopes()->where('company_id', CompanyContext::id())
            // ⓘ শেষ ৪ অঙ্কে ছাঁকা — "01719-000111"-এ শেষ ৯ অঙ্ক একটানা নেই; পুরো মিল নিচে
            ->where('phone', 'like', '%'.substr($needle, -4))->orderBy('id')->get()
            ->first(fn (Customer $c) => DuplicateGuard::normalisePhone((string) $c->phone) === $needle);
    }

    /** one customer by its exact code, anywhere in the company (the same rule as customerByPhone); a removed one is not picked */
    public static function customerByCode(?string $code): ?Customer
    {
        $code = trim((string) $code);

        return $code === '' ? null : Customer::query()->withoutGlobalScopes()->where('company_id', CompanyContext::id())->whereNull('deleted_at')
            ->where('code', $code)->first();
    }

    public static function phoneLooksRight(?string $phone): bool
    {
        $digits = DuplicateGuard::normalisePhone((string) $phone);

        return strlen($digits) >= 9 && strlen(preg_replace('/\D/', '', (string) $phone)) <= 15;
    }
}
