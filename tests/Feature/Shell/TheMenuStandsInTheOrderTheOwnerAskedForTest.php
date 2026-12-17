<?php

declare(strict_types=1);

namespace Tests\Feature\Shell;

use App\Core\Module\ModuleDefinition;
use App\Core\Module\ModuleRegistry;
use App\Core\Services\MenuBuilder;
use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Models\User;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * সাইডবারের ক্রম — মালিকের দেওয়া কাঠামো, ২ সেপ্টেম্বর ২০২৬।
 *
 * ── কেন এটার একটা টেস্ট দরকার ────────────────────────────────────────
 * ক্রমটা আসে বারোটা আলাদা `module.php`-র `nav` ঘোষণা থেকে। অর্থাৎ এটা
 * এমন এক জিনিস যা **কোথাও এক জায়গায় লেখা নেই** — যে কেউ নিজের মডিউলের
 * `order` বদলে দিলে পুরো তালিকা নড়ে যাবে, আর কোনো ভুলের বার্তা আসবে না।
 * ছড়ানো ঘোষণার সুবিধা (§১৯.৭) আর তার ঝুঁকি একই মুদ্রার দুই পিঠ; এই
 * ফাইলটা সেই ঝুঁকির দিকটা ধরে রাখে।
 *
 * ── কেন এখানে মডিউলের নাম লেখা আছে, অথচ কোরে নেই ─────────────────────
 * কোরে নাম লেখা নিষিদ্ধ কারণ কোরকে জানতে হয় না কারা আছে। কিন্তু টেস্টের
 * কাজই হলো **মালিক যা চেয়েছেন তা হুবহু লিখে রাখা** — নাম ছাড়া সেটা লেখা
 * যায় না, আর তালিকাটা এখানে না থাকলে টেস্টটা শুধু বলত "কিছু একটা ক্রমে
 * আছে", যা কোনো পাহারা নয়।
 */
class TheMenuStandsInTheOrderTheOwnerAskedForTest extends TestCase
{
    use RefreshDatabase;

    /**
     * মালিকের পাঠানো তালিকা, হুবহু — ২ সেপ্টেম্বর ২০২৬।
     *
     * ড্যাশবোর্ড এখানে নেই: ওটা কোনো মডিউল নয়, [[shell.sidebar]] ওটাকে
     * রেলের মাথায় আলাদা করে আঁকে।
     */
    private const AS_HE_ASKED = [
        /*
         * ⭐ এক করা মডিউল — মালিক, ২০ নভেম্বর ২০২৬: অর্থ আর স্থায়ী সম্পদ "হিসাব ও অর্থ"-এর ভিতরে; গ্রাহক, বাকি নিয়ন্ত্রণ আর অফার
         * বিক্রয়ের ভিতরে; সরবরাহকারী ক্রয়ের ভিতরে (nav.under)। ⓘ ওদের নিজের টাইল নেই, তাই এই তালিকা থেকে উঠে গেল; ভিতরে বসা
         * [[test_a_guest_module_sits_inside_its_host()]] দেখে।
         */
        ['finance', 'accounts'],

        /*
         * ── গেল, আর ফিরে এল — একই দিনে, ৪ সেপ্টেম্বর ২০২৬ ──────────────
         * সকালে মালিক গ্রাহককে বিক্রয়ের ভেতরে আর সরবরাহকারীকে ক্রয়ের
         * ভেতরে ঢোকাতে বলেছিলেন, আর এই দুইটা সারি তখন এখান থেকে উঠে
         * গিয়েছিল। **বিকেলে তিনি নিজেই ফিরিয়ে নিয়েছেন** — *"আগের মতো
         * বাইরেই রাখো, সেটাই মনে হয় ভালো।"*
         *
         * তাই তালিকাটা আবার ২ সেপ্টেম্বরের রূপে। ⓘ ইতিহাসটা রাখা হলো
         * কারণ `MenuBuilder`-এ ভেতরে বসানোর যন্ত্রটা এখনো আছে, আর ছয় মাস
         * পরে কেউ ওটা দেখে ভাববেন তালিকাটা ভুল।
         */
        /*
         * ⭐ মালের পথ ধরে — মালিকের সিদ্ধান্ত, ৫ সেপ্টেম্বর ২০২৬:
         * *"সরবরাহকারী · ক্রয় · মজুদ · গ্রাহক · বিক্রয় · রেস্টুরেন্ট
         * এইভাবে বসাবে।"*
         *
         * ⓘ সরবরাহকারী মাল দেন → আমরা কিনি → গুদামে ঢোকে → গ্রাহক আসেন
         * → বিক্রি হয়। ⚠️ আগে গ্রাহক সবার আগে বসত; কিন্তু কাগজের দিক
         * থেকে তিনি আসেন **মাল আসার পরে**, আর ডিপোর দিনটাও শুরু হয়
         * গাড়ি দিয়ে। ⭐ ক্রমটাই নতুন কর্মীকে ব্যবসাটা শিখিয়ে দেয়।
         */
        // ⭐ গ্রাহক আর সরবরাহকারী নিজের টাইলে আবার (মালিক, ১৬ ডিসেম্বর ২০২৬) — মালের পথ ধরে, ৫ সেপ্টেম্বরের ক্রমে
        ['business', 'supplier'],
        ['business', 'purchase'],
        ['business', 'inventory'],
        ['business', 'customer'],

        ['business', 'sales'],

        /*
         * ⭐ রেস্টুরেন্ট বিক্রয়ের ঠিক পরে — মালিকের সিদ্ধান্ত,
         * ৫ সেপ্টেম্বর ২০২৬।
         *
         * ⓘ ওটা বিক্রয়েরই একটা রূপ: টেবিল, অর্ডার, রান্নাঘর। আলাদা
         * ভাগে রাখলে যিনি রেস্টুরেন্ট চালান তাঁকে দুই জায়গায় ঘুরতে হত।
         *
         * ⚠️ মডিউলটা আগে থেকেই ঠিক ওখানেই বসত (`business`, order ৬০) —
         * কেবল এই তালিকায় লেখা ছিল না, তাই ৩ সেপ্টেম্বর থেকে দুইটা
         * পরীক্ষা লাল ছিল। ⓘ কোডের ভুল নয়, একটা অমীমাংসিত প্রশ্ন।
         */
        // ⭐ সেলস ইন্টেলিজেন্স (মালিক, ২৮ নভেম্বর ২০২৬) — বিক্রয়ের ঠিক পরে, রেস্তোরাঁর আগে (nav.order 55)
        ['business', 'sales_intel'],
        // ⭐ POS কাউন্টার (মালিক, ৪ ডিসেম্বর ২০২৬) — নতুন মডিউল, রেস্টুরেন্টের আগে (একই কাউন্টার ইঞ্জিন)
        ['business', 'pos'],
        ['business', 'restaurant'],
        // ⭐ সার্ভিস ম্যানেজমেন্ট (১৬ ডিসেম্বর ২০২৬) — রেস্টুরেন্টের পরে (nav.order 72)
        ['business', 'service'],

        ['people', 'hr'],
        // ⓘ নিয়ন্ত্রণ ও নিরীক্ষা এখন "সিস্টেম ও প্রশাসন"-এর ভিতরে (মালিক, ২৩ নভেম্বর ২০২৬) — নিজের টাইল নেই; ভিতরে বসা
        //   [[test_a_guest_module_sits_inside_its_host()]] দেখে
        ['people', 'approval'],

        /*
         * ⭐ মাস্টার ডাটা এখন সিস্টেমের ভাগে, প্রশাসনের **উপরে** —
         * মালিকের সিদ্ধান্ত, ৫ সেপ্টেম্বর ২০২৬: *"উপরের মাস্টার ডাটা
         * সিস্টেমের উপরে নিয়ে আসো।"*
         *
         * ⓘ আগে সে `top` ভাগে একা বসত, সবার উপরে। ⚠️ কিন্তু মাস্টার
         * ডাটা রোজকার কাজ নয় — একবার বসিয়ে বছরের পর বছর ছোঁয়া হয় না,
         * ঠিক প্রশাসনের মতোই। উপরে থাকায় সে রোজ চোখে পড়ত আর রোজকার
         * মডিউলগুলোকে এক ধাপ নামিয়ে দিত।
         */
        ['system', 'master_data'],

        ['system', 'system_admin'],

        /*
         * ⭐ ডকুমেন্ট প্রশাসনের ঠিক নিচে — মালিক, ১০ অক্টোবর ২০২৬: নতুন মডিউলগুলো সিস্টেম প্রশাসনের নিচে। ⓘ আগের নির্দেশ ছিল
         * মাস্টার ডাটা আর প্রশাসনের মাঝে (৩০ সেপ্টেম্বর: *"DOC system r MDM er majkhane dibe"*) — নতুন নির্দেশ সেটা বদলেছে।
         */
        /*
         * ⭐ নতুন মডিউলগুলো সিস্টেম প্রশাসনের নিচে, এই ক্রমে — মালিক, ১০ অক্টোবর ২০২৬: মালিকের কেন্দ্র (১১), ডকুমেন্ট (১২),
         * বিজ্ঞপ্তি (১৩), স্থায়ী সম্পদ (১৪)। ⓘ মালিকের কেন্দ্র আগে সবার উপরে (`top`) বসত — নকশায় জায়গা লেখা ছিল না, আর
         * এই নির্দেশ সেই খোলা প্রশ্নের উত্তর।
         */
        ['system', 'executive'],
        ['system', 'documents'],
        ['system', 'notification'],
        // ⭐ কোপাইলট (১১ নভেম্বর ২০২৬) — একই নিয়মে বিজ্ঞপ্তির নিচে (স্থায়ী সম্পদ এখন হিসাব ও অর্থের ভিতরে); উপরের বারে মগজের বোতামও আছে
        ['system', 'assistant'],
        // ⭐ মেইল (মালিক, ২৬ নভেম্বর ২০২৬: আলাদা মডিউল, নিজের ট্যাবে) — একই নিয়মে কোপাইলটের নিচে (nav.order 16)
        ['system', 'mail'],

        /*
         * ⓘ ব্যাকআপ আগে এখানে সবার শেষে নিজের টাইলে বসত (মালিকের সিদ্ধান্ত: বছরে দুইবারের কাজ, তবু মেনুতে থাকতেই হবে — ২৫ আগস্ট
         * ssh ছাড়া জানা যেত না ব্যাকআপ ঠিক আছে কি না)। ⭐ ২৩ নভেম্বর ২০২৬ থেকে "সিস্টেম ও প্রশাসন"-এর ভিতরে, শেষ ভাগে — মেনুতে
         * আছে, টাইল নেই; ভিতরে বসা [[test_a_guest_module_sits_inside_its_host()]] দেখে।
         */
    ];

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        CompanyContext::clear();
    }

    protected function tearDown(): void
    {
        CompanyContext::clear();
        parent::tearDown();
    }

    /**
     * মালিকের মেনু — **তাঁর কোম্পানিতে দাঁড়িয়ে**।
     *
     * ── ⚠️ কেন মোড়কটা লাগল, ৭ সেপ্টেম্বর ২০২৬ ──────────────────────────
     * এই ফাইলের `setUp()` ইচ্ছে করেই প্রসঙ্গ পরিষ্কার করে — শেলের দাবি
     * অনেকগুলোই "প্রসঙ্গ ছাড়া কী হয়" নিয়ে।
     *
     * ⓘ কিন্তু teams চালু হওয়ার পর `MenuBuilder` প্রতিটা সারিতে
     * `$user->can()` দেখে, আর সেই প্রশ্নের উত্তর চলতি টিমের উপর নির্ভর
     * করে। ⛔ প্রসঙ্গ ছাড়া `can()` সবসময় "না" বলে, তাই মেনুটা **খালি**
     * আসত — আর দাবিগুলো "মেনু খালি" বলে লাল হত, যদিও মেনু ঠিকই আছে।
     *
     * ⭐ আর এটাই সত্যি অবস্থা: মানুষ মেনু দেখেন একটা কোম্পানিতে দাঁড়িয়ে।
     *
     * @return array<int, array<string, mixed>>
     */
    private function menuOf(User $user): array
    {
        return CompanyContext::forCompany(
            // ⓘ চলতি কোম্পানি না থাকলে ডেমোর TDEPOT — আগে এখানে নেই-এমন `$this->company()` ডাকা হত, তাই null-এ Error দিত (phpstan L1)
            (int) ($user->current_company_id ?? \App\Models\Company::query()->where('code', 'TDEPOT')->value('id')),
            fn () => app(MenuBuilder::class)->forUser($user),
        );
    }

    private function owner(): User
    {
        return User::query()->where('email', 'owner@abos.test')->firstOrFail();
    }

    public function test_the_sidebar_stands_in_the_order_he_asked_for(): void
    {
        /*
         * ⭐ প্রতিটা মডিউলের সুইচ খোলা হয় — ২৫ সেপ্টেম্বর ২০২৬।
         *
         * ── ⛔ পাহারাটা তিন দিন লাল ছিল, আর কেউ টের পায়নি ──────
         * ২২ সেপ্টেম্বরে (`3ad894e2`) রেস্টুরেন্ট মডিউলটা ইচ্ছাকৃতভাবে
         * বন্ধ হয়েছে — `restaurant.enabled`, default `false`, কারণ কেউ এখনো
         * রান্নাঘর চালায় না। ⓘ বন্ধ মডিউলের সারি মেনুতে আসে না, আর
         * এই পাহারার পরিকল্পিত সারিগুলো সবই রেস্টুরেন্টের।
         *
         * ── ⚠️ কেন সুইচ খোলা, আশার তালিকা ছাঁটা নয় ────────────
         * ⓘ তালিকা ছাঁটলে দাবিটা আজকের **সুইচের অবস্থা** মাপত —
         * যা ব্যবসার সিদ্ধান্ত, ঘোষণার সত্যতা নয়। ⛔ আর কালকে আরেকটা
         * মডিউল বন্ধ হলে পাহারাটা আবার লাল হত, আর কেউ আবার ছাঁটত।
         *
         * ⭐ সুইচ খুললে দাবিটা যা বলে ঠিক তাই মাপে।
         */
        CompanyContext::forCompany((int) $this->owner()->current_company_id, function (): void {
            $switches = app(SettingsService::class);

            // ⓘ only declared switches — every module with a menu row has one (the messenger too, since its row "বার্তা ও কল", 23 Nov 2026)
            $declared = $switches->definitions();
            foreach (app(ModuleRegistry::class)->all() as $one) {
                if (isset($declared[$one->code.'.enabled'])) {
                    $switches->set($one->code.'.enabled', true);
                }
            }

            $switches->flush();
        });

        $menu = $this->menuOf($this->owner());

        $actual = array_map(
            static fn (array $m): array => [$m['section'], $m['code']],
            $menu,
        );

        $this->assertSame(
            self::AS_HE_ASKED,
            $actual,
            "সাইডবারের ক্রম মালিকের দেওয়া কাঠামোর সাথে মেলেনি।\n"
            .'ক্রমটা `module.php`-র nav.section আর nav.order থেকে আসে — '
            .'একটা মডিউলের order বদলালে পুরো তালিকা নড়ে।',
        );
    }

    /**
     * নির্ভরতার ক্রম আর চোখের ক্রম — দুইটা আলাদা, আর আলাদাই থাকতে হবে।
     *
     * এই টেস্টটা নিশ্চিত করে যে দুইটা সত্যিই ভিন্ন। এক হয়ে গেলে বুঝতে
     * হবে কেউ মেনুর ক্রম ফিরিয়ে নিয়েছে [[ModuleRegistry::sortByDependency()]]-তে,
     * আর তখন পরের মডিউলটা যোগ করলেই মেনু আবার নিজে থেকে নড়বে।
     */
    public function test_the_human_order_is_not_the_boot_order(): void
    {
        /*
         * ⓘ ২১ নভেম্বর থেকে বার্তার (messenger) মেনু-সারি ছিল না, তাই সে এই তুলনার বাইরে ছিল। ⭐ ২৩ নভেম্বর ২০২৬ থেকে তার একটা সারি
         *   ("বার্তা ও কল") আর সে বিজ্ঞপ্তির অতিথি (মালিক: "যোগাযোগ = নোটিফিকেশন + বার্তা ও কল") — তাই আবার সব মডিউল গোনা হয়,
         *   কাউকে বাদ দিয়ে নয়; বার্তা নিচের অতিথিদের দলে।
         */
        $boot = array_map(
            static fn (ModuleDefinition $d): string => $d->code,
            array_values(app(ModuleRegistry::class)->all()),
        );
        foreach (app(ModuleRegistry::class)->all() as $d) {
            $this->assertNotSame([], $d->menu, "⛔ {$d->code}: মেনু-সারি নেই — রেলেও নেই, কোনো আশ্রয়দাতার ভিতরেও নেই");
        }

        $human = array_column(self::AS_HE_ASKED, 1);

        $this->assertNotSame(
            $boot,
            $human,
            'নির্ভরতার ক্রম আর সাইডবারের ক্রম এক হয়ে গেছে। '
            .'দুইটা আলাদা প্রশ্নের উত্তর — একটা মেশিনের, একটা মানুষের।',
        );

        /*
         * তবু দুইটাতে একই মডিউলগুলোই থাকতে হবে, নাহলে একটা কোথাও হারিয়েছে।
         *
         * রেলে এখন সবাই থাকে না: যারা `nav.under` দিয়ে অন্যের ভেতরে বসে
         * তাদের নিজের টাইল নেই। তাই তুলনাটা রেল **আর** অতিথিদের নিয়ে —
         * এতে "হারিয়ে গেছে" আর "ভেতরে বসেছে" আলাদা থাকে। প্রথমটা ভুল,
         * দ্বিতীয়টা মালিকের সিদ্ধান্ত।
         */
        $guests = array_map(
            static fn (ModuleDefinition $d): string => $d->code,
            array_values(array_filter(
                app(ModuleRegistry::class)->all(),
                static fn (ModuleDefinition $d): bool => isset($d->nav['under']),
            )),
        );

        /*
         * ⓘ প্ল্যাটফর্ম মডিউল (১৫ ডিসেম্বর ২০২৬) কেবল Platform Admin-এর মেনুতে — কোম্পানির মালিকের সাইডবারে নয়, তাই উপরের তালিকায়ও নয়।
         *   ⛔ ছাড়টা কেবল তখনই খাটে, যখন সত্যিই মালিকের মেনুতে নেই।
         */
        $platformOnly = ['platform'];
        foreach ($platformOnly as $code) {
            $this->assertNotContains($code, array_column($this->menuOf($this->owner()), 'code'), "⛔ {$code} মালিকের সাইডবারে এল — তাহলে উপরের তালিকায় বসাতে হবে");
        }

        sort($boot);
        $sortedHuman = array_merge($human, $guests, $platformOnly);
        sort($sortedHuman);

        $this->assertSame($sortedHuman, $boot, 'দুইটা ক্রমে একই মডিউলগুলো নেই।');
    }

    /**
     * অতিথি মডিউল সত্যিই আশ্রয়দাতার ভেতরে বসেছে — হারিয়ে যায়নি।
     *
     * ── কেন এই পাহারাটা দরকার ────────────────────────────────────────
     * উপরের `AS_HE_ASKED` থেকে গ্রাহক ও সরবরাহকারী তুলে দেওয়া হয়েছে।
     * ওই একটা বদল **নিজে থেকেই** সবুজ থাকত যদি মডিউল দুইটা রেল থেকে
     * উধাও হয়ে যেত আর কোথাও না বসত — অর্থাৎ পর্দাগুলো আর কোনো মেনু
     * থেকে খোলা যেত না, আর কোনো টেস্ট কিছু বলত না।
     *
     * তাই এখানে **উল্টো দিকটা** দেখা হয়: সারিগুলো আশ্রয়দাতার টাইলে
     * আছে তো? আর অতিথির নিজের টাইলটা সত্যিই নেই তো?
     */
    public function test_a_guest_module_sits_inside_its_host(): void
    {
        $menu = $this->menuOf($this->owner());
        $codes = array_column($menu, 'code');

        $guests = array_filter(
            app(ModuleRegistry::class)->all(),
            static fn (ModuleDefinition $d): bool => isset($d->nav['under']),
        );

        /*
         * ⚠️ আজ একটাও অতিথি নেই — মালিক ৪ সেপ্টেম্বর সিদ্ধান্ত ফিরিয়ে
         * নিয়েছেন, তাই গ্রাহক ও সরবরাহকারী আবার নিজের টাইলে।
         *
         * ── কেন এটা চুপচাপ সবুজ হয় না ────────────────────────────────
         * খালি তালিকার উপর চালানো লুপ **সবসময় পাস করে**, আর তখন এই
         * ফাইলটা দেখে মনে হত পাহারাটা কাজ করছে। কেউ কাল আবার `under`
         * বসালে সে ভাবত গার্ডটা তাকে দেখছে — অথচ ওটা মাস ছয়েক ধরে
         * কিছুই দেখেনি।
         *
         * তাই জোরে বলে থামা: পাহারাটা আছে, কিন্তু আজ পাহারা দেওয়ার
         * কিছু নেই।
         */
        if ($guests === []) {
            $this->markTestSkipped(
                'কোনো মডিউল nav.under ঘোষণা করে না, তাই ভেতরে বসার কিছু নেই। '
                .'কেউ আবার under বসালে এই পরীক্ষাটা নিজে থেকেই জেগে উঠবে।'
            );
        }

        foreach ($guests as $module) {
            $host = $module->nav['under'] ?? null;

            if ($host === null) {
                continue;
            }

            $this->assertNotContains(
                $module->code,
                $codes,
                "{$module->code} নিজের টাইল নিয়েই রেলে দাঁড়িয়ে আছে, অথচ তার nav.under বলছে "
                ."সে {$host}-এর ভেতরে বসার কথা।",
            );

            $tile = collect($menu)->firstWhere('code', $host);

            $this->assertNotNull(
                $tile,
                "{$module->code}-এর আশ্রয়দাতা {$host} মেনুতেই নেই, তাই তার সারিগুলো কোথাও বসেনি।",
            );

            $this->assertContains(
                $module->code,
                $tile['codes'],
                "{$host}-এর টাইল {$module->code}-এর রুটগুলো নিজের বলে চেনে না, তাই ওই পাতাগুলোয় "
                .'কোনো টাইলে "এখানে আছি" দাগ পড়বে না।',
            );

            /* সারিগুলো সত্যিই ঢুকেছে — কী-তে অতিথির কোড বসে। */
            // ⓘ বার্তা ও কল — বিজ্ঞপ্তির ভিতরে, নাম তখন "যোগাযোগ" (মালিক, ২৩ নভেম্বর ২০২৬); বাকি অতিথিদের মতোই এই লুপে দেখা হয়
            $carried = collect($tile['groups'])->keys()
                ->filter(fn (string $key): bool => str_starts_with($key, $module->code.':'));

            $this->assertNotEmpty(
                $carried,
                "{$host}-এর টাইলে {$module->code}-এর একটা সারিও নেই — মডিউলটা রেল থেকেও গেছে, "
                .'ভেতরেও বসেনি।',
            );
        }
    }

    /**
     * ⭐ `merged_only` অতিথি (বার্তা ও কল, মালিক ২৩ নভেম্বর ২০২৬) — মডিউল আলাদা রাখার রূপে (SAP, Dynamic) মেনুতে আসেই না, যাতে ওই দুই
     *   রূপ আগের মতো ১০০% থাকে; বাকি অতিথিরা ওখানে আগের মতো নিজের টাইলে।
     */
    public function test_a_merged_only_guest_stays_out_of_the_looks_that_keep_modules_apart(): void
    {
        $owner = $this->owner();
        $apart = CompanyContext::forCompany(
            (int) ($owner->current_company_id ?? \App\Models\Company::query()->where('code', 'TDEPOT')->value('id')),
            fn () => app(MenuBuilder::class)->forUser($owner, merged: false),
        );
        $codes = array_merge(...array_map(fn (array $m) => $m['codes'] ?? [$m['code']], $apart));

        $mergedOnly = array_filter(app(ModuleRegistry::class)->all(), static fn (ModuleDefinition $d): bool => ($d->nav['merged_only'] ?? false) === true);
        $this->assertNotEmpty($mergedOnly, 'প্রস্তুতিটাই ভুল — কোনো মডিউল merged_only নয়');

        foreach ($mergedOnly as $module) {
            $this->assertNotContains($module->code, $codes, "⛔ {$module->code} SAP/Dynamic-এর মেনুতে এসেছে — ওই দুই রূপ আর আগের মতো নয়");
        }

        foreach (app(ModuleRegistry::class)->all() as $module) {
            if (isset($module->nav['under']) && ! isset($mergedOnly[$module->code]) && ($module->nav['merged_only'] ?? false) !== true) {
                $this->assertContains($module->code, array_column($apart, 'code'), "⛔ {$module->code}: SAP/Dynamic-এ নিজের টাইল নেই");
            }
        }
    }

    /**
     * প্রতিটা মডিউল নিজে বলে সে কোথায় বসবে।
     *
     * `ModuleDefinition` এটা বুট-টাইমেই ছুঁড়ে ফেলে, তাই এই টেস্টটা
     * কার্যত সেই নিয়মটার একটা রসিদ — কেউ ডিফল্ট বসিয়ে নিয়মটা নরম করে
     * ফেললে এটা লাল হবে।
     */
    public function test_every_module_says_where_it_belongs(): void
    {
        foreach (app(ModuleRegistry::class)->all() as $module) {
            $this->assertContains(
                $module->nav['section'],
                ModuleDefinition::NAV_SECTIONS,
                "{$module->code} একটা অচেনা দলে বসতে চাইছে।",
            );

            // ⓘ order পূর্ণসংখ্যা কি না এখানে আর দেখা হয় না: মডিউল লোড হওয়ার সময়ই ModuleDefinition::validateNav()
            // অপূর্ণসংখ্যা ফিরিয়ে দেয়, আর সেটা ModuleRegistryTest-এ লাল করে দেখানো ('nav order must be an integer')।
        }
    }

    /**
     * ড্যাশবোর্ডে পাশের প্যানেলটা রেফারেন্স ডাটা দেখায় না।
     *
     * ── কী ধরার জন্য ─────────────────────────────────────────────────
     * [[shell.sidebar]] কোনো মডিউল সক্রিয় না থাকলে একটা বেছে নেয়। আগে
     * ওটা ছিল `$menu[0]`, আর নতুন ক্রমে `$menu[0]` মানে **মাস্টার ডাটা** —
     * একক, ব্র্যান্ড, কারণ কোড। ফলে রোজ সকালে সবাই এমন একটা তালিকা
     * দেখতেন যা বছরে কয়েকবার লাগে।
     *
     * সারাইটা ছিল "প্রথম মডিউল" নয়, "প্রথম কাজের মডিউল"। এই টেস্টটা
     * সেটাই ধরে রাখে — কেউ `$menu[0]`-এ ফিরে গেলে লাল হবে।
     */
    public function test_the_dashboard_does_not_open_on_reference_data(): void
    {
        $html = $this->actingAs($this->owner())->get('/')->assertOk()->getContent();

        $menu = $this->menuOf($this->owner());

        /*
         * ⚠️ ৫ সেপ্টেম্বর ২০২৬ — মাপকাঠি `top` থেকে `system`-এ সরল।
         *
         * ⓘ মালিক মাস্টার ডাটাকে `top` থেকে সিস্টেমের ভাগে নামিয়েছেন,
         * তাই `top` এখন খালি। ⛔ পুরনো দাবিটা তখন `assertNotNull` ধাপেই
         * ভাঙত — অথচ কোডে কোনো ভুল নেই, কেবল রেফারেন্স ডাটার ঘরটা
         * বদলেছে।
         *
         * ⭐ যেটা মাপা হচ্ছে তা এক: **রোজকার নয় এমন কিছু দিয়ে দিন শুরু
         * হবে না।** আর দাবিটা এখন আরও শক্ত — কেবল "প্রথমটা নয়" নয়,
         * সরাসরি "মাস্টার ডাটা নয়"।
         */
        $daily = collect($menu)->first(
            fn (array $m): bool => ! in_array($m['section'], ['top', 'system'], true),
        );

        $reference = collect($menu)->first(fn (array $m): bool => $m['code'] === 'master_data');

        $this->assertNotNull($daily, 'রোজকার কাজের একটাও মডিউল নেই — মেনুটাই কি খালি?');
        $this->assertNotNull($reference, 'মাস্টার ডাটা মেনু থেকেই উধাও।');

        $this->assertNotSame(
            $reference['code'],
            $daily['code'],
            'রোজকার মডিউল হিসেবে মাস্টার ডাটাই বেছে নেওয়া হয়েছে।',
        );

        /*
         * প্যানেলটা নিজের `data-active-module`-এ কোডটা বলে।
         *
         * নাম ধরে না খোঁজার কারণ ওই অ্যাট্রিবিউটের মন্তব্যেই লেখা:
         * "মাস্টার ডাটা" শব্দটা মেনুর সারিতেও আছে, তাই কাঁচা HTML-এ
         * নাম খুঁজলে গার্ডটা সবসময় লাল থাকত — অর্থাৎ অকেজো।
         */
        $this->assertMatchesRegularExpression(
            '/data-active-module="'.preg_quote($daily['code'], '/').'"/',
            (string) $html,
            'ড্যাশবোর্ডে পাশের প্যানেল ভুল মডিউল খুলেছে — '
            ."'{$reference['label']}' রোজকার কাজ নয়, আর ফলব্যাক সম্ভবত \$menu[0]-এ ফিরে গেছে।",
        );
    }
}
