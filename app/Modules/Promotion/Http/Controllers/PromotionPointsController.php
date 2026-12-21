<?php

declare(strict_types=1);

namespace App\Modules\Promotion\Http\Controllers;

use App\Core\Services\MenuBuilder;
use App\Core\Services\SettingsService;
use App\Core\Services\SettingsWriter;
use App\Modules\MasterData\Models\ProductCategory;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\View\View;

/**
 * ⭐ পয়েন্ট প্রোগ্রাম — রিওয়ার্ড পয়েন্টের সব নিয়ম এক পাতায়, ভাগে ভাগে (CO/মালিক, ২০ ডিসেম্বর ২০২৬; ১৫ ডিসেম্বরের
 * পয়েন্ট-মেম্বারশিপ নমুনার "সেটিং" পর্দা)।
 *
 * ⓘ ঘরগুলো Promotion মডিউলের ঘোষিত সেটিং, `owned_by` => এই পাতা — সেটিংসের পাতা আর আঁকে না ([[OwnedSettings]])।
 * বসানো হয় [[SettingsWriter]] দিয়ে: সুপার অ্যাডমিনের সুইচ, দ্বিতীয় সই, "যা বদলায়নি তার সারি নয়" — সেটিংসের পাতার একই নিয়ম।
 */
final class PromotionPointsController implements HasMiddleware
{
    /** ভাগ => তার ঘরগুলো */
    public const SECTIONS = [
        'earn' => ['promotion.points_auto', 'promotion.points_per_amount', 'promotion.points_no_earn_above_discount', 'promotion.points_excluded_categories'],
        'spend' => ['promotion.loyalty_point_value', 'promotion.points_min_redeem', 'promotion.points_max_bill_percent'],
        'expiry' => ['promotion.loyalty_valid_days', 'promotion.points_expiry_warn_days', 'promotion.cashback_days'],
        'bonus' => ['promotion.points_join_bonus', 'promotion.points_birthday_bonus', 'promotion.points_referral_bonus'],
        'campaign' => ['promotion.points_campaign_multiplier', 'promotion.points_campaign_from', 'promotion.points_campaign_to'],
        'defer' => ['promotion.points_defer', 'promotion.points_redemption_rate'],
    ];

    private const DATES = ['promotion.points_campaign_from', 'promotion.points_campaign_to'];

    private const CATEGORIES = 'promotion.points_excluded_categories';

    public function __construct(
        private readonly MenuBuilder $menu,
        private readonly SettingsService $settings,
    ) {}

    public static function middleware(): array
    {
        return [new Middleware('can:promotion.loyalty')];
    }

    public function edit(Request $request): View
    {
        $definitions = $this->settings->definitions();
        $sections = [];

        foreach (self::SECTIONS as $section => $keys) {
            foreach ($keys as $key) {
                $sections[$section][] = [
                    'key' => $key,
                    'field' => 'points-'.str_replace(['.', '_'], '-', $key),
                    'label' => __((string) $definitions[$key]['label']),
                    'type' => in_array($key, self::DATES, true) ? 'date' : (string) $definitions[$key]['type'],
                    'value' => $this->settings->get($key),
                    'may' => $this->settings->mayChange($key, $request->user()),
                ];
            }
        }

        $excluded = app(\App\Modules\Promotion\Services\PointsProgram::class)->excludedCategories();

        return view('promotion::points', [
            'menu' => $this->menu->forUser($request->user()),
            'sections' => $sections,
            'categories' => ProductCategory::query()->orderBy('name_en')->get(['id', 'name_en', 'name_bn'])
                ->mapWithKeys(fn ($c) => [(int) $c->id => (string) ($c->name_bn ?: $c->name_en)])->all(),
            'excluded' => $excluded,
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        /** @var array<string, mixed> $submitted ⓘ পুরো অ্যারে — চাবিতে ডট আছে */
        $submitted = (array) $request->input('settings', []);

        // ⓘ তারিখ: ঠিক YYYY-MM-DD, নইলে খালি (খালি = খোলা দিক)
        foreach (self::DATES as $key) {
            if (array_key_exists($key, $submitted)) {
                $day = trim((string) $submitted[$key]);
                $submitted[$key] = preg_match('/^\d{4}-\d{2}-\d{2}$/', $day) === 1 ? $day : '';
            }
        }

        // ⓘ ক্যাটাগরি: টিক না থাকলে ব্রাউজার কিছুই পাঠায় না — `categories_sent` থাকলে তালিকাটা যা এসেছে তাই (খালিও); কেবল এই কোম্পানির
        if ($request->boolean('categories_sent')) {
            $ids = array_values(array_unique(array_filter(array_map('intval', (array) ($submitted[self::CATEGORIES] ?? [])), fn (int $id): bool => $id > 0)));
            $own = $ids === [] ? [] : ProductCategory::query()->whereIn('id', $ids)->pluck('id')->map(fn ($id): int => (int) $id)->sort()->values()->all();
            $submitted[self::CATEGORIES] = $own;
        } else {
            unset($submitted[self::CATEGORIES]);
        }

        /*
         * ⭐ পয়েন্ট প্রথমবার চালু হলে IFRS 15-এর দায়ও সাথে চালু (গভীর অডিট, ২১ ডিসেম্বর ২০২৬): না-খরচ পয়েন্ট আয় নয়, দায় (২১৬৩) —
         *   সুইচটা আলাদা থাকায় পয়েন্ট চালু অথচ দায় বন্ধ থাকত, আয় বেশি দেখাত। ⓘ পরে কেউ জেনে-বুঝে বন্ধ করতে চাইলে আলাদা জমায় পারেন।
         */
        $turningOn = ! (bool) $this->settings->get('promotion.points_auto', false)
            && filter_var($submitted['promotion.points_auto'] ?? false, FILTER_VALIDATE_BOOLEAN);
        if ($turningOn && ! (bool) $this->settings->get('promotion.points_defer', false)) {
            $submitted['promotion.points_defer'] = '1';
        }

        $editable = array_intersect_key($this->settings->definitions(), array_flip(array_merge(...array_values(self::SECTIONS))));

        ['changed' => $changed, 'waiting' => $waiting, 'blocked' => $blocked] = app(SettingsWriter::class)->apply($editable, $submitted, $request->user()); // ⓘ সেটিংসের পাতার একই রূপ — পাহারার দাবি [[AKeySettingWaitsForASecondHandTest]] এটা খোঁজে

        $notes = array_filter([
            $waiting !== [] ? __('system_admin::settings.change_waits', ['names' => implode(', ', $waiting)]) : null,
            $blocked !== [] ? __('system_admin::settings.change_blocked', ['names' => implode(', ', $blocked)]) : null,
        ]);

        if ($notes !== []) {
            session()->flash('setting_waits', $notes);
        }

        return redirect()->route('promotion.points.edit')->with('saved', trans_choice('system_admin::settings.saved', $changed, ['count' => $changed]));
    }
}
