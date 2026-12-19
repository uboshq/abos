<?php

declare(strict_types=1);

namespace App\Modules\Supplier\Services;

use App\Core\Engines\NumberSeries\NumberSeriesEngine;
use App\Core\Services\DuplicateGuard;
use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Core\Support\DocumentStatus;
use App\Models\IssuedNumber;
use App\Modules\Accounts\Services\OpeningBalanceService;
use App\Modules\MasterData\Models\PartyType;
use App\Modules\Supplier\Models\Supplier;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * সরবরাহকারী তৈরি ও সম্পাদনা।
 *
 * CustomerService-এর গঠন হুবহু এক, আর সেটা ইচ্ছাকৃত: দুইটা মডিউল একই
 * নিয়মে চললে একটা শিখলে অন্যটা চেনা যায়। কিন্তু কোড ভাগ করা হয়নি —
 * পক্ষ দুইটা ভিন্ন দিকে যায় (পাওনা বনাম দেনা), আর একটা শেয়ার্ড
 * "PartyService" বানালে প্রতিটা পদ্ধতিতে "গ্রাহক না সরবরাহকারী" শর্ত
 * বসত, আর তিন মডিউল পরে ওটা আর পড়ার মতো থাকত না (সেকশন ১৯.৮)।
 */
final class SupplierService
{
    public function __construct(
        private readonly NumberSeriesEngine $numbers,
        private readonly SettingsService $settings,
        private readonly OpeningBalanceService $openings,
    ) {}

    /**
     * ⛔ শুরুর দেনা কোন ঘরে — পরিবহনকারী ২১১৬, হাম্মালি ঠিকাদার ২১১৭, বাকিরা ২১১১ (Supplier নিরীক্ষা, ১৩ অক্টোবর ২০২৬;
     * [[ATransportersOpeningLandedInTradePayablesTest]])। ⓘ ভাড়া আর মজুরির পরের দাখিলা ওই ঘরেই বসে ([[CarrierAndLabourLedger]]);
     * শুরুর দেনা ২১১১-এ গেলে পরিবহনের খতিয়ানে শুরুর বাকি শূন্য দেখাত আর মালের দেনায় ভাড়ার টাকা মিশত।
     */
    public static function openingAccountFor(int|string|null $partyTypeId): string
    {
        $code = $partyTypeId === null || $partyTypeId === '' ? null : PartyType::query()->whereKey($partyTypeId)->value('code');

        return match ($code) {
            'TRANSPORT' => \App\Modules\Accounts\Services\StandardChart::TRANSPORT_PAYABLE,
            'LABOUR' => \App\Modules\Accounts\Services\StandardChart::LABOUR_PAYABLE,
            default => \App\Modules\Accounts\Services\StandardChart::PAYABLE,
        };
    }

    /** নম্বরের সিরিজ — সেবাদাতা SPD, পণ্যের সরবরাহকারী SUP (মালিক, ২ অক্টোবর ২০২৬) */
    public static function seriesFor(int|string|null $partyTypeId): string
    {
        if ($partyTypeId === null || $partyTypeId === '') {
            return 'SUP';
        }

        $code = PartyType::query()->whereKey($partyTypeId)->value('code');

        // ⓘ the series by the goods kinds only, not by edition - a Managio shop's direct suppliers keep the SPD series they already have
        return $code !== null && ! in_array($code, [Supplier::VENDOR_CODE, Supplier::MANUFACTURER_CODE], true) ? 'SPD' : 'SUP';
    }

    /**
     * @param  array<string, mixed>  $data
     */
    /** ⓘ শুরুর দেনা বসানোর চাবি — ছাঁচে কেবল হিসাবরক্ষকের ([[assertMayOpenABalance()]]); গ্রাহকের `customer.opening_balance`-এর জোড়া */
    public const OPENING_KEY = 'supplier.opening_balance';

    /**
     * ⛔ উৎসে কর বা ভ্যাটের হার হাতে বদলালে কারণ লাগে, আর নিরীক্ষায় থাকে আগে-পরে-কারণ (নকশা #২৫; fe, ২১ অক্টোবর ২০২৬)।
     * ⓘ হার বদলালে পরের প্রতিটা পরিশোধে কাটা বদলায় — সরকারের পাওনা কম বা বেশি কাটার দায় যাঁর, নাম আর কারণ তাঁর।
     *
     * @param  array<string, mixed>  $data
     */
    private function assertRateChangeHasAReason(Supplier $supplier, array &$data): void
    {
        $changed = [];
        foreach (['ait_rate', 'vds_rate'] as $field) {
            if (! array_key_exists($field, $data)) {
                continue;
            }
            $was = $supplier->{$field} === null ? null : bcadd((string) $supplier->{$field}, '0', 4);
            $now = blank($data[$field]) ? null : bcadd((string) $data[$field], '0', 4);
            if ($was !== $now) {
                $changed[] = $field.': '.($was ?? '—').' → '.($now ?? '—');
            }
        }

        $reason = trim((string) ($data['rate_reason'] ?? ''));
        unset($data['rate_reason']);

        if ($changed === []) {
            return;
        }

        if ($reason === '') {
            throw ValidationException::withMessages(['rate_reason' => __('supplier::validation.rate_needs_reason')]);
        }

        app(\App\Core\Engines\Audit\AuditEngine::class)->recordAction($supplier, 'withholding_rate', implode('; ', $changed).' — '.$reason);
    }

    /**
     * ⛔ বাকির সীমা ঢিলা করা সইয়ে — মালিক, ১৮ নভেম্বর ২০২৬ (সরবরাহকারীর বাকির দেয়াল, [[SupplierCreditWall]])।
     *
     * ⓘ ঢিলা মানে দেয়াল নরম হয়: চলতি সীমা থাকা অবস্থায় (০-এর বেশি) সেটা বাড়ানো, বা ০/ফাঁকা করে দেয়ালই তুলে দেওয়া। ফর্মে এটা
     * চলে কেবল মালিকের, আর কেবল সই-বন্ধ কোম্পানিতে (UB-র মতো); বাকি সবার জন্য পথ "সীমা বাড়ানোর অনুরোধ" ([[SupplierLimitRequests]])।
     * ⓘ কমানো, বা সীমাহীন থেকে প্রথম সীমা বসানো — দেয়াল শক্ত হয়, তাই আগের মতো সরাসরি।
     *
     * @param  array<string, mixed>  $data
     */
    private function assertLimitChangeIsAllowed(Supplier $supplier, array $data): void
    {
        if (! array_key_exists('credit_limit', $data)) {
            return;
        }

        $was = bcadd((string) ($supplier->credit_limit ?? '0') ?: '0', '0', 4);
        $now = blank($data['credit_limit']) ? '0.0000' : bcadd((string) $data['credit_limit'], '0', 4);

        if (bccomp($was, '0', 4) <= 0 || bccomp($now, $was, 4) === 0) {
            return;
        }

        // ⓘ কমানো (০-এর উপরে) — দেয়াল শক্ত হয়, সরাসরি চলে
        if (bccomp($now, '0', 4) > 0 && bccomp($now, $was, 4) < 0) {
            return;
        }

        $user = auth()->user();

        if ($user instanceof \App\Models\User && ! app(SupplierLimitRequests::class)->flowOn()
            && app(\App\Core\Services\Ownership::class)->isOwnerIn($user, (int) $supplier->company_id)) {
            return;
        }

        throw ValidationException::withMessages(['credit_limit' => __('supplier::credit_request.use_the_request')]);
    }

    public function create(array $data): Supplier
    {
        unset($data['rate_reason']);
        $this->assertMayOpenABalance($data);
        $this->assertBanglaNameIfRequired($data);
        $this->assertBinIfRequired($data);
        $this->assertNotADuplicate($data);

        return DB::transaction(function () use ($data) {
            // কোড না দিলে সিরিজ থেকে — নম্বর ইস্যু ট্রানজেকশনের ভেতরে,
            // নাহলে সেভ ব্যর্থ হলেও কোডটা খরচ হয়ে যেত
            $givenCode = filled($data['code'] ?? null);

            /*
             * ⭐ সেবাদাতার নিজের সিরিজ — মালিক, ২ অক্টোবর ২০২৬: *"suppliyer iD - SUP001, সেবাদাতা - ID= SPD-001"*।
             * ⓘ ধরন দেখে, তালিকার একই নিয়মে ([[Supplier::scopeOnlyServiceProviders()]]): ধরন বসানো আর সেটা পণ্যের
             * সরবরাহকারী (VENDOR) নয় → সেবাদাতা; ধরন ফাঁকা হলে সরবরাহকারী।
             */
            $data['code'] = $givenCode ? trim((string) $data['code']) : $this->numbers->next(self::seriesFor($data['party_type_id'] ?? null));

            /*
             * ⛔ সিরিজের নম্বর হাতে লেখা কোনো কোডে আগেই বসে থাকলে পরেরটা — আগে "কোড দখলে" বলে পুরো লেনদেন ফিরত, তার সাথে
             * সিরিজের গুনতিও; পরের বার আবার একই নম্বর, আবার ব্যর্থ — হাতে সিরিজ না বদলানো পর্যন্ত কোনো সরবরাহকারীই বানানো
             * যেত না (Supplier নিরীক্ষা, ১৩ অক্টোবর ২০২৬; [[ATypedCodeBlockedEveryNewSupplierTest]])। ⓘ পার হওয়া নম্বর খরচ হয়ে
             * থাকে — নম্বর-রেজিস্টারে উৎসহীন, যেমন ব্যর্থ কাগজের নম্বর থাকে।
             */
            for ($tries = 0; ! $givenCode && $tries < 1000 && $this->codeTaken($data['code']); $tries++) {
                $data['code'] = $this->numbers->next(self::seriesFor($data['party_type_id'] ?? null));
            }

            $this->assertCodeIsFree($data['code']);

            $supplier = Supplier::create([
                ...$data,
                /*
                 * ⭐ ফর্মের "সব শাখা (কেন্দ্রীয়)" পাঠায় খালি — সেটা সত্যিই খালি থাকে, চলতি শাখায় বসে না (মালিক, ৮ নভেম্বর ২০২৬)।
                 * ⓘ ঘরটা একেবারেই না পাঠালে (ইমপোর্ট) আগের মতো চলতি শাখা। ⛔ আগে `??` দুইটাকে এক করত — "সব শাখা" বাছলেও শাখা ২৬।
                 */
                'branch_id' => array_key_exists('branch_id', $data) ? $data['branch_id'] : CompanyContext::branchId(),
                'status' => DocumentStatus::CONFIRMED,
                // ডাটাবেজে ডিফল্ট true আছে, তবু এখানে বসানো: ডিফল্টটা
                // শুধু সারিতে বসে, ফেরত দেওয়া মডেলে নয়
                'is_active' => $data['is_active'] ?? true,
                'created_by' => auth()->id(),
            ]);

            // ইস্যু করা কোডটা কোন সরবরাহকারীতে বসল — "SUP-০০০৭ কার"
            if (! $givenCode) {
                IssuedNumber::query()
                    ->where('document_no', $supplier->code)
                    ->whereNull('source_id')
                    ->update([
                        'source_type' => Supplier::drillSourceType(),
                        'source_id' => $supplier->id,
                    ]);
            }

            /*
             * খোলা ব্যালেন্স খাতায়ও যায়, শুধু সারিতে নয়।
             *
             * না গেলে সরবরাহকারীর পাতায় "প্রদেয় ১,২৫,০০০" দেখাত অথচ
             * প্রদেয় তালিকায় তার নাম থাকত না — ওই রিপোর্ট লেজার থেকে
             * গোনে। ট্রায়াল ব্যালেন্সেও অঙ্কটা কোথাও থাকত না।
             *
             * ট্রানজেকশনের ভেতরে: দাখিলা বসাতে না পারলে সরবরাহকারীও
             * তৈরি হবে না, নাহলে অর্ধেক কাজ হয়ে থাকত।
             */
            $this->openings->forPayable(
                Supplier::drillSourceType(),
                $supplier->id,
                $supplier->code,
                (string) $supplier->opening_balance,
                $supplier->opening_date,
                // ⭐ সরবরাহকারীর নিজের শাখায়, ঢোকানো মানুষের শাখায় নয় (অডিট ⓘ১৭)
                branchId: $supplier->branch_id === null ? null : (int) $supplier->branch_id,
                account: self::openingAccountFor($supplier->party_type_id),
            );

            return $supplier;
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(Supplier $supplier, array $data): Supplier
    {
        $this->assertRateChangeHasAReason($supplier, $data);
        $this->assertLimitChangeIsAllowed($supplier, $data);
        $this->assertBanglaNameIfRequired($data, $supplier);
        $this->assertBinIfRequired($data, $supplier);
        $this->assertNotADuplicate($data, $supplier->id);

        /*
         * ⛔ চালু/বন্ধ সম্পাদনার পথে নয় — বন্ধ করার চাবি (`supplier.delete`) ছাড়া `is_active=0` পাঠিয়ে সরবরাহকারী বন্ধ বা
         * আবার চালু করা যেত, বোতাম আর তার অনুমতি দুটোই এড়িয়ে (Supplier নিরীক্ষা, ১৩ অক্টোবর ২০২৬;
         * [[ASupplierSwitchedOffThroughTheEditFormTest]])। গ্রাহকের দিকের জোড়া: [[CustomerService::assertMayChangeActive()]]।
         */
        if (array_key_exists('is_active', $data) && $data['is_active'] !== null
            && (bool) $data['is_active'] !== (bool) $supplier->is_active
            && auth()->user() !== null && ! auth()->user()->can('supplier.delete')) {
            throw ValidationException::withMessages(['is_active' => __('supplier::validation.active_needs_delete_key')]);
        }

        /*
         * ⛔ শাখায় সীমিত মানুষ শাখা মুছে সরবরাহকারীকে কোম্পানি-স্তরে তোলেন না — শাখার নিয়ম খালি মানে চলে না, আর শাখাহীন
         * সারি সবার নাগালে (Supplier নিরীক্ষা, ১৩ অক্টোবর ২০২৬; [[ABranchClerkMadeASupplierCompanyWideTest]])।
         * ⓘ গ্রাহকের জোড়া: [[CustomerService::assertStaysInReach()]]।
         */
        if (array_key_exists('branch_id', $data) && $data['branch_id'] === null && $supplier->branch_id !== null
            && auth()->user() !== null
            && app(\App\Core\Services\DataScope::class)->isLimited(auth()->user(), \App\Models\UserDataScope::BRANCH)) {
            throw ValidationException::withMessages(['branch_id' => __('validation.branch_out_of_reach')]);
        }

        // ⛔ মুছে দেওয়া কোড মানে "যেমন ছিল" — খালি ঘর null হয়ে `NOT NULL` কোডে ৫০০ দিত (Supplier নিরীক্ষা, ১৩ অক্টোবর ২০২৬;
        // [[ABlankBoxBrokeTheSupplierFormTest]])
        if (array_key_exists('code', $data) && trim((string) $data['code']) === '') {
            unset($data['code']);
        }

        if (isset($data['code']) && trim((string) $data['code']) !== $supplier->code) {
            $this->assertCodeIsFree(trim((string) $data['code']), $supplier->id);
        }

        // খোলা ব্যালেন্স সম্পাদনায় বদলায় না — গ্রাহকের ক্ষেত্রেও একই
        // নিয়ম, একই কারণে: লেজার আর এই সংখ্যা দুই রকম বললে কোনটা সত্যি
        // তা বলার উপায় থাকে না। বদলাতে জাবেদা ভাউচার।
        unset($data['opening_balance'], $data['opening_date']);

        $supplier->update($data);

        return $supplier->fresh();
    }

    /**
     * নিষ্ক্রিয় করা — মোছা নয় (নিয়ম ৫)।
     *
     * বকেয়া থাকা অবস্থায়ও নিষ্ক্রিয় করা যায়, গ্রাহকের মতোই: সরবরাহকারীর
     * সাথে সম্পর্ক শেষ হলেও পুরনো দেনা থেকে যায়, আর সেটা শোধ করতে হবে।
     * আটকে দিলে ব্যবহারকারী বাধ্য হত একটা ভুয়া ভাউচার দিয়ে হিসাবটা
     * শূন্য করতে — যা আসল সমস্যাটা লুকিয়ে ফেলত।
     */
    public function deactivate(Supplier $supplier): Supplier
    {
        $supplier->refresh()->forceFill(['is_active' => false])->save();

        return $supplier->fresh();
    }

    public function activate(Supplier $supplier): Supplier
    {
        $supplier->refresh()->forceFill(['is_active' => true])->save();

        return $supplier->fresh();
    }

    /**
     * সেভ না করে দেখা — সারিটা গ্রহণযোগ্য কি না।
     *
     * ইমপোর্টের যাচাই-পর্দার জন্য। ওখানে একই নিয়মগুলো আলাদা করে লিখলে
     * একদিন একটা বদলে যেত আর অন্যটা পুরনো থেকে যেত — তখন পর্দায় সারিটা
     * সবুজ দেখাত, আর বসানোর সময় ব্যর্থ হত।
     *
     * @param  array<string, mixed>  $data
     *
     * @throws ValidationException
     */
    public function assertImportable(array $data): void
    {
        $this->assertBanglaNameIfRequired($data);
        $this->assertBinIfRequired($data);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function assertBanglaNameIfRequired(array $data, ?Supplier $existing = null): void
    {
        if (! $this->settings->enabled('supplier.require_bn_name')) {
            return;
        }

        $value = $data['name_bn'] ?? $existing?->name_bn;

        if (blank($value)) {
            throw ValidationException::withMessages([
                'name_bn' => __('supplier::validation.bn_name_required'),
            ]);
        }
    }

    /**
     * BIN বাধ্যতামূলক কি না।
     *
     * সুইচ, কারণ সব সরবরাহকারীর BIN থাকে না — গ্রামের একটা দোকান
     * থেকেও মাল আসে। কিন্তু যে প্রতিষ্ঠান নিয়মিত উৎসে ভ্যাট কাটে,
     * তাদের কাছে BIN ছাড়া সরবরাহকারী মানে বিলের সময় আটকে যাওয়া।
     *
     * @param  array<string, mixed>  $data
     */
    /**
     * ⛔ শুরুর দেনা খাতায় বসানো টাকার কাজ — নিজের চাবি (অডিট ⛔১২, ৬ অক্টোবর ২০২৬)।
     *
     * ⓘ আগে সরবরাহকারী বানানোর চাবিতেই (ডিফল্টে ম্যানেজার) যেকোনো অঙ্কের দেনা বসত — মালিকের মূলধন ডেবিট, দেনা
     * ক্রেডিট — আর তারপর সেটা পরিশোধও করা যেত। গ্রাহকের দিকে আগে থেকেই চাবি ছিল ([[CustomerService::assertMayOpenABalance()]]);
     * এটা তার জোড়া। ⭐ পাহারা সার্ভিসে — ফর্ম, ইমপোর্ট ([[SupplierImporter]]) আর যেকোনো নতুন পথ এখান দিয়ে যায়।
     * ⓘ শূন্য বা ফাঁকা অঙ্কে চাবি লাগে না; মানুষ ছাড়া পথ (সিডার, কমান্ড) আগের মতো। ⛔ চুপচাপ শূন্য করা হয় না — কারণসহ ফেরত।
     *
     * @param  array<string, mixed>  $data
     */
    private function assertMayOpenABalance(array $data): void
    {
        $amount = trim((string) ($data['opening_balance'] ?? ''));

        if ($amount === '' || ! is_numeric($amount) || bccomp($amount, '0', 4) === 0) {
            return;
        }

        $user = auth()->user();

        if ($user === null || $user->can(self::OPENING_KEY)) {
            return;
        }

        throw ValidationException::withMessages([
            'opening_balance' => __('supplier::validation.opening_needs_key'),
        ]);
    }

    private function assertBinIfRequired(array $data, ?Supplier $existing = null): void
    {
        if (! $this->settings->enabled('supplier.require_bin')) {
            return;
        }

        $value = $data['bin'] ?? $existing?->bin;

        if (blank($value)) {
            throw ValidationException::withMessages([
                'bin' => __('supplier::validation.bin_required'),
            ]);
        }
    }

    /**
     * এই সরবরাহকারী কি আগে থেকেই খাতায় আছেন।
     *
     * গ্রাহকের মতোই নিয়ম, আর কারণও এক: এক পক্ষের দুইটা সারি হলে দেনা
     * দুই ভাগ হয়ে যায়, আর কেউ জানে না মোট কত দিতে হবে।
     *
     * সরবরাহকারীতে ফোন দুই ঘরে থাকতে পারে — প্রতিষ্ঠানের নম্বর, আর
     * যোগাযোগের মানুষের নম্বর। দুইটাই দেখা হয়, কারণ ছোট সরবরাহকারীর
     * বেলায় ওই দুইটা প্রায়ই একই নম্বর।
     *
     * গ্রাহকের মতোই `$data` রেফারেন্সে — `allow_duplicate` একটা সিদ্ধান্তের
     * ঘর, সরবরাহকারীর কোনো কলাম নয়, তাই যাচাইয়ের পরেই মুছে ফেলা হয়।
     *
     * @param  array<string, mixed>  $data
     */
    private function assertNotADuplicate(array &$data, ?int $exceptId = null): void
    {
        $guard = app(DuplicateGuard::class);

        $allowed = (bool) ($data['allow_duplicate'] ?? false);
        unset($data['allow_duplicate']);

        $guard->assertPhoneIsFree(
            Supplier::class,
            ['phone', 'contact_phone'],
            $data['phone'] ?? null,
            $exceptId,
        );

        if ($allowed) {
            return;
        }

        $matches = $guard->nameMatches(
            Supplier::class,
            ['name_en', 'name_bn'],
            $data['name_en'] ?? null,
            $exceptId,
        );

        if ($matches->isNotEmpty()) {
            throw ValidationException::withMessages([
                'name_en' => __('core.duplicate.name_matches').' '.__('core.duplicate.confirm_hint'),
            ]);
        }
    }

    private function codeTaken(string $code, ?int $exceptId = null): bool
    {
        return Supplier::query()
            ->where('code', $code)
            ->when($exceptId, fn ($q, $id) => $q->whereKeyNot($id))
            // মুছে ফেলা সরবরাহকারীর কোডও ধরা হয়: soft delete মানে সারিটা
            // আছে, আর unique ইনডেক্সও সেটা দেখে
            ->withTrashed()
            ->exists();
    }

    private function assertCodeIsFree(string $code, ?int $exceptId = null): void
    {
        if ($this->codeTaken($code, $exceptId)) {
            throw ValidationException::withMessages([
                'code' => __('supplier::validation.code_taken', ['code' => $code]),
            ]);
        }
    }
}
