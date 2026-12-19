<?php

declare(strict_types=1);

namespace App\Modules\Supplier\Imports;

use App\Core\Contracts\Importer;
use App\Modules\MasterData\Models\PartyType;
use App\Modules\MasterData\Models\PaymentTerm;
use App\Modules\Supplier\Models\Supplier;
use App\Modules\Supplier\Services\SupplierService;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;

/**
 * পুরনো খাতা থেকে সরবরাহকারী।
 *
 * নিজে কিছু সেভ করে না — SupplierService ডাকে। ফলে বাংলা নামের নিয়ম,
 * BIN বাধ্যতামূলক কি না, কোডের অনন্যতা আর খোলা ব্যালেন্সের দাখিলা —
 * সবই হাতে বসানোর মতোই খাটে। নিজে Supplier::create() ডাকলে ইমপোর্ট করা
 * সারিগুলো আলাদা নিয়মে চলত, আর সেটা ধরা পড়ত মাস পরে।
 */
final class SupplierImporter implements \App\Core\Contracts\ImportNeedsKeys, \App\Core\Contracts\RefusesAPartialImport, Importer
{
    /** ⭐ সব সারি ঠিক না হলে একটাও বসে না — শুরুর জের খাতায় যায়, অর্ধেক তালিকা মানে অর্ধেক বাকি (MRG, ২১ ডিসেম্বর ২০২৬) */
    public function refusalNotice(): string
    {
        return (string) __('core.import.refused_parties');
    }

    /**
     * ⓘ এই ফাইলে আগে দেখা কোড আর ফোন।
     *
     * @var array<string, array<string, true>>
     */
    private array $seen = [];

    /** ⛔ এই ইমপোর্টের চাবি — পর্দার একই কাজের (পুরো ERP অডিট, ৬ অক্টোবর ২০২৬, SystemAdmin ⛔৫; [[ImportNeedsKeys]]) */
    public static function requiredPermissions(): array
    {
        return ['supplier.create'];
    }

    public function __construct(private readonly SupplierService $suppliers) {}

    public static function label(): string
    {
        return 'supplier::menu.suppliers';
    }

    /**
     * @return array<string, array{label: string, required: bool}>
     */
    public static function columns(): array
    {
        return [
            // কোড ঐচ্ছিক: পুরনো খাতায় নম্বর না থাকলে সিরিজ থেকে বসবে
            'code' => ['label' => 'supplier::field.code', 'required' => false],
            'name_en' => ['label' => 'supplier::field.name_en', 'required' => true],
            'name_bn' => ['label' => 'supplier::field.name_bn', 'required' => false],
            'phone' => ['label' => 'supplier::field.phone', 'required' => false],
            'email' => ['label' => 'supplier::field.email', 'required' => false],
            'address' => ['label' => 'supplier::field.address', 'required' => false],
            'contact_person' => ['label' => 'supplier::field.contact_person', 'required' => false],
            'bin' => ['label' => 'supplier::field.bin', 'required' => false],
            'tin' => ['label' => 'supplier::field.tin', 'required' => false],
            'party_type' => ['label' => 'supplier::field.party_type', 'required' => false],
            'payment_term' => ['label' => 'supplier::field.payment_term', 'required' => false],
            'credit_limit' => ['label' => 'supplier::field.credit_limit', 'required' => false],
            // credit_days আগে ঘোষিতই ছিল না — তাই সারিতে যা-ই থাক, বসত
            // সবসময় ০ (নিচে দেখুন)। হাতে বসানোর ফর্মে ঘরটা আছে, শুধু
            // ইম্পোর্টে ছিল না; কলামটা যোগ করলে দুই পথ এক শর্ত পড়ে।
            'credit_days' => ['label' => 'supplier::field.credit_days', 'required' => false],
            'opening_balance' => ['label' => 'supplier::field.opening_balance', 'required' => false],
            'opening_date' => ['label' => 'supplier::field.opening_date', 'required' => false],
        ];
    }

    /**
     * @param  array<string, string>  $row
     * @return list<string>
     */
    public function check(array $row): array
    {
        $errors = [];

        if (filled($row['code']) && Supplier::query()->where('code', $row['code'])->withTrashed()->exists()) {
            $errors[] = __('supplier::validation.code_taken', ['code' => $row['code']]);
        }

        // ⛔ কেবল সাধারণ দশমিক — "1e5" `is_numeric`-এ পার হয়ে bccomp-এ ভাঙত, যাচাই সবুজ অথচ ইমপোর্টে সারি পড়ত
        // (Supplier নিরীক্ষা, ১৩ অক্টোবর ২০২৬; [[OneEFiveBrokeTheSupplierFormTest]])
        if (filled($row['opening_balance']) && preg_match('/^-?\d{1,12}(\.\d{1,4})?$/', trim((string) $row['opening_balance'])) !== 1) {
            $errors[] = __('core.import.not_a_number', ['column' => 'opening_balance']);
        }

        if (filled($row['credit_limit']) && preg_match('/^\d{1,14}(\.\d{1,4})?$/', trim((string) $row['credit_limit'])) !== 1) {
            $errors[] = __('core.import.not_a_number', ['column' => 'credit_limit']);
        }

        // ⛔ ফর্মের মতোই ০–৩৬৫ পূর্ণসংখ্যা — `is_numeric`-এ "-5" পার হয়ে SQL-এ ভাঙত, "30.5" চুপচাপ ৩০, "1e2" ১০০, "400" বসে পরে ফর্ম আটকাত
        // (Supplier নিরীক্ষা, ১৩ অক্টোবর ২০২৬; [[TheSupplierImportTookAnyCreditDaysTest]])
        if (filled($row['credit_days']) && (preg_match('/^\d{1,3}$/', trim((string) $row['credit_days'])) !== 1 || (int) trim((string) $row['credit_days']) > 365)) {
            $errors[] = __('core.import.not_a_number', ['column' => 'credit_days']);
        }

        if (filled($row['opening_date']) && $this->date($row['opening_date']) === null) {
            $errors[] = __('core.import.not_a_date', ['column' => 'opening_date']);
        }

        /*
         * ধরন ও শর্ত নাম বা কোড — দুইভাবেই মেলানো হয়।
         *
         * পুরনো খাতায় লেখা থাকে "পাইকারি", CSV-তে কেউ লেখেন "WHOLE"।
         * একটাই মেনে নিলে অর্ধেক সারি বাদ পড়ত, আর ব্যবহারকারী বুঝতেন না
         * কেন — কলামটা তো ভরাই আছে।
         */
        if (filled($row['party_type']) && $this->partyType($row['party_type']) === null) {
            $errors[] = __('core.import.unknown_value', [
                'column' => 'party_type',
                'value' => $row['party_type'],
            ]);
        }

        if (filled($row['payment_term']) && $this->paymentTerm($row['payment_term']) === null) {
            $errors[] = __('core.import.unknown_value', [
                'column' => 'payment_term',
                'value' => $row['payment_term'],
            ]);
        }

        /*
         * ⛔ লেখার ঘর ফর্মের মাপে, ইমেইল ইমেইলের রূপে (Supplier নিরীক্ষা, ১৩ অক্টোবর ২০২৬; [[TheImportTookAnyLengthAndAnyEmailTest]])।
         * ⓘ আগে লম্বা ফোন বা নাম যাচাইয়ে সবুজ, তারপর ডাটাবেসে ভাঙত; "abc" ইমেইল হয়ে বসত।
         */
        $errors = [...$errors, ...\Illuminate\Support\Facades\Validator::make($row, [
            'code' => ['nullable', 'string', 'max:32'],
            'name_en' => ['nullable', 'string', 'max:191'],
            'name_bn' => ['nullable', 'string', 'max:191'],
            'phone' => ['nullable', 'string', 'max:32'],
            'email' => ['nullable', 'email', 'max:191'],
            'address' => ['nullable', 'string', 'max:500'],
            'contact_person' => ['nullable', 'string', 'max:120'],
            'bin' => ['nullable', 'string', 'max:32'],
            'tin' => ['nullable', 'string', 'max:32'],
        ])->errors()->all()];

        // সার্ভিসের নিজের নিয়মগুলো (বাংলা নাম, BIN) — সেটিংস অনুযায়ী।
        // এখানে না দেখলে সেগুলো ভাঙত বসানোর সময়, অর্থাৎ যাচাইয়ের পর্দায়
        // সারিটা সবুজ দেখাত আর তারপর ব্যর্থ হত।
        if ($errors === []) {
            try {
                $this->suppliers->assertImportable($this->payload($row));
            } catch (ValidationException $e) {
                foreach ($e->errors() as $messages) {
                    foreach ($messages as $message) {
                        $errors[] = $message;
                    }
                }
            }
        }

        /*
         * ⭐ পুরনো সফটওয়্যারের পুরো তালিকা এক ফাইলে (MRG, ২১ ডিসেম্বর ২০২৬) — একই কোড বা ফোন ফাইলে দুবার নয়; শুরুর জের
         *   ভবিষ্যতের তারিখে নয় (খাতা সেটা বসানোর সময় ফেরাত, তখন কোন সারি তা আর বলা যেত না — [[OpeningBalanceService]])।
         */
        foreach (['code', 'phone'] as $column) {
            $value = mb_strtolower(trim((string) ($row[$column] ?? '')));
            if ($value !== '' && isset($this->seen[$column][$value])) {
                $errors[] = __('core.import.twice_in_file', ['column' => $column, 'value' => $row[$column]]);
            }
        }

        if (filled($row['opening_date'] ?? '') && $this->date((string) $row['opening_date'])?->gt(Carbon::today())) {
            $errors[] = __('accounts::validation.opening_in_future');
        }

        if ($errors === []) {
            foreach (['code', 'phone'] as $column) {
                $value = mb_strtolower(trim((string) ($row[$column] ?? '')));
                if ($value !== '') {
                    $this->seen[$column][$value] = true;
                }
            }
        }

        return $errors;
    }

    /**
     * @param  array<string, string>  $row
     */
    public function import(array $row): void
    {
        $this->suppliers->create($this->payload($row));
    }

    /**
     * @param  array<string, string>  $row
     * @return array<string, mixed>
     */
    private function payload(array $row): array
    {
        return [
            'code' => $row['code'] ?: null,
            'name_en' => $row['name_en'],
            'name_bn' => $row['name_bn'] ?: null,
            'phone' => $row['phone'] ?: null,
            'email' => $row['email'] ?: null,
            // পুরনো খাতায় ঠিকানা একটাই থাকে, দুই ভাষায় নয় — যেটা আছে
            // সেটা ইংরেজির ঘরে বসে, আর ব্যবহারকারী পরে বাংলাটা যোগ করেন
            'address_en' => $row['address'] ?: null,
            'contact_person' => $row['contact_person'] ?: null,
            'bin' => $row['bin'] ?: null,
            'tin' => $row['tin'] ?: null,
            'party_type_id' => $this->partyType($row['party_type'])?->id,
            'payment_term_id' => $this->paymentTerm($row['payment_term'])?->id,
            'credit_limit' => $row['credit_limit'] !== '' ? $row['credit_limit'] : 0,
            'credit_days' => $row['credit_days'] !== '' ? (int) $row['credit_days'] : 0,
            'opening_balance' => $row['opening_balance'] !== '' ? $row['opening_balance'] : 0,
            'opening_date' => $this->date($row['opening_date'])?->toDateString(),
        ];
    }

    private function partyType(string $value): ?PartyType
    {
        if ($value === '') {
            return null;
        }

        return PartyType::query()
            ->for(PartyType::SUPPLIER)
            ->where(fn ($q) => $q->where('code', $value)
                ->orWhere('name_en', $value)
                ->orWhere('name_bn', $value))
            ->first();
    }

    private function paymentTerm(string $value): ?PaymentTerm
    {
        if ($value === '') {
            return null;
        }

        return PaymentTerm::query()
            ->where(fn ($q) => $q->where('code', $value)
                ->orWhere('name_en', $value)
                ->orWhere('name_bn', $value))
            ->first();
    }

    /**
     * তারিখ — কয়েকটা চেনা রূপে।
     *
     * বাংলাদেশে হাতে লেখা তারিখ প্রায় সবসময় দিন/মাস/বছর, অথচ
     * Carbon::parse() ওটাকে আমেরিকান মাস/দিন ধরে নেয়। ৫ মার্চ হয়ে যেত
     * ৩ মে, আর সেটা কোনো ভুল দেখাত না — শুধু বকেয়া ভুল মাসে বসত।
     */
    private function date(string $value): ?Carbon
    {
        if ($value === '') {
            return null;
        }

        foreach (['d/m/Y', 'd-m-Y', 'Y-m-d', 'd.m.Y'] as $format) {
            try {
                $parsed = Carbon::createFromFormat($format, $value);
            } catch (\Throwable) {
                // Carbon ৩ ব্যতিক্রম ছোঁড়ে, false ফেরত দেয় না — ধরা না
                // পড়লে একটা ভুল তারিখ পুরো ইমপোর্টটাই থামিয়ে দিত
                continue;
            }

            // format() মিলিয়ে দেখা হয় কারণ Carbon "32/13/2026"-ও মেনে
            // নিয়ে পরের মাসে গড়িয়ে যায়, আর তখন ভুলটা নীরবে ঢুকত
            if ($parsed->format($format) === $value) {
                return $parsed->startOfDay();
            }
        }

        return null;
    }
}
