<?php

declare(strict_types=1);

namespace App\Modules\MasterData\Http\Controllers;

use App\Core\Concerns\SortsLists;
use App\Core\ListFilter\Standard;
use App\Core\Services\MenuBuilder;
use App\Core\Services\SettingsService;
use App\Core\Support\PlainNumber;
use App\Http\Controllers\Controller;
use App\Modules\Accounts\Models\Account;
use App\Modules\Accounts\Models\CostCenter;
use App\Modules\Accounts\Models\MoneyCategory;
use App\Modules\MasterData\Models\Bank;
use App\Modules\MasterData\Models\Brand;
use App\Modules\MasterData\Models\Country;
use App\Modules\MasterData\Models\HsCode;
use App\Modules\MasterData\Models\Incoterm;
use App\Modules\MasterData\Models\ProductAttribute;
use App\Modules\MasterData\Models\Currency;
use App\Modules\MasterData\Models\Department;
use App\Modules\MasterData\Models\Designation;
use App\Modules\MasterData\Models\EmploymentType;
use App\Modules\MasterData\Models\OpportunityStage;
use App\Modules\MasterData\Models\PartyType;
use App\Modules\MasterData\Models\PaymentMethod;
use App\Modules\MasterData\Models\PaymentTerm;
use App\Modules\MasterData\Models\Person;
use App\Modules\MasterData\Models\PriceList;
use App\Modules\MasterData\Models\Manufacturer;
use App\Modules\MasterData\Models\Importer;
use App\Modules\MasterData\Models\DrugClass;
use App\Modules\MasterData\Models\Generic;
use App\Modules\MasterData\Models\DosageForm;
use App\Modules\MasterData\Models\Strength;
use App\Modules\MasterData\Models\ProductCategory;
use App\Modules\MasterData\Models\SubCategory;
use App\Modules\MasterData\Models\ReasonCode;
use App\Modules\MasterData\Models\SalesChannel;
use App\Modules\MasterData\Models\Tax;
use App\Modules\MasterData\Models\TransferMode;
use App\Modules\MasterData\Models\Unit;
use App\Modules\MasterData\Models\Vehicle;
use App\Modules\MasterData\Models\VehicleType;
use App\Modules\MasterData\Services\MasterListService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * ছয়টা মাস্টার তালিকা, একটা কন্ট্রোলার।
 *
 * ছয়টার আকার এক: কোড, দুই ভাষার নাম, কয়েকটা নিজস্ব ঘর, সক্রিয়তা,
 * ডিফল্ট। ছয়টা আলাদা কন্ট্রোলার লিখলে ছয়বার একই তালিকা-ফর্ম-সংরক্ষণ
 * লিখতে হত, আর সপ্তমটা যোগ করার সময় কেউ একটা ধাপ ভুলে যেত।
 *
 * তালিকাটা URL-এ (/master-data/units, /master-data/taxes), তাই মেনুর
 * ছয়টা সারি ছয়টা আলাদা ঠিকানায় যায় — কিন্তু কোড এক।
 *
 * প্রতিটার নিজস্ব ঘরগুলো KINDS-এ ঘোষিত, আর ফর্মটা সেখান থেকেই তৈরি হয়।
 * নতুন একটা মাস্টার যোগ করতে একটা মডেল, একটা সারি, আর দুইটা ভাষার
 * লাইন — কোনো নতুন স্ক্রিন নয়।
 */
class MasterListController extends Controller implements HasMiddleware
{
    use SortsLists;

    /**
     * ছয়টা তালিকার সংজ্ঞা।
     *
     * প্রতিটার: মডেল, রুটের নাম, আর যে ঘরগুলো ফর্মে দেখাবে। ঘরের ধরন
     * ('text', 'number', 'select', 'switch') ফর্ম ও যাচাই দুইটাই ঠিক
     * করে, তাই দুই জায়গায় দুইবার লিখতে হয় না।
     *
     * @var array<string, array<string, mixed>>
     */
    private const KINDS = [
        /*
         * ব্র্যান্ড ও শ্রেণি — বাড়তি কোনো ঘর নেই, কেবল নাম।
         *
         * আগে দুইটাই পণ্যের ফর্মে মুক্ত লেখা ছিল, আর তাতে একই ব্র্যান্ড
         * কয়েক বানানে বসত ("Nestle", "nestle", "নেসলে")। রোজকার কাজে
         * কেউ টের পেত না; টের পাওয়া যেত ব্র্যান্ড ধরে বিক্রয় খুললে —
         * এক ব্র্যান্ড চার সারিতে ভাগ হয়ে যেত।
         */
        /*
         * খরচের কেন্দ্র — "নেত্রকোনা রুট", "গুদাম", "অফিস"।
         *
         * খাত বলে কী খরচ হয়েছে, কেন্দ্র বলে কোথায়। দুইটা মিলিয়ে তবেই
         * "কোন রুট লাভজনক" প্রশ্নের উত্তর হয়।
         */
        'cost-centers' => [
            'model' => CostCenter::class,
            'route' => 'cost_center',
            'title' => 'master_data::menu.cost_centers',
            'fields' => [],
            'columns' => [],
        ],

        'brands' => [
            'model' => Brand::class,
            'route' => 'brand',
            'title' => 'master_data::menu.brands',
            'fields' => [],
            'columns' => [],
        ],

        'product-categories' => [
            'model' => ProductCategory::class,
            'route' => 'product_category',
            'title' => 'master_data::menu.product_categories',
            'fields' => [],
            'columns' => [],
        ],

        // ⭐ মালিক, ১৬ ডিসেম্বর ২০২৬ — সাব-ক্যাটাগরি (কোন ক্যাটাগরির নিচে) আর প্রস্তুতকারক কোম্পানি
        'sub-categories' => [
            'model' => SubCategory::class,
            'route' => 'sub_category',
            'title' => 'master_data::menu.sub_categories',
            'fields' => [
                'category_id' => ['type' => 'select', 'label' => 'master_data::field.parent_category', 'options' => 'product_categories', 'rules' => ['required']],
            ],
            'columns' => ['category_id'],
        ],

        'manufacturers' => [
            'model' => Manufacturer::class,
            'route' => 'manufacturer',
            'title' => 'master_data::menu.manufacturers',
            'fields' => [
                'country_id' => ['type' => 'select', 'label' => 'master_data::field.country', 'options' => 'countries'],
            ],
            'columns' => ['country_id'],
        ],

        /*
         * ⭐ ফার্মেসির তালিকা — মালিক, ১৮ ডিসেম্বর ২০২৬ ("সবগুলো মাস্টার ডাটাতে যাতে ক্রিয়েট করা যায়"; "ইম্পোর্টার কোম্পানি তো লাগবে")।
         */
        'importers' => [
            'model' => Importer::class,
            'route' => 'importer',
            'title' => 'master_data::menu.importers',
            'fields' => [
                'country_id' => ['type' => 'select', 'label' => 'master_data::field.country', 'options' => 'countries'],
                'license_no' => ['type' => 'text', 'label' => 'master_data::field.import_license', 'rules' => ['nullable', 'string', 'max:60']],
            ],
            'columns' => ['country_id', 'license_no'],
        ],

        'drug-classes' => [
            'model' => DrugClass::class,
            'route' => 'drug_class',
            'title' => 'master_data::menu.drug_classes',
            'fields' => [],
            'columns' => [],
        ],

        'generics' => [
            'model' => Generic::class,
            'route' => 'generic',
            'title' => 'master_data::menu.generics',
            'fields' => [
                'drug_class_id' => ['type' => 'select', 'label' => 'master_data::field.drug_class', 'options' => 'drug_classes'],
            ],
            'columns' => ['drug_class_id'],
        ],

        'dosage-forms' => [
            'model' => DosageForm::class,
            'route' => 'dosage_form',
            'title' => 'master_data::menu.dosage_forms',
            'fields' => [],
            'columns' => [],
        ],

        'strengths' => [
            'model' => Strength::class,
            'route' => 'strength',
            'title' => 'master_data::menu.strengths',
            'fields' => [],
            'columns' => [],
        ],

        /*
         * ⭐ আন্তর্জাতিক তালিকা — মালিক, ১৬ ডিসেম্বর ২০২৬: "মাস্টার ডাটা যাতে আন্তর্জাতিক নিয়মই হয়"।
         *   দেশ = ISO 3166-1 alpha-2, HS = WCO-র শুল্ক-শ্রেণি, ব্যাংক = SWIFT/BIC + বাংলাদেশ ব্যাংকের রাউটিং, ইনকোটার্মস ২০২০।
         */
        'countries' => [
            'model' => Country::class,
            'route' => 'country',
            'title' => 'master_data::menu.countries',
            'fields' => [],
            'columns' => [],
        ],

        'hs-codes' => [
            'model' => HsCode::class,
            'route' => 'hs_code',
            'title' => 'master_data::menu.hs_codes',
            'fields' => [
                'customs_duty' => ['type' => 'number', 'label' => 'master_data::field.customs_duty', 'step' => '0.01',
                    'rules' => ['nullable', 'min:0', 'max:1000']],
                'vat_rate' => ['type' => 'number', 'label' => 'master_data::field.vat_rate', 'step' => '0.01',
                    'rules' => ['nullable', 'min:0', 'max:100']],
            ],
            'columns' => ['customs_duty', 'vat_rate'],
        ],

        'product-attributes' => [
            'model' => ProductAttribute::class,
            'route' => 'product_attribute',
            'title' => 'master_data::menu.product_attributes',
            'fields' => [
                'values' => ['type' => 'text', 'label' => 'master_data::field.attribute_values',
                    'hint' => 'master_data::message.attribute_values_hint', 'rules' => ['nullable', 'string', 'max:500']],
            ],
            'columns' => ['values'],
        ],

        'banks' => [
            'model' => Bank::class,
            'route' => 'bank',
            'title' => 'master_data::menu.banks',
            'fields' => [
                // ⛔ SWIFT/BIC ৮ বা ১১ অক্ষর (ISO 9362); রাউটিং ৯ অঙ্ক (বাংলাদেশ ব্যাংক)
                'swift_code' => ['type' => 'text', 'label' => 'master_data::field.swift_code',
                    'rules' => ['nullable', 'regex:/^[A-Z]{6}[A-Z0-9]{2}([A-Z0-9]{3})?$/']],
                'routing_no' => ['type' => 'text', 'label' => 'master_data::field.routing_no',
                    'rules' => ['nullable', 'regex:/^[0-9]{9}$/']],
            ],
            'columns' => ['swift_code', 'routing_no'],
        ],

        'incoterms' => [
            'model' => Incoterm::class,
            'route' => 'incoterm',
            'title' => 'master_data::menu.incoterms',
            'fields' => [],
            'columns' => [],
        ],

        'units' => [
            'model' => Unit::class,
            'route' => 'unit',
            'title' => 'master_data::menu.units',
            /*
             * ⭐ প্রতিটা ঘরের পাশে এক লাইন — ধাপ ৮, ২২ সেপ্টেম্বর ২০২৬।
             *
             * ⛔ "রূপান্তর" শব্দটা **দিক বলে না**: কার্টনে ১২ পিস,
             * নাকি পিসে ১২ কার্টন? ⚠️ উল্টো বসালে মজুদের প্রতিটা
             * সংখ্যা একশো ৪৪ গুণ ভুল হয়, আর কিছুই লাল হয় না।
             *
             * ⓘ দ্বিতীয় বিভ্রান্তিটা প্যাক আসার পরে: এখানে বসানো
             * সংখ্যাটা **সার্বজনীন** (ডজন = ১২), আর কার্টনে কত সেটা
             * পণ্যভেদে আলাদা ([[ProductUnit]])। ⛔ এখানে কার্টন = ১২
             * বসালে কেউ ভাবতেন সব পণ্যের কার্টনে বারোটা।
             */
            'fields' => [
                // ⭐ আন্তর্জাতিক কোড — UN/ECE Recommendation 20 (KGM, MTR, H87 …), ই-ইনভয়েস আর আমদানির কাগজে (১৬ ডিসেম্বর ২০২৬)
                'intl_code' => ['type' => 'text', 'label' => 'master_data::field.intl_code',
                    'hint' => 'master_data::message.intl_code_hint', 'rules' => ['nullable', 'regex:/^[A-Z0-9]{2,3}$/']],
                'base_unit_id' => ['type' => 'select', 'label' => 'master_data::field.base_unit',
                    'options' => 'units', 'hint' => 'master_data::message.base_unit_hint'],
                // ⛔ শূন্যের বেশি, আর কলামের (decimal 18,6) মধ্যে — ০ গুণক মানে প্রতিটা রূপান্তর শূন্য (মাস্টার লাইন-ধরে নিরীক্ষা, ১৪ অক্টোবর ২০২৬)
                'factor' => ['type' => 'number', 'label' => 'master_data::field.factor',
                    'step' => '0.000001', 'hint' => 'master_data::message.factor_hint',
                    'rules' => ['nullable', 'gt:0', 'max:999999999999']],
                'allows_fraction' => ['type' => 'switch', 'label' => 'master_data::field.allows_fraction',
                    'hint' => 'master_data::message.allows_fraction_hint'],
            ],
            'columns' => ['intl_code', 'factor', 'allows_fraction'],
        ],

        'taxes' => [
            'model' => Tax::class,
            'route' => 'tax',
            'title' => 'master_data::menu.taxes',
            'fields' => [
                // ⛔ ০–১০০ শতাংশ (কলাম decimal 8,4; ঋণাত্মক কর মানে উল্টো হিসাব) — মাস্টার লাইন-ধরে নিরীক্ষা, ১৪ অক্টোবর ২০২৬
                'rate' => ['type' => 'number', 'label' => 'master_data::field.rate', 'step' => '0.0001',
                    'rules' => ['nullable', 'min:0', 'max:100']],
                // ⛔ বাধ্যতামূলক — কলাম NOT NULL; "—" রাখলে আগে ৫০০ আসত, বার্তা নয় (মাস্টার লাইন-ধরে নিরীক্ষা, ১৪ অক্টোবর ২০২৬)
                'kind' => ['type' => 'select', 'label' => 'master_data::field.kind', 'options' => 'tax_kinds', 'labels' => 'kind', 'rules' => ['required']],
                'is_inclusive' => ['type' => 'switch', 'label' => 'master_data::field.is_inclusive'],
                'account_id' => ['type' => 'select', 'label' => 'master_data::field.account', 'options' => 'accounts'],
            ],
            'columns' => ['rate', 'kind', 'is_inclusive'],
        ],

        /*
         * কাউন্টারে টাকা নেওয়ার উপায় — নগদ, বিকাশ, কার্ড।
         *
         * খাতটা বাধ্যতামূলক, আর সেটাই সারিটার একমাত্র কাজ: POS ওই খাত
         * দেখেই টাকা বসায়। খাত ছাড়া সারিটা কিছুই বলে না।
         *
         * ── এই মন্তব্যটা জানত, কোডটা জানত না — ২৯ আগস্ট ২০২৬ ────────
         * উপরের লাইনটা প্রথম দিন থেকেই লেখা ছিল, অথচ ঘরটার কোনো
         * `rules` ছিল না — অর্থাৎ যাচাইয়ে ওটা `nullable`। ডাটাবেজে
         * কলামটা `NOT NULL`, তাই নাম লিখে Save চাপলেই **HTTP 500**।
         *
         * HP-র ২৫ আগস্টের রিপোর্ট এটাকে "সবচেয়ে বড় খোলা সমস্যা" বলেছে,
         * আর মালিক নিজে লাইভে "bKash" বসাতে গিয়ে এতেই আটকেছিলেন।
         *
         * শিক্ষাটা মন্তব্য লেখার নয় — **মন্তব্য যা দাবি করে, কোডকে
         * সেটা বলতে হবে।** নিচের `rules` লাইনটাই সেই কথা।
         */
        'payment-methods' => [
            'model' => PaymentMethod::class,
            'route' => 'payment_method',
            'title' => 'master_data::menu.payment_methods',
            'fields' => [
                /*
                 * ধরন — কোন খাতে টাকা বসতে পারে তা এই ঘরই ছাঁকে (নগদ→নগদ,
                 * MFS→বিকাশ)। কিন্তু **ঐচ্ছিক, বাধ্যতামূলক নয়**।
                 *
                 * ── কেন required নয় (৪ সেপ্টেম্বর, সুইট ধরিয়ে দিল) ────────────
                 * required করলে দুইটা জিনিস ভাঙত: (১) কোম্পানি নিজের নতুন উপায়
                 * (যেমন "কার্ড") যোগ করতে পারত না — অথচ প্রতিটা তালিকা ক্রেতা
                 * বাড়াতে পারবেন (মালিকের নিয়ম); (২) খালি ধরন পর্দা এমনিতেই
                 * সামলায় — তখন সব টাকার খাত দেখায় (নিরাপদ ছাড়)। তাই ধরন না দিলে
                 * সারিটা "সাধারণ" হয়ে বসে, আর ছাঁকনি সব খাত দেখায়।
                 */
                'kind' => ['type' => 'select', 'label' => 'master_data::field.payment_kind',
                    'options' => 'payment_kinds', 'labels' => 'payment_kind'],
                'account_id' => ['type' => 'select', 'label' => 'master_data::field.money_account',
                    'options' => 'money_accounts', 'rules' => ['required']],
                'needs_reference' => ['type' => 'switch', 'label' => 'master_data::field.needs_reference'],
                'fee_percent' => ['type' => 'number', 'label' => 'master_data::field.fee_percent', 'step' => '0.0001',
                    'rules' => ['nullable', 'min:0', 'max:100']],
            ],
            'columns' => ['kind', 'account_id', 'needs_reference', 'fee_percent'],
        ],

        /*
         * টাকা কোন মাধ্যমে সরল — ONLINE, NPSB, BEFTN, RTGS।
         *
         * method বলে *কীসে* (ব্যাংক, MFS), মাধ্যম বলে *কোন চ্যানেলে*।
         * `applies_to` বলে মাধ্যমটা কোন ধরনের সাথে যায় — খালি হলে সব ধরনে।
         */
        'transfer-modes' => [
            'model' => TransferMode::class,
            'route' => 'transfer_mode',
            'title' => 'master_data::menu.transfer_modes',
            'fields' => [
                'applies_to' => ['type' => 'select', 'label' => 'master_data::field.applies_kind',
                    'options' => 'payment_kinds', 'labels' => 'payment_kind'],
            ],
            'columns' => ['applies_to'],
        ],

        'payment-terms' => [
            'model' => PaymentTerm::class,
            'route' => 'term',
            'title' => 'master_data::menu.payment_terms',
            'fields' => [
                // ⛔ দিন পূর্ণসংখ্যা, ০–৬৫৫৩৫ (কলাম unsigned smallint) — আগে −১০ বা ৭০০০০-এ ৫০০ (মাস্টার লাইন-ধরে নিরীক্ষা, ১৪ অক্টোবর ২০২৬)
                'days' => ['type' => 'number', 'label' => 'master_data::field.days', 'step' => '1',
                    'rules' => ['nullable', 'integer', 'min:0', 'max:65535']],
                'early_discount_percent' => ['type' => 'number', 'label' => 'master_data::field.early_discount_percent', 'step' => '0.01',
                    'rules' => ['nullable', 'min:0', 'max:100']],
                'early_discount_days' => ['type' => 'number', 'label' => 'master_data::field.early_discount_days', 'step' => '1',
                    'rules' => ['nullable', 'integer', 'min:0', 'max:65535']],
            ],
            'columns' => ['days', 'early_discount_percent'],
        ],

        'price-lists' => [
            'model' => PriceList::class,
            'route' => 'price_list',
            'title' => 'master_data::menu.price_lists',
            'fields' => [
                'party_type_id' => ['type' => 'select', 'label' => 'master_data::field.party_type', 'options' => 'party_types'],
            ],
            'columns' => ['party_type_id'],
        ],

        'party-types' => [
            'model' => PartyType::class,
            'route' => 'party_type',
            'title' => 'master_data::menu.party_types',
            'fields' => [
                // ⛔ বাধ্যতামূলক — কলাম NOT NULL; "—" রাখলে আগে ৫০০ আসত (১৪ অক্টোবর ২০২৬)
                'applies_to' => ['type' => 'select', 'label' => 'master_data::field.applies_to', 'options' => 'applies', 'labels' => 'applies', 'rules' => ['required']],
            ],
            'columns' => ['applies_to'],
        ],

        /*
         * বিক্রয়ের পথ — NEXUS §২৮। বাড়তি ঘর নেই; পথটা কাগজে বসে
         * CarriesTheSalesChannel দিয়ে, এখানে কেবল তালিকা।
         */
        'sales-channels' => [
            'model' => SalesChannel::class,
            'route' => 'sales_channel',
            'title' => 'master_data::sales_channel.title',
            'fields' => [],
            'columns' => [],
        ],

        /*
         * সুযোগের ধাপ — NEXUS §৭। ⓘ কোডে বাঁধা কেবল জেতা/হারা; বাকি ধাপ কোম্পানির।
         */
        'opportunity-stages' => [
            'model' => OpportunityStage::class,
            'route' => 'opportunity_stage',
            'title' => 'sales::crm.opportunity_stages',
            'fields' => [
                'probability' => ['type' => 'number', 'label' => 'sales::crm.stage_probability', 'step' => '1',
                    'rules' => ['nullable', 'integer', 'min:0', 'max:100']],
                'sort_order' => ['type' => 'number', 'label' => 'sales::crm.stage_sort_order', 'step' => '1',
                    'rules' => ['nullable', 'integer', 'min:0', 'max:65535']],
                'is_won' => ['type' => 'switch', 'label' => 'sales::crm.stage_is_won',
                    'hint' => 'sales::crm.stage_is_won_hint'],
                'is_lost' => ['type' => 'switch', 'label' => 'sales::crm.stage_is_lost'],
            ],
            'columns' => ['probability', 'is_won', 'is_lost'],
        ],

        'reason-codes' => [
            'model' => ReasonCode::class,
            'route' => 'reason',
            'title' => 'master_data::menu.reason_codes',
            'fields' => [
                /*
                 * প্রসঙ্গটা বাধ্যতামূলক — একই কারণে যে কারণে খাতটা।
                 *
                 * "কোথায় খাটবে" না বললে সারিটা কোনো ড্রপডাউনেই ওঠে না,
                 * আর ডাটাবেজে কলামটা `NOT NULL` — তাই খালি রেখে Save
                 * চাপলে ৫০০। ধরা পড়েছে ২৯ আগস্ট ২০২৬-এ, নতুন পাহারাটা
                 * ([[HalfAFormShouldNeverBeAServerErrorTest]]) বসানোর
                 * প্রথম দৌড়েই — HP-র রিপোর্টে এটার নামই ছিল না।
                 */
                'context' => ['type' => 'select', 'label' => 'master_data::field.context',
                    'options' => 'contexts', 'labels' => 'context', 'rules' => ['required']],
                'returns_to_stock' => ['type' => 'switch', 'label' => 'master_data::field.returns_to_stock'],
                'needs_approval' => ['type' => 'switch', 'label' => 'master_data::field.needs_approval'],

                // NEXUS §২৪ — কারণটা বিবরণ বা লট চায় কি না; কোম্পানি নিজেই ঠিক করে
                'needs_note' => ['type' => 'switch', 'label' => 'master_data::reason_flags.needs_note'],
                'needs_lot' => ['type' => 'switch', 'label' => 'master_data::reason_flags.needs_lot'],
            ],
            'columns' => ['context', 'returns_to_stock'],
        ],

        /*
         * মুদ্রা।
         *
         * হারগুলো এখানে নেই — ওগুলোর নিজের পর্দা, কারণ একটা মুদ্রার
         * হার একটা নয়, তারিখে-তারিখে অনেকগুলো। সারির পাশের "হার"
         * লিংকটা (extra_action) সেখানেই নিয়ে যায়।
         */
        'currencies' => [
            'model' => Currency::class,
            'route' => 'currency',
            'title' => 'master_data::menu.currencies',
            'fields' => [
                'symbol' => ['type' => 'text', 'label' => 'master_data::field.symbol',
                    'rules' => ['nullable', 'string', 'max:8']],
                'decimal_places' => ['type' => 'number', 'label' => 'master_data::field.decimal_places', 'step' => '1',
                    'rules' => ['required', 'integer', 'min:0', 'max:6']],
            ],
            'columns' => ['symbol', 'decimal_places'],
            'extra_action' => ['route' => 'master_data.currency.rates', 'label' => 'master_data::action.rates'],
            'setting' => 'master_data.multi_currency_enabled',
        ],

        /*
         * প্রতিষ্ঠানের গড়ন — তিনটাই সরল তালিকা, নিজস্ব ঘর ছাড়া।
         *
         * সুইচের পেছনে নয়: বিভাগ ও পদবি ছাড়া কর্মীর তালিকাই লেখা যায় না,
         * আর যে প্রতিষ্ঠানে কর্মী নেই সেখানে HR মডিউলটাই বন্ধ থাকে।
         */
        /*
         * যাঁদের সাথে টাকার সম্পর্ক — মালিক, অংশীদার, আত্মীয়, আমানতের ধারক।
         *
         * ── কেন এটা তালিকা, আর মুক্ত লেখা নয় (১৩ সেপ্টেম্বর ২০২৬) ─────
         * অর্থ মডিউলের পাঁচ জায়গায় "কে" ঘরটা মুক্ত লেখা ছিল। মালিক নিজে
         * ধরেছেন: *"একই মালিক আবার বিনিয়োগ করলে আবার নাম লিখতে হবে?"*
         *
         * ⛔ দামটা টাইপ করার কষ্ট নয় — `Al Amin`, `Al-Amin`, `আল আমিন`
         * ব্যবস্থার কাছে **তিনজন**, আর তখন অংশ % ভুল হয় (মুনাফা ভাগের
         * হিসাব) আর উত্তোলনের সীমা ভুল মানুষের উপর বসে। কোনোটাই ভাঙে না।
         *
         * ⓘ সীমানাটা [[App\Modules\MasterData\Models\Person]]-এর মন্তব্যে:
         * কর্মী নন, গ্রাহক নন, সরবরাহকারী নন।
         */
        'people' => [
            'model' => Person::class,
            'route' => 'person',
            'title' => 'master_data::menu.people',
            'fields' => [
                /*
                 * ⓘ মোবাইল ঐচ্ছিক, কিন্তু দিলে সেটাই নকল ধরার শক্ত সূত্র —
                 * নামে পাহারা নরম (দুইজন "মোঃ রহিম" থাকতে পারেন), নম্বরে কঠিন।
                 */
                // ⛔ কলাম ৩২ — ১৯১-এর সাধারণ সীমায় লম্বা লেখা ৫০০ দিত (মাস্টার লাইন-ধরে নিরীক্ষা, ১৪ অক্টোবর ২০২৬)
                'mobile' => ['type' => 'text', 'label' => 'master_data::field.mobile', 'rules' => ['nullable', 'string', 'max:32']],
                // ⭐ ধরন — কর্মী, আত্মীয়, ব্যবসায়ী, অন্যান্য (অর্থ-মডিউলের পরিকল্পনা, ৫ অক্টোবর ২০২৬; IAS 24-এর আত্মীয় আলাদা চেনা)
                'kind' => ['type' => 'select', 'label' => 'master_data::field.kind', 'options' => 'person_kinds', 'labels' => 'person_kind'],
                /*
                 * ⭐ ঠিকানা — মালিক, ৫ অক্টোবর ২০২৬: "ঠিকানা নেই, পরিকল্পনামতো হয়নি"। ⓘ ঘরটা টেবিলে আগে থেকেই ছিল
                 * (`mdm_people.address`, অর্থের ফর্মের দ্রুত-যোগ ওখানে লিখত), কেবল এই ফর্মে আঁকা হয়নি; হাতধারের
                 * ব্যক্তির তালিকার "ঠিকানা" কলাম এটাই পড়ে।
                 */
                'address' => ['type' => 'text', 'label' => 'master_data::field.address'],
                'note' => ['type' => 'text', 'label' => 'master_data::field.note'],
            ],
            'columns' => ['mobile', 'kind', 'address'],
        ],

        /*
         * টাকার শ্রেণি — আদায়/প্রদান ভাউচারের "কী ধরনের টাকা"।
         *
         * ⭐ `account_id` ঘরটাই এই তালিকার কারণ: শ্রেণি বাছলে ভাউচারে
         * খাতটা নিজে থেকে বসে, তাই কাউন্টারের লোককে আর হিসাবের ছক
         * পড়তে হয় না ([[MoneyCategory::resolvedAccountId()]])।
         *
         * ⓘ `parent_id`-র তালিকাটা এই একই তালিকা — Category ও Sub
         * Category আলাদা কিছু নয়, একই গাছের দুই স্তর।
         */
        'money-categories' => [
            'model' => MoneyCategory::class,
            'route' => 'money_category',
            'title' => 'master_data::menu.money_categories',
            'fields' => [
                /*
                 * প্রসঙ্গ বাধ্যতামূলক — [[ReasonCode]]-এর `context` ঠিক
                 * একই কারণে, আর সেখানে কারণটা লেখা আছে: কলামটা
                 * `NOT NULL`, তাই খালি রেখে Save চাপলে ৫০০।
                 */
                'context' => ['type' => 'select', 'label' => 'master_data::field.context',
                    'options' => 'money_contexts', 'labels' => 'money_context', 'rules' => ['required']],
                'parent_id' => ['type' => 'select', 'label' => 'master_data::field.parent_category',
                    'options' => 'money_categories'],
                'account_id' => ['type' => 'select', 'label' => 'master_data::field.account',
                    'options' => 'accounts'],
            ],
            'columns' => ['context', 'account_id'],
        ],

        'departments' => [
            'model' => Department::class,
            'route' => 'department',
            'title' => 'master_data::menu.departments',
            'fields' => [],
            'columns' => [],
        ],

        'designations' => [
            'model' => Designation::class,
            'route' => 'designation',
            'title' => 'master_data::menu.designations',
            'fields' => [],
            'columns' => [],
        ],

        'employment-types' => [
            'model' => EmploymentType::class,
            'route' => 'employment_type',
            'title' => 'master_data::menu.employment_types',
            'fields' => [],
            'columns' => [],
        ],

        'vehicle-types' => [
            'model' => VehicleType::class,
            'route' => 'vehicle_type',
            'title' => 'master_data::menu.vehicle_types',
            'fields' => [],
            'columns' => [],
            'setting' => 'master_data.vehicle_enabled',
        ],

        'vehicles' => [
            'model' => Vehicle::class,
            'route' => 'vehicle',
            'title' => 'master_data::menu.vehicles',
            'fields' => [
                'registration_no' => ['type' => 'text', 'label' => 'master_data::field.registration_no',
                    'rules' => ['required', 'string', 'max:64']],
                'vehicle_type_id' => ['type' => 'select', 'label' => 'master_data::field.vehicle_type', 'options' => 'vehicle_types'],
                'capacity_kg' => ['type' => 'number', 'label' => 'master_data::field.capacity_kg', 'step' => '0.001',
                    'rules' => ['nullable', 'min:0', 'max:99999999999999']],
                'owner_type' => ['type' => 'select', 'label' => 'master_data::field.owner_type', 'options' => 'owner_types', 'labels' => 'kind',
                    'rules' => ['required']],
                // ⛔ কলাম ১২০ আর ৩২ — সাধারণ ১৯১-এর সীমায় ৫০০ দিত (মাস্টার লাইন-ধরে নিরীক্ষা, ১৪ অক্টোবর ২০২৬)
                'driver_name' => ['type' => 'text', 'label' => 'master_data::field.driver_name', 'rules' => ['nullable', 'string', 'max:120']],
                'driver_phone' => ['type' => 'text', 'label' => 'master_data::field.driver_phone', 'rules' => ['nullable', 'string', 'max:32']],
            ],
            'columns' => ['registration_no', 'vehicle_type_id', 'owner_type'],
            'setting' => 'master_data.vehicle_enabled',
        ],
    ];

    public function __construct(
        private readonly MasterListService $lists,
        private readonly MenuBuilder $menu,
        private readonly SettingsService $settings,
    ) {}

    public static function middleware(): array
    {
        return [
            new Middleware('can:master_data.view', only: ['index']),
            new Middleware('can:master_data.manage', only: [
                'create', 'store', 'edit', 'update', 'destroy', 'activate',
                'makeDefault', 'installDefaults',
            ]),

            // মোছার চাবি আলাদা — module.php-তে কারণ
            new Middleware('can:master_data.delete', only: ['purge']),
        ];
    }

    public function index(Request $request, string $kind): View
    {
        $spec = $this->spec($kind);
        $model = $spec['model'];

        $query = $model::query()
            ->search($request->query('q'))
            ->when(! $request->boolean('inactive'), fn ($q) => $q->active())
            ->tap(Standard::on(dates: 'created_at', by: 'created_by'));

        $sort = $this->applySort($query, $request, $this->sorts($model));

        $records = $query->paginate(\App\Core\Support\PerPage::of())->withQueryString();

        return view('master_data::list.index', [
            'menu' => $this->menu->forUser($request->user()),
            'kind' => $kind,
            'spec' => $spec,
            'records' => $records,
            /*
             * "প্রমিত তালিকা বসান" কেবল সেখানেই, যেখানে বসানোর মতো
             * কিছু আছে।
             *
             * ── কী ভাঙা ছিল ────────────────────────────────────────
             * শর্তটা ছিল শুধু `$records->isEmpty()` — অর্থাৎ **যেকোনো**
             * খালি তালিকায় বোতামটা উঠত। কিন্তু `installDefaults()`
             * বসায় ছয়টা তালিকা, আর পর্দাটা দেখায় সতেরোটা।
             *
             * ফলে Brands-এর মতো খালি পর্দায় লেখা উঠত "তালিকাগুলো
             * এখনো খালি — একক, কর, শর্ত ও কারণ কোড ছাড়া প্রথম বিলটাই
             * লেখা যায় না", অথচ ওই তিনটাই ভরা। বার্তাটা মিথ্যা, আর
             * বোতামে চাপলে কিছুই হত না।
             *
             * নিয়মটা কোডের উপরের মন্তব্যেই লেখা ছিল। মন্তব্য নিয়ম নয়।
             *
             * ── ⚠️ আর `isEmpty()` নয়, `total()` ────────────────────
             * পাতা ভাগ বসার পর `isEmpty()` কেবল **এই পাতার** কথা বলে।
             * ঠিকানায় `?page=9` থাকলে ভরা তালিকাতেও পাতাটা খালি ফিরত,
             * আর ঠিক এই বোতামটাই আবার ভেসে উঠত — যেটা চাপলে ভরা
             * তালিকার উপর প্রমিত তালিকা বসানোর চেষ্টা হত।
             *
             * খালি কি না, এই প্রশ্নের উত্তর পাতার কাছে নেই।
             */
            'canInstallDefaults' => $records->total() === 0
                && in_array($spec['kind'], MasterListService::HAS_DEFAULTS, true)
                && ! $request->boolean('inactive'),
            'q' => $request->query('q'),
            'options' => $this->options(),
            'sortOptions' => $this->sortLabels(),
            'sort' => $sort,
        ]);
    }

    /**
     * ডিফল্ট সারিটা আগে — সেটাই প্রতিদিন সবচেয়ে বেশি খোঁজা হয়।
     *
     * ── কেন মডেলটা লাগে ────────────────────────────────────────────
     * সব তালিকায় "ডিফল্ট" বলে কিছু নেই — এককে বা কারণ কোডে ডিফল্ট
     * ধারণাটাই অর্থহীন। যাদের নেই তাদের জন্য defaultFirst() কল করলে
     * অস্তিত্বহীন কলামে ORDER BY যেত।
     *
     * @param  class-string  $model
     * @return array<string, \Closure>
     */
    private function sorts(string $model): array
    {
        $first = $model::supportsDefault()
            ? ['default' => fn ($q) => $q->defaultFirst()]
            : [];

        return [
            ...$first,
            'code' => fn ($q) => $q->orderBy('code'),
            'name' => fn ($q) => $q->orderBy('name_en'),
        ];
    }

    /** @return array<string, string> */
    private function sortLabels(): array
    {
        return [
            'default' => __('master_data::sort.default_first'),
            'code' => __('master_data::field.code'),
            'name' => __('master_data::field.name'),
        ];
    }

    public function create(Request $request, string $kind): View
    {
        $spec = $this->spec($kind);

        return view('master_data::list.form', [
            'menu' => $this->menu->forUser($request->user()),
            'kind' => $kind,
            'spec' => $spec,
            'record' => new $spec['model'](['is_active' => true]),
            'options' => $this->options(),
        ]);
    }

    public function store(Request $request, string $kind): RedirectResponse|\Illuminate\Http\JsonResponse
    {
        $spec = $this->spec($kind);

        // `$kind` পাঠানো হয় কারণ প্রচলিত কোডের অভিধান তালিকাভেদে আলাদা —
        // একক জানে `Kilogram` মানে `KG`, ব্র্যান্ড ওরকম কিছু জানে না।
        $record = $this->lists->create($spec['model'], $this->validated($request, $spec), $kind);

        /*
         * ⭐ পণ্যের ফর্মের "+" (রিটেইল ম্যানেজমেন্ট, নমুনা ২ পর্দা ৪; ১২ ডিসেম্বর ২০২৬) — একই দরজা, একই নিয়ম (চাবি, নকল নামের
         * সতর্কতা, নিজে বসা কোড), কেবল উত্তর JSON-এ: নতুন সারির id আর নাম, যাতে ফর্ম না ছেড়ে বাছাইয়ে বসে। ⓘ ভুল হলে Laravel-এর
         * নিজের ৪২২ — নকল নামের সতর্কতাও সেখানে; জোর করে নকল বসাতে হলে পুরো ফর্ম।
         */
        if ($request->expectsJson()) {
            return response()->json([
                'id' => $record->getKey(),
                'name' => method_exists($record, 'name') ? (string) $record->name() : (string) $record->getAttribute('name_en'),
            ], 201);
        }

        return redirect()
            ->route('master_data.'.$spec['route'].'.index')
            ->with('saved', __('master_data::message.created'));
    }

    public function edit(Request $request, int|string $id, string $kind): View
    {
        $spec = $this->spec($kind);
        $record = $spec['model']::query()->findOrFail($id);

        return view('master_data::list.form', [
            'menu' => $this->menu->forUser($request->user()),
            'kind' => $kind,
            'spec' => $spec,
            'record' => $record,
            'options' => $this->keepingWhatIsSet($this->options(), $spec, $record),
        ]);
    }

    public function update(Request $request, int|string $id, string $kind): RedirectResponse
    {
        $spec = $this->spec($kind);

        $record = $spec['model']::query()->findOrFail($id);

        $this->lists->update($record, $this->validated($request, $spec, $id));

        return redirect()
            ->route('master_data.'.$spec['route'].'.index')
            ->with('saved', __('master_data::message.updated'));
    }

    /** নিষ্ক্রিয় করা — মোছা নয় (নিয়ম ৫)। */
    public function destroy(int|string $id, string $kind): RedirectResponse
    {
        $spec = $this->spec($kind);

        $this->lists->deactivate($spec['model']::query()->findOrFail($id));

        return back()->with('saved', __('master_data::message.deactivated'));
    }

    /**
     * সত্যিই মুছে ফেলা — কেবল যেটা কোথাও ব্যবহার হয়নি।
     *
     * ব্যবহার হয়ে থাকলে সার্ভিস থামিয়ে দেয় আর কোথায় ব্যবহার হয়েছে
     * সেটা বলে দেয়, যাতে "কেন হল না" প্রশ্নটা না থাকে।
     */
    public function purge(int|string $id, string $kind): RedirectResponse
    {
        $spec = $this->spec($kind);

        $removed = $this->lists->delete($spec['model']::query()->findOrFail($id));

        /*
         * কী ঘটল সেটা বলে দেওয়া হয়, কারণ দুইটা আলাদা জিনিস ঘটতে পারে
         * আর ব্যবহারকারী কোনটা চেয়েছিলেন তা সে জানে না। "মুছে ফেলুন"
         * চেপে সারিটা তালিকায় ধূসর হয়ে পড়ে থাকতে দেখলে মনে হত কাজটাই
         * হয়নি।
         */
        return redirect()
            ->route('master_data.'.$spec['route'].'.index')
            ->with('saved', $removed
                ? __('master_data::message.deleted')
                : __('master_data::message.in_use_deactivated'));
    }

    /** আবার সক্রিয় — নিষ্ক্রিয় করা একমুখী দরজা হতে পারে না। */
    public function activate(int|string $id, string $kind): RedirectResponse
    {
        $spec = $this->spec($kind);

        $this->lists->activate($spec['model']::query()->findOrFail($id));

        return back()->with('saved', __('master_data::message.activated'));
    }

    public function makeDefault(int|string $id, string $kind): RedirectResponse
    {
        $spec = $this->spec($kind);

        // ⛔ যে তালিকায় ডিফল্ট নেই, সেখানে ঠিকানাটাও নেই — আগে সরাসরি পাঠালে অজানা কলামে ৫০০ (মাস্টার লাইন-ধরে নিরীক্ষা, ১৪ অক্টোবর ২০২৬)
        abort_unless($spec['model']::supportsDefault(), 404);

        $record = $spec['model']::query()->findOrFail($id);
        $record->makeDefault();

        return back()->with('saved', __('master_data::message.is_default_now', ['name' => $record->name()]));
    }

    /** প্রমিত তালিকাগুলো — খালি কোম্পানির শুরুর অবস্থা। */
    public function installDefaults(string $kind): RedirectResponse
    {
        $this->lists->installDefaults();

        return back()->with('saved', __('master_data::message.defaults_installed'));
    }

    /**
     * ঘোষিত ঘরগুলোই যাচাই হয়, তার বাইরে কিছু নয়।
     *
     * @param  array<string, mixed>  $spec
     * @return array<string, mixed>
     */
    /**
     * @param  int|string|null  $id  সম্পাদনার সময় নিজের সারিটা — কোডের অনন্যতা মেলানোর জন্য
     *
     * ── কেন `?int` নয় ───────────────────────────────────────────────
     * ঘরটা আগে `?int` ছিল, আর `update()` তাকে দিত রুটের প্যারামিটার —
     * যা HTTP-তে **সবসময় স্ট্রিং**। `declare(strict_types=1)` চালু
     * থাকায় PHP ওটাকে int-এ বদলায় না, ছুঁড়ে দেয়:
     *
     *     Argument #3 ($id) must be of type ?int, string given
     *
     * ফল: **সতেরোটা মাস্টার তালিকার প্রতিটাতেই সম্পাদনা ৫০০**। শুধু
     * সংরক্ষণের পথ, তাই তালিকা ও ফর্ম দিব্যি খুলত — ভাঙত সেভ চাপার পর।
     *
     * ধরা পড়েছে ২৫ আগস্ট ২০২৬, bKash-এর পেমেন্ট মেথডটা খাতের সাথে
     * বাঁধতে গিয়ে।
     *
     * জোর করে `(int)` কাস্ট করা যেত, কিন্তু সেটা মিথ্যা: `$id` এখানে
     * কেবল `whereKeyNot()`-এ যায়, আর সে দুইটাই নেয়। তাই ঘরটা যা আসে
     * তাই বলে।
     */
    private function validated(Request $request, array $spec, int|string|null $id = null): array
    {
        $rules = [
            /*
             * কোড আর বাধ্যতামূলক নয় — খালি রাখলে নাম থেকে বসে।
             *
             * মালিকের সিদ্ধান্ত (২০২৬-০৮-০৯): "সব কোড আগে নিজে বসবে,
             * তারপর কারো লাগলে এডিট করে নতুন কোড বসাবে।"
             *
             * ফর্মে ঘরটা টাইপ করার সাথে সাথেই ভরে যায়, তাই সচরাচর
             * এখানে খালি আসে না। কিন্তু নিয়মটা সার্ভারেও থাকতে হবে:
             * ব্রাউজারের JS বন্ধ থাকলে, বা কেউ ঘরটা মুছে দিলে, অথবা
             * ইমপোর্টে কোড ছাড়া সারি এলে — তিন ক্ষেত্রেই সার্ভারই শেষ
             * কথা।
             */
            'code' => ['nullable', 'string', 'max:32'],
            'name_en' => ['required', 'string', 'max:120'],
            'name_bn' => ['nullable', 'string', 'max:120'],
            'is_default' => ['nullable', 'boolean'],

            // নকল-সতর্কতা পেরিয়ে যাওয়ার সিদ্ধান্ত — DuplicationEngine পড়ে ও
            // মুছে দেয়; সারিতে বসে না
            'allow_duplicate' => ['nullable', 'boolean'],
        ];

        $switches = [];
        $options = $id === null ? $this->options()
            : $this->keepingWhatIsSet($this->options(), $spec, $spec['model']::query()->find($id));

        foreach ($spec['fields'] as $name => $field) {
            $rules[$name] = match ($field['type']) {
                /*
                 * ⛔ সাদা সংখ্যা — মাস্টার লাইন-ধরে নিরীক্ষা, ১৪ অক্টোবর ২০২৬। ⓘ `numeric` `1e3` আর `0x1F`-এর মতো লেখা ছাড়ত, আর
                 * সম্পাদনায় [[MasterListService::sameValue()]]-এর `bccomp()` ওগুলোয় ValueError-এ ৫০০ দিত। সীমা ঘরের নিজের `rules`-এ।
                 */
                'number' => ['nullable', 'numeric', function (string $attribute, mixed $value, \Closure $fail): void {
                    if ($value !== null && $value !== '' && PlainNumber::from($value) === null) {
                        $fail('validation.numeric')->translate();
                    }
                }],
                'switch' => ['nullable', 'boolean'],
                'select' => ['nullable', Rule::in($this->choices($options, $field['options']))],
                default => ['nullable', 'string', 'max:191'],
            };

            /*
             * ঘোষণায় বাড়তি নিয়ম দিলে সেগুলোও যোগ হয়।
             *
             * গাড়ির নম্বরপ্লেট ঐচ্ছিক হলে চলত না — ওটাই চালানে ছাপা
             * হয়, আর খালি প্লেট নিয়ে গাড়ি গেটে দাঁড়ালে কাগজটা
             * অকেজো। কিন্তু "সব ঘর বাধ্যতামূলক" করলে বাকি তালিকাগুলো
             * ভাঙত, তাই নিয়মটা ঘরের সাথেই ঘোষিত।
             */
            if ($field['rules'] ?? false) {
                // ⓘ `array_diff` নয় — সংখ্যার ঘরে একটা Closure-নিয়ম আছে, আর array_diff সেটাকে স্ট্রিং বানাতে গিয়ে ভাঙে
                $rules[$name] = array_values(array_filter($rules[$name], fn ($rule) => $rule !== 'nullable'));
                $rules[$name] = [...$rules[$name], ...$field['rules']];
            }

            if ($field['type'] === 'switch') {
                $switches[$name] = $request->boolean($name);
            }
        }

        // চেকবক্স না দেখালে ব্রাউজার কিছুই পাঠায় না — তখন "মিথ্যা" আর
        // "দেওয়া হয়নি" আলাদা করা যায় না, আর সম্পাদনায় সুইচটা নিজে
        // থেকে বন্ধ হয়ে যেত
        $request->merge($switches + [
            'is_default' => $request->boolean('is_default'),
            'allow_duplicate' => $request->boolean('allow_duplicate'),
        ]);

        $data = $request->validate($rules);

        /*
         * খালি সংখ্যার ঘর ডাটাবেজে যায় না।
         *
         * ── কী ভেঙেছিল ─────────────────────────────────────────────
         * নতুন একক বানানোর সময় Conversion ঘরটা খালি রাখলে সাদা
         * "500 Server Error" আসত। ঘরটায় লাল তারকা নেই, তাই খালি রাখা
         * বৈধ মনে হয় — আর হওয়াও উচিত।
         *
         * ব্রাউজার খালি ঘরের জন্য খালি স্ট্রিং পাঠায়, `nullable` সেটা
         * মেনে নেয়, তারপর সেটা decimal কলামে যায় আর পরে
         * `bccomp('')` PHP 8-এ ValueError ছোড়ে। ব্যবহারকারী দেখেন
         * শুধু একটা সাদা পাতা।
         *
         * ঘরটা বাদ দিলে নতুন সারিতে কলামের নিজের ডিফল্ট বসে (একক ৩৩২
         * রূপান্তরে ১), আর সম্পাদনায় আগের মানটা থেকে যায় — দুইটাই
         * "খালি" শব্দটার সবচেয়ে স্বাভাবিক অর্থ।
         */
        foreach ($spec['fields'] as $name => $field) {
            if ($field['type'] === 'number' && ($data[$name] ?? null) === null) {
                unset($data[$name]);
            }
        }

        /*
         * কোড খালি হলে নামটাই কোড হয়ে বসে — কিন্তু **সম্পাদনার সময়ই কেবল**।
         *
         * ── কেন তৈরির সময়েরটা এখান থেকে সরল (২ সেপ্টেম্বর ২০২৬) ──────
         * নিয়মটা এখন [[MasterListService::create()]]-এ, অর্থাৎ যেখানে
         * সারিটা সত্যিই তৈরি হয়। এখানে রাখলে **শুধু এই ফর্মটা** সুবিধা
         * পেত — আমদানি, সিডার আর ভবিষ্যতের API কোড ছাড়া সারি বানাতে
         * গিয়ে আটকে যেত, আর কারণটা খুঁজতে কেউ কন্ট্রোলারে তাকাত না।
         *
         * সার্ভিসে সরানোয় একটা জিনিস বাড়তি পাওয়া গেছে: সেখানে তালিকার
         * `kind` জানা যায়, তাই প্রচলিত কোডের অভিধান খাটানো যায় —
         * `Kilogram` → `KG`, এখানকার নিয়মে যেটা `KIL` হত।
         *
         * সম্পাদনার পথটা এখানেই থাকে, কারণ ওখানে নিজের সারিটা বাদ দিতে
         * হয়: নইলে কোড না বদলে সেভ করলেই নিজের কোডটাকে "নেওয়া হয়ে গেছে"
         * ধরে CAR2 বসিয়ে দিত।
         */
        /*
         * ⛔ সম্পাদনায় খালি কোড আর নাম থেকে বানানো হয় না — খালি মানে "হাত দিও না", আর সেবা ঠিক তাই করে
         * ([[MasterListService::update()]]; মাস্টার লাইন-ধরে নিরীক্ষা, ১৪ অক্টোবর ২০২৬)। ⓘ আগে এখানে নাম থেকে নতুন কোড বসত: ঘর
         * খালি করে নাম বদলালেই `DISTRIB`-এর মতো কোড নীরবে অন্য কিছু হয়ে যেত।
         */

        /*
         * ⛔ গাছটা দুই স্তরের — মাস্টার লাইন-ধরে নিরীক্ষা, ১৪ অক্টোবর ২০২৬। ⓘ মায়ের তালিকায় সম্পাদনার সারিটা নিজেও থাকত, তাই
         * শ্রেণিটা নিজেই নিজের মা হতে পারত; আর যার Sub Category আছে সে অন্যের Sub হলে গাছ তিন স্তরে — নিচের সারিগুলো পর্দার
         * কোনো ড্রপডাউনে উঠত না ([[options()]]-এর `money_categories`-এর মন্তব্য)।
         */
        if (isset($spec['fields']['parent_id']) && $id !== null && ($data['parent_id'] ?? null) !== null
            && ((string) $data['parent_id'] === (string) $id || $spec['model']::query()->where('parent_id', $id)->exists())) {
            throw ValidationException::withMessages(['parent_id' => __('master_data::validation.parent_two_levels')]);
        }

        return $data;
    }

    /**
     * একটা ড্রপডাউনে সত্যিই যে মানগুলো বসতে পারে।
     *
     * ── কেন যাচাইটা তালিকা থেকেই আসে ───────────────────────────────
     * আগে select-এর নিয়ম ছিল শুধু 'nullable', তাই ফর্ম বাইপাস করে
     * applies_to=যা-খুশি পাঠালে সেটা বসে যেত — আর তালিকার পর্দায়
     * অচেনা মানটা ফাঁকা দেখাত, যেন ঘরটা ভরা হয়নি।
     *
     * নিয়মটা হাতে না লিখে তালিকা থেকে নেওয়া হয়, নাহলে একদিন একটা
     * নতুন ধরন যোগ হত আর যাচাইয়ের তালিকাটা পুরনো থেকে যেত।
     *
     * @param  array<string, mixed>  $options
     * @return list<string|int>
     */
    /**
     * ⛔ সারিটা যা দেখায় তা নিষ্ক্রিয় হলেও তালিকায় থাকে — মাস্টার লাইন-ধরে নিরীক্ষা, ১৪ অক্টোবর ২০২৬।
     *
     * ⓘ ড্রপডাউনগুলো কেবল সক্রিয় সারি দেখায়। তাই করের খাতটা পরে নিষ্ক্রিয় হলে সম্পাদনার ফর্মে ঘরটা "—" দেখাত, আর নাম
     * বদলে সংরক্ষণ করলেই খাতটা **নীরবে মুছে** যেত (যাচাইও ওটা চিনত না)। ⭐ এখন ঐ সারির নিজের মানটা তালিকায় জোড়া থাকে —
     * রাখা যায়, বদলানোও যায়; নতুন কোনো নিষ্ক্রিয় সারি বাছা যায় না।
     *
     * @param  array<string, mixed>  $options
     * @param  array<string, mixed>  $spec
     * @return array<string, mixed>
     */
    private function keepingWhatIsSet(array $options, array $spec, ?\Illuminate\Database\Eloquent\Model $record): array
    {
        foreach ($spec['fields'] as $name => $field) {
            $list = $options[$field['options'] ?? ''] ?? null;
            $value = $record?->getAttribute($name);

            if ($field['type'] !== 'select' || ! $list instanceof \Illuminate\Database\Eloquent\Collection
                || $value === null || $value === '' || $list->contains('id', $value) || $list->isEmpty()) {
                continue;
            }

            $current = $list->getQueueableClass()::query()->find($value);

            if ($current !== null) {
                $options[$field['options']] = $list->concat([$current]);
            }
        }

        return $options;
    }

    private function choices(array $options, string $key): array
    {
        $list = $options[$key] ?? [];

        // মডেলের তালিকা হলে id, ধ্রুবকের তালিকা হলে মানগুলোই
        return $list instanceof Collection
            ? $list->pluck('id')->all()
            : array_values($list);
    }

    /**
     * ড্রপডাউনে যা যা আসবে।
     *
     * @return array<string, mixed>
     */
    private function options(): array
    {
        return [
            'units' => Unit::query()->active()->orderBy('code')->get(),
            'product_categories' => ProductCategory::query()->active()->orderBy('code')->get(),
            'countries' => Country::query()->active()->orderBy('name_en')->get(),
            'drug_classes' => DrugClass::query()->active()->orderBy('name_en')->get(),
            'party_types' => PartyType::query()->active()->orderBy('code')->get(),
            'accounts' => Account::query()->postable()->active()->orderBy('code')->get(),

            /*
             * টাকার খাতগুলোই — নগদ ও ব্যাংক/MFS।
             *
             * পুরো ছক দেখালে কেউ ভুল করে "বিক্রয়" বা "ভাড়া" বেছে
             * ফেলতে পারতেন, আর তখন প্রতিটা বিক্রয়ের টাকা আয়ের খাতে
             * দুইবার বসত। তালিকাটা ছোট রাখাই এখানে পাহারা।
             */
            'money_accounts' => Account::query()->money()->postable()->active()->orderBy('code')->get(),
            'tax_kinds' => Tax::KINDS,
            'person_kinds' => Person::KINDS,
            'payment_kinds' => PaymentMethod::KINDS,
            'applies' => PartyType::APPLIES,
            'contexts' => ReasonCode::CONTEXTS,
            'money_contexts' => MoneyCategory::CONTEXTS,

            /*
             * Sub Category বাছার তালিকা — কেবল **মা-হীন** সারিগুলো।
             *
             * ⚠️ পুরো তালিকা দিলে একটা Sub Category-কে আরেকটার মা বানানো
             * যেত, আর তখন পর্দার দুইটা ড্রপডাউন তিন স্তরের গাছ দেখাতে
             * পারত না — সারিটা কোনো তালিকাতেই উঠত না, নীরবে হারিয়ে যেত।
             */
            'money_categories' => MoneyCategory::query()
                ->active()->whereNull('parent_id')->orderBy('code')->get(),
            'vehicle_types' => VehicleType::query()->active()->orderBy('code')->get(),
            'owner_types' => Vehicle::OWNER_TYPES,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function spec(string $kind): array
    {
        abort_unless(isset(self::KINDS[$kind]), 404);

        $spec = self::KINDS[$kind];

        /*
         * বন্ধ করা তালিকা শুধু মেনু থেকে সরে না, ঠিকানাটাও বন্ধ হয়।
         *
         * মেনু থেকে সরানোই যথেষ্ট মনে হয়, কিন্তু নয়: বুকমার্ক থেকে যায়,
         * পুরনো লিংক ঘোরে, আর কেউ ঠিকানা টাইপ করলে বন্ধ করা পর্দাটা
         * খুলে যেত — তখন সুইচটা কেবল লুকানোর ভান করত।
         */
        if (isset($spec['setting'])) {
            abort_unless((bool) $this->settings->get($spec['setting']), 404);
        }

        return $spec + ['kind' => $kind];
    }

    /**
     * প্রতিটা তালিকার URL অংশ — রুট ফাইলের জন্য।
     *
     * @return array<string, string>
     */
    public static function kinds(): array
    {
        return array_map(fn (array $spec) => $spec['route'], self::KINDS);
    }
}
