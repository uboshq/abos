<?php

declare(strict_types=1);

namespace App\Modules\Accounts\Imports;

use App\Core\Contracts\Importer;
use App\Core\Contracts\ImportNeedsKeys;
use App\Core\Contracts\RefusesAPartialImport;
use App\Modules\Accounts\Services\OpeningBalanceService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * ⭐ খাতায় আগে থেকে আছে এমন পক্ষের পুরনো বাকি — এক ফাইলে (MRG, ২১ ডিসেম্বর ২০২৬)।
 *
 * ⓘ দোকান ABOS-এ আগেই কাউন্টারে গ্রাহক বানিয়েছে, পুরনো সফটওয়্যারের বাকি পরে আসে; নতুন পক্ষের ইমপোর্টে বাকি কেবল তৈরির সময়
 *   বসে ([[CustomerImporter]], [[SupplierImporter]])। এখানে পক্ষ খোঁজা হয় কোড ধরে, কোড না থাকলে ফোন ধরে।
 * ⛔ পথ একটাই — [[OpeningBalanceService]] (OB দাখিলা, তারিখ না দিলে চলতি অর্থবছরের প্রথম দিন, পক্ষের শাখায়)।
 * ⛔ দুবার নয়: পক্ষের শুরুর জের আগেই খাতায় থাকলে সারি থামে; একই পক্ষ ফাইলে দুবারও নয়। সব-বা-কিছুই-না।
 * ⓘ গ্রাহক আর সরবরাহকারী দুই মডিউলের — তাই ভিত্তিটা এখানে (দুজনেই accounts চেনে), প্রতিটা নিজের ধরনটুকু দেয়।
 */
abstract class PartyOpeningDueImporter implements Importer, ImportNeedsKeys, RefusesAPartialImport
{
    /** @var array<int, true> এই ফাইলে আগে দেখা পক্ষ */
    private array $seen = [];

    public function __construct(protected readonly OpeningBalanceService $openings) {}

    /** @return class-string<Model> */
    abstract protected function partyClass(): string;

    /** লেজারে পক্ষের ধরন — মডেলের drillSourceType() */
    abstract protected function partyType(): string;

    /** দাখিলা — গ্রাহকে প্রাপ্য, সরবরাহকারীতে প্রদেয় */
    abstract protected function post(Model $party, string $amount, ?Carbon $date): void;

    /**
     * @return array<string, array{label: string, required: bool}>
     */
    public static function columns(): array
    {
        return [
            'code' => ['label' => 'accounts::opening_due.code', 'required' => false],
            'phone' => ['label' => 'accounts::opening_due.phone', 'required' => false],
            'opening_balance' => ['label' => 'accounts::opening_due.amount', 'required' => true],
            'opening_date' => ['label' => 'accounts::opening_due.date', 'required' => false],
        ];
    }

    public function refusalNotice(): string
    {
        return (string) __('core.import.refused_parties');
    }

    /**
     * @param  array<string, string>  $row
     * @return list<string>
     */
    public function check(array $row): array
    {
        $errors = [];
        $amount = trim((string) ($row['opening_balance'] ?? ''));

        // ⛔ কেবল সাধারণ দশমিক ("1e5", "1,000" নয়); শূন্য মানে বসানোর কিছু নেই — সারিটা ভুল করে খালি কি না বলা হয়
        if (preg_match('/^-?\d{1,12}(\.\d{1,4})?$/', $amount) !== 1) {
            $errors[] = __('core.import.not_a_number', ['column' => 'opening_balance']);
        } elseif (bccomp($amount, '0', 4) === 0) {
            $errors[] = __('accounts::opening_due.zero');
        }

        $dateText = trim((string) ($row['opening_date'] ?? ''));
        $date = self::date($dateText);
        if ($dateText !== '' && $date === null) {
            $errors[] = __('core.import.not_a_date', ['column' => 'opening_date']);
        } elseif ($date !== null && $date->gt(Carbon::today())) {
            $errors[] = __('accounts::validation.opening_in_future');
        }

        $found = $this->party($row);
        if (is_string($found)) {
            $errors[] = $found;
        } else {
            if ($this->openings->exists($this->partyType(), (int) $found->getKey())) {
                $errors[] = __('accounts::opening_due.already', ['party' => self::nameOf($found)]);
            } elseif (isset($this->seen[(int) $found->getKey()])) {
                $errors[] = __('accounts::opening_due.twice', ['party' => self::nameOf($found)]);
            }

            if ($errors === []) {
                $this->seen[(int) $found->getKey()] = true;
            }
        }

        return $errors;
    }

    /**
     * @param  array<string, string>  $row
     */
    public function import(array $row): void
    {
        $party = $this->party($row);
        if (is_string($party)) {
            throw new \RuntimeException($party);
        }

        $amount = trim((string) $row['opening_balance']);
        $date = self::date(trim((string) ($row['opening_date'] ?? '')));

        // ⛔ বসানোর মুহূর্তেও আবার দেখা — দুই জন একসাথে একই ফাইল দিলে দ্বিতীয়টা থামে
        if ($this->openings->exists($this->partyType(), (int) $party->getKey())) {
            throw new \RuntimeException((string) __('accounts::opening_due.already', ['party' => self::nameOf($party)]));
        }

        $this->post($party, $amount, $date);

        // ⓘ পক্ষের নিজের ঘরেও — তৈরির সময় যেমন বসে; পাতা আর খাতা একই অঙ্ক বলে
        $party->forceFill(['opening_balance' => $amount, 'opening_date' => $date?->toDateString()])->save();
    }

    /**
     * পক্ষ — কোড ধরে, কোড না থাকলে ফোন ধরে; না মিললে কারণ।
     *
     * @param  array<string, string>  $row
     */
    private function party(array $row): Model|string
    {
        $class = $this->partyClass();
        $code = trim((string) ($row['code'] ?? ''));
        $phone = trim((string) ($row['phone'] ?? ''));

        if ($code !== '') {
            return $class::query()->where('code', $code)->first()
                ?? (string) __('accounts::opening_due.no_code', ['code' => $code]);
        }

        if ($phone === '') {
            return (string) __('accounts::opening_due.code_or_phone');
        }

        $phones = array_values(array_unique(array_filter([$phone, self::localPhone($phone)])));
        $matches = $class::query()->whereIn('phone', $phones)->limit(2)->get();

        return match ($matches->count()) {
            0 => (string) __('accounts::opening_due.no_phone', ['phone' => $phone]),
            1 => $matches->first(),
            // ⛔ একই ফোনে দুই পক্ষ — আন্দাজে কারো খাতায় নয়
            default => (string) __('accounts::opening_due.phone_many', ['phone' => $phone]),
        };
    }

    /** "+880 1711-000000" → "01711000000" */
    private static function localPhone(string $phone): string
    {
        $digits = preg_replace('/\D+/', '', $phone) ?? '';

        return str_starts_with($digits, '880') ? substr($digits, 2) : $digits;
    }

    private static function nameOf(Model $party): string
    {
        return trim((string) ($party->getAttribute('name_bn') ?: $party->getAttribute('name_en'))).' ('.$party->getAttribute('code').')';
    }

    /** দিন/মাস/বছর — মাস/দিন নয়; গড়িয়ে যাওয়া তারিখ ("32/13") নয় */
    protected static function date(string $value): ?Carbon
    {
        if ($value === '') {
            return null;
        }

        foreach (['d/m/Y', 'd-m-Y', 'Y-m-d', 'd.m.Y'] as $format) {
            try {
                $parsed = Carbon::createFromFormat($format, $value);
            } catch (\Throwable) {
                continue;
            }

            if ($parsed !== null && $parsed->format($format) === $value) {
                return $parsed->startOfDay();
            }
        }

        return null;
    }
}
