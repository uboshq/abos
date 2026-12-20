<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Http\Requests;

use App\Core\Security\FieldSecurity;
use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Modules\Inventory\Models\Product;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * পণ্যের ইনপুট যাচাই — অলঙ্ঘনীয় শর্ত ৪।
 *
 * দামের নিয়ম ও কোডের অনন্যতা এখানে নয়, ProductService-এ: ইমপোর্ট ও
 * API একই সার্ভিস দিয়ে ঢোকে, আর সেখানে এই ক্লাসটা চলে না।
 */
class ProductRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    /**
     * ক্রয়মূল্য দেখার অনুমতি না থাকলে অঙ্কটা এখানেই ঝরে যায়।
     *
     * ── কেন কেবল লুকানো যথেষ্ট নয় ───────────────────────────────────
     * ফর্ম থেকে ঘরটা তুলে দিলে পর্দায় আর দেখা যায় না — কিন্তু একটা
     * হাতে বানানো POST-এ `purchase_price` পাঠিয়ে দিলে সেটা দিব্যি
     * সংরক্ষিত হত। **যে ঘর কেউ দেখতে পান না, সেটা তিনি বদলাতেও
     * পারবেন না** — নাহলে পাহারাটা কেবল পর্দার সাজ।
     *
     * ── কেন ব্যতিক্রম নয়, ছেঁটে ফেলা ────────────────────────────────
     * ভুল বার্তা দিলে ফর্মটা আটকে যেত, আর ব্যবহারকারী বুঝতেন না তিনি
     * কী ভুল করেছেন — তিনি তো ঘরটা দেখেনইনি। ঘরটা অনুপস্থিত থাকলে
     * [[ProductService::update()]] সেটা ছোঁয় না, আর আগের দরটা যেমন
     * ছিল তেমনই থাকে।
     */
    protected function prepareForValidation(): void
    {
        if (! FieldSecurity::visible(
            Product::class, 'purchase_price')) {
            $this->request->remove('purchase_price');
        }

        /*
         * ⛔ প্রতিটা পণ্য লট ধরে, বন্ধের পথ নেই — মালিক, ৩ অক্টোবর ২০২৬ ("ok")। পাঠানো `0` বা ফাঁকা যা-ই আসুক।
         * ⓘ দরজা এখানে, [[ProductService]]-এ নয়: সার্ভিসে বসালে ডেমো-বীজের লটহীন খোলা মজুদ লট-ধরা পণ্যে পড়ত,
         * আর লটহীন বিক্রির প্রতিটা পরীক্ষা থামত। আগের পণ্য — [[every_product_is_counted_by_lot]] মাইগ্রেশন।
         */
        /* ⓘ ৪ অক্টোবর ২০২৬ (মালিকের পরিকল্পনা ২): কোম্পানির সুইচ `inventory.lots_always`, ডিফল্ট চালু — বন্ধ থাকলে পণ্য নিজে বাছে */
        if ((bool) app(SettingsService::class)->get('inventory.lots_always', true)) {
            $this->merge(['track_batch' => true]);
        }

        /*
         * ⛔ ফাঁকা রাখা সংখ্যা = শূন্য — টেবিলে এই ঘরগুলো NULL নেয় না (মালিক, ২০ ডিসেম্বর ২০২৬: MGC-তে পণ্য বানাতে ৫০০,
         *   "reorder_level cannot be null")। ফর্মে দাম/সীমা ফাঁকা দেখানো হয় (১৯ ডিসেম্বর), পাঠানো ফাঁকা তাই এখানে শূন্য হয়।
         */
        foreach (['purchase_price', 'sale_price', 'reorder_level'] as $field) {
            if ($this->exists($field) && ($this->input($field) === null || $this->input($field) === '')) {
                $this->merge([$field => 0]);
            }
        }

        // ⭐ সেবা পণ্যের লট, পিস-নম্বর, পরিদর্শন কিছুই নেই — মাল নেই বলেই (CO সিদ্ধান্ত ক, ১৬ ডিসেম্বর ২০২৬)
        if ($this->boolean('is_service')) {
            $this->merge(['track_batch' => false, 'track_serial' => false, 'qc_required' => false]);
        }
    }

    public function rules(): array
    {
        $companyId = CompanyContext::id();

        return [
            'code' => ['nullable', 'string', 'max:32'],
            'name_en' => ['required', 'string', 'max:191'],
            'name_bn' => ['nullable', 'string', 'max:191'],
            'barcode' => ['nullable', 'string', 'max:64'],
            // ⭐ রং — সাধারণ পণ্যেরও (লেবেল, তালিকা, ছাঁকনি); রঙের ভ্যারিয়েন্টে এটাই তার রং (মালিক, ২০ ডিসেম্বর ২০২৬)
            'variant_label' => ['nullable', 'string', 'max:40'],
            // ⭐ কমার্স গ্যাপ ৬৬ — ওজন গ্রামে; খালি = জানা নেই
            'weight_grams' => ['nullable', 'integer', 'min:1', 'max:1000000'],
            /*
             * ব্র্যান্ড ও শ্রেণি এখন সারির চাবি, লেখা নয়।
             *
             * `exists` কোম্পানি ধরে যাচাই করে — নাহলে অন্য কোম্পানির
             * একটা ব্র্যান্ডের id পাঠিয়ে দিলে সেটা বসে যেত, আর তখন
             * দুই কোম্পানির তালিকা একে অন্যের সাথে জড়িয়ে যেত।
             */
            'brand_id' => ['nullable', 'integer',
                Rule::exists('mdm_brands', 'id')->where('company_id', $companyId)],
            'category_id' => ['nullable', 'integer',
                Rule::exists('mdm_product_categories', 'id')->where('company_id', $companyId)],
            // ⭐ মালিক, ১৬ ডিসেম্বর ২০২৬ — সাব-ক্যাটাগরি আর প্রস্তুতকারক কোম্পানি, একই কোম্পানি-পাহারায়
            'sub_category_id' => ['nullable', 'integer',
                Rule::exists('mdm_product_sub_categories', 'id')->where('company_id', $companyId)],
            'manufacturer_id' => ['nullable', 'integer',
                Rule::exists('mdm_manufacturers', 'id')->where('company_id', $companyId)],
            'importer_id' => ['nullable', 'integer',
                Rule::exists('mdm_importers', 'id')->where('company_id', $companyId)],
            'dosage_form_id' => ['nullable', 'integer',
                Rule::exists('mdm_dosage_forms', 'id')->where('company_id', $companyId)],
            'hs_code_id' => ['nullable', 'integer',
                Rule::exists('mdm_hs_codes', 'id')->where('company_id', $companyId)],
            'origin_country_id' => ['nullable', 'integer',
                Rule::exists('mdm_countries', 'id')->where('company_id', $companyId)],

            /*
             * ⭐ একক বাধ্যতামূলক — মালিকের সিদ্ধান্ত, ১৯ সেপ্টেম্বর ২০২৬।
             * ⓘ প্যাকের টেবিল base ছাড়া দাঁড়ায় না ("১ কার্টন = ২৪ **কী**?"),
             * আর লাইভে ৬টা পণ্য একক ছাড়াই বসে ছিল। (ইমপোর্ট আর সিডার এই
             * দরজা দিয়ে যায় না; তাদের জন্য `abos:packs-backfill`।)
             */
            'unit_id' => ['required', 'integer',
                Rule::exists('mdm_units', 'id')->where('company_id', $companyId)],

            /*
             * প্যাকের টেবিল — "১ কার্টন = ১২ বক্স"। এখানে কেবল আকার; মাপ,
             * শিকল, চক্র আর বারকোড যাচাই [[ProductPackService]]-এ, কারণ
             * সেগুলো সারিগুলো একসাথে দেখে তবে বলা যায়।
             */
            /*
             * ⭐ লট ধরা হবে কি না — মালিকের নিয়ম, ২৩ সেপ্টেম্বর ২০২৬।
             *
             * ⓘ *"লট ছাড়া মাল ঢুকবেও না, বেরোবেও না"*। ⚠️ ঘরটা আগে
             * থেকেই ছিল, কিন্তু কোনো পর্দা বা যাচাই ওটা ছুঁত না — তাই
             * সুইচটা বাস্তবে ছিলই না।
             */
            'track_batch' => ['nullable', 'boolean'],
            'qc_required' => ['nullable', 'boolean'],
            // ⭐ ওষুধের তথ্য (18 Dec 2026) — সব ফাঁকা-যোগ্য
            'generic_name' => ['nullable', 'string', 'max:160'],
            'strength' => ['nullable', 'string', 'max:60'],
            'mrp' => ['nullable', 'numeric', 'min:0', 'max:99999999'],
            'rx_required' => ['nullable', 'boolean'],
            'pack_size' => ['nullable', 'integer', 'min:1', 'max:1000'],
            'track_serial' => ['nullable', 'boolean'],
            'serial_kind' => ['nullable', \Illuminate\Validation\Rule::in(\App\Modules\Inventory\Models\Product::SERIAL_KINDS)],
            // ⭐ সেবা পণ্য, মজুদ নেই (CO সিদ্ধান্ত ক) — বদল আটকায় [[ProductService::assertKindCanChange()]]
            'is_service' => ['nullable', 'boolean'],
            'warranty_days' => ['nullable', 'integer', 'min:0', 'max:3650'],

            /*
             * ⭐ কোন শাখায় বিক্রি হয় (৩০ সেপ্টেম্বর ২০২৬) — খালি মানে সব শাখায়।
             * ⛔ শাখা এই কোম্পানির হতে হবে — অন্য কোম্পানির শাখায় পণ্য বাঁধা যায় না।
             */
            'branch_table' => ['nullable', 'boolean'],
            'branch_ids' => ['nullable', 'array', 'max:100'],
            'branch_ids.*' => ['integer', Rule::exists('branches', 'id')->where('company_id', $companyId)],
            'pack_table' => ['nullable', 'boolean'],
            'packs' => ['nullable', 'array', 'max:20'],
            'packs.*' => ['array'],
            'packs.*.unit_id' => ['nullable', 'integer'],
            'packs.*.per_qty' => ['nullable', 'numeric'],
            'packs.*.per_unit_id' => ['nullable', 'integer'],
            'packs.*.barcode' => ['nullable', 'string', 'max:64'],
            'pack_defaults' => ['nullable', 'array'],
            'pack_defaults.*' => ['nullable', 'integer'],
            'tax_id' => ['nullable', 'integer',
                Rule::exists('mdm_taxes', 'id')->where('company_id', $companyId)],

            'purchase_price' => ['nullable', 'numeric', 'min:0'],
            'sale_price' => ['nullable', 'numeric', 'min:0'],
            // ⭐ পাইকারি দর — খুচরার পাশে আলাদা (মালিক, ১৯ ডিসেম্বর ২০২৬)
            'wholesale_price' => ['nullable', 'numeric', 'min:0'],
            'reorder_level' => ['nullable', 'numeric', 'min:0'],
            // ⭐ কার্টনপ্রতি আনলোড দর — খালি = সাধারণ দরে সমান ভাগ (মালিক, ১৮ নভেম্বর ২০২৬; [[UnloadingSplit]])
            'unload_rate' => ['nullable', 'numeric', 'min:0', 'max:99999'],

            /*
             * ⭐ পরিকল্পনার তিনটা ঘর — ২৪ সেপ্টেম্বর ২০২৬।
             *
             * ⓘ তিনটাই `nullable`, আর খালি মানে *"বলা নেই"*। ⛔ শূন্য
             * ধরলে প্রতিটা পণ্যের সর্বোচ্চ মজুদ শূন্য হত, আর গোটা
             * গুদাম চিরকাল "অতিরিক্ত" দেখাত।
             *
             * ⚠️ `qc_required` এখানে নেই, কারণ ওটা চেকবক্স —
             * `track_batch`-এর মতোই লুকানো `0` সহ যায়, আর নিচের
             * `boolean` ছাঁকনিতে পড়ে।
             */
            'max_level' => ['nullable', 'numeric', 'min:0'],
            'reorder_qty' => ['nullable', 'numeric', 'min:0'],
            'lead_days' => ['nullable', 'integer', 'min:0', 'max:365'],

            'is_active' => ['nullable', 'boolean'],

            // নামের নকল ধরা পড়লে ব্যবহারকারী টিক দিয়ে জেনেশুনে এগোন —
            // গ্রাহক/সরবরাহকারীর মতোই। রেকর্ডের কলাম নয়, সার্ভিস মুছে ফেলে।
            'allow_duplicate' => ['nullable', 'boolean'],
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return [
            'code' => __('inventory::field.code'),
            'name_en' => __('inventory::field.name_en'),
            'barcode' => __('inventory::field.barcode'),
            'purchase_price' => __('inventory::field.purchase_price'),
            'unload_rate' => __('inventory::field.unload_rate'),
            'sale_price' => __('inventory::field.sale_price'),
            'wholesale_price' => __('inventory::field.wholesale_price'),
            'reorder_level' => __('inventory::field.reorder_level'),
        ];
    }
}
