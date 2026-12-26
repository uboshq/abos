<?php

declare(strict_types=1);

namespace App\Modules\Accounts\Imports;

use App\Core\Contracts\GathersItsRows;
use App\Core\Contracts\ImportNeedsKeys;
use App\Core\Contracts\RefusesAPartialImport;
use App\Modules\Accounts\Services\DamagePassService;

/**
 * ⭐ কোম্পানির পাঠানো ড্যামেজ পাসের তালিকা — Excel থেকে (পরামর্শ খ; মালিক, ২৫ ডিসেম্বর ২০২৬; [[DamagePassService]])।
 *
 * ⓘ সারি: মাস (Y-m), কোম্পানির পাস নম্বর, গ্রাহকের কোড, টাকা; ইচ্ছা হলে পণ্যের কোড, পরিমাণ, মন্তব্য। একই মাস আর একই পাস নম্বরের
 * সারিগুলো **একটা খসড়া তালিকায়** — পোস্ট হয় তালিকার পাতা থেকে, দেখে, সইসহ। ⛔ খাতায় সরাসরি কিছু নয়।
 * ⓘ সব বসে, নয়তো একটাও না — অর্ধেক তালিকা কোম্পানির পাসের সাথে মেলে না।
 */
final class DamagePassImporter implements GathersItsRows, ImportNeedsKeys, RefusesAPartialImport
{
    /** @var array<string, array{claim_month: string, pass_ref: ?string, lines: list<array<string, mixed>>}> */
    private array $groups = [];

    public function __construct(private readonly DamagePassService $passes) {}

    public static function requiredPermissions(): array
    {
        return ['accounts.note.manage'];
    }

    public static function label(): string
    {
        return 'accounts::damage_pass.import_label';
    }

    public static function columns(): array
    {
        return [
            'claim_month' => ['label' => 'accounts::damage_pass.col_month', 'required' => true],
            'pass_ref' => ['label' => 'accounts::damage_pass.col_pass_ref', 'required' => false],
            'customer_code' => ['label' => 'accounts::damage_pass.col_customer_code', 'required' => true],
            'amount' => ['label' => 'accounts::damage_pass.col_amount', 'required' => true],
            'product_code' => ['label' => 'accounts::damage_pass.col_product_code', 'required' => false],
            'qty' => ['label' => 'accounts::damage_pass.col_qty', 'required' => false],
            'remark' => ['label' => 'accounts::damage_pass.col_remark', 'required' => false],
        ];
    }

    public function refusalNotice(): string
    {
        return __('accounts::damage_pass.import_all_or_nothing');
    }

    public function check(array $row): array
    {
        $errors = [];

        if (! $this->passes->isOn()) {
            return [__('accounts::damage_pass.switched_off')];
        }

        if (preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', trim((string) ($row['claim_month'] ?? ''))) !== 1) {
            $errors[] = __('accounts::damage_pass.bad_month');
        }

        if ($this->passes->customerByCode((string) ($row['customer_code'] ?? '')) === null) {
            $errors[] = __('accounts::damage_pass.import_no_customer', ['code' => (string) ($row['customer_code'] ?? '')]);
        }

        $amount = $this->number((string) ($row['amount'] ?? ''));

        if ($amount === null || bccomp($amount, '0', 4) <= 0) {
            $errors[] = __('accounts::damage_pass.import_bad_amount', ['value' => (string) ($row['amount'] ?? '')]);
        }

        $product = trim((string) ($row['product_code'] ?? ''));

        if ($product !== '' && $this->passes->productByCode($product) === null) {
            $errors[] = __('accounts::damage_pass.import_no_product', ['code' => $product]);
        }

        $qty = trim((string) ($row['qty'] ?? ''));

        if ($qty !== '' && $this->number($qty) === null) {
            $errors[] = __('accounts::damage_pass.import_bad_qty', ['value' => $qty]);
        }

        return $errors;
    }

    public function import(array $row): void
    {
        $month = trim((string) $row['claim_month']);
        $ref = trim((string) ($row['pass_ref'] ?? ''));
        $key = $month.'|'.$ref;
        $product = trim((string) ($row['product_code'] ?? ''));
        $qty = trim((string) ($row['qty'] ?? ''));

        $this->groups[$key] ??= ['claim_month' => $month, 'pass_ref' => $ref === '' ? null : $ref, 'lines' => []];
        $this->groups[$key]['lines'][] = [
            'customer_id' => (int) $this->passes->customerByCode((string) $row['customer_code']),
            'amount' => (string) $this->number((string) $row['amount']),
            'product_id' => $product === '' ? null : $this->passes->productByCode($product),
            'qty' => $qty === '' ? null : $this->number($qty),
            'remark' => trim((string) ($row['remark'] ?? '')) ?: null,
        ];
    }

    /** ⓘ প্রতিটা (মাস, পাস নম্বর) দলের একটা খসড়া তালিকা */
    public function finish(): void
    {
        foreach ($this->groups as $group) {
            $this->passes->create([
                'claim_month' => $group['claim_month'],
                'pass_ref' => $group['pass_ref'],
                'narration' => __('accounts::damage_pass.imported_narration'),
                'lines' => $group['lines'],
            ]);
        }

        $this->groups = [];
    }

    /** ⓘ "১,২৫০.৫০" বা "1,250.50" → "1250.50"; ঋণাত্মক বা ভুল হলে null */
    private function number(string $value): ?string
    {
        $value = strtr(trim($value), ['০' => '0', '১' => '1', '২' => '2', '৩' => '3', '৪' => '4', '৫' => '5', '৬' => '6', '৭' => '7', '৮' => '8', '৯' => '9']);
        $value = str_replace([',', '৳', ' '], '', $value);

        if ($value === '' || ! is_numeric($value) || bccomp($value, '0', 4) < 0) {
            return null;
        }

        return bcadd($value, '0', 4);
    }
}
