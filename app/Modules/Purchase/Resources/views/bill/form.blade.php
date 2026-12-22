{{--
    ক্রয় বিল।

    চালান ধরে খোলা হলে লাইনগুলো আগে থেকে ভরা — যতটুকুর বিল এখনো হয়নি ঠিক
    ততটুকু নিয়ে, আর চালানের দরেই। সরবরাহকারী অন্য দর পাঠালে হাতে বদলানো
    যায়, আর তখন পার্থক্যটা আলাদা খাতে গিয়ে বসে।
--}}
@php
    $isNew = ! $bill->exists;

    /*
     * তিনটা অবস্থা: চালান ধরে, আদেশ ধরে, নয়তো ফাঁকা/সংরক্ষিত।
     *
     * ⭐ দুই ক্ষেত্রেই প্রশ্নটা একটাই — **আর কতটার বিল বাকি** — শুধু
     * উত্তরটা দুই জায়গা থেকে আসে: চালানে `unbilledQty()`, আদেশে
     * `pendingBillQty()`।
     *
     * ── ⛔ এখানে আগে যা লেখা ছিল, আর কেন সেটা ভুল ─────────────────
     * লেখা ছিল: *"আদেশ ধরে এলে 'আর কত আসা বাকি' (pendingQty) নেওয়া হয়…
     * কারণ আদেশে মাল এখনো আসেইনি"*।
     *
     * ⚠️ যুক্তিটা **মালের** কথা বলে, অথচ যে ঘরটা ভরা হচ্ছে সেটা
     * **বিলের পরিমাণ**। ⛔ ফলে ১০০-র আদেশে ৬০ বিল হওয়ার পরেও পর্দা
     * খুললে ঘরে **১০০ বসানো** থাকত — আর সেটা জমা দিলে নিয়ম ফিরিয়ে দিত।
     *
     * ⓘ নিচের বাছাইয়ের ঘরটায় (`$orderLines`) ঠিক এই ভুলটাই ছিল, আর
     * সেটা ব্রাউজারে হাতে গুনে ধরা পড়েছে। এটা তার যমজ — একই পাতায়,
     * পঞ্চাশ লাইন উপরে, আর **এটা বেশি বিপজ্জনক**: বাছাইয়ের ঘর ভুল
     * সংখ্যা *দেখায়*, আর এটা ভুল সংখ্যা *বসিয়ে রাখে*।
     */
    $seed = $isNew && $receipt
        ? $receipt->lines
            ->filter(fn ($l) => bccomp($l->unbilledQty(), '0', 4) > 0)
            ->map(fn ($l) => [
                'product_id' => (string) $l->product_id,
                'qty' => rtrim(rtrim($l->unbilledQty(), '0'), '.'),
                // ⛔ লেখা দর (ভ্যাটসহ) — চালানের জমা দর ভ্যাট বাদে; বিল নিজে একবারই আলাদা করে (PurchaseReceiptLine::typedRate())
                'rate' => $l->typedRate(),
                'discount' => '',
                'tax' => '',
                'link' => (string) $l->id,
            ])->values()->all()
        : ($isNew && $order
        ? $order->lines
            ->filter(fn ($l) => bccomp($l->pendingBillQty(), '0', 4) > 0)
            ->map(fn ($l) => [
                'product_id' => (string) $l->product_id,
                'qty' => rtrim(rtrim($l->pendingBillQty(), '0'), '.'),
                'rate' => (string) $l->rate,
                'discount' => '',
                'tax' => '',
                'link' => (string) $l->id,
            ])->values()->all()
        : $bill->lines->map(fn ($l) => [
            'product_id' => (string) $l->product_id,
            'qty' => (string) $l->qty,

            /*
             * ⛔ ফ্রি পরিমাণ সম্পাদনার ফর্মে ফিরে আসে — মালিকের অভিযোগ, ৩ অক্টোবর ২০২৬ (PBL-1014):
             * *"গোডাউনে মাল বুঝে নেবে তখন আর ফ্রিটা থাকতেছিল না"*।
             *
             * ⓘ আগে এই সারিতে `free_qty` ছিলই না। পর্দার ফ্রি ঘরটা (`show-free`) তাই খালি খুলত, আর
             * "সংরক্ষণ" চাপলেই সেবা খালি ঘরকে ০ পড়ত ([[CalculatesLineTotals::zeroOrMore()]]) — নিশ্চিত
             * বিলে পুরনো মাল উল্টে নতুন করে বসত **ফ্রি ছাড়া**, আর বসানোর পর্দায় ফ্রি আর আসত না। নীরবে।
             *
             * ⚠️ মূল এককে, কারণ উপরের `qty` আর `rate`-ও মূল এককে আর এখানে কোনো `unit_id` বসে না —
             * "১ কার্টন ফ্রি" ফেরে "১২" হয়ে, তবে **১২ পিসই** থাকে, ১২ কার্টন নয়।
             * পাহারা: [[TheFreeGoodsVanishedWhenTheBillWasEditedTest]]।
             */
            'free_qty' => bccomp((string) $l->free_qty, '0', 4) > 0 ? (string) $l->free_qty : '',

            // ⓘ লটের তিনটা ঘরও একই কারণে — না ফিরলে লট ধরা পণ্যের বিল সম্পাদনায় "লট নম্বর লাগবে" বলে থামত
            'batch_no' => (string) ($l->batch_no ?? ''),
            'expiry_date' => $l->expiry_date?->toDateString() ?? '',
            'mrp' => $l->mrp === null ? '' : (string) $l->mrp,

            'rate' => (string) $l->rate,
            'discount' => (string) $l->discount,
            'tax' => (string) $l->tax,
            'link' => (string) ($l->purchase_receipt_line_id ?? $l->purchase_order_line_id ?? ''),

            /*
             * সংরক্ষিত লাইনে দামটা ফিরে আসে, কিন্তু anchor খালি —
             * markup ও margin জমা থাকে না, আর জমা রাখাও উচিত নয়
             * (একই জিনিস দুই জায়গায়)। খুলে দর বদলালে তাই দামটাই টেকে,
             * যেটা "দাম টাইপ করেছিলেন" ধরে নেওয়ারই সমান — আর সংরক্ষিত
             * একটা দামের ক্ষেত্রে ওটাই সঠিক অনুমান।
             */
            'sales_price' => $l->sales_price === null ? '' : (string) $l->sales_price,
            'markup' => '',
            'margin' => '',
            'anchor' => $l->sales_price === null ? '' : 'sales_price',
            // ⭐ the wholesale price comes back the same way - the price, its anchor the price itself
            'wholesale_price' => $l->wholesale_price === null ? '' : (string) $l->wholesale_price,
            'wmarkup' => '',
            'wmargin' => '',
            'wanchor' => $l->wholesale_price === null ? '' : 'wholesale_price',
        ])->all());

    $existing = old('lines', $seed);

    $receiptLines = ($receipt?->lines ?? collect())->mapWithKeys(fn ($l) => [
        $l->id => ($l->product?->code ?? '') . ' - ' . rtrim(rtrim($l->unbilledQty(), '0'), '.'),
    ]);

    /*
     * ── আদেশের সারিতে কত **বিল** বাকি, কত **মাল** বাকি নয় ────────────
     *
     * ⛔ ৫ সেপ্টেম্বর ২০২৬ পর্যন্ত এখানে `pendingQty()` ডাকা হত — আর ওটা
     * মাপে **কত মাল এখনো আসেনি**, `receivedQty()` দেখে। কিন্তু এই ঘরটা
     * ঠিক করে **কত বিল করা যাবে**, আর সে দুইটা এক প্রশ্ন নয়।
     *
     * ⚠️ ব্রাউজারে হাতে করে দেখা গেছে: ১০০-র আদেশে ৬০-এর বিল হওয়ার
     * পরেও ঘরটা লিখত **"PRD-0001 - 100"**, আর ১০০ পুরো বিল হয়ে যাওয়ার
     * পরেও **তাই**। ⓘ কারণ কোনো চালান হয়নি, তাই `receivedQty()` শূন্যই
     * থেকে গেছে।
     *
     * ⛔ ফল: পর্দা ডেকে বলত *"১০০ নাও"*, আর নিয়ম উত্তর দিত *"৪০-এর
     * বেশি নয়"* — **এক প্রশ্নের দুইটা উত্তর**, আর ব্যবহারকারী দুইটার
     * মাঝখানে। ⚠️ ঠিক ঐ আকৃতির ভুল আজ আরো তিনটা ধরা পড়েছে।
     *
     * ⭐ তাই এখন `pendingBillQty()` — যে সংখ্যাটা [[PurchaseBillService::
     * resolveOrderLine()]] সত্যিই মাপে। ⓘ আর যে সারির কিছুই বাকি নেই,
     * সে তালিকা থেকেই সরে যায়।
     *
     * ⓘ চালানের ঘরটা (`$receiptLines`) আগে থেকেই ঠিক ছিল — সে
     * `unbilledQty()` ডাকে, বিলের মাপকাঠিই।
     */
    $orderLines = ($order?->lines ?? collect())
        ->filter(fn ($l) => bccomp($l->pendingBillQty(), '0', 4) > 0)
        ->mapWithKeys(fn ($l) => [
            $l->id => ($l->product?->code ?? '') . ' - ' . rtrim(rtrim($l->pendingBillQty(), '0'), '.'),
        ]);

    /*
     * সারিটা কার সাথে জোড়া — চালান, আদেশ, নাকি কিছুই না।
     *
     * সম্পাদনার সময় বিলের নিজের সারি দেখে ঠিক করা হয়, কারণ তখন
     * $receipt ও $order দুইটাই খালি (ঠিকানায় কিছু নেই)।
     */
    $linkField = match (true) {
        $receiptLines->isNotEmpty() => 'purchase_receipt_line_id',
        $orderLines->isNotEmpty() => 'purchase_order_line_id',
        ! $isNew && $bill->lines->contains(fn ($l) => $l->purchase_order_line_id !== null) => 'purchase_order_line_id',
        ! $isNew && $bill->lines->contains(fn ($l) => $l->purchase_receipt_line_id !== null) => 'purchase_receipt_line_id',
        default => null,
    };
@endphp

<x-layouts.app :menu="$menu">
    <x-slot:title>{{ $isNew ? __('purchase::action.new_bill') : $bill->document_no }}</x-slot:title>

    <x-slot:header>
        <x-ui.page-header
            :title="$isNew ? __('purchase::action.new_bill') : $bill->document_no"
            :subtitle="__('purchase::message.bill_note')" />
    </x-slot:header>

    <form method="POST"
          action="{{ $isNew ? route('purchase.bill.store') : route('purchase.bill.update', $bill) }}"
          class="space-y-4">
        @csrf
        @unless ($isNew) @method('PUT') @endunless

        {{--
            আদেশটা চাওয়া হয়েছিল, কিন্তু ব্যবহার করা গেল না।

            আগে এই অবস্থায় ফর্মটা নীরবে খালি আসত — সরবরাহকারী নেই,
            লাইন নেই, কোনো ব্যাখ্যাও নেই। পর্দাটা ভাঙা লাগত, অথচ
            নিয়মটা ঠিকই কাজ করছিল: খসড়া আদেশের বিপরীতে বিল হয় না।
        --}}
        @isset($why)
            <div role="status"
                 class="rounded-(--radius-field) bg-(--color-badge-warning-bg) px-3 py-2 text-sm
                        text-(--color-badge-warning-ink)">
                {{ $why }}
            </div>
        @endisset

        {{--
            নিশ্চিত বিল সম্পাদনা — মালিকের সিদ্ধান্ত, ২৭ সেপ্টেম্বর ২০২৬।

            super admin নিশ্চিত বিলও বদলাতে পারেন, আর জমা দিলে পুরনো
            দাখিলা ও মাল উল্টে নতুনটা বসে। খসড়ার ফর্ম দেখতে হুবহু এক,
            তাই জমা দেওয়ার আগেই কথাটা বলে রাখা। খসড়ায় বার্তা নেই —
            সেখানে খাতায় কিছুই বসেনি।
        --}}
        @if (! $isNew && in_array($bill->status, \App\Core\Support\DocumentStatus::POSTED, true))
            <div role="status"
                 class="rounded-(--radius-field) bg-(--color-badge-warning-bg) px-3 py-2 text-sm
                        text-(--color-badge-warning-ink)">
                {{ __('purchase::message.bill_edit_reposts') }}
            </div>
        @endif
        @if ($errors->any())
            <div role="alert"
                 class="rounded-(--radius-field) bg-(--color-badge-danger-bg) px-3 py-2 text-sm
                        text-(--color-badge-danger-ink)">
                <ul class="list-inside list-disc">
                    @foreach ($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        <section data-boxed class="rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
            <div class="grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
                <x-ui.select name="supplier_id" :label="__('purchase::field.supplier')"
                             :options="$suppliers->mapWithKeys(fn ($s) => [$s->id => $s->name()])"
                             :selected="$receipt?->supplier_id ?? $order?->supplier_id ?? $bill->supplier_id"
                             placeholder="-" required />

{{--
                    ⛔ তারিখটা আজকের দিয়ে ভরে দেওয়া হয় না — ২১ সেপ্টেম্বর ২০২৬।

                    ── ⭐ মালিকের নির্দেশ ─────────────────────────────────
                    *"Received on, Billing date egulo faka thakbe, hate fill
                    korar por create hobe"*।

                    ── ⚠️ কেন কথাটা ন্যায্য ───────────────────────────────
                    কাগজটা আজকের নাও হতে পারে: সরবরাহকারীর বিল তিন দিন আগের,
                    মাল পরশু এসেছে। ⓘ ঘরটা আগে থেকে ভরা থাকলে মানুষ সেটা
                    **পড়েন না** — চোখ পরের ঘরে চলে যায়, আর আজকের তারিখেই
                    কাগজটা বসে যায়।

                    ⛔ ফল নীরব: খাতায় ভুল দিনে ভুক্তি, মাসের হিসাব মেলে না,
                    আর কেউ বলতে পারে না কেন। ⚠️ খালি ঘর জোর করে প্রশ্নটা
                    করায় — "কোন তারিখ?"

                    ⓘ `required` থেকে যায়, তাই খালি রেখে সংরক্ষণ করা যায় না।
                --}}
                <x-ui.field name="trx_date" type="date" :label="__('purchase::field.date')"
                            :value="old('trx_date', $bill->trx_date?->toDateString())"
                            required />

                <x-ui.field name="due_on" type="date" :label="__('purchase::field.due_on')"
                            :value="old('due_on', $bill->due_on?->toDateString())" />

                <x-ui.field name="supplier_bill_no" :label="__('purchase::field.supplier_bill_no')"
                            :value="old('supplier_bill_no', $bill->supplier_bill_no)" />

                <x-ui.field name="supplier_challan_no" :label="__('purchase::field.supplier_challan_no')"
                            :value="old('supplier_challan_no', $bill->supplier_challan_no)" />
            </div>

            {{-- ⭐ উৎসে কর্তন — টাকার অঙ্ক (হিসাব #১, ২০ অক্টোবর ২০২৬; [[WithheldTax]])। ⓘ Alpine নেই, সাধারণ ঘর। --}}
            <div class="mt-3 grid gap-3 sm:grid-cols-2" data-withheld>
                <x-ui.field name="ait_amount" type="number" step="0.01" min="0" inputmode="decimal" numeric
                            :label="__('purchase::field.ait_amount')"
                            :value="old('ait_amount', bccomp((string) ($bill->ait_amount ?? '0'), '0', 4) > 0 ? $bill->ait_amount : null)" />
                <x-ui.field name="vds_amount" type="number" step="0.01" min="0" inputmode="decimal" numeric
                            :label="__('purchase::field.vds_amount')"
                            :value="old('vds_amount', bccomp((string) ($bill->vds_amount ?? '0'), '0', 4) > 0 ? $bill->vds_amount : null)" />
                <p class="text-xs text-(--color-ink-muted) sm:col-span-2">{{ __('purchase::field.withheld_note') }}</p>
            </div>

            {{-- ⭐ অন্যান্য খরচ (ঘাট, টোল …) — ঐচ্ছিক; ভাড়ার মতোই মালের দামে বসে (নমুনা v6 গ, ২১ নভেম্বর ২০২৬) --}}
            <div class="mt-3 grid gap-3 sm:grid-cols-2" data-other-cost>
                <x-ui.field name="other_cost" type="number" step="0.01" min="0" inputmode="decimal" numeric
                            :label="__('purchase::field.other_cost')"
                            :value="old('other_cost', bccomp((string) ($bill->other_cost ?? '0'), '0', 4) > 0 ? $bill->other_cost : null)" />
            </div>

            {{-- ⭐ আমদানির শুল্ক আর সিএন্ডএফ/খালাস — ঐচ্ছিক; মালের দামে বসে (ক্রয়ের ফ্যাক্টরি ভাগ, ২২ ডিসেম্বর ২০২৬) --}}
            <div class="mt-3 grid gap-3 sm:grid-cols-2" data-import-cost>
                <x-ui.field name="import_duty" type="number" step="0.01" min="0" inputmode="decimal" numeric
                            :label="__('purchase::field.import_duty')"
                            :value="old('import_duty', bccomp((string) ($bill->import_duty ?? '0'), '0', 4) > 0 ? $bill->import_duty : null)" />
                <x-ui.field name="clearing_cost" type="number" step="0.01" min="0" inputmode="decimal" numeric
                            :label="__('purchase::field.clearing_cost')"
                            :value="old('clearing_cost', bccomp((string) ($bill->clearing_cost ?? '0'), '0', 4) > 0 ? $bill->clearing_cost : null)" />
                <p class="text-xs text-(--color-ink-muted) sm:col-span-2">{{ __('purchase::field.import_cost_note') }}</p>
            </div>

            <div class="mt-3">
                <x-ui.field name="narration" :label="__('purchase::field.narration')"
                            :value="old('narration', $bill->narration)" />
            </div>
        </section>

        <section data-boxed class="rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
            <h2 class="mb-3 font-semibold">{{ __('purchase::message.lines') }}</h2>

            {{--
                বিক্রয়মূল্যের তিনটা ঘর কেবল বিলেই।

                মালিকের কথা: "direct purchase-এর সময়েই sales price দেব।"
                ট্রাক গেটে দাঁড়িয়ে, নতুন দরে মাল এসেছে, আর ওই দর দেখেই
                ঠিক হয় আজ কত দামে বেচা হবে। আদেশ বা চালানে নয় — আদেশে
                দর এখনো চূড়ান্ত নয়, আর চালানে টাকার কথাই ওঠে না।
            --}}
            <x-purchase::line-editor lots show-free :lot-hint="$lotHint ?? null" :products="$products" :lines="$existing" qty-field="qty"
                                     :link-field="$linkField"
                                     :link-options="$receiptLines->isNotEmpty() ? $receiptLines : $orderLines"
                                     show-sales-price show-wholesale />
        </section>

        <div class="flex flex-wrap gap-2">
            <x-ui.button type="submit" tone="primary">{{ __('core.action.save') }}</x-ui.button>
            <x-ui.button tone="secondary" :href="route('purchase.bill.index')">
                {{ __('core.action.cancel') }}
            </x-ui.button>
        </div>
    </form>
</x-layouts.app>
