<?php

declare(strict_types=1);

namespace App\Core\Support;

use App\Core\Services\ListExport;
use App\Core\Services\SettingsService;
use Throwable;

/**
 * ⭐ তালিকার কোন কলাম লুকানো — স্থায়ী (মালিক, ২০ ডিসেম্বর ২০২৬: "একবার সেট আপ করে থাকে … পার্মানেন্ট এগুলাই শো করলো")।
 *
 * <p>ক্রম:
 *   ১. ঠিকানায় `hide` থাকলে সেটাই (ফাঁকা = সব দেখাও) — পাঠানো লিংকে সহকর্মী ঠিক একই কলাম দেখেন, আগের মতোই;
 *   ২. নইলে কোম্পানির রাখা পছন্দ (`list.hidden_columns`: পর্দা → লুকানো কলাম) — মালিক/অ্যাডমিন "সবার জন্য রাখুন" চাপলে;
 *   ৩. নইলে শুরুর নিয়ম ([[DEFAULTS]]) — চওড়া তালিকায় সর্বোচ্চ [[MOST_SHOWN]] কলাম; দোকানে রিজার্ভ/হোল্ড/ফ্রি/বসানো-হয়নিও নয়।
 * <p>ⓘ সেটিং কোম্পানির ([[SettingsService]] কোম্পানি ধরে), তাই এক কোম্পানির পছন্দ আরেকটায় যায় না।
 */
final class ListColumns
{
    public const SETTING = 'list.hidden_columns';

    /** তালিকা খুলে চোখে পড়ে সর্বোচ্চ এতগুলো কলাম (ক্রমিক আর অ্যাকশন বাদে) — মালিক, ৩০ ডিসেম্বর ২০২৬ */
    public const MOST_SHOWN = 7;

    /**
     * পর্দা → ব্যবসার ধারা (`*` = সব ধারা) → শুরুতে লুকানো কলাম।
     *
     * ⓘ বাছা হয়েছে যা সারিটা চিনতে বা পরের কাজ ঠিক করতে লাগে না: অন্য কলাম থেকে বেরোয় (মার্জিন, শোধ), বা
     * কেবল বিস্তারিত পাতায় লাগে। ⛔ গ্রাহকের পয়েন্ট আর শাখা কখনো নয় — ও দুটো সব জায়গায় থাকবে (মালিক, ১৯ অক্টোবর ২০২৬)। "কলাম" মেনুতে সব আছে; এক টিকে ফেরে, "সবার জন্য রাখুন" চাপলে স্থায়ী।
     */
    public const DEFAULTS = [
        'customer.index' => ['*' => ['area', 'address', 'owner_name']],
        'supplier.index' => ['*' => ['party_type_id', 'goods_not_billed', 'credit_limit', 'credit_used']],
        'inventory.product.index' => ['*' => ['brand_id', 'barcode', 'margin', 'markup']],
        // ⛔ স্টকে `*` ইচ্ছা করে নেই: ফ্রি, হোল্ড, বসানো-হয়নি মালিক আলাদা কলামে চেয়েছেন ([[TheFreeCartonWasInvisibleEverywhereTest]])
        'inventory.stock.index' => [
            'shop' => ['reserved', 'hold', 'free', 'free_available', 'unplaced', 'unplaced_free'],
        ],
        // ⓘ সরবরাহকারীর নিজের নম্বর থাকে — মালিক আলাদা কলামে চেয়েছেন (১ অক্টোবর ২০২৬)
        'purchase.bill.index' => ['*' => ['due_on', 'branch_id', 'warehouse_id', 'lines_count', 'paid_total', 'created_by']],
        'system_admin.user.index' => ['*' => ['code', 'companies', 'email', 'remarks', 'mobile']],
        'sales.invoice.index' => ['*' => ['due_on']],
        'sales.challan.index' => ['*' => ['warehouse_id']],
        'sales.commission.index' => ['*' => ['rate']],
        'sales.delivery_performance.index' => ['*' => ['order_no']],
        'sales.transport.index' => ['*' => ['mode', 'driver', 'gate_pass']],
        'sales.opportunity.index' => ['*' => ['probability']],
        // ⓘ প্রতিষ্ঠান থাকে — তালিকা থেকে তার পাতায় যাওয়ার একমাত্র পথ (নিরীক্ষা চ১)
        'finance.bank_facility.index' => ['*' => ['kind', 'drawing', 'interest_left']],
        'finance.institution.index' => ['*' => ['contact_person']],
        'finance.insurance.index' => ['*' => ['covers']],
        // ⓘ স্তরের তালিকায় (জেলা, এলাকা, পয়েন্ট…) উপরের প্রতিটা স্তর নিজের কলামে, তাই চওড়া; সব মিলিয়ে যে তালিকা সেটা ছয় কলামেরই
        'master_data.location.level' => ['*' => ['assigned_to']],
        'documents.index' => ['*' => ['version', 'confidentiality', 'updated_at']],
        'accounts.asset.index' => ['*' => ['acquired_on']],
        'accounts.asset.category.index' => ['*' => ['residual']],
        'beauty.commission.index' => ['*' => ['engagement', 'rent', 'freelance']],
        'beauty.membership_plan.index' => ['*' => ['joining_fee', 'service_off', 'product_off', 'branches', 'online']],
        // ⓘ মূল্যমান, দাম আর সাশ্রয় পাশাপাশি থাকে — প্যাকেজ বেচার কথাটাই সেটা
        'beauty.package_plan.index' => ['*' => ['rows', 'validity', 'branches', 'online']],
        'commerce.order.index' => ['*' => ['phone', 'shop']],
        'crm.shop_visit.index' => ['*' => ['address', 'surveyor']],
        'crm.workflow.index' => ['*' => ['waiting', 'skipped']],
        'service.contract.index' => ['*' => ['kind']],
        'service.price.index' => ['*' => ['warranty_days']],
        'service.rma.index' => ['*' => ['rma_case_id']],
        'service.technician.index' => ['*' => ['bench', 'minutes', 'van_warehouse_id']],
        'service.job.index' => ['*' => ['intake_kind']],
        'production.order.index' => ['*' => ['warehouse_id']],
        // ⓘ কী মাল গেছে সেটাই এই তালিকার কথা, তাই নোট থাকে; তৈরি পণ্য আদেশের নম্বরেই চেনা
        'production.jobwork.index' => ['*' => ['product']],
        'restaurant.online.index' => ['*' => ['fee', 'prep_minutes']],
        'restaurant.hygiene.index' => ['*' => ['branch']],
        'sales_intel.distributors.index' => ['*' => ['opening_due']],
        'sales_intel.team.index' => ['*' => ['phone', 'joined_on']],
        // ⓘ আট কলাম, সাত নয়: পাঁচ রকম অঙ্ক, বকেয়া আর অর্জন — অনুমোদিত নমুনায় এই পাতার কথাই সেটা
        'sales_intel.summary.index' => ['*' => ['opening']],
        // ⓘ কখন জমা দিয়েছি থাকে (নমুনা v4, পর্দা ১৮); উৎস নিজের তালিকায় প্রায় সবসময় একই
        'sales_intel.submitted.index' => ['*' => ['source']],
    ];

    /** এই অনুরোধের পর্দার চাবি — দৃশ্য সংরক্ষণের একই ([[ScreenAddress::of()]]) */
    public static function screen(): string
    {
        return (string) (ScreenAddress::of(request()->route()) ?? '');
    }

    /** @return list<string> */
    public static function hidden(?string $screen = null): array
    {
        if (request()->has('hide')) {
            return self::parse(PhoneInput::posted(request(), 'hide'));
        }

        $screen ??= self::screen();

        if ($screen === '') {
            return [];
        }

        // ⛔ ফাইলে সব কলাম — শুরুর সাতটা কেবল পর্দার জায়গার জন্য; নইলে Excel-এ তথ্য চুপচাপ কম যেত। কোম্পানি নিজে যা লুকিয়েছে সেটা ফাইলেও নেই
        return self::saved($screen) ?? (app(ListExport::class)->wanted() ? [] : self::kindDefault($screen));
    }

    /** কোম্পানির রাখা পছন্দ — না থাকলে null (তখন শুরুর নিয়ম) */
    public static function saved(string $screen): ?array
    {
        try {
            $all = app(SettingsService::class)->get(self::SETTING);
        } catch (Throwable) {
            return null;
        }

        $all = is_string($all) ? json_decode($all, true) : $all;

        return is_array($all) && array_key_exists($screen, $all) ? self::parse((string) $all[$screen]) : null;
    }

    /** কোম্পানির পছন্দ রাখা; [$hidden] ফাঁকা = সব দেখাও (শুরুর নিয়মও নয়) */
    public static function save(string $screen, array $hidden): void
    {
        $settings = app(SettingsService::class);
        $all = $settings->get(self::SETTING);
        $all = is_string($all) ? (json_decode($all, true) ?: []) : (is_array($all) ? $all : []);
        $all[$screen] = implode(',', self::parse(implode(',', $hidden)));
        $settings->set(self::SETTING, $all);
    }

    /** @return list<string> */
    private static function kindDefault(string $screen): array
    {
        $byKind = self::DEFAULTS[$screen] ?? [];
        if ($byKind === []) {
            return [];
        }

        try {
            $kind = app(CreateMenu::class)->kind();
        } catch (Throwable) {
            $kind = '*';
        }

        return $byKind[$kind] ?? $byKind['*'] ?? [];
    }

    /** @return list<string> */
    private static function parse(string $raw): array
    {
        return array_values(array_unique(array_filter(array_map(
            fn (string $k) => trim($k),
            explode(',', $raw),
        ), fn (string $k) => $k !== '' && preg_match('/^[a-z0-9_.]{1,60}$/', $k) === 1)));
    }
}
