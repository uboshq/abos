<?php

declare(strict_types=1);

namespace App\Modules\Commerce\Demo;

use App\Core\Services\SettingsService;
use App\Modules\Commerce\Models\Bundle;
use App\Modules\Commerce\Models\ContentPage;
use App\Modules\Commerce\Models\Experiment;
use App\Modules\Commerce\Models\FreeDeliveryRule;
use App\Modules\Commerce\Models\SearchWord;
use App\Modules\Commerce\Models\ShopNotice;
use App\Modules\Commerce\Models\ShopPause;
use App\Modules\Commerce\Models\Storefront;
use App\Modules\Commerce\Services\Experiments;
use App\Modules\Commerce\Services\FreeDelivery;
use App\Modules\Commerce\Services\SearchWords;
use App\Modules\Commerce\Services\ShopNotices;
use App\Modules\Commerce\Services\ShopPauses;
use App\Modules\Inventory\Models\Product;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Second batch of the sample shop (demo walk, 20 Dec 2026): the shop's set-up and marketing screens were empty on the demo -
 *   free delivery, A/B tests, bundles, content pages, search words, a notice bar and a planned closing day.
 *
 * Through the same services the screens use ([[FreeDelivery::propose()]] waits for its signature where the company signs it,
 *   [[Experiments::start()]], [[SearchWords::add()]], [[ShopNotices::add()]], [[ShopPauses::set()]]); bundles, pages and the
 *   draft test are plain rows, as their own screens save them. ⛔ The closing day is two weeks ahead, so the demo shop stays open.
 *
 * Runs after [[CommerceDemoSeeder]] on the shop it made (DEMOSHOP); safe to run again - every row looked up by its name, slug
 *   or words, one transaction, MARK written last.
 */
final class CommerceDemoExtras
{
    public const MARK = 'commerce.demo_extras_at';

    /** name => [product code suffix => qty] */
    private const BUNDLES = [
        'Breakfast pack' => ['01' => 1, '05' => 1, '06' => 1],
        'Bath care set' => ['12' => 1, '13' => 1, '15' => 1],
    ];

    /** slug => [title en, title bn, body en, in footer, product code suffixes] */
    private const PAGES = [
        'about-us' => ['About us', 'আমাদের কথা', 'A family grocery and home-goods shop in Dhaka, online since this year. Orders before 2 pm leave the same day.', true, []],
        'delivery-and-returns' => ['Delivery and returns', 'ডেলিভারি ও ফেরত', 'Inside Dhaka in 24 hours, cash on delivery. A damaged item comes back within 7 days with its bill.', true, []],
        'breakfast-picks' => ['Breakfast picks', 'সকালের নাস্তার বাছাই', 'Tea, coffee, honey and dates - the morning table in one page.', false, ['01', '02', '05', '06']],
    ];

    private const WORDS = ['tea, cha, chai', 'coffee, kofi', 'towel, gamcha', 'oil, tel'];

    private const FREE_OVER = '2000';

    public function __construct(private readonly SettingsService $settings) {}

    /** @return array{done: bool, made: array<string, int>} */
    public function run(): array
    {
        $shop = Storefront::query()->where('code', 'DEMOSHOP')->first();

        if ($shop === null || filled($this->settings->get(self::MARK))) {
            return ['done' => false, 'made' => []];
        }

        return DB::transaction(function () use ($shop): array {
            $made = [
                'free_delivery' => $this->freeDelivery($shop),
                'tests' => $this->tests($shop),
                'bundles' => $this->bundles($shop),
                'pages' => $this->pages($shop),
                'words' => $this->words($shop),
                'notice' => $this->notice($shop),
                'closing_day' => $this->closingDay($shop),
            ];
            $this->settings->set(self::MARK, now()->toIso8601String());

            return ['done' => true, 'made' => $made];
        });
    }

    /** ⓘ PHP turns a key like '12' into the integer 12 (only '01'-'09' stay strings) - so a code suffix may come as either */
    private function product(int|string $suffix): Product
    {
        return Product::query()->where('code', 'CDM-'.str_pad((string) $suffix, 2, '0', STR_PAD_LEFT))->firstOrFail();
    }

    private function freeDelivery(Storefront $shop): int
    {
        if (FreeDeliveryRule::query()->where('storefront_id', $shop->id)->exists()) {
            return 0;
        }
        /*
         * ⓘ নমুনা সারি সইয়ে যায়; যে কোম্পানিতে অনুমোদন চালু অথচ ফ্রি ডেলিভারির ধাপ নেই, সেখানে নিয়ম ফেরে (fail-closed, abos-64 ১৮ ডিসেম্বর)
         *   — তখন নমুনাটা খসড়া হয়ে থাকে (চালু নয়, সইয়ে পাঠানো যায় পরে), পুরো ডেমো থামে না (rt22b: TheDemoShopFillsOnlyADemoCompanyOnceTest)।
         *   ⛔ অন্য যেকোনো ভুল আগের মতোই থামায়।
         */
        try {
            app(FreeDelivery::class)->propose($shop, self::FREE_OVER);
        } catch (\Illuminate\Validation\ValidationException $e) {
            if (($e->errors()['min_goods'][0] ?? null) === __('commerce::free_delivery.refuse.no_signer')) {
                FreeDeliveryRule::query()->create(['company_id' => $shop->company_id, 'storefront_id' => $shop->id, 'min_goods' => self::FREE_OVER,
                    'status' => FreeDeliveryRule::DRAFT, 'created_by' => auth()->id()]);

                return 1;
            }

            throw $e;
        }

        return 1;
    }

    /** a banner test that runs, and a sort test kept as a draft (one test runs at a time in a shop) */
    private function tests(Storefront $shop): int
    {
        $made = 0;
        $rows = [
            'Home banner wording' => ['banner', ['text' => 'Free delivery over 2000 Tk'], ['text' => 'Order before 2 pm - it reaches you today'], true],
            'Listing order' => ['sort', ['sort' => 'picks'], ['sort' => 'price_low'], false],
        ];

        foreach ($rows as $name => [$kind, $a, $b, $run]) {
            if (Experiment::query()->where('storefront_id', $shop->id)->where('name', $name)->exists()) {
                continue;
            }
            $test = Experiment::query()->create(['company_id' => $shop->company_id, 'storefront_id' => $shop->id, 'name' => $name, 'kind' => $kind,
                'variant_a' => $a, 'variant_b' => $b, 'split_b' => 50, 'sample_size' => Experiments::SAMPLE_DEFAULT,
                'status' => Experiment::DRAFT, 'created_by' => auth()->id()]);
            if ($run && ! Experiment::query()->where('storefront_id', $shop->id)->where('status', Experiment::RUNNING)->exists()) {
                app(Experiments::class)->start($test);
            }
            $made++;
        }

        return $made;
    }

    private function bundles(Storefront $shop): int
    {
        $made = 0;
        $sort = 0;

        foreach (self::BUNDLES as $name => $items) {
            $sort += 10;
            if (Bundle::query()->where('storefront_id', $shop->id)->where('name_en', $name)->exists()) {
                continue;
            }
            $bundle = Bundle::query()->create(['company_id' => $shop->company_id, 'storefront_id' => $shop->id, 'name_en' => $name,
                'sort' => $sort, 'is_active' => true, 'created_by' => auth()->id()]);
            foreach ($items as $suffix => $qty) {
                $bundle->items()->create(['product_id' => $this->product($suffix)->id, 'qty' => $qty]);
            }
            $made++;
        }

        return $made;
    }

    private function pages(Storefront $shop): int
    {
        $made = 0;
        $sort = 0;

        foreach (self::PAGES as $slug => [$title, $titleBn, $body, $footer, $codes]) {
            $sort += 10;
            if (ContentPage::query()->where('storefront_id', $shop->id)->where('slug', $slug)->exists()) {
                continue;
            }
            ContentPage::query()->create(['company_id' => $shop->company_id, 'storefront_id' => $shop->id, 'slug' => $slug,
                'title_en' => $title, 'title_bn' => $titleBn, 'body_en' => $body, 'seo_description' => $body,
                'products' => array_map(fn (string $s) => (int) $this->product($s)->id, $codes),
                'sort' => $sort, 'is_published' => true, 'in_footer' => $footer, 'created_by' => auth()->id()]);
            $made++;
        }

        return $made;
    }

    private function words(Storefront $shop): int
    {
        $made = 0;

        foreach (self::WORDS as $words) {
            if (SearchWord::query()->where('storefront_id', $shop->id)->where('words', $words)->exists()) {
                continue;
            }
            app(SearchWords::class)->add($shop, $words, auth()->id());
            $made++;
        }

        return $made;
    }

    private function notice(Storefront $shop): int
    {
        if (ShopNotice::query()->where('storefront_id', $shop->id)->exists()) {
            return 0;
        }
        app(ShopNotices::class)->add($shop, ['starts_at' => CarbonImmutable::now(), 'ends_at' => CarbonImmutable::now()->addDays(30),
            'text_en' => 'Free delivery on orders over 2000 Tk inside Dhaka', 'text_bn' => 'ঢাকার ভিতরে 2000 টাকার বেশি অর্ডারে ডেলিভারি ফ্রি',
            'link_url' => null, 'tone' => 'info'], auth()->id());

        return 1;
    }

    /** ⛔ two weeks ahead and one day long - the demo shop never closes by this */
    private function closingDay(Storefront $shop): int
    {
        if (ShopPause::query()->where('storefront_id', $shop->id)->exists()) {
            return 0;
        }
        $day = CarbonImmutable::today()->addDays(14);
        app(ShopPauses::class)->set($shop, ['starts_at' => $day, 'ends_at' => $day->addDay(),
            'message_en' => 'Closed for the yearly stock count - orders open again the next morning.',
            'message_bn' => 'বছরের মাল গোনার জন্য বন্ধ - পরের দিন সকালে আবার অর্ডার নেওয়া হবে।'], auth()->id());

        return 1;
    }
}
