<?php

declare(strict_types=1);

namespace App\Modules\SalesIntel\Imports;

use App\Core\Contracts\Importer;
use App\Core\Contracts\ImportNeedsKeys;
use App\Core\Contracts\RefusesAPartialImport;
use Illuminate\Database\Eloquent\Model;

/**
 * ⭐ সেলস ইন্টেলিজেন্সের মাস্টার তালিকার আমদানি — নমুনা v4-এর পর্দা ২১ (মালিক, ৫ ডিসেম্বর ২০২৬)।
 *
 * ⓘ কোরের [[ImportRunner]] দিয়েই — একই ফাইল-পড়া, একই সারির সীমা, একই "আগে দেখা, তারপর বসানো"।
 * ⛔ সব, নয়তো কিছুই না ([[RefusesAPartialImport]]): একটা সারিতেও ভুল থাকলে কিছুই ঢোকে না (নমুনার নিয়ম)।
 * ⓘ কোড আগে থেকে থাকলে নতুন হয় না — খালি নয় এমন ঘরগুলো বদলায় ([[updates()]] পর্দায় "বদল" দেখায়)।
 * ⓘ একই ফাইলে আগের সারির কোড পরের সারি চিনতে পারে (যেমন দলের "কার অধীনে") — যাচাই সারি ধরে ধরে চলে, তাই মনে রাখা হয়।
 * ⛔ একই ফাইলে একই কোড দুবার — ভুল; কোনটা ঠিক, বোঝার উপায় নেই।
 * ⓘ চাবি পর্দার একই: `sales_intel.master.manage`।
 */
abstract class MasterImporter implements Importer, ImportNeedsKeys, RefusesAPartialImport
{
    /** @var array<string, array<string, string>> এই ফাইলে এ পর্যন্ত দেখা কোড → সারি */
    protected array $seen = [];

    public static function requiredPermissions(): array
    {
        return ['sales_intel.master.manage'];
    }

    public function refusalNotice(): string
    {
        return (string) __('sales_intel::import.refused');
    }

    /** @return class-string<Model> */
    abstract protected static function model(): string;

    /**
     * এই ধরনের নিজের যাচাই — কোডের বাইরে।
     *
     * @param  array<string, string>  $row
     * @return list<string>
     */
    abstract protected function checkRow(array $row): array;

    /**
     * কোড ছাড়া বাকি ঘর → মডেলের মান; খালি ঘর বাদ (আগের মান থাকে)।
     *
     * @param  array<string, string>  $row
     * @return array<string, mixed>
     */
    abstract protected function values(array $row): array;

    /** @param  array<string, string>  $row */
    final public function check(array $row): array
    {
        $code = self::cell($row, 'code');
        $errors = [];

        if (mb_strlen($code) > 20) {
            $errors[] = __('sales_intel::import.code_too_long');
        }
        if (isset($this->seen[$code])) {
            $errors[] = __('sales_intel::import.code_twice', ['code' => $code]);
        }

        $errors = [...$errors, ...$this->checkRow($row)];
        $this->seen[$code] = $row;

        return $errors;
    }

    /** @param  array<string, string>  $row */
    final public function import(array $row): void
    {
        $class = static::model();
        $found = $class::query()->where('code', self::cell($row, 'code'))->first();
        $model = $found ?? new $class(['code' => self::cell($row, 'code'), 'is_active' => true]);

        $model->fill($this->values($row))->save();
    }

    /** এই কোড কি আগে থেকে আছে — পর্দার "বদল" আর "নতুন" */
    public static function exists(string $code): bool
    {
        $class = static::model();

        return $class::query()->where('code', $code)->exists();
    }

    /** @param  array<string, string>  $row */
    protected static function cell(array $row, string $key): string
    {
        return trim((string) ($row[$key] ?? ''));
    }

    /**
     * কোডে খোঁজা — আগে ডাটাবেজে (কোম্পানির ছাঁকা মডেল), তারপর এই ফাইলের আগের সারিতে।
     *
     * @param  class-string<Model>  $class
     */
    protected static function byCode(string $class, string $code): ?Model
    {
        return $code === '' ? null : $class::query()->where('code', $code)->where('is_active', true)->first();
    }

    /** @param  array<string, string>  $row */
    protected static function tooLong(array $row, string $key, int $max): ?string
    {
        return mb_strlen(self::cell($row, $key)) > $max ? (string) __('sales_intel::import.too_long', ['column' => $key, 'max' => $max]) : null;
    }

    /** কমা আর টাকার চিহ্ন বাদে অঙ্ক — না পড়া গেলে null ([[CustomerLimitImporter::limit()]]-এর একই নিয়ম) */
    protected static function amount(string $raw): ?string
    {
        $clean = (string) preg_replace('/[,\s]|৳|tk\.?|taka|টাকা/iu', '', $raw);

        return preg_match('/^\d{1,14}(\.\d{1,4})?$/', $clean) === 1 ? bcadd($clean, '0', 4) : null;
    }

    /** @param  array<string, mixed>  $values */
    protected static function filled(array $values): array
    {
        return array_filter($values, fn ($v) => $v !== null && $v !== '');
    }
}
