<?php

declare(strict_types=1);

namespace App\Modules\Accounts\Services;

use App\Core\Engines\NumberSeries\NumberSeriesEngine;
use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Core\Support\DocumentStatus;
use App\Models\IssuedNumber;
use App\Modules\Accounts\Models\Account;
use App\Modules\Accounts\Models\DamagePass;
use App\Modules\Accounts\Models\DamagePassLine;
use App\Modules\Accounts\Models\Note;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

/**
 * ⭐ ড্যামেজ পাসের তালিকা — মালিক, ২৫ ডিসেম্বর ২০২৬: *"সবার ড্যামেজগুলো একসঙ্গে কোম্পানি থেকে পাস হয়ে আসলে একটা লিস্ট ওপেন হবে …
 * এন্ট্রিটা একসাথে দেবে, পোস্টিং আলাদা আলাদা সবগুলো পার্টির নামে হবে"* (পরামর্শ ক + খ)।
 *
 * ── আন্তর্জাতিক ছাঁচ ─────────────────────────────────────────────────
 * SAP-এর claims settlement / Dynamics-এর settlement batch: এন্ট্রি একটা, কাগজ প্রতিটা পক্ষের নিজের। ⓘ তাই এখানে তালিকাটা
 * খাতায় কিছু বসায় না — পোস্টে প্রতিটা সারির জন্য একটা ক্রেডিট নোট (CN-…, কারণ "ড্যামেজ দাবি"), সাধারণ নোটের একই পথে
 * ([[NoteService]]): Dr ১১৫১ ড্যামেজ দাবি (কোম্পানির কাছে পাওনা) / Cr পার্টির পাওনা। কোম্পানি টাকা দিলে বা বিলে সমন্বয় করলে
 * ১১৫১ কমে (সরবরাহকারীর ডেবিট নোট, আগের মতোই)।
 *
 * ⓘ সই একবার, পুরো তালিকায় (`accounts`·`damage_pass`); সারির নোটগুলো সেই সইয়েই পাকা ([[NoteService::confirm()]] `signedOnItsList`)।
 * ⓘ সুইচ `accounts.damage_pass` — ডিফল্ট বন্ধ; কেবল ডিপোর ব্যবসায় চালু হয়। সাধারণ ক্রেডিট নোট যেমন ছিল তেমনই।
 * ⛔ মাল নড়ে না — নষ্ট মাল বাজারেই নষ্ট; পণ্য আর পরিমাণ কেবল কোন মালের ড্যামেজ, সেই কথা।
 */
final class DamagePassService
{
    public const SETTING = 'accounts.damage_pass';

    public const MAX_LINES = 500;

    public function __construct(
        private readonly NumberSeriesEngine $numbers,
        private readonly NoteService $notes,
    ) {}

    public function isOn(): bool
    {
        return (bool) app(SettingsService::class)->get(self::SETTING, false);
    }

    /**
     * খসড়া তালিকা — খাতায় কিছু যায় না।
     *
     * @param  array{claim_month?: ?string, pass_ref?: ?string, pass_date?: ?string, trx_date?: ?string, narration?: ?string,
     *               lines?: list<array<string, mixed>>}  $data
     */
    public function create(array $data): DamagePass
    {
        $this->assertOn();
        $lines = $this->cleanLines($data['lines'] ?? []);
        $this->assertNotPassedBefore((string) ($data['claim_month'] ?? ''), (string) ($data['pass_ref'] ?? ''), $lines);

        return DB::transaction(function () use ($data, $lines) {
            $documentNo = $this->numbers->next(DamagePass::DOC_TYPE);

            $pass = DamagePass::query()->create([
                'company_id' => CompanyContext::id(),
                'branch_id' => CompanyContext::branchId(),
                'document_no' => $documentNo,
                'claim_month' => $this->month((string) ($data['claim_month'] ?? '')),
                'pass_ref' => trim((string) ($data['pass_ref'] ?? '')) ?: null,
                'pass_date' => ($data['pass_date'] ?? null) ?: null,
                'trx_date' => ($data['trx_date'] ?? null) ?: Carbon::today()->toDateString(),
                'narration' => trim((string) ($data['narration'] ?? '')) ?: null,
                'status' => DocumentStatus::DRAFT,
                'created_by' => auth()->id(),
            ]);

            IssuedNumber::query()
                ->where('document_no', $documentNo)
                ->whereNull('source_id')
                ->update(['source_type' => DamagePass::drillSourceType(), 'source_id' => $pass->id]);

            $this->writeLines($pass, $lines);

            return $pass->refresh();
        });
    }

    /**
     * ⭐ খসড়ায় সারি যোগ — Excel থেকে আনায় একই মাস আর পাস নম্বরের সারিগুলো একটা তালিকায় ([[DamagePassImporter]])।
     *
     * @param  list<array<string, mixed>>  $lines
     */
    public function addLines(DamagePass $pass, array $lines): DamagePass
    {
        $this->assertOn();

        if (! $pass->isDraft()) {
            throw ValidationException::withMessages(['status' => __('accounts::damage_pass.only_draft_changes')]);
        }

        $clean = $this->cleanLines($lines, (int) $pass->line_count);
        $this->assertNotPassedBefore((string) $pass->claim_month, (string) $pass->pass_ref, $clean);

        return DB::transaction(function () use ($pass, $clean) {
            $this->writeLines($pass, $clean, (int) $pass->lines()->max('line_no'));

            return $pass->refresh();
        });
    }

    /**
     * ⭐ পোস্ট — সই চাওয়া (একবার, পুরো তালিকায়); সই থাকলে বা না লাগলে প্রতিটা সারির নিজের ক্রেডিট নোট, পার্টির খাতায়।
     */
    public function post(DamagePass $pass): DamagePass
    {
        if (! $pass->isDraft()) {
            throw ValidationException::withMessages(['status' => __('accounts::note.only_a_draft_can_be_confirmed')]);
        }

        if (! $pass->lines()->exists()) {
            throw ValidationException::withMessages(['lines' => __('accounts::damage_pass.no_lines')]);
        }

        $claim = $this->claimAccount();

        if (app(AccountsSignature::class)->holds($pass, AccountsSignature::DAMAGE_PASS, (string) $pass->total, $pass->narration)) {
            return $pass;
        }

        // ⓘ নোটগুলো তালিকার শাখায় — পর্দার হেডারে যে শাখাই বাছা থাকুক ([[NoteService::create()]] শাখা প্রসঙ্গ থেকে নেয়)
        return CompanyContext::inBranch($pass->branch_id === null ? null : (int) $pass->branch_id, fn () => DB::transaction(function () use ($pass, $claim) {
            $status = (string) DamagePass::query()->withoutGlobalScopes()->whereKey($pass->id)->lockForUpdate()->value('status');

            if ($status !== DocumentStatus::DRAFT) {
                throw ValidationException::withMessages(['status' => __('accounts::note.only_a_draft_can_be_confirmed')]);
            }

            $narration = __('accounts::damage_pass.note_narration', [
                'no' => $pass->document_no,
                'month' => $pass->claim_month,
                'ref' => filled($pass->pass_ref) ? ' · '.$pass->pass_ref : '',
            ]);

            foreach ($pass->lines()->get() as $line) {
                // ⓘ আবার চালালে আগের নোট থাকলে দ্বিতীয়টা নয়
                if ($line->note_id !== null) {
                    continue;
                }

                $note = $this->notes->create([
                    'direction' => Note::CREDIT,
                    'party_kind' => Note::KIND_CUSTOMER,
                    'party_id' => (int) $line->customer_id,
                    'other_account_id' => (int) $claim->id,
                    'amount' => (string) $line->amount,
                    'tax_amount' => '0',
                    'trx_date' => $pass->trx_date->toDateString(),
                    'reason' => 'damage_claim',
                    'narration' => mb_substr(trim($narration.(filled($line->remark) ? ' · '.$line->remark : '')), 0, 500),
                ]);

                $note = $this->notes->confirm($note, signedOnItsList: true);

                $line->forceFill(['note_id' => $note->id, 'note_no' => $note->document_no])->save();
            }

            $pass->forceFill([
                'status' => DocumentStatus::CONFIRMED,
                'confirmed_by' => auth()->id(),
                'confirmed_at' => Carbon::now(),
            ])->save();

            return $pass->refresh();
        }));
    }

    /**
     * বাতিল — কেবল খসড়া। ⛔ পোস্ট হওয়া তালিকার প্রতিটা নোট নিজের পাতায় উল্টো কাগজে ফেরে (সাধারণ নোটের একই নিয়ম),
     * তাই এখানে একসাথে উল্টানো নেই।
     */
    public function cancel(DamagePass $pass, string $reason): DamagePass
    {
        if ($pass->isCancelled()) {
            return $pass;
        }

        if (! $pass->isDraft()) {
            throw ValidationException::withMessages(['cancel_reason' => __('accounts::damage_pass.posted_goes_back_by_its_notes')]);
        }

        return DB::transaction(function () use ($pass, $reason) {
            $status = (string) DamagePass::query()->withoutGlobalScopes()->whereKey($pass->id)->lockForUpdate()->value('status');

            if ($status !== DocumentStatus::DRAFT) {
                throw ValidationException::withMessages(['cancel_reason' => __('accounts::damage_pass.posted_goes_back_by_its_notes')]);
            }

            $pass->forceFill([
                'status' => DocumentStatus::CANCELLED,
                'cancel_reason' => $reason,
                'cancelled_by' => auth()->id(),
                'cancelled_at' => Carbon::now(),
            ])->save();

            return $pass->refresh();
        });
    }

    /**
     * ⓘ ১১৫১ ড্যামেজ দাবি — নোটের "অন্য খাত"; না থাকলে কোম্পানির ছকে খাতটা নেই, পোস্ট নয়।
     */
    public function claimAccount(): Account
    {
        $account = Account::query()->postable()->where('code', StandardChart::DAMAGE_CLAIM)->first();

        if (! $account instanceof Account) {
            throw ValidationException::withMessages(['lines' => __('accounts::damage_pass.no_claim_account', ['code' => StandardChart::DAMAGE_CLAIM])]);
        }

        return $account;
    }

    /** ⓘ গ্রাহকের কোড → id, এই কোম্পানির (Excel থেকে আনা) */
    public function customerByCode(string $code): ?int
    {
        $code = trim($code);

        if ($code === '' || ! Schema::hasTable('customers')) {
            return null;
        }

        $id = DB::table('customers')->where('company_id', CompanyContext::id())->where('code', $code)
            ->when(Schema::hasColumn('customers', 'deleted_at'), fn ($q) => $q->whereNull('deleted_at'))
            ->value('id');

        return $id === null ? null : (int) $id;
    }

    /** ⓘ পণ্যের কোড → id, এই কোম্পানির (Excel থেকে আনা; ঘর খালি হলে পণ্য নেই) */
    public function productByCode(string $code): ?int
    {
        $code = trim($code);

        if ($code === '' || ! Schema::hasTable('inv_products')) {
            return null;
        }

        $id = DB::table('inv_products')->where('company_id', CompanyContext::id())->where('code', $code)
            ->when(Schema::hasColumn('inv_products', 'deleted_at'), fn ($q) => $q->whereNull('deleted_at'))
            ->value('id');

        return $id === null ? null : (int) $id;
    }

    /**
     * ⛔ একই পাস দুবার নয় — একই মাস, একই পাস নম্বর, একই পার্টি, একই পণ্য আর একই টাকা আগে কোনো চালু তালিকায় থাকলে তার নম্বর।
     *
     * ⓘ পুরো পাস নম্বর আটকানো হয় না: লম্বা পাস দুই তালিকায় ভাগ করা যায়। বাতিল তালিকা, আর যে সারির নোট উল্টানো হয়েছে, গোনা হয় না —
     * নইলে ভুল শুধরে আবার তোলা যেত না। পাস নম্বর না লিখলে মেলানোর কিছু নেই। ⓘ শাখার দেয়াল পেরিয়ে দেখা হয়: পাস কোম্পানির।
     */
    public function passedBefore(string $month, string $ref, int $customerId, ?int $productId, string $amount): ?string
    {
        $ref = trim($ref);

        if ($ref === '' || $customerId === 0) {
            return null;
        }

        $lists = DamagePass::acrossBranches()->withoutGlobalScope(DamagePass::DEALER_WALL)
            ->where('claim_month', trim($month))
            ->where('pass_ref', $ref)
            ->where('status', '!=', DocumentStatus::CANCELLED)
            ->pluck('document_no', 'id');

        if ($lists->isEmpty()) {
            return null;
        }

        $lines = DamagePassLine::acrossDealers()
            ->whereIn('damage_pass_id', $lists->keys())
            ->where('customer_id', $customerId)
            ->where('amount', $amount)
            ->when($productId === null, fn ($q) => $q->whereNull('product_id'), fn ($q) => $q->where('product_id', $productId))
            ->get(['damage_pass_id', 'note_id']);

        $reversed = Note::acrossBranches()
            ->whereIn('id', $lines->pluck('note_id')->filter())
            ->where('status', DocumentStatus::CANCELLED)
            ->pluck('id')->map(fn ($id) => (int) $id)->all();

        $live = $lines->first(fn (DamagePassLine $l) => $l->note_id === null || ! in_array((int) $l->note_id, $reversed, true));

        return $live === null ? null : (string) $lists[$live->damage_pass_id];
    }

    /**
     * ⓘ লেখা অঙ্ক → সাধারণ দশমিক: বাংলা অঙ্ক, কমা আর ৳ চলে; "1e5", ঋণাত্মক বা ঘরের চেয়ে বড় হলে null।
     * ⛔ `is_numeric()` নয় — সে "1e5" মানে, আর bcmath সেটায় থেমে যায়।
     */
    public static function figure(string $value, int $scale): ?string
    {
        $value = strtr(trim($value), ['০' => '0', '১' => '1', '২' => '2', '৩' => '3', '৪' => '4', '৫' => '5', '৬' => '6', '৭' => '7', '৮' => '8', '৯' => '9']);
        $value = str_replace([',', '৳', ' '], '', $value);

        if (preg_match('/^\d{1,12}(\.\d+)?$/', $value) !== 1) {
            return null;
        }

        return bcadd($value, '0.'.str_repeat('0', $scale).'5', $scale);
    }

    public function month(string $value): string
    {
        $value = trim($value);

        if (preg_match('/^(\d{4})-(0[1-9]|1[0-2])$/', $value) !== 1) {
            throw ValidationException::withMessages(['claim_month' => __('accounts::damage_pass.bad_month')]);
        }

        return $value;
    }

    private function assertOn(): void
    {
        if (! $this->isOn()) {
            throw ValidationException::withMessages(['claim_month' => __('accounts::damage_pass.switched_off')]);
        }
    }

    /** @param  list<array{customer_id: int, product_id: ?int, qty: ?string, amount: string, remark: ?string}>  $lines */
    private function assertNotPassedBefore(string $month, string $ref, array $lines): void
    {
        $errors = [];

        foreach ($lines as $line) {
            $no = $this->passedBefore($month, $ref, $line['customer_id'], $line['product_id'], $line['amount']);

            if ($no !== null) {
                $errors[] = __('accounts::damage_pass.passed_before', ['no' => $no, 'ref' => trim($ref), 'amount' => $line['amount']]);
            }
        }

        if ($errors !== []) {
            throw ValidationException::withMessages(['pass_ref' => array_values(array_unique($errors))]);
        }
    }

    /**
     * ⓘ খালি সারি বাদ; বাকি প্রতিটা সারি পুরো ঠিক থাকতে হবে — পার্টি এই কোম্পানির গ্রাহক, টাকা শূন্যের বেশি।
     *
     * @param  array<int|string, mixed>  $lines
     * @return list<array{customer_id: int, product_id: ?int, qty: ?string, amount: string, remark: ?string}>
     */
    private function cleanLines(array $lines, int $already = 0): array
    {
        $accounts = app(NoteAccounts::class);
        $products = $this->knownProducts($lines);
        $clean = [];
        $errors = [];

        foreach (array_values($lines) as $i => $line) {
            if (! is_array($line)) {
                continue;
            }

            $customer = (int) ($line['customer_id'] ?? 0);
            $amount = trim((string) ($line['amount'] ?? ''));
            $product = (int) ($line['product_id'] ?? 0);
            $qty = trim((string) ($line['qty'] ?? ''));
            $remark = trim((string) ($line['remark'] ?? ''));

            if ($customer === 0 && $amount === '' && $product === 0 && $qty === '' && $remark === '') {
                continue;
            }

            $row = $i + 1;
            $money = self::figure($amount, 2);
            $count = $qty === '' ? null : self::figure($qty, 4);

            if ($customer === 0 || ! $accounts->kindMatches(Note::KIND_CUSTOMER, $customer)) {
                $errors["lines.{$i}.customer_id"] = __('accounts::damage_pass.line_party', ['row' => $row]);
            }

            if ($money === null || bccomp($money, '0', 2) <= 0) {
                $errors["lines.{$i}.amount"] = __('accounts::damage_pass.line_amount', ['row' => $row]);
            }

            if ($product !== 0 && ! in_array($product, $products, true)) {
                $errors["lines.{$i}.product_id"] = __('accounts::damage_pass.line_product', ['row' => $row]);
            }

            if ($qty !== '' && $count === null) {
                $errors["lines.{$i}.qty"] = __('accounts::damage_pass.line_qty', ['row' => $row]);
            }

            $clean[] = [
                'customer_id' => $customer,
                'product_id' => $product === 0 ? null : $product,
                'qty' => $count,
                'amount' => $money ?? '0',
                'remark' => $remark === '' ? null : mb_substr($remark, 0, 255),
            ];
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        if ($clean === [] && $already === 0) {
            throw ValidationException::withMessages(['lines' => __('accounts::damage_pass.no_lines')]);
        }

        if ($already + count($clean) > self::MAX_LINES) {
            throw ValidationException::withMessages(['lines' => __('accounts::damage_pass.too_many', ['max' => self::MAX_LINES])]);
        }

        return $clean;
    }

    /**
     * @param  array<int|string, mixed>  $lines
     * @return list<int>
     */
    private function knownProducts(array $lines): array
    {
        $ids = array_values(array_filter(array_map(fn ($l) => is_array($l) ? (int) ($l['product_id'] ?? 0) : 0, $lines)));

        if ($ids === [] || ! Schema::hasTable('inv_products')) {
            return [];
        }

        return DB::table('inv_products')->where('company_id', CompanyContext::id())->whereIn('id', $ids)
            ->pluck('id')->map(fn ($id) => (int) $id)->all();
    }

    /**
     * @param  list<array{customer_id: int, product_id: ?int, qty: ?string, amount: string, remark: ?string}>  $lines
     */
    private function writeLines(DamagePass $pass, array $lines, int $after = 0): void
    {
        foreach ($lines as $n => $line) {
            DamagePassLine::query()->create([
                'company_id' => $pass->company_id,
                'damage_pass_id' => $pass->id,
                'line_no' => $after + $n + 1,
                ...$line,
            ]);
        }

        $pass->forceFill([
            'line_count' => $pass->lines()->count(),
            'total' => (string) $pass->lines()->sum('amount'),
        ])->save();
    }
}
