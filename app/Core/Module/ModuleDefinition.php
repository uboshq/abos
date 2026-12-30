<?php

declare(strict_types=1);

namespace App\Core\Module;

use App\Core\Contracts\AnswersAnInboundReply;
use App\Core\Contracts\BillPricedElsewhere;
use App\Core\Contracts\ChecksItsOwnBooks;
use App\Core\Contracts\ContributesActivity;
use App\Core\Contracts\ContributesBuilderObjects;
use App\Core\Contracts\ContributesFacts;
use App\Core\Contracts\ContributesPanels;
use App\Core\Contracts\ContributesSegmentRules;
use App\Core\Contracts\ContributesToAProfile;
use App\Core\Contracts\DashboardWidgets;
use App\Core\Contracts\ExportRules;
use App\Core\Contracts\HoldsCustomerPersonalData;
use App\Core\Contracts\Importer;
use App\Core\Contracts\OffersChoicesOnAForm;
use App\Core\Contracts\ProvidesDashboard;
use App\Core\Contracts\ProvidesMetrics;
use App\Core\Contracts\ProvisionsCompany;
use App\Core\Contracts\ReportFilterSource;
use App\Core\Contracts\SummarisesAnApproval;
use App\Core\Engines\Assistant\AssistantTool;
use App\Core\Engines\Forecast\ForecastSource;
use App\Core\Events\DomainEvent;
use App\Core\Phone\PhonePaper;
use App\Core\Widgets\WidgetSummary;
use Illuminate\Contracts\Auth\UserProvider;
use InvalidArgumentException;

/**
 * একটা মডিউলের module.php ফাইলটা পড়ার পর যা দাঁড়ায়।
 *
 * মডিউল কোরকে বলে দেয় সে কী দেয় (মেনু, অনুমতি, ডকুমেন্ট টাইপ, ড্রিল-ডাউনের উৎস)
 * আর কী লাগে (কোন মডিউলগুলোর উপর নির্ভরশীল)। কোর সেটা পড়ে নিজেই সব নিবন্ধন করে —
 * কোথাও হাতে মডিউলের নাম লিখতে হয় না।
 *
 * অ্যারের বদলে এই ক্লাস, কারণ ভুল বানানো module.php বুট-টাইমেই ধরা পড়া দরকার,
 * ছয় মাস পরে একটা ফাঁকা মেনু দেখে নয়।
 */
final class ModuleDefinition
{
    /** সব মডিউলে একই ছয়-ভাগ প্যাটার্ন — প্ল্যান সেকশন ১৫.২ */
    /** ⭐ ব্র্যান্ড-সংস্করণ — [[config/abos.php]] `edition`; ডিফল্ট `abos` (আদি, ডেমো, বাকি সব)। */
    public const EDITIONS = ['abos', 'managio'];

    public const MENU_GROUPS = ['dashboard', 'master', 'transactions', 'approval', 'reports', 'settings'];

    /**
     * সাইডবারের দলগুলো, উপর থেকে নিচে — মালিকের দেওয়া কাঠামো, ২ সেপ্টেম্বর ২০২৬।
     *
     * ── কেন এটা `depends_on`-এর ক্রম নয় ──────────────────────────────────
     * এতদিন সাইডবারের ক্রম আসত [[ModuleRegistry::sortByDependency()]] থেকে,
     * অর্থাৎ **কে কার আগে তৈরি হতে হবে** সেই ক্রম থেকে। ওটা মেশিনের
     * প্রশ্নের উত্তর, মানুষের নয়। ফল: হিসাব আর অর্থ দুই প্রান্তে ছিটকে
     * যেত, আর ক্রয় বসত বিক্রয়ের পরে — যদিও কাজের ক্রমে ক্রয় আগে।
     *
     * নির্ভরতার ক্রমটা **রয়ে গেছে, অক্ষত** — মাইগ্রেশন আর বুট ওটাতেই চলে।
     * এটা তার পাশে বসা দ্বিতীয় একটা ক্রম, শুধু চোখের জন্য।
     *
     * ── `top` মানে শিরোনামহীন ─────────────────────────────────────────
     * প্রথম দলটার কোনো শিরোনাম নেই। ড্যাশবোর্ড আর মাস্টার ডাটা কোনো
     * ব্যবসায়িক বিভাগের অধীন নয় — ওরা সবার উপরে, নাম ছাড়া।
     *
     * ── কেন কোরে মডিউলের নাম নেই ──────────────────────────────────────
     * এখানে `['accounts', 'finance', …]` লিখলে সহজ হত, কিন্তু তাহলে
     * ১৩তম মডিউল যোগ করতে কোর ফাইল খুলতে হত — সেকশন ১৯.৭ ঠিক সেটাই
     * নিষেধ করে। প্রতিটা মডিউল নিজে বলে সে কোথায় বসবে; কোর শুধু সাজায়।
     */
    // ⭐ আন্তর্জাতিক ধারা (মালিক, ১৬ ডিসেম্বর ২০২৬): বিক্রি → কেনা → মজুদ, তারপর হিসাব, কর্মী, সহায়ক কাজ
    public const NAV_SECTIONS = ['top', 'business', 'finance', 'people', 'system'];

    private function __construct(
        public readonly string $code,
        /** @var array{en: string, bn: string} */
        public readonly array $name,
        public readonly string $version,
        /** @var list<string> */
        public readonly array $dependsOn,
        /**
         * ── আকারটা সম্পূর্ণ রাখতে হয়, নইলে পাহারাটা নিভে যায় ──────────
         * এখানে আগে কেবল চারটা চাবি লেখা ছিল, অথচ কোড আরো তিনটা পড়ে ও
         * ব্যবহার করে: `route_params` (অনেক মডিউল ঘোষণা করে), `planned`
         * (Restaurant ১৮টা, Backup ৪টা), আর `setting` (নিচে fromArray()
         * নিজেই ওটা যাচাই করে)।
         *
         * ⓘ ডেটা হারাত না — নিচে পুরো `$menu` অ্যারেটা অপরিবর্তিত পাস হয়,
         * তাই রানটাইমে সবই পৌঁছায়।
         *
         * ⛔ কিন্তু দাম ছিল দুইটা। এক, স্ট্যাটিক বিশ্লেষক তখন গোটা মেনু-
         * ব্যবস্থার উপর অন্ধ — আটটা ফাইলে প্রায় বিশটা মিথ্যা অভিযোগ
         * (MenuBuilder-এ "planned সবসময় false", ModuleMenuTest-এ
         * "`=== true` সবসময় মিথ্যা")। দুই, আর এটাই আসল: কেউ module.php-তে
         * `route_parms` লিখলে — একটা অক্ষর কম — **কোনো ভুল দেখাত না**।
         * আকারটা চাবিটাকে এমনিতেই চিনত না, তাই বিশ্লেষক চুপ থাকত, আর
         * সারিটা নীরবে প্যারামিটার ছাড়া লিংক বানাত।
         *
         * ⚠️ ঠিক ঐ নীরবতাই সেটিংয়ের `tab` চাবিটাকে লুকিয়ে রেখেছিল, আর
         * ওখানে ক্রস-মডিউল ট্যাবের পুরো ব্যবস্থাটা কোনোদিন চলতেই পারেনি।
         * নতুন চাবি যোগ করলে এখানেও যোগ করবেন — এই লাইনটাই ঐ পাহারা।
         *
         * @var array<string, list<array{label: string, route: string, icon?: string, permission?: string, route_params?: array<string, mixed>, planned?: bool, setting?: string, needs_setting?: string, needs_module?: string, also_closes?: list<string>, from?: string, opens?: list<string>, center_only?: bool, report_group?: string, report_fold?: bool, master_list?: bool, report_catalogue?: class-string, shown_when?: array{0: class-string, 1: string, 2?: list<mixed>}}>>
         */
        public readonly array $menu,
        /**
         * সাইডবারে এই মডিউলটা কোন দলে, আর সেই দলে কত নম্বরে।
         *
         * `under` থাকলে মডিউলটার নিজের টাইল আঁকা হয় না — তার সারিগুলো
         * আশ্রয়দাতা মডিউলের টাইলের ভেতরে, তার নিজের সারির পরে বসে।
         * ব্যাকএন্ডের কিছুই বদলায় না: রুট, অনুমতি, ড্যাশবোর্ড, ইমপোর্ট
         * সবই যার যার মডিউলেই থাকে ([[MenuBuilder::forUser()]])।
         *
         * @var array{section: string, order: int, under?: string, panel_sections?: list<string>, lone_rows_plain?: bool, merged_only?: bool, headless_in?: list<string>, collects_lists?: bool, merged_label?: string, tab?: string, dashboard_label?: string}
         */
        public readonly array $nav,
        /** @var list<string> */
        public readonly array $permissions,
        /** @var array<string, string> prefix => label */
        public readonly array $docTypes,
        /** @var array<string, class-string> source_type => model */
        public readonly array $drillSources,

        /**
         * ⛔ এই মডিউলের যে কাজগুলোতে **টাকা নড়ে**।
         *
         * ── ⭐ মালিকের সিদ্ধান্ত, ২৪ সেপ্টেম্বর ২০২৬ ─────────────
         * *"টাকা নড়ার কাজে bulk নিষিদ্ধ"* — ওগুলো একটা একটা
         * করে দেখে সই দিতে হবে ([[BulkApproval]])।
         *
         * ── ⚠️ কেন মডিউল বলে, অনুমোদন নয় ───────────────────
         * ⓘ `postsToTheBooks`-এর হুবহু একই যুক্তি: তালিকাটা
         * অনুমোদনে হাতে লেখা থাকলে নতুন একটা টাকার কাজ যোগ
         * হওয়ার দিন কেউ ওখানে বসাতে ভুলে যেত, আর সেটা
         * **নীরবে bulk-এ ঢুকে পড়ত**।
         *
         * @var list<string> কাজের নাম, `approvals`-এর চাবিগুলোর মধ্যে থেকে
         */
        public readonly array $movesMoney,

        /**
         * এই মডিউলের যে কাগজগুলো নিশ্চিত হলেই খাতায় ওঠার কথা।
         *
         * ── ⚠️ কেন `drill_sources` যথেষ্ট নয় ─────────────────────────
         * আদেশ, চালান আর গ্রহণও drill source, কিন্তু ওগুলো খাতায় ওঠে
         * **না**। ⛔ ওদেরও "আটকে আছে" বললে তালিকাটা রোজ মিথ্যা বলত,
         * আর তিন দিনে কেউ আর ওটা দেখত না।
         *
         * ── ⭐ কেন মডিউল বলে, Accounts নয় ───────────────────────────
         * ⓘ তালিকাটা আগে [[PostingBacklog]]-এ হাতে লেখা ছিল, অর্থাৎ
         * accounts ছয়টা Sales ও Purchase মডেলের নাম জানত। ⚠️ ঐ দুইটাই
         * accounts-এর উপর দাঁড়িয়ে, তাই নির্ভরতাটা ঘোষণা করলে চক্র হত।
         * ⭐ এখন যার কাগজ, সে-ই বলে — আর নতুন মডিউল এলে কোরে একটা
         * লাইনও লিখতে হয় না (২১ সেপ্টেম্বর ২০২৬)।
         *
         * @var array<string, class-string> `source_type` => মডেল
         */
        public readonly array $postsToTheBooks,

        /**
         * অন্য মডিউলের ফর্মে এই মডিউল যে তালিকাগুলো দেয়।
         *
         * ⓘ ছাঁচটা `facts`-এর হুবহু, কেবল জায়গাটা আলাদা: ওটা রেকর্ডের
         * পাতায় কথা বলে, এটা ফর্মের ঘর ভরে ([[OffersChoicesOnAForm]])।
         *
         * ⚠️ ভাউচারের ফর্মে চারটা ঘর অন্য মডিউলের তথ্য চাইত, আর
         * কন্ট্রোলার ঐ মডেলগুলো সরাসরি ডাকত — অথচ তিনটাই accounts-এর
         * উপর দাঁড়িয়ে, তাই নির্ভরতাটা ঘোষণাও করা যেত না (২১ সেপ্টেম্বর ২০২৬)।
         *
         * @var list<class-string<OffersChoicesOnAForm>>
         */
        public readonly array $formChoices,
        /**
         * একই নাম দুইবার ঢোকা ঠেকানোর নিয়ম — কোন মডেল, কোন ঘরগুলো তুলনা হবে।
         *
         * ── কেন মডিউল বলে, ইঞ্জিন নয় ────────────────────────────────
         * নকল-ঠেকানোর যন্ত্রটা কোরে ([[DuplicateGuard]]), কিন্তু কোন
         * রেকর্ডে কোন ঘর তুলনা হবে সেটা মডিউল জানে — পণ্যের নাম
         * `name_en`/`name_bn`, পক্ষের সাথে ফোনও। কোর সেই তালিকা রাখলে
         * নতুন মাস্টার যোগ হলে কোর ফাইল খুলতে হত (সেকশন ১৯.৭)। মডিউল
         * ঘোষণা করে বলেই [[DuplicationRegistry]] নিজে থেকে জেনে যায়,
         * আর একটা গার্ড দাবি করতে পারে নাম-ওয়ালা প্রতিটা মাস্টার ঘোষিত।
         *
         * @var list<array{model: class-string, name: array<array-key, string>, phone?: array<array-key, string>}>
         */
        public readonly array $duplicates,
        /** @var list<array{key: string, label: string, type: string, default: mixed, group?: string}> */
        public readonly array $settings,
        /**
         * রিপোর্ট সরবরাহকারী ক্লাসগুলো — প্রতিটার একটা স্থির
         * registerAll(ReportEngine) পদ্ধতি থাকতে হবে।
         *
         * @var list<class-string>
         */
        public readonly array $reports,

        /**
         * ⭐ মেনুতে সারি নেই এমন রিপোর্ট — মেনুর ভাঁজ করা "রিপোর্ট" আর রিপোর্ট সেন্টার দুটোই দেখায় (মালিক, ৩০ ডিসেম্বর ২০২৬)।
         *
         * @var list<array{route: string, permission: string, report_group?: string, slugs: array<string, string>}>
         */
        public readonly array $reportLists,

        /**
         * হোম পর্দার উইজেট সরবরাহকারীরা — DashboardWidgets বাস্তবায়ন করে।
         *
         * কোর কোনো মডিউলের নাম জানে না, তাই হোম পর্দার সংখ্যাগুলো
         * মডিউলের দিক থেকেই আসে (সেকশন ১৯.৭)।
         *
         * @var list<class-string<DashboardWidgets>>
         */
        public readonly array $widgets,

        /**
         * সংখ্যার সংজ্ঞা সরবরাহকারীরা — ProvidesMetrics বাস্তবায়ন করে।
         *
         * ── কেন উইজেট থেকে আলাদা ────────────────────────────────────
         * উইজেট একটা **পর্দার ঘর**; মেট্রিক একটা **সংজ্ঞা**। একই সংখ্যা
         * হোম পর্দায়, কাউন্টারে, আর রিপোর্টে লাগে — উইজেটের ভেতরে
         * রাখলে বাকি দুই জায়গা নিজেরা আবার গুনত, আর গতবার ঠিক তাই
         * হয়ে দুইটা আলাদা উত্তর বেরিয়েছিল।
         *
         * @var list<class-string>
         */
        public readonly array $metrics,

        /**
         * খাতা যাচাইকারীরা — ChecksItsOwnBooks বাস্তবায়ন করে।
         *
         * ── কেন মডিউল বলে ───────────────────────────────────────────
         * কোর জানে না বিলের মোট কীভাবে তৈরি হয়, বা লটের যোগফল কীসের
         * সমান হওয়ার কথা। যে নিয়মটা লিখেছে সেই-ই কেবল বলতে পারে
         * নিয়মটা ভেঙেছে কি না (সেকশন ১৯.৭)।
         *
         * @var list<class-string>
         */
        public readonly array $integrity,

        /**
         * "সদ্য কী হয়েছে" বলার সরবরাহকারীরা — ContributesActivity।
         *
         * কোর যদি নিজে `audit_trails` পড়ে সাজাত, তাকে জানতে হত কোন
         * ক্লাসের সারি কোন চাবির পেছনে — অর্থাৎ প্রতিটা মডিউলের নাম
         * (সেকশন ১৯.৭)।
         *
         * @var list<class-string<ContributesActivity>> ⓘ [[validateActivity()]] যা ফেরত দেয়
         */
        public readonly array $activity,

        /**
         * যে কাজগুলোয় এই মডিউল অনুমোদন চাইতে পারে — কাজ => লেবেল কী।
         *
         * ── কেন মডিউল বলে, অনুমোদনের পর্দা নয় ───────────────────────
         * অনুমোদনের ছক সাজানোর পর্দায় একটা ড্রপডাউন লাগে: কোন মডিউলের
         * কোন কাজে অনুমোদন বসবে। তালিকাটা ওই পর্দায় হাতে লিখলে কোর
         * মডিউলের নাম জেনে ফেলত, আর নতুন মডিউলের কাজ ওখানে যোগ করতে
         * কোর ফাইল খুলতে হত (সেকশন ১৯.৭)।
         *
         * @var array<string, string>
         */
        public readonly array $approvals,

        /**
         * নতুন ইনস্টলে যে রোলগুলো এই মডিউলের কোন অনুমতি নিয়ে শুরু করবে।
         *
         * ── কেন মডিউল বলে, কেন্দ্র নয় ───────────────────────────────
         * রোল cross-module (একজন Warehouse-কর্মী মজুদ, পণ্য ও নিজের হাজিরা
         * ছোঁন), কিন্তু "আমার কোন অনুমতি কোন রোলের" সিদ্ধান্তটা মডিউলের নিজের।
         * কেন্দ্রে লিখলে একটা ফাইল সব মডিউলের অনুমতির নাম জানত, আর Warehouse-এ
         * `inventory.*` যোগ করতে ইনভেন্টরির লোককে অন্য ফাইল খুলতে হত (§১৯.৭)।
         * [[RoleTemplateRegistry]] কেবল জোড়া লাগায়, কোনো মডিউলের নাম না জেনে।
         *
         * ⭐ এটা শুরুর সারি, তালা নয় — provision-এ রোলটা না থাকলে তবেই বসে;
         * ক্রেতা পরে RoleController-এ বদলাতে/বাড়াতে পারেন।
         *
         * @var array<string, list<string>> রোল-নাম => অনুমতির তালিকা
         */
        public readonly array $roleTemplates,

        /**
         * যেসব রেকর্ডে কোম্পানি নিজের ঘর যোগ করতে পারে — drill source-এর নাম।
         *
         * ── কেন মডিউল বলে, সেটিংসের পর্দা নয় ────────────────────────
         * "গ্রাহকে নিজস্ব ঘর বসানো যায়, কিন্তু খতিয়ানের সারিতে নয়" —
         * এই সিদ্ধান্তটা মডিউলের, কারণ সে-ই জানে কোন রেকর্ডটা মানুষের
         * সম্পাদনা করা মাস্টার আর কোনটা যন্ত্রের লেখা। তালিকাটা সেটিংসে
         * হাতে লিখলে কোর মডিউলের নাম চিনে ফেলত (সেকশন ১৯.৭)।
         *
         * @var list<string>
         */
        public readonly array $customFields,

        /**
         * যে মডেলগুলো অডিটে যায় না — আর কেন।
         *
         * ── কেন মডিউল নিজে বলে ──────────────────────────────────────
         * তালিকাটা আগে কোরে ছিল, আর তাতে কোর জানত মজুদ নামে একটা
         * মডিউল আছে ও তার তিনটা মডেল কী কী (§১৯.৭ ভাঙত)। সবাই কোরের
         * উপর দাঁড়ায়; কোর কারও নাম জানলে তাকে ছাড়া কোর চলে না।
         *
         * মানটা একটা বাক্য, শুধু true নয় — ছয় মাস পর কেউ যখন জিজ্ঞেস
         * করবে "এই মডেলটা অডিটে নেই কেন", উত্তরটা পাশেই থাকা দরকার।
         *
         * @var array<class-string, string>
         */
        public readonly array $auditExempt,

        /**
         * যে ঘরগুলো সবাই দেখতে পাবে না — আর কোন অনুমতির পেছনে।
         *
         * ── কেন পর্দার অনুমতি যথেষ্ট নয় ─────────────────────────────
         * রুটের অনুমতি বলে **কে পাতাটা খুলতে পারবে**। কিন্তু বিক্রির
         * সময় প্রশ্নটা অন্য: *"আমার সেলসম্যান কি ক্রয়মূল্য দেখতে
         * পাবে?"* তিনি পণ্যের পাতা দেখতে পারেন — দেখতেই হবে, নাহলে
         * বিক্রি করবেন কী করে — কিন্তু ওই একটা ঘর তাঁর নয়।
         *
         * পাতাটাই বন্ধ করে দেওয়া উত্তর নয়। ঘরটা বন্ধ করা উত্তর।
         *
         * ── কেন মডিউল নিজে বলে ──────────────────────────────────────
         * অডিটের ব্যতিক্রমের মতোই কারণে: কোর যদি জানে "মজুদ মডিউলের
         * Product-এ purchase_price আছে", তবে ওই মডিউল ছাড়া কোর চলে না
         * (§১৯.৭)।
         *
         * ── অনুমতিটা এই মডিউলেরই হতে হয় ────────────────────────────
         * অন্য মডিউলের অনুমতির নাম লিখতে দিলে একটা টাইপো **নীরবে
         * পাহারাটা তুলে দিত** — অস্তিত্বহীন অনুমতি কারও থাকে না, তাই
         * ঘরটা সবার কাছে লুকানো থাকত, আর কেউ বলত না। উল্টোটা আরও
         * খারাপ হত যদি ডিফল্ট "দেখা যাবে" হত।
         *
         * @var array<class-string, array<string, string>>
         */
        public readonly array $sensitiveFields,

        /**
         * এই মডিউল যে ঘটনাগুলো ঘোষণা করে — একটা চুক্তি, একটা তালিকা নয়।
         *
         * এখানে যা লেখা, অন্য মডিউল তার উপর নির্ভর করতে পারে। যা লেখা
         * নেই, সেটা এই মডিউলের ভেতরের ব্যাপার — কাল বদলে যেতে পারে।
         *
         * @var list<class-string<DomainEvent>>
         */
        public readonly array $events,

        /**
         * এই মডিউল কার কথা শোনে — ঘটনা => শ্রোতারা।
         *
         * ── কেন এখানে, EventServiceProvider-এ নয় ────────────────────
         * কোরে লিখলে কোর প্রতিটা মডিউলের শ্রোতার নাম জানত (§১৯.৭), আর
         * নতুন মডিউল যোগ করতে কোর ফাইল খুলতে হত — ঠিক যেটা এড়ানোর
         * জন্য পুরো মডিউল ব্যবস্থাটা।
         *
         * @var array<class-string<DomainEvent>, list<class-string>>
         */
        public readonly array $listeners,

        /**
         * কনটেইনারের বাঁধন — চুক্তি => বাস্তবায়ন।
         *
         * ⭐ এটাই সেই দরজা যেটা দিয়ে একটা মডিউল কোরের কোনো চুক্তির
         * বাস্তবায়ন দেয়, অথচ কোরে তার নাম লেখা থাকে না।
         *
         * @var array<class-string, class-string>
         */
        public readonly array $bindings,

        /**
         * অন্য মডিউলের রেকর্ড সম্পর্কে এই মডিউলের যা বলার আছে।
         *
         * "শেষ কেনা কবে" গ্রাহকের পাতায় বসে, কিন্তু কথাটা বিক্রয়ের।
         * গ্রাহকের মডেল নিজে বিক্রয় খুঁজতে গেলে customer → sales →
         * customer চক্র তৈরি হত; উল্টো দিক থেকে দিলে হয় না।
         *
         * @var list<class-string<ContributesFacts>>
         */
        public readonly array $facts,

        /**
         * নতুন কোম্পানি তৈরি হলে যে সার্ভিসগুলোকে একবার ডাকতে হয়।
         *
         * ── কেন মডিউল বলে, CompanyProvisioner নয় ────────────────────
         * কোর আগে নিজেই দুইটা সার্ভিসের নাম জানত — হিসাবের প্রমিত ছক
         * আর মাস্টার তালিকা (§১৯.৭ ভাঙত)। তার চেয়ে বড় দাম ছিল এই:
         * HR-এর প্রমিত বেতন-খাতগুলো নতুন কোম্পানিতে বসত না, কারণ
         * বসাতে হলে কোরে আরেকটা লাইন লিখতে হত আর কেউ লেখেনি।
         *
         * ক্রমটা এখানে লেখা নেই — ModuleRegistry নির্ভরতার ক্রমে ফেরত
         * দেয়, তাই accounts সবসময় master_data-র আগে চলে।
         *
         * @var list<class-string<ProvisionsCompany>>
         */
        public readonly array $provisions,
        /**
         * এই মডিউলের নিজের লগইন-প্রোভাইডার — নাম => ক্লাস।
         *
         * ── কেন কোরে নয় ─────────────────────────────────────────────
         * ডিলারের গার্ডের একটা নিজস্ব প্রোভাইডার লাগে, কারণ সেশন থেকে
         * ডিলার তোলার কোয়েরিটা কোম্পানি বসার **আগে** চলে। ওটা
         * `AppServiceProvider`-এ নিবন্ধন করতে গিয়ে §১৯.৭ ভাঙল: কোর
         * Sales মডিউলের একটা ক্লাসের নাম জেনে ফেলল, আর সীমানার
         * পরীক্ষাটা সাথে সাথে ধরল।
         *
         * এখন মডিউল নিজে বলে, কোর কেবল নামটা পড়ে নিবন্ধন করে —
         * ঘটনা, রিপোর্ট বা ইমপোর্টের মতোই।
         *
         * @var array<string, class-string<UserProvider>>
         */
        public readonly array $authProviders,

        /**
         * পুরনো খাতা থেকে কী কী আনা যায়।
         *
         * প্রতিটা মডিউল নিজে বলে দেয় সে কোন সারিগুলো নিতে পারে, তাই
         * ইমপোর্টের পর্দাটা কোনো মডিউলের নাম জানে না (সেকশন ১৯.৭)।
         *
         * @var array<string, class-string>
         */
        public readonly array $imports,

        /**
         * খতিয়ানের সারিতে যাদের নাম বসতে পারে — গ্রাহক, সরবরাহকারী।
         *
         * ── কেন drill_sources-ই যথেষ্ট নয় ──────────────────────────
         * বিল, চালান, ভাউচারও drill source, কিন্তু ওগুলো **পক্ষ** নয়।
         * "কার কাছে পাওনা" প্রশ্নের উত্তর একটা বিল হতে পারে না। তাই
         * মডিউল আলাদা করে বলে দেয় তার কোন কোন উৎস পক্ষ হিসেবে গোনা
         * হবে, আর কোর নিজে থেকে কোনো মডিউলের নাম জানে না (সেকশন ১৯.৭)।
         *
         * চাবিটা drill source-এর নাম, মানটা লেবেলের অনুবাদ-কী।
         *
         * @var array<string, string>
         */
        public readonly array $parties,
        /**
         * এই মডিউল কোন ধরনের "দেখার সীমা" দিতে পারে — ভাগ চ (RLS)।
         *
         * ── কেন কোর নিজে জানতে পারে না ──────────────────────────────
         * শাখার সীমা কোরের নিজের, কারণ শাখা কোরের ধারণা। গুদামের সীমা
         * নয়: গুদাম মজুদ মডিউলের জিনিস।
         *
         * ব্যবহারকারীর পর্দাটা SystemAdmin-এ, আর সে গুদামের নামগুলো
         * দেখাতে চায়। সরাসরি `Warehouse::class` আমদানি করলে
         * system_admin চিরকাল Inventory ছাড়া চলত না — আর
         * `BoundariesTest` সাথে সাথেই ধরেছে (§১৯.৭)।
         *
         * `depends_on`-এ লিখে দেওয়া যেত, কিন্তু সেটা মিথ্যা হত:
         * ব্যবহারকারী ব্যবস্থাপনা মজুদ ছাড়াই চলে। তাই উল্টো দিক —
         * **মজুদ নিজে বলে** সে একটা সীমা দিতে পারে, আর পর্দাটা কেবল
         * তালিকাটা পড়ে। মজুদ মডিউল না থাকলে ঘরগুলোই বসে না।
         *
         * চাবিটা `UserDataScope`-এর ধরন (`warehouse`), মানটা মডেল ও
         * লেবেলের অনুবাদ-কী।
         *
         * @var array<string, array{model: class-string, label: string}>
         */
        public readonly array $dataScopes,
        public readonly string $path,
        public readonly string $namespace,
        /**
         * এই মডিউলের ড্যাশবোর্ড কে ঘোষণা করে — [[ProvidesDashboard]]।
         *
         * ── কেন একটা, তালিকা নয় ─────────────────────────────────────
         * উইজেট আর মেট্রিক তালিকা, কারণ একটা মডিউল বহু সংখ্যা দিতে
         * পারে। কিন্তু ড্যাশবোর্ড **একটা পর্দা** — দুইটা ঘোষণা করলে
         * কোনটা খুলবে সেই প্রশ্নের কোনো ভালো উত্তর নেই, আর কোর নিজে
         * বেছে নিলে সেটা হত কোরের ব্যবসায়িক সিদ্ধান্ত।
         *
         * `null` মানে এই মডিউলের কোনো ড্যাশবোর্ড নেই, আর সেটা বৈধ:
         * কিছু মডিউল (মাস্টার ডাটা) তালিকা ছাড়া কিছুই নয়।
         *
         * @var class-string|null
         */
        public readonly ?string $dashboard = null,

        /**
         * ⭐ এই মডিউলটা বন্ধ করা যায় না — মালিকের নির্দেশ, ২৪ সেপ্টেম্বর ২০২৬।
         *
         * *"সিস্টেম এডমিন বাই ডিফল্ট কোনোভাবে বন্ধ হবে না। একটা লক করে দিও।"*
         *
         * ── ⛔ কী ভাঙত, আর কতটা ─────────────────────────────────────
         * প্রতিটা মডিউল নিজে থেকেই একটা `<code>.enabled` সুইচ পায়
         * ([[MenuSwitches::forModule()]]), আর কন্ট্রোল প্যানেলের প্রথম
         * ট্যাবে তার চেকবক্সও আঁকা হয়। ⚠️ সেটা বন্ধ করে সংরক্ষণ করলে
         * [[RefuseSwitchedOffScreens]] ঐ মডিউলের **প্রতিটা** রুটে ৪০৪
         * দেয় — উপসর্গ ধরে।
         *
         * ⛔ প্রশাসনের মডিউলের বেলায় ঐ রুটগুলোর ভিতরেই থাকে
         * **কন্ট্রোল প্যানেল নিজে**। ⓘ অর্থাৎ একটা ক্লিকে দরজাটা ভিতর
         * থেকে বন্ধ হয়ে যেত, চাবিসহ: ইউজার, রোল, কোম্পানি, সেটিংস —
         * সবটা, আর ফেরার কোনো পথ নেই। ⚠️ ডাটাবেসে হাত না দিয়ে
         * ফেরানো যেত না।
         *
         * ── ⓘ কেন মডিউল বলে, কোর নয় ─────────────────────────────────
         * কোরে *"system_admin বন্ধ করতে দিও না"* লিখলে §১৯.৭ ভাঙত —
         * কোর কোনো মডিউলের নাম জানে না। ⭐ এখন যে মডিউল নিজেকে
         * অপরিহার্য বলে, কোর কেবল সেটা মানে।
         *
         * ⚠️ এটা **মডিউলের সুইচ** বন্ধ করে, ভিতরের মেনু সারিগুলোর নয়:
         * প্রশাসনের একটা নির্দিষ্ট পর্দা (যেমন নোটিশ) লাগে না বললে
         * সেটা আগের মতোই বন্ধ করা যায়। ⛔ গোটা মডিউলটাই কেবল নয়।
         */
        public readonly bool $essential = false,

        /**
         * রিপোর্টের সাধারণ ছাঁকনির বাছাই-তালিকা — চাবি → উৎস ([[ReportFilters]], রিপোর্ট সেন্টার ধাপ ১)।
         *
         * ⓘ যে মডিউলের জিনিস সে-ই বলে: গুদাম মজুদের, ব্র্যান্ড মাস্টার-ডাটার, বিক্রয়কর্মী বিক্রয়ের — কোর কারও
         * নাম জানে না (§১৯.৭)। ⓘ শেষে, ডিফল্টসহ — নাম ধরে ডাকা প্রতিটা জায়গা অবিকল চলে।
         *
         * @var array<string, class-string<ReportFilterSource>>
         */
        public readonly array $reportFilters = [],

        /**
         * ফোনের নিজের পর্দার লেনদেন-তালিকা — প্রতিটা একটা [[PhonePaper]] (মালিক, ১৭ অক্টোবর ২০২৬; [[PhonePaperRegistry]])।
         *
         * ⓘ শেষে, ডিফল্টসহ — নাম ধরে ডাকা প্রতিটা জায়গা অবিকল চলে।
         *
         * @var list<class-string<PhonePaper>>
         */
        public readonly array $phonePapers = [],

        /**
         * যে ঘর মডিউলের নিজের পর্দায় গোটা অংশের `@can`-এ ঢাকা, কিন্তু সাধারণ পর্দায় (অডিট, সময়যন্ত্র, তাদের CSV) ঘর ধরে ঢাকতে হয়।
         *
         * ⛔ বেতনের অঙ্ক (`amount`, `gross`, `net`) অডিটের পর্দায় `hr.salary.view` ছাড়াই খোলা ছিল — নিরীক্ষকের হাতে কেবল
         * `governance.audit.view` (Governance অডিট, ১৮ অক্টোবর ২০২৬)। ⓘ `sensitive_fields`-এ নয়, কারণ ঐ নামগুলো এত সাধারণ যে
         * [[NoSensitiveFieldIsPrintedInTheOpenTest]] প্রতিটা বিলের পর্দায় ওদের "পেত"; [[FieldSecurity::permissionFor()]] দুইটাই পড়ে।
         *
         * ⓘ শেষে, ডিফল্টসহ — নাম ধরে ডাকা প্রতিটা জায়গা অবিকল চলে।
         *
         * @var array<class-string, array<string, string>>
         */
        public readonly array $sectionGuardedFields = [],

        /**
         * ⭐ ফোনের হোম-স্ক্রিন উইজেটের সারাংশ — WidgetSummary বাস্তবায়ন করে (মোবাইলের পরিকল্পনা ৪, অংশ ৯; ২০ অক্টোবর ২০২৬)।
         *
         * ⓘ মডিউল নিজে বলে, যেমন `integrity` — কোর মডিউলের নাম জানে না ([[BoundariesTest]]); দরজা
         * ([[WidgetSummaries::all()]]) এখান থেকে পড়ে। ⓘ শেষে, ডিফল্টসহ — নাম ধরে ডাকা প্রতিটা জায়গা অবিকল চলে।
         *
         * @var list<class-string<WidgetSummary>>
         */
        public readonly array $phoneWidgets = [],

        /**
         * ⭐ নিজের সচল ছক না থাকলে কোন কাজ কোন কাজের ছকে সই চায় — মডিউল নিজে বলে, কোর কোনো মডিউলের নাম জানে না
         * ([[ApprovalEngine::flowFor()]]; fe-র গ্যাপ ২৬, ২০ অক্টোবর ২০২৬)। ⓘ দুই দিকই এই মডিউলের `approvals`-এর কাজ, বুটেই যাচাই।
         * ⓘ শেষে, ডিফল্টসহ — নাম ধরে ডাকা প্রতিটা জায়গা অবিকল চলে।
         *
         * @var array<string, string> কাজ => ফিরে-যাওয়ার কাজ
         */
        public readonly array $approvalFallbacks = [],

        /**
         * ⭐ কোপাইলটের দরজা — এই মডিউলের পড়ার টুল ([[AssistantTool]]; পূর্ণ পরিকল্পনা অংশ ১০, ১১ নভেম্বর ২০২৬)।
         * ⓘ কোর মডিউলের নাম জানে না; [[ToolRegistry]] এখান থেকে পড়ে। ⓘ শেষে, ডিফল্টসহ — নাম ধরে ডাকা প্রতিটা জায়গা অবিকল চলে।
         *
         * @var list<class-string<AssistantTool>>
         */
        public readonly array $assistantTools = [],

        /**
         * ⭐ গ্রাহকের তথ্যের অনুরোধে এই মডিউলের ভাগ — রপ্তানি আর মোছা ([[HoldsCustomerPersonalData]]; পরিকল্পনা ৪৩, ১৯ ডিসেম্বর ২০২৬)।
         * ⓘ শেষে, ডিফল্টসহ — নাম ধরে ডাকা প্রতিটা জায়গা অবিকল চলে।
         *
         * @var list<class-string<HoldsCustomerPersonalData>>
         */
        public readonly array $personalData = [],

        /**
         * ⭐ CRM-এর ভাগে এই মডিউলের নিয়ম ([[\App\Core\Contracts\ContributesSegmentRules]]; পরিকল্পনা ৭১, ১৯ ডিসেম্বর ২০২৬)।
         *
         * @var list<class-string<ContributesSegmentRules>>
         */
        public readonly array $segmentRules = [],

        /**
         * ⭐ পূর্বাভাসের উৎস — দিন ধরে ইতিহাস ([[ForecastSource]]); হিসাবের নিয়ম একটাই, [[ForecastEngine]]-এ।
         *
         * @var list<class-string<ForecastSource>>
         */
        public readonly array $forecasts = [],

        /**
         * ⭐ প্রোফাইলে এই মডিউলের যা বলার আছে — পরিচয়ের ঘর আর "এই মাসে আমার কাজ"-এর সংখ্যা ([[ContributesToAProfile]];
         *   [[ProfileFacts]] এখান থেকে পড়ে, কোর মডিউলের নাম জানে না)।
         *
         * @var list<class-string<ContributesToAProfile>>
         */
        public readonly array $profile = [],

        /**
         * ⭐ অনুমোদনের কাজ ধরে নিয়ম — সইকারীর চাবি (`signer_key`) আর ইনবক্সের সারির লেখা (`summary`); a6, ২১ অক্টোবর ২০২৬
         * (Hr §৮ ⚠️৫, fe-র উত্তর ২ ও ৪; [[ApprovalRules]])। ⓘ শেষে, ডিফল্টসহ — নাম ধরে ডাকা প্রতিটা জায়গা অবিকল চলে।
         *
         * @var array<string, array{signer_key?: string, amount_key?: string, second_hand?: list<string>, no_bulk?: bool, summary?: class-string<SummarisesAnApproval>}>
         */
        public readonly array $approvalRules = [],

        /**
         * ⭐ এই মডিউলের নিজের ভূমিকা (`own_roles`) — ১৬ ডিসেম্বর ২০২৬, ডিজিটাল কমার্স ("Commerce Manager")।
         * ⓘ অন্য মডিউলও একই নামে নিজের চাবি দেয়, কিন্তু ভূমিকাটা কোম্পানিতে বসে কেবল যেখানে এই মডিউল লাইসেন্সে
         *    আছে আর চালু ([[PermissionSyncer::applyRoleTemplates()]]) — নইলে কমার্স ছাড়া কোম্পানিতেও "Commerce Manager" দেখা দিত।
         *
         * @var list<string>
         */
        public readonly array $ownRoles = [],

        /**
         * ⭐ অন্য মডিউলের রেকর্ডের পাতায় এই মডিউলের প্যানেল (`panels`) — ১৭ ডিসেম্বর ২০২৬ (CO: লিডের পাতায় CRM)।
         * ⓘ `facts`-এর ছাঁচ, কেবল এক সারির বদলে পুরো একটা অংশ ([[ContributesPanels]], [[PanelRegistry]])। পাতা কেবল
         *    `<x-ui.record-panels entity="…">` ডাকে, কোন মডিউল কী আঁকে জানে না — তীর উল্টো দিকে যায় না।
         *
         * @var list<class-string<ContributesPanels>>
         */
        public readonly array $panels = [],

        /**
         * ⭐ তালিকা-রপ্তানির নিজের নিয়ম (`export_rules`) — বাড়তি চাবি আর সারির সীমা ([[ExportRules]], CRM চতুর্থ ফাঁক ৩০)।
         * ⓘ `bindings`-এ নয়: বাঁধন একটাই থাকে, তাই দ্বিতীয় মডিউলের নিয়ম প্রথমটাকে চুপচাপ মুছত। এখানে সব মডিউলের নিয়ম
         *    পাশাপাশি থাকে, আর [[ExportRuleBook]] প্রথম অ-null উত্তর নেয় (abos-64-এর পর্যালোচনা, ২০ ডিসেম্বর ২০২৬)।
         *
         * @var list<class-string<ExportRules>>
         */
        public readonly array $exportRules = [],

        /**
         * A customer's reply to our message (`inbound_replies`, plan rows 17/73) - side by side like `export_rules`,
         * asked by [[\App\Core\Services\InboundReplyBook]]; a binding would let one module silently replace another's.
         *
         * @var list<class-string<AnswersAnInboundReply>>
         */
        public readonly array $inboundReplies = [],

        /**
         * Who priced a held bill or one of its lines (`priced_bills`) - side by side like `inbound_replies`, asked by
         * [[\App\Core\Services\PricedBillsBook]]; a binding would let the last module to bind silently replace the others
         * (Beauty and Restaurant both park bills whose prices their own engines set - Abos CO, 19 Dec 2026).
         *
         * @var list<class-string<BillPricedElsewhere>>
         */
        public readonly array $pricedBills = [],

        /**
         * ⭐ "নিজের রিপোর্ট"-এ এই মডিউলের তথ্য (`builder_objects`) — পাশাপাশি, `segment_rules`-এর মতো; CRM-এর রিপোর্ট-বানানো
         *   ([[\App\Modules\Crm\Services\ReportBuilder]]) এখান থেকে পড়ে, মডিউলের টেবিল চেনে না (পরিকল্পনার সারি ৮১; ২০ ডিসেম্বর ২০২৬)।
         *
         * @var list<class-string<ContributesBuilderObjects>>
         */
        public readonly array $builderObjects = [],
    ) {}

    /**
     * @param  array<string, mixed>  $raw  module.php যা ফেরত দিয়েছে
     */
    public static function fromArray(array $raw, string $path, string $namespace): self
    {
        $code = self::requireString($raw, 'code', $path);

        if (! preg_match('/^[a-z][a-z0-9_]*$/', $code)) {
            throw new InvalidArgumentException(
                "{$path}: code must be lowercase snake_case — got '{$code}'."
            );
        }

        $name = $raw['name'] ?? null;
        if (! is_array($name) || ! isset($name['en'], $name['bn'])) {
            throw new InvalidArgumentException(
                "{$path}: name needs both 'en' and 'bn'. দ্বিভাষিক বাধ্যতামূলক — প্ল্যান সেকশন ৩ নিয়ম ৯."
            );
        }

        $name = self::editionName($raw, $name, $path);

        // ⭐ ব্র্যান্ডের নিজের মেনু (Managio-র রিটেইল ম্যানেজমেন্ট, মালিক ১২ ডিসেম্বর ২০২৬) — নিচের একই পাহারা পেরোয়
        $menu = self::editionMenu($raw, $path) ?? ($raw['menu'] ?? []);
        foreach ($menu as $group => $items) {
            if (! in_array($group, self::MENU_GROUPS, true)) {
                throw new InvalidArgumentException(
                    "{$path}: unknown menu group '{$group}'. Allowed: ".implode(', ', self::MENU_GROUPS).'.'
                );
            }

            foreach ($items as $item) {
                foreach (['label', 'route', 'permission'] as $key) {
                    if (! isset($item[$key])) {
                        throw new InvalidArgumentException(
                            "{$path}: every menu item needs '{$key}'. A menu item without a permission would show "
                            .'to everyone, and one without a label would render as an empty row.'
                        );
                    }
                }

                /*
                 * ⭐ অতিথি সারি — ২৪ সেপ্টেম্বর ২০২৬।
                 *
                 * ── ⓘ কেন একটা মডিউল অন্যের পর্দার সারি রাখে ────────────
                 * মালিকের সীমানার টেবিল বলে *"মাল গ্রহণ"* Inventory-র কাজ,
                 * অথচ কাগজ-সেবা-রুট সবই Purchase-এ। ⛔ এক দিনে ভিতরটা
                 * সরালে কয়েক দিন গ্রহণের পর্দা ভাঙা থাকত, আর মাল আসা
                 * বন্ধ হয়ে যেত। ⭐ তাই আগে **দরজাটা** সরে, ভিতরটা পরে।
                 *
                 * ── ⚠️ তবু পাহারাটা ঢিলে হয় না ─────────────────────────
                 * ⛔ "অন্য মডিউলের কী হলে ছেড়ে দাও" লিখলে একটা টাইপোও
                 * ছাড় পেত (`purchse.receipt.view`), আর সারিটা চিরকাল
                 * অদৃশ্য থাকত — ঠিক যে শাস্তিটা এই পাহারা ঠেকাতে লেখা।
                 *
                 * ⭐ তাই সারিটাকে **নিজে বলতে হয়** সে কার ঘর ধার করছে
                 * (`'from' => 'purchase'`), আর তিনটাই — রুট, চাবি, সুইচ —
                 * ঐ নামে শুরু হতে হবে। ⓘ তিনটার একটাও না মিললে ভুলটা
                 * এখানেই ধরা পড়ে, আর বার্তাটা কোনটা মেলেনি তা বলে।
                 *
                 * ⓘ ঘোষণাটা ইচ্ছাকৃত ঝামেলা: অতিথি সারি বিরল হওয়া উচিত,
                 * আর প্রতিটা এমন সারির পেছনে একটা সিদ্ধান্ত থাকা উচিত।
                 * ⚠️ [[MenuSwitches::itemIsOn()]] ঐ মডিউলের সুইচও দেখে,
                 * নাহলে ক্রয় বন্ধ করলে সারিটা দেখা যেত আর ক্লিকে ৪০৪।
                 */
                $host = $item['from'] ?? null;

                if ($host !== null) {
                    if ($host === $code) {
                        throw new InvalidArgumentException(
                            "{$path}: menu item '{$item['route']}' says from: '{$host}', but that is this module "
                            .'itself. A guest row belongs to another module, and saying so here only hides that '
                            .'nothing is being borrowed.'
                        );
                    }

                    foreach (['route', 'permission', 'setting'] as $field) {
                        if (! isset($item[$field])) {
                            continue;
                        }

                        if (! str_starts_with((string) $item[$field], $host.'.')) {
                            throw new InvalidArgumentException(
                                "{$path}: menu item '{$item['route']}' is borrowed from '{$host}', so its "
                                ."{$field} must start with '{$host}.' — got '{$item[$field]}'. A guest row that "
                                .'half belongs to two modules would answer one way in the menu and another at '
                                .'the door.'
                            );
                        }
                    }

                    /*
                     * ⓘ `opens` — ধার-নেওয়া পাতার ভেতরের পাতাগুলো (নতুন, বদল, দেখা), যেগুলো মেনুর সারি নয় কিন্তু
                     *    "শুধু কমার্স" সংস্করণে সারির সাথেই খুলতে হবে ([[RefuseSwitchedOffScreens::lentByAModuleThatIsOn()]])।
                     * ⛔ প্রতিটা নাম আসল মডিউলের নামে শুরু — নইলে এক সারি দিয়ে অন্য মডিউলের দরজা খুলে যেত।
                     */
                    foreach ((array) ($item['opens'] ?? []) as $pattern) {
                        if (! is_string($pattern) || ! str_starts_with($pattern, $host.'.') || $pattern === $host.'.*') {
                            throw new InvalidArgumentException(
                                "{$path}: menu item '{$item['route']}' is borrowed from '{$host}' and lists '"
                                .(is_string($pattern) ? $pattern : gettype($pattern))."' in opens. Each must be a "
                                ."route name or pattern under '{$host}.' and narrower than the whole module."
                            );
                        }
                    }
                } elseif (! in_array($item['permission'], $raw['permissions'] ?? [], true)
                    // ⓘ প্ল্যাটফর্ম ম্যানেজমেন্ট — `platform.*` Gate-এর চাবি, Spatie-র অনুমতি নয় ([[app/Modules/Platform/module.php]])
                    && ! (($raw['code'] ?? '') === 'platform' && str_starts_with((string) $item['permission'], 'platform.'))) {
                    throw new InvalidArgumentException(
                        "{$path}: menu item '{$item['route']}' asks for permission '{$item['permission']}', which "
                        .'this module does not declare. Nobody would ever be granted it, so the item would be '
                        .'invisible to every user including the owner.'
                    );
                }

                /*
                 * সুইচের পেছনের সারি — সুইচটা ঘোষিত কি না তা এখানেই ধরা।
                 *
                 * অঘোষিত কী দিলে SettingsService সেটা চিনত না, আর সারিটা
                 * চিরকাল অদৃশ্য থাকত — কোনো ভুলের বার্তা ছাড়াই। টাইপো
                 * সবচেয়ে সম্ভাব্য কারণ, আর টাইপোর শাস্তি একটা হারিয়ে
                 * যাওয়া মেনু সারি হওয়া উচিত নয়।
                 */
                // ⓘ উল্টো সুইচও ঘোষিত হতে হবে — টাইপো হলে সারিটা কখনো সরত না, আর কেউ জানত না ([[MenuSwitches::itemIsOn()]])
                if (isset($item['hidden_when'])
                    && ! in_array($item['hidden_when'], array_column($raw['settings'] ?? [], 'key'), true)) {
                    throw new InvalidArgumentException(
                        "{$path}: menu item '{$item['route']}' hides on setting '{$item['hidden_when']}', which "
                        .'this module does not declare. The item would never hide, and nothing would say why.'
                    );
                }

                // ⓘ `needs_module` — অন্য মডিউলের কোড, লেখা হিসেবে ([[MenuSwitches::itemIsOn()]]); ফাঁকা বা অ-লেখা হলে সারিটা কখনো দেখাত না
                if (array_key_exists('needs_module', $item) && (! is_string($item['needs_module']) || trim($item['needs_module']) === '')) {
                    throw new InvalidArgumentException(
                        "{$path}: menu item '{$item['route']}' has a 'needs_module' that is not a module code. "
                        .'The row would stay hidden, and nothing would say why.'
                    );
                }

                // ⭐ চাবির পাশে পাতার নিজের নীতি — [ক্ষমতা, মডেলের ক্লাস]; ভুল লিখলে সারি নীরবে লুকাত (a6, ২১ অক্টোবর ২০২৬; [[MenuBuilder::pageLets()]])
                if (isset($item['policy']) && (! is_array($item['policy']) || count($item['policy']) !== 2
                    || ! is_string($item['policy'][0]) || ! is_string($item['policy'][1]) || ! self::classIs($item['policy'][1]))) {
                    throw new InvalidArgumentException(
                        "{$path}: menu item '{$item['route']}' has a 'policy' that is not [ability, existing model class]. "
                        .'The row would ask a question nobody answers and stay hidden.'
                    );
                }

                /*
                 * ⭐ `needs_setting` — সারির নিজের সুইচের **পাশে** আরেকটা শর্ত: এই সুইচও চালু থাকলে তবেই সারি দেখায় আর দরজা খোলে
                 *   (Managio-র ছাঁটা মেনু, মালিক ২০ ডিসেম্বর ২০২৬: "পূর্ণ ক্রয় পদ্ধতি" বন্ধ থাকলে চাহিদা, আদেশ… সরে, আর ঠিকানা ৪০৪)।
                 * ⛔ কেবল নিজের সারিতে, আর নিজের ঘোষিত সুইচ — অতিথি সারির দরজা অন্য মডিউলের, তাই সেখানে `shown_when` (কেবল মেনু)।
                 */
                if (array_key_exists('needs_setting', $item)) {
                    if ($host !== null) {
                        throw new InvalidArgumentException(
                            "{$path}: menu item '{$item['route']}' is borrowed from '{$host}' and has 'needs_setting'. The door "
                            .'belongs to the other module, so this module cannot close it — use shown_when to hide the row.'
                        );
                    }
                    if (! is_string($item['needs_setting'])
                        || ! in_array($item['needs_setting'], array_column($raw['settings'] ?? [], 'key'), true)) {
                        throw new InvalidArgumentException(
                            "{$path}: menu item '{$item['route']}' needs setting '".(is_string($item['needs_setting']) ? $item['needs_setting'] : gettype($item['needs_setting']))
                            ."', which this module does not declare. The item would never appear, and nothing would say why."
                        );
                    }
                }

                if (isset($item['setting']) && $host === null) {
                    $declared = array_column($raw['settings'] ?? [], 'key');

                    if (! in_array($item['setting'], $declared, true)) {
                        throw new InvalidArgumentException(
                            "{$path}: menu item '{$item['route']}' is gated on setting '{$item['setting']}', which "
                            .'this module does not declare. The item would never appear, and nothing would say why.'
                        );
                    }
                }
            }
        }

        foreach ($raw['permissions'] ?? [] as $permission) {
            if (! str_starts_with((string) $permission, $code.'.')) {
                throw new InvalidArgumentException(
                    "{$path}: permission '{$permission}' must be prefixed with '{$code}.' so two modules can never "
                    .'collide on the same name.'
                );
            }
        }

        return new self(
            code: $code,
            name: ['en' => (string) $name['en'], 'bn' => (string) $name['bn']],
            version: (string) ($raw['version'] ?? '1.0.0'),
            dependsOn: array_values($raw['depends_on'] ?? []),
            menu: $menu,
            nav: self::validateNav(self::editionNav($raw, $path), $path, (string) ($raw['code'] ?? '')),
            permissions: array_values($raw['permissions'] ?? []),
            docTypes: $raw['doc_types'] ?? [],
            drillSources: $raw['drill_sources'] ?? [],
            postsToTheBooks: $raw['posts_to_the_books'] ?? [],
            formChoices: $raw['form_choices'] ?? [],
            duplicates: self::validateDuplicates($raw['duplicates'] ?? [], $path),
            settings: array_values($raw['settings'] ?? []),
            reports: self::validateReports($raw['reports'] ?? [], $path),
            reportLists: self::validateReportLists($raw['report_lists'] ?? [], array_values($raw['permissions'] ?? []), $path),
            widgets: self::validateWidgets($raw['widgets'] ?? [], $raw['permissions'] ?? [], $path),
            metrics: self::validateMetrics($raw['metrics'] ?? [], $path),
            dashboard: self::validateDashboard($raw['dashboard'] ?? null, $path),
            integrity: self::validateIntegrity($raw['integrity'] ?? [], $path),
            activity: self::validateActivity($raw['activity'] ?? [], $path),
            approvals: self::validateApprovals($raw['approvals'] ?? [], $path),
            movesMoney: self::validateMovesMoney(
                $raw['moves_money'] ?? [],
                $raw['approvals'] ?? [],
                $path,
            ),
            roleTemplates: self::validateRoleTemplates(
                $raw['role_templates'] ?? [],
                $raw['permissions'] ?? [],
                $path,
            ),
            customFields: self::validateCustomFields(
                $raw['custom_fields'] ?? [],
                $raw['drill_sources'] ?? [],
                $path,
            ),
            auditExempt: self::validateAuditExempt($raw['audit_exempt'] ?? [], $path),
            sensitiveFields: self::validateSensitiveFields(
                $raw['sensitive_fields'] ?? [],
                $raw['permissions'] ?? [],
                $path,
            ),
            events: self::validateEvents($raw['events'] ?? [], $path),
            listeners: self::validateListeners($raw['listeners'] ?? [], $path),
            bindings: self::validateBindings($raw['bindings'] ?? [], $path),
            facts: self::validateFacts($raw['facts'] ?? [], $path),
            provisions: self::validateProvisions($raw['provisions'] ?? [], $path),
            authProviders: self::validateAuthProviders($raw['auth_providers'] ?? [], $path),
            dataScopes: self::validateDataScopes($raw['data_scopes'] ?? [], $path),
            imports: self::validateImports($raw['imports'] ?? [], $path),
            parties: self::validateParties(
                $raw['parties'] ?? [],
                $raw['drill_sources'] ?? [],
                $path,
            ),
            path: $path,
            namespace: $namespace,

            /*
             * ⚠️ চাবিটা না থাকলে `false` — অর্থাৎ একটা মডিউল
             * **নিজে থেকে** অপরিহার্য হয় না, তাকে বলতে হয়।
             *
             * ⛔ উল্টোটা হলে একদিন কেউ চাবিটা লিখতে ভুলত আর মডিউলটা
             * নীরবে বন্ধ-করা-যায়-না হয়ে বসে থাকত, অথচ ক্রেতা ওটা
             * নেনইনি।
             */
            essential: (bool) ($raw['essential'] ?? false),
            reportFilters: self::validateReportFilters($raw['report_filters'] ?? [], $path),
            phonePapers: self::validatePhonePapers($raw['phone_papers'] ?? [], $path),
            // ⓘ একই যাচাই — অচেনা ক্লাস বা এই মডিউলের নয় এমন চাবি বুটেই ভাঙে
            sectionGuardedFields: self::validateSensitiveFields(
                $raw['section_guarded_fields'] ?? [],
                $raw['permissions'] ?? [],
                $path,
            ),
            phoneWidgets: self::validatePhoneWidgets($raw['phone_widgets'] ?? [], $path),
            approvalFallbacks: self::validateApprovalFallbacks($raw['approval_fallbacks'] ?? [], $raw['approvals'] ?? [], $path),
            assistantTools: self::validateImplements($raw['assistant_tools'] ?? [], AssistantTool::class, 'assistant tool', $path),
            personalData: self::validateImplements($raw['personal_data'] ?? [], HoldsCustomerPersonalData::class, 'personal data holder', $path),
            segmentRules: self::validateImplements($raw['segment_rules'] ?? [], ContributesSegmentRules::class, 'segment rule provider', $path),
            forecasts: self::validateImplements($raw['forecasts'] ?? [], ForecastSource::class, 'forecast source', $path),
            profile: self::validateImplements($raw['profile'] ?? [], ContributesToAProfile::class, 'profile provider', $path),
            approvalRules: self::validateApprovalRules(
                $raw['approval_rules'] ?? [],
                $raw['approvals'] ?? [],
                $raw['permissions'] ?? [],
                $path,
            ),
            ownRoles: self::validateOwnRoles($raw['own_roles'] ?? [], $raw['role_templates'] ?? [], $path),
            panels: self::validatePanels($raw['panels'] ?? [], $path),
            exportRules: self::validateImplements($raw['export_rules'] ?? [], ExportRules::class, 'export rule', $path),
            inboundReplies: self::validateImplements($raw['inbound_replies'] ?? [], AnswersAnInboundReply::class, 'inbound reply', $path),
            pricedBills: self::validateImplements($raw['priced_bills'] ?? [], BillPricedElsewhere::class, 'priced bills', $path),
            builderObjects: self::validateImplements($raw['builder_objects'] ?? [], ContributesBuilderObjects::class, 'report builder objects', $path),
        );
    }

    /**
     * ⛔ অচেনা কাজ, এই মডিউলের নয় এমন চাবি, বা চুক্তি না মানা ক্লাস — বুটেই ভাঙে; নীরবে কাজ না করা নিয়ম পাহারা নয়।
     *
     * @param  array<mixed>  $rules
     * @param  array<mixed>  $approvals
     * @param  array<mixed>  $permissions
     * @return array<string, array{signer_key?: string, summary?: string}>
     */
    private static function validateApprovalRules(array $rules, array $approvals, array $permissions, string $path): array
    {
        foreach ($rules as $action => $rule) {
            if (! is_string($action) || ! array_key_exists($action, $approvals) || ! is_array($rule)) {
                throw new InvalidArgumentException(
                    "{$path}: approval_rules names '".(is_string($action) ? $action : gettype($action))
                    ."', which is not one of this module's approval actions (or its rule is not a map)."
                );
            }

            // ⓘ `amount_key` (a6, ২১ অক্টোবর ২০২৬) — অনুরোধের অঙ্ক খোলা জমা হয় না ([[ApprovalRules::amountKey()]]); একই যাচাই
            foreach (['signer_key', 'amount_key'] as $slot) {
                $key = $rule[$slot] ?? null;

                if ($key !== null && (! is_string($key) || ! in_array($key, $permissions, true))) {
                    throw new InvalidArgumentException(
                        "{$path}: approval_rules.{$action}.{$slot} must be a permission this module declares."
                    );
                }
            }

            /*
             * ⭐ `second_hand` — ছক না থাকলেও আরেকজনের সই, যে চাবিগুলো থাকলে তিনি সই দিতে পারেন (মালিকের একমাত্র ব্যতিক্রম, a6, ২১ অক্টোবর
             * ২০২৬; [[ApprovalRules::secondHand()]])। ⛔ খালি তালিকা বা অজানা চাবি বুটেই থামে — নাহলে "কেউ সই দিতে পারেন না" নীরবে বসত।
             */
            $second = $rule['second_hand'] ?? null;

            if ($second !== null && (! is_array($second) || $second === [] || array_diff($second, $permissions) !== [])) {
                throw new InvalidArgumentException(
                    "{$path}: approval_rules.{$action}.second_hand must be a non-empty list of permissions this module declares."
                );
            }

            // ⭐ `no_bulk` — একসাথে সইয়ে নয় ([[ApprovalRules::noBulk()]]); ⛔ বুলিয়ান ছাড়া কিছু ("yes", 1) বুটেই থামে, নীরবে উপেক্ষিত নয়
            if (array_key_exists('no_bulk', $rule) && ! is_bool($rule['no_bulk'])) {
                throw new InvalidArgumentException("{$path}: approval_rules.{$action}.no_bulk must be true or false.");
            }

            $summary = $rule['summary'] ?? null;

            if ($summary !== null && (! is_string($summary) || ! self::subclassIs($summary, SummarisesAnApproval::class))) {
                throw new InvalidArgumentException(
                    "{$path}: approval_rules.{$action}.summary must be a class implementing SummarisesAnApproval."
                );
            }
        }

        return $rules;
    }

    /**
     * @param  array<mixed>  $widgets
     * @return list<class-string<WidgetSummary>>
     */
    /**
     * ⓘ ক্লাসের তালিকা — প্রতিটা আছে কি না আর চুক্তিটা মানে কি না; বুটেই ভাঙে, পথসহ (কোপাইলটের দরজা, পূর্বাভাসের উৎস)।
     *
     * @param  array<int, mixed>  $classes
     * @return list<class-string>
     */
    private static function validateImplements(array $classes, string $contract, string $what, string $path): array
    {
        foreach ($classes as $class) {
            if (! is_string($class) || ! self::classIs($class)) {
                throw new InvalidArgumentException("{$path}: {$what} '".(is_string($class) ? $class : gettype($class))."' does not exist.");
            }

            if (! self::subclassIs($class, $contract)) {
                throw new InvalidArgumentException("{$path}: {$what} {$class} must implement ".class_basename($contract).'.');
            }
        }

        return array_values($classes);
    }

    private static function validatePhoneWidgets(array $widgets, string $path): array
    {
        foreach ($widgets as $class) {
            if (! is_string($class) || ! self::classIs($class)) {
                throw new InvalidArgumentException(
                    "{$path}: phone widget '".(is_string($class) ? $class : gettype($class))."' does not exist."
                );
            }

            if (! self::subclassIs($class, WidgetSummary::class)) {
                throw new InvalidArgumentException(
                    "{$path}: phone widget {$class} must implement the WidgetSummary contract."
                );
            }
        }

        return array_values($widgets);
    }

    /**
     * ফোনের লেনদেন-তালিকার ধরনগুলো সত্যিই আছে কি না — বুট-টাইমে, পথসহ; নইলে ফোনে একটা ধরন নীরবে ৪০৪ দিত।
     *
     * @param  array<int, mixed>  $papers
     * @return list<class-string<PhonePaper>>
     */
    private static function validatePhonePapers(array $papers, string $path): array
    {
        foreach ($papers as $class) {
            if (! is_string($class) || ! self::classIs($class) || ! self::subclassIs($class, PhonePaper::class)) {
                throw new InvalidArgumentException(
                    "{$path}: phone paper '".(is_string($class) ? $class : gettype($class))."' must be a class extending PhonePaper."
                );
            }
        }

        return array_values($papers);
    }

    /**
     * ইমপোর্টারগুলো সত্যিই আছে কি না — বুট-টাইমে।
     *
     * ভুল নাম ধরা না পড়লে ইমপোর্টের পর্দায় একটা সারি দেখাত, আর ক্লিক
     * করলে ৫০০ পড়ত — অর্থাৎ ভুলটা ধরা পড়ত ব্যবহারকারীর হাতে, প্রথম
     * গ্রাহকের ডেটা আনার দিনে।
     *
     * @param  array<string, mixed>  $imports
     * @return array<string, class-string>
     */
    /**
     * অডিটের ব্যতিক্রম — ক্লাসটা সত্যিই আছে কি না, আর কারণ লেখা আছে কি না।
     *
     * ── কারণটা বাধ্যতামূলক কেন ──────────────────────────────────────
     * `Model::class => true` লিখতে দিলে তালিকাটা এক বছরে এমন নামের
     * সংগ্রহ হত যার একটাও কেউ ব্যাখ্যা করতে পারত না, আর তখন "এটা কি
     * ইচ্ছাকৃত, নাকি কেউ অডিট বসাতে ভুলে গেছে" প্রশ্নের উত্তর থাকত না।
     * ব্যতিক্রম একটা সিদ্ধান্ত; সিদ্ধান্তের কারণ থাকে।
     *
     * @param  array<class-string, string>  $exempt
     * @return array<class-string, string>
     */
    /**
     * সাইডবারে কোথায় বসবে — বাধ্যতামূলক, ডিফল্ট নেই।
     *
     * ── কেন ডিফল্ট রাখা হয়নি ─────────────────────────────────────────
     * `'section' => 'business', 'order' => 999` জাতীয় একটা ডিফল্ট বসানো
     * সহজ ছিল, আর সেটাই ফাঁদ: তেরোতম মডিউলটা তখন **কোনো ভুলের বার্তা
     * ছাড়াই** BUSINESS-এর সবচেয়ে নিচে গিয়ে বসত। যে লিখেছে সে জানত না,
     * যে দেখেছে সে ভাবত ওটাই ঠিক জায়গা।
     *
     * এই ক্লাসের নিজের ভূমিকাতেই লেখা আছে কেন এটা ছুঁড়ে ফেলে: *"ভুল
     * বানানো module.php বুট-টাইমেই ধরা পড়া দরকার, ছয় মাস পরে একটা ফাঁকা
     * মেনু দেখে নয়।"* একটা ভুল জায়গায় বসা মেনু ফাঁকা মেনুর চেয়ে খারাপ,
     * কারণ ফাঁকাটা অন্তত চোখে পড়ে।
     *
     * ── `order` কেন ১০, ২০, ৩০ ────────────────────────────────────────
     * মাঝখানে নতুন মডিউল ঢোকাতে গিয়ে যেন বাকি সবগুলোর সংখ্যা বদলাতে না
     * হয়। ফাঁক না রাখলে একটা মডিউল যোগ করা মানে পাঁচটা ফাইলে হাত দেওয়া,
     * আর প্রতিটা হাত একটা করে সুযোগ ভুল করার।
     *
     * ── `under` — সাইডবারে অন্য মডিউলের ভেতরে বসা ─────────────────────
     * মালিকের সিদ্ধান্ত, ৪ সেপ্টেম্বর ২০২৬: গ্রাহক বিক্রয়ের ভেতরে,
     * সরবরাহকারী ক্রয়ের ভেতরে। *"ব্যাকএন্ড যেমন আছে তেমন থাকবে।"*
     *
     * তাই এটা **কেবল সাইডবারের কথা**। মডিউলটা আগের মতোই নিজের রুট,
     * নিজের অনুমতি, নিজের ড্যাশবোর্ড আর নিজের `menu` অ্যারে নিয়ে
     * দাঁড়িয়ে থাকে — শুধু তার টাইলটা রেলে আঁকা হয় না।
     *
     * সারিগুলো Sales-এ তুলে দেওয়া যেত না: `:384` অনুযায়ী মেনু সারির
     * অনুমতি ওই মডিউলের নিজের ঘোষিত হতে হয়, আর `:414` অনুযায়ী প্রতিটা
     * অনুমতি মডিউল-কোড দিয়ে শুরু হতে হয়। Sales-এ `customer.view` লেখা
     * মাত্র বুট ভাঙত; আর Sales-কে নতুন চাবি বানালে যাঁদের ওটা নেই
     * তাঁরা সবাই পরদিন ৪০৩ পেতেন।
     *
     * আশ্রয়দাতা সত্যিই আছে কিনা তা এখানে যাচাই করা হয় না — একটা
     * `module.php` পড়ার সময় বাকিরা এখনো পড়াই হয়নি। নামটা ভুল হলে
     * [[MenuBuilder]] মডিউলটাকে **আগের মতো নিজের টাইলেই** রাখে, যাতে
     * একটা টাইপোর দাম কখনোই "পর্দাগুলো আর কোথাও থেকে খোলা যায় না" না হয়।
     *
     * @return array{section: string, order: int, under?: string, panel_sections?: list<string>, lone_rows_plain?: bool, merged_only?: bool, headless_in?: list<string>, collects_lists?: bool, merged_label?: string, tab?: string, dashboard_label?: string}
     */
    private static function validateNav(mixed $nav, string $path, string $code): array
    {
        if (! is_array($nav) || ! isset($nav['section'], $nav['order'])) {
            throw new InvalidArgumentException(
                "{$path}: every module needs 'nav' => ['section' => …, 'order' => …]. Without it the sidebar "
                .'would fall back to dependency order, which is what the modules need to boot — not what a '
                .'person reading the menu needs. Sections: '.implode(', ', self::NAV_SECTIONS).'.'
            );
        }

        if (! in_array($nav['section'], self::NAV_SECTIONS, true)) {
            throw new InvalidArgumentException(
                "{$path}: unknown nav section '{$nav['section']}'. Allowed: ".implode(', ', self::NAV_SECTIONS)
                .'. A new section is a decision about how the whole product is grouped, so it belongs here, '
                .'not in one module.'
            );
        }

        if (! is_int($nav['order'])) {
            throw new InvalidArgumentException(
                "{$path}: nav order must be an integer — got ".get_debug_type($nav['order']).'. A string sorts '
                .'as text, so "10" would come before "9".'
            );
        }

        $validated = ['section' => (string) $nav['section'], 'order' => $nav['order']];

        if (isset($nav['under'])) {
            if (! is_string($nav['under']) || $nav['under'] === '') {
                throw new InvalidArgumentException(
                    "{$path}: nav 'under' must be the code of the module this one sits inside — got "
                    .get_debug_type($nav['under']).'. It is a module code like the ones in every '
                    ."module.php's 'code', not a label."
                );
            }

            if ($nav['under'] === $code) {
                throw new InvalidArgumentException(
                    "{$path}: nav 'under' points at this module itself. A module cannot sit inside its own "
                    .'tile, and the sidebar would have nowhere to draw its rows.'
                );
            }

            $validated['under'] = $nav['under'];
        }

        /*
         * ⭐ মডিউলের বাঁয়ের মেনু ভাগে ভাগে — `panel_sections` ভাগের নাম, এই ক্রমে; প্রতিটা সারি নিজের `section` বলে
         * (কন্ট্রোল প্যানেলের পরিকল্পনা ২১ অক্টোবর ২০২৬, দফা ১: "২০টা এলোমেলো সারি থেকে ৭টা ভাগ", Microsoft 365 Admin Center-এর মতো)।
         * ⓘ ভাগের নাম মডিউলের নিজের ভাষার ফাইলে: "{code}::menu.section_{নাম}"।
         */
        if (isset($nav['panel_sections'])) {
            $sections = $nav['panel_sections'];
            if (! is_array($sections) || $sections === [] || array_filter($sections, fn ($s) => ! is_string($s) || $s === '') !== []
                || count(array_unique($sections)) !== count($sections)) {
                throw new InvalidArgumentException(
                    "{$path}: nav 'panel_sections' must be a list of distinct section names, in the order the menu shows them."
                );
            }
            $validated['panel_sections'] = array_values($sections);
        }

        /*
         * ⭐ `lone_rows_plain` — যে ভাগে একটাই সারি, সেটা ভাঁজের মাথা ছাড়া সরাসরি সারি (Managio-র রিটেইল ম্যানেজমেন্ট, মালিক
         *   ১২ ডিসেম্বর ২০২৬, ক্রয় কাউন্টারের নমুনা "ওকে": ড্যাশবোর্ড/POS/কাস্টমার সরাসরি, পারচেজ/সাপ্লায়ার/পণ্যে চাপলে ভিতরের মেনু)।
         *   ⓘ কেবল `editions.<edition>.panel_sections` থেকে আসে ([[editionNav()]]) — সিস্টেম প্রশাসনের ভাগ আগের মতোই।
         */
        if (isset($nav['lone_rows_plain'])) {
            if ($nav['lone_rows_plain'] !== true || ! isset($validated['panel_sections'])) {
                throw new InvalidArgumentException(
                    "{$path}: nav 'lone_rows_plain' must be true and needs 'panel_sections' — it means \"a section with one row shows "
                    .'that row alone, without a fold head\".'
                );
            }
            $validated['lone_rows_plain'] = true;
        }

        /*
         * ⭐ `merged_only` — মডিউলটা মেনুতে কেবল আশ্রয়দাতার ভিতরে বসে (এক করা রূপে); যে রূপে মডিউল আলাদা থাকে (SAP, Dynamic —
         *   [[Ui::keepsModulesApart()]]) সেখানে মেনুতে আসেই না, যাতে ওই দুই রূপ আগের মতো ১০০% থাকে (মালিক, ২৩ নভেম্বর ২০২৬: বার্তা ও কল
         *   "যোগাযোগ"-এর ভিতরে)। ⛔ `under` ছাড়া অর্থহীন, তাই দুইটা একসাথে লাগে। ⓘ কেবল মেনু — দরজা, চাবি, ঠিকানা আগের মতো।
         */
        if (isset($nav['merged_only'])) {
            if ($nav['merged_only'] !== true || ! isset($validated['under'])) {
                throw new InvalidArgumentException(
                    "{$path}: nav 'merged_only' must be true and needs nav 'under' — it means \"show this module's rows only inside "
                    .'its host, in the merged looks\".'
                );
            }
            $validated['merged_only'] = true;
        }

        /*
         * ⭐ এক করা মডিউল — মালিক, ২০ নভেম্বর ২০২৬ (হিসাব ও অর্থ · বিক্রয় · ক্রয়; SAP S/4, D365, Oracle, NetSuite-এর মতো এক মডিউলে কয়েক ভাগ)।
         *   `merged_label` — অতিথিরা ভিতরে বসলে আশ্রয়দাতার নাম যা হয় (অনুবাদের চাবি; "হিসাব" → "হিসাব ও অর্থ")
         *   `tab`          — এক করা মডিউলের ড্যাশবোর্ডের ট্যাবে এই মডিউলের নাম (অনুবাদের চাবি; না দিলে মডিউলের নিজের নাম)
         *   `dashboard_label` — অতিথি হয়ে বসলে তার ড্যাশবোর্ড-সারির নাম (অনুবাদের চাবি); একা থাকলে (SAP/Dynamic) সারির নিজের নাম
         * ⓘ সবই কেবল নাম — রুট, চাবি, ঠিকানা কিছুই বদলায় না ([[MenuBuilder::settleGuestsIntoTheirHosts()]])।
         */
        /*
         * ⭐ `headless_in` — এই সংস্করণগুলোতে মডিউলটা মেনু, টাইল আর মডিউলের তালিকায় নেই, অথচ চালু থাকে (Managio-তে প্রমোশন,
         *   মালিক ২০ ডিসেম্বর ২০২৬: কাউন্টারের অফার আর পয়েন্টের ইঞ্জিন এটাই, পর্দাগুলো রিটেইল ম্যানেজমেন্টের মেনুতে অতিথি সারি)।
         * ⓘ কেবল দেখানো — দরজা, চাবি, সুইচ আগের মতো ([[MenuBuilder]], [[ModuleBoard]])।
         */
        if (isset($nav['headless_in'])) {
            $in = $nav['headless_in'];
            if (! is_array($in) || $in === [] || array_diff($in, self::EDITIONS) !== []) {
                throw new InvalidArgumentException(
                    "{$path}: nav 'headless_in' must be a list of editions (".implode(', ', self::EDITIONS).') where the module works but shows no tile or menu.'
                );
            }
            $validated['headless_in'] = array_values($in);
        }

        /*
         * ⭐ `collects_lists` — মডিউলটার মেনুতে বাকি মডিউলের `master_list` লেখা সারিগুলোও বসে (মালিক, ৩০ ডিসেম্বর ২০২৬: "100% লিস্ট মাস্টার ডাটায়
         *   থাকবে, মানে দুই জায়গাতেই কাজ করা যাবে")। ⓘ সারি নিজের মডিউলেই ঘোষিত, চাবি আর সুইচও তার নিজের — এই মডিউল কারও নাম জানে না।
         */
        if (isset($nav['collects_lists'])) {
            if ($nav['collects_lists'] !== true) {
                throw new InvalidArgumentException("{$path}: nav 'collects_lists' must be true or absent.");
            }
            $validated['collects_lists'] = true;
        }

        foreach (['merged_label', 'tab', 'dashboard_label'] as $labelKey) {
            if (isset($nav[$labelKey])) {
                if (! is_string($nav[$labelKey]) || $nav[$labelKey] === '') {
                    throw new InvalidArgumentException(
                        "{$path}: nav '{$labelKey}' must be a translation key like 'module::menu.name' — got ".get_debug_type($nav[$labelKey]).'.'
                    );
                }
                $validated[$labelKey] = $nav[$labelKey];
            }
        }

        return $validated;
    }

    private static function validateAuditExempt(array $exempt, string $path): array
    {
        foreach ($exempt as $class => $reason) {
            if (! is_string($class) || ! self::classIs($class)) {
                throw new InvalidArgumentException(
                    "{$path}: audit_exempt names '".(is_string($class) ? $class : gettype($class))."', which does not exist."
                );
            }

            if (! is_string($reason) || trim($reason) === '') {
                throw new InvalidArgumentException(
                    "{$path}: audit_exempt {$class} needs a reason — a sentence saying why it is not audited."
                );
            }
        }

        return $exempt;
    }

    /**
     * সংবেদনশীল ঘরের ঘোষণা যাচাই।
     *
     * তিনটা জিনিস দেখা হয়, আর তিনটাই বুট-টাইমে — কারণ এই ভুলগুলোর
     * একটাও চলার সময় নিজেকে দেখায় না। ভুল অনুমতির নাম মানে ঘরটা
     * **সবার কাছে লুকানো**, আর কেউ অভিযোগ করে না; ভুল ক্লাসের নাম
     * মানে পাহারাটা কোনোদিন চলেই না, আর সেটাও নীরব।
     *
     * @param  array<array-key, mixed>  $fields
     * @param  list<string>  $permissions
     * @return array<class-string, array<string, string>>
     */
    private static function validateSensitiveFields(array $fields, array $permissions, string $path): array
    {
        foreach ($fields as $class => $map) {
            if (! is_string($class) || ! self::classIs($class)) {
                throw new InvalidArgumentException(
                    "{$path}: sensitive_fields names '".(is_string($class) ? $class : gettype($class))."', which does not exist."
                );
            }

            if (! is_array($map) || $map === []) {
                throw new InvalidArgumentException(
                    "{$path}: sensitive_fields {$class} needs a field => permission map."
                );
            }

            foreach ($map as $field => $permission) {
                if (! is_string($field) || trim($field) === '') {
                    throw new InvalidArgumentException(
                        "{$path}: sensitive_fields {$class} has a field name that is not a string."
                    );
                }

                if (! is_string($permission) || ! in_array($permission, $permissions, true)) {
                    throw new InvalidArgumentException(
                        "{$path}: sensitive_fields {$class}.{$field} is guarded by '"
                        .(is_string($permission) ? $permission : gettype($permission))
                        ."', which this module does not declare. A permission nobody holds hides the "
                        .'field from everyone, silently.'
                    );
                }
            }
        }

        return $fields;
    }

    /**
     * ঘোষিত ঘটনাগুলো — ক্লাসটা আছে, DomainEvent, আর নামটা অতীত কালে।
     *
     * ── কেন নামের কালটাও যাচাই হয় ───────────────────────────────────
     * `ConfirmInvoice` নামের একটা ইভেন্ট পড়লে মনে হয় সেটা একটা আদেশ,
     * আর শ্রোতা ভাবতে শুরু করে সে "না" বলতে পারে। ইভেন্টে "না" বলা
     * যায় না — যা ঘটে গেছে তা ঘটেই গেছে। নামটা ভুল হলে ভুল ধারণাটা
     * ছয় মাস পর কোডে বসে যায়, আর তখন সরানো যায় না।
     *
     * পরীক্ষাটা সরল: নামের শেষে `ed` বা `en` (Confirmed, Taken)। সব
     * ইংরেজি অতীত কাল এতে ধরা পড়বে না, কিন্তু ভুলগুলোর প্রায় সবই ধরা
     * পড়ে — আর যেটা পড়ে না, সেটা অন্তত ইচ্ছাকৃত।
     *
     * @param  array<mixed>  $events
     * @return list<class-string<DomainEvent>>
     */
    /**
     * বাঁধনগুলো — দুই পাশই সত্যিকারের, আর দিকটাও ঠিক।
     *
     * ⛔ তিনটা ভুলই নীরব হত, তাই তিনটাই এখানে ধরা হয়:
     *
     *   চুক্তিটা নেই        → বাঁধনটা কোনোদিন কাজে লাগত না
     *   বাস্তবায়নটা নেই     → প্রথম ইনজেকশনে ৫০০, অথচ বহু পরে
     *   ⚠️ বাস্তবায়ন চুক্তিটা মানে না → কনটেইনার খুশি, কিন্তু প্রথম
     *      পদ্ধতি-কলে TypeError — আর সেটা ঘটত রোজকার কোনো কাজের মাঝে
     *
     * @param  array<array-key, mixed>  $bindings
     * @return array<class-string, class-string>
     */
    private static function validateBindings(array $bindings, string $path): array
    {
        foreach ($bindings as $contract => $implementation) {
            /* ⓘ রপ্তানির নিয়ম পাশাপাশি থাকে (`export_rules`, [[ExportRuleBook]]) — এখানে বাঁধলে অন্য মডিউলের নিয়ম চুপচাপ হারাত */
            if ($contract === ExportRules::class) {
                throw new InvalidArgumentException("{$path}: export rules go in 'export_rules', not 'bindings' — a binding would silently replace every other module's rule.");
            }
            if ($contract === AnswersAnInboundReply::class) {
                throw new InvalidArgumentException("{$path}: inbound replies go in 'inbound_replies', not 'bindings' - a binding would silently replace every other module's.");
            }
            if ($contract === BillPricedElsewhere::class) {
                throw new InvalidArgumentException("{$path}: priced bills go in 'priced_bills', not 'bindings' - a binding would silently replace every other module's.");
            }
            if (! is_string($contract) || ! self::interfaceIs($contract)) {
                throw new InvalidArgumentException(
                    "{$path}: binding key '".(is_string($contract) ? $contract : gettype($contract))
                    ."' is not an interface. A module binds a contract, not a class."
                );
            }

            if (! is_string($implementation) || ! self::classIs($implementation)) {
                throw new InvalidArgumentException(
                    "{$path}: binding for {$contract} points at '"
                    .(is_string($implementation) ? $implementation : gettype($implementation))
                    ."', which does not exist."
                );
            }

            if (! self::subclassIs($implementation, $contract)) {
                throw new InvalidArgumentException(
                    "{$path}: {$implementation} does not implement {$contract}. The container would "
                    .'accept it and the first method call would fail, far from here.'
                );
            }
        }

        /** @var array<class-string, class-string> $bindings */
        return $bindings;
    }

    private static function validateEvents(array $events, string $path): array
    {
        foreach ($events as $class) {
            if (! is_string($class) || ! self::classIs($class)) {
                throw new InvalidArgumentException(
                    "{$path}: event '".(is_string($class) ? $class : gettype($class))."' does not exist."
                );
            }

            if (! self::subclassIs($class, DomainEvent::class)) {
                throw new InvalidArgumentException(
                    "{$path}: event {$class} must extend DomainEvent."
                );
            }

            $name = class_basename($class);

            if (! str_ends_with($name, 'ed') && ! str_ends_with($name, 'en')) {
                throw new InvalidArgumentException(
                    "{$path}: event {$name} should be named in the past tense — something that has already "
                    .'happened (InvoiceConfirmed, StockTaken). A present-tense name reads like a command, and a '
                    .'listener cannot refuse an event.'
                );
            }
        }

        return array_values($events);
    }

    /**
     * শ্রোতারা — কোন ঘটনায় কে, আর দুইটাই সত্যিই আছে কি না।
     *
     * শ্রোতার ক্লাসে `handle()` থাকতে হবে। না থাকলে ইভেন্টটা ছোড়া হত,
     * কিছুই ঘটত না, আর কোথাও কোনো ভুলের বার্তা আসত না — অনুপস্থিত
     * প্রতিক্রিয়ার অনুপস্থিতি কেউ খেয়াল করে না।
     *
     * @param  array<array-key, mixed>  $listeners
     * @return array<class-string<DomainEvent>, list<class-string>>
     */
    private static function validateListeners(array $listeners, string $path): array
    {
        $validated = [];

        foreach ($listeners as $event => $handlers) {
            if (! is_string($event) || ! self::classIs($event) || ! self::subclassIs($event, DomainEvent::class)) {
                throw new InvalidArgumentException(
                    "{$path}: listeners are declared for '".(is_string($event) ? $event : gettype($event))
                    ."', which is not a DomainEvent."
                );
            }

            foreach ((array) $handlers as $handler) {
                if (! is_string($handler) || ! self::classIs($handler)) {
                    throw new InvalidArgumentException(
                        "{$path}: listener '".(is_string($handler) ? $handler : gettype($handler))
                        ."' for {$event} does not exist."
                    );
                }

                if (! self::methodIs($handler, 'handle')) {
                    throw new InvalidArgumentException(
                        "{$path}: listener {$handler} needs a handle() method. Without it the event would fire, "
                        .'nothing would happen, and nothing would say why.'
                    );
                }
            }

            $validated[$event] = array_values((array) $handlers);
        }

        return $validated;
    }

    /**
     * সংখ্যার সংজ্ঞা সরবরাহকারীরা — ক্লাসটা আছে কি না, চুক্তিটা মানে কি না।
     *
     * ভুল নাম ধরা না পড়লে সংজ্ঞাটা কোথাও নিবন্ধিত হত না, আর যে পর্দা
     * ওটা চাইত সে "No metric declared" পেত — বুট-টাইমের ভুল, ব্যবহারের
     * সময় নয়।
     *
     * @param  array<mixed>  $metrics
     * @return list<class-string<ProvidesMetrics>>
     */
    /**
     * ড্যাশবোর্ডের সরবরাহকারী — ক্লাসটা আছে কি না, চুক্তিটা মানে কি না।
     *
     * ── কেন বুট-টাইমে, চলার সময় নয় ──────────────────────────────────
     * ভুল বানানো একটা ক্লাসের নাম চলার সময় ধরা পড়লে সেটা ধরা পড়ত
     * তখনই যখন কেউ পর্দাটা খুলতেন — অর্থাৎ **গ্রাহকের সামনে**। এখানে
     * ধরা পড়লে অ্যাপ ওঠেই না, আর যিনি লিখেছেন তিনিই দেখেন।
     *
     * @return class-string<ProvidesDashboard>|null
     */
    private static function validateDashboard(mixed $class, string $path): ?string
    {
        if ($class === null) {
            return null;
        }

        if (! is_string($class) || ! self::classIs($class)) {
            throw new InvalidArgumentException(
                "{$path}: dashboard provider '".(is_string($class) ? $class : gettype($class))."' does not exist."
            );
        }

        if (! self::subclassIs($class, ProvidesDashboard::class)) {
            throw new InvalidArgumentException(
                "{$path}: dashboard provider {$class} must implement the ProvidesDashboard contract."
            );
        }

        return $class;
    }

    private static function validateMetrics(array $metrics, string $path): array
    {
        foreach ($metrics as $class) {
            if (! is_string($class) || ! self::classIs($class)) {
                throw new InvalidArgumentException(
                    "{$path}: metric provider '".(is_string($class) ? $class : gettype($class))."' does not exist."
                );
            }

            if (! self::subclassIs($class, ProvidesMetrics::class)) {
                throw new InvalidArgumentException(
                    "{$path}: metric provider {$class} must implement the ProvidesMetrics contract."
                );
            }
        }

        return array_values($metrics);
    }

    /**
     * ঘটনা-সরবরাহকারীরা — ক্লাসটা আছে কি না, চুক্তিটা মানে কি না।
     *
     * ভুল নাম ধরা না পড়লে ওই মডিউলের ঘটনাগুলো কোনোদিন তালিকায় আসত
     * না, আর অনুপস্থিত একটা সারির অনুপস্থিতি কেউ খেয়াল করে না।
     *
     * @param  array<mixed>  $providers
     * @return list<class-string<ContributesActivity>>
     */
    private static function validateActivity(array $providers, string $path): array
    {
        foreach ($providers as $class) {
            if (! is_string($class) || ! self::classIs($class)) {
                throw new InvalidArgumentException(
                    "{$path}: activity provider '".(is_string($class) ? $class : gettype($class))."' does not exist."
                );
            }

            if (! self::subclassIs($class, ContributesActivity::class)) {
                throw new InvalidArgumentException(
                    "{$path}: activity provider {$class} must implement the ContributesActivity contract."
                );
            }
        }

        return array_values($providers);
    }

    /**
     * খাতা যাচাইকারীরা — ক্লাসটা আছে কি না, চুক্তিটা মানে কি না।
     *
     * ভুল নাম ধরা না পড়লে যাচাইটা কোনোদিন চলত না, আর পর্দাটা "সব
     * সবুজ" দেখাত — আর একটা যাচাই না-চলা আর তার পাশ করা পর্দায়
     * দেখতে হুবহু এক।
     *
     * @param  array<mixed>  $checks
     * @return list<class-string<ChecksItsOwnBooks>>
     */
    private static function validateIntegrity(array $checks, string $path): array
    {
        foreach ($checks as $class) {
            if (! is_string($class) || ! self::classIs($class)) {
                throw new InvalidArgumentException(
                    "{$path}: integrity provider '".(is_string($class) ? $class : gettype($class))."' does not exist."
                );
            }

            if (! self::subclassIs($class, ChecksItsOwnBooks::class)) {
                throw new InvalidArgumentException(
                    "{$path}: integrity provider {$class} must implement the ChecksItsOwnBooks contract."
                );
            }
        }

        return array_values($checks);
    }

    /**
     * প্যানেল-সরবরাহকারীরা — তথ্যের মতোই: ক্লাসটা আছে কি না, চুক্তিটা মানে কি না।
     *
     * @param  array<mixed>  $panels
     * @return list<class-string<ContributesPanels>>
     */
    private static function validatePanels(array $panels, string $path): array
    {
        foreach ($panels as $class) {
            if (! is_string($class) || ! self::classIs($class) || ! self::subclassIs($class, ContributesPanels::class)) {
                throw new InvalidArgumentException(
                    "{$path}: panel provider '".(is_string($class) ? $class : gettype($class))."' must exist and implement ContributesPanels."
                );
            }
        }

        return array_values($panels);
    }

    /**
     * তথ্য-সরবরাহকারীরা — ক্লাসটা আছে কি না, চুক্তিটা মানে কি না।
     *
     * ভুল নাম ধরা না পড়লে সারিটা কোনোদিন বসত না, আর অনুপস্থিত একটা
     * সারির অনুপস্থিতি কেউ খেয়াল করে না।
     *
     * @param  array<mixed>  $facts
     * @return list<class-string<ContributesFacts>>
     */
    private static function validateFacts(array $facts, string $path): array
    {
        foreach ($facts as $class) {
            if (! is_string($class) || ! self::classIs($class)) {
                throw new InvalidArgumentException(
                    "{$path}: fact provider '".(is_string($class) ? $class : gettype($class))."' does not exist."
                );
            }

            if (! self::subclassIs($class, ContributesFacts::class)) {
                throw new InvalidArgumentException(
                    "{$path}: fact provider {$class} must implement the ContributesFacts contract."
                );
            }
        }

        return array_values($facts);
    }

    /**
     * কোম্পানি চালুর সার্ভিসগুলো — ক্লাসটা আছে কি না, চুক্তিটা মানে কি না।
     *
     * ভুল নাম ধরা না পড়লে কোম্পানিটা তৈরি হত ঠিকই, শুধু ওই মডিউলের
     * ভিত্তি সারিগুলো ছাড়া — আর সেটা টের পাওয়া যেত অনেক পরে, প্রথম
     * লেনদেন লিখতে গিয়ে।
     *
     * @param  array<mixed>  $provisions
     * @return list<class-string<ProvisionsCompany>>
     */
    /**
     * লগইন-প্রোভাইডারগুলো সত্যিই আছে কি না — বুট-টাইমে।
     *
     * এখানে না ধরলে ভুলটা ধরা পড়ত কেবল যখন কেউ লগইন করার চেষ্টা
     * করতেন — অর্থাৎ ঠিক সেই মুহূর্তে যখন তিনি কিছুই করতে পারছেন না।
     *
     * @param  array<mixed, mixed>  $providers
     * @return array<string, class-string<UserProvider>>
     */
    /**
     * দেখার সীমার ঘোষণাগুলো — বুট-টাইমে যাচাই।
     *
     * @param  array<mixed, mixed>  $scopes
     * @return array<string, array{model: class-string, label: string}>
     */
    private static function validateDataScopes(array $scopes, string $path): array
    {
        foreach ($scopes as $type => $spec) {
            if (! is_string($type) || $type === '') {
                throw new InvalidArgumentException("{$path}: a data scope needs a type.");
            }

            if (! is_array($spec) || ! isset($spec['model'], $spec['label'])) {
                throw new InvalidArgumentException(
                    "{$path}: data scope '{$type}' needs a model and a label."
                );
            }

            if (! is_string($spec['model']) || ! self::classIs($spec['model'])) {
                throw new InvalidArgumentException(
                    "{$path}: data scope '{$type}' names a model that does not exist."
                );
            }
        }

        return $scopes;
    }

    private static function validateAuthProviders(array $providers, string $path): array
    {
        foreach ($providers as $name => $class) {
            if (! is_string($name) || $name === '') {
                throw new InvalidArgumentException(
                    "{$path}: an auth provider needs a name."
                );
            }

            if (! is_string($class) || ! self::classIs($class)) {
                throw new InvalidArgumentException(
                    "{$path}: auth provider '".(is_string($class) ? $class : gettype($class))."' does not exist."
                );
            }

            if (! self::subclassIs($class, UserProvider::class)) {
                throw new InvalidArgumentException(
                    "{$path}: auth provider {$class} must implement the UserProvider contract."
                );
            }
        }

        return $providers;
    }

    /**
     * রিপোর্টের ছাঁকনির ঘোষণা — বুট-টাইমেই যাচাই। ⛔ ভুল ক্লাস ধরা না পড়লে রিপোর্টের পর্দা খুলতেই ভাঙত, আর
     * সেটা প্রথম দেখতেন মালিক।
     *
     * @param  array<mixed>  $filters
     * @return array<string, class-string<ReportFilterSource>>
     */
    private static function validateReportFilters(array $filters, string $path): array
    {
        foreach ($filters as $key => $class) {
            if (! is_string($key) || ! preg_match('/^[a-z][a-z0-9_]*_id$/', $key)) {
                throw new InvalidArgumentException(
                    "{$path}: report filter key '".(is_string($key) ? $key : gettype($key))."' must be a snake_case name ending in _id."
                );
            }

            if (! is_string($class) || ! self::classIs($class) || ! self::subclassIs($class, ReportFilterSource::class)) {
                throw new InvalidArgumentException(
                    "{$path}: report filter '{$key}' must name a class implementing the ReportFilterSource contract."
                );
            }
        }

        return $filters;
    }

    private static function validateProvisions(array $provisions, string $path): array
    {
        foreach ($provisions as $class) {
            if (! is_string($class) || ! self::classIs($class)) {
                throw new InvalidArgumentException(
                    "{$path}: company provisioner '".(is_string($class) ? $class : gettype($class))."' does not exist."
                );
            }

            if (! self::subclassIs($class, ProvisionsCompany::class)) {
                throw new InvalidArgumentException(
                    "{$path}: company provisioner {$class} must implement the ProvisionsCompany contract."
                );
            }
        }

        return array_values($provisions);
    }

    /**
     * পক্ষের ঘোষণা — বুট-টাইমেই যাচাই।
     *
     * ── কেন drill_sources-এর সাথে মেলানো হয় ─────────────────────────
     * পক্ষের নাম আর ছবি দুইটাই আসে drill source থেকে। নামটা ভুল লিখলে
     * (customers বনাম customer) ভাউচারের ফর্মে সারিটা দেখা যেত, বাছাও
     * যেত — কিন্তু সেভ করার সময় খতিয়ানে এমন একটা `party_type` বসত
     * যেটা কোনো রিপোর্ট চেনে না। **বকেয়াটা তখন কোথাও দেখা যেত না**,
     * অথচ ভাউচারটা দেখতে ঠিকই থাকত।
     *
     * @param  array<array-key, mixed>  $parties
     * @param  array<string, mixed>  $drillSources
     * @return array<string, string>
     */
    private static function validateParties(array $parties, array $drillSources, string $path): array
    {
        foreach ($parties as $key => $label) {
            if (! is_string($key) || ! array_key_exists($key, $drillSources)) {
                throw new InvalidArgumentException(
                    "{$path}: party '".(is_string($key) ? $key : gettype($key))
                    ."' is not one of this module's drill_sources, so the ledger could never name it."
                );
            }

            if (! is_string($label) || trim($label) === '') {
                throw new InvalidArgumentException(
                    "{$path}: party '{$key}' needs a label translation key — the voucher form has to call it something."
                );
            }
        }

        return $parties;
    }

    private static function validateImports(array $imports, string $path): array
    {
        foreach ($imports as $key => $class) {
            if (! is_string($class) || ! self::classIs($class)) {
                throw new InvalidArgumentException(
                    "{$path}: importer '{$key}' points at '".(is_string($class) ? $class : gettype($class))."', which does not exist."
                );
            }

            if (! self::subclassIs($class, Importer::class)) {
                throw new InvalidArgumentException(
                    "{$path}: importer {$class} must implement the Importer contract."
                );
            }
        }

        return $imports;
    }

    /**
     * নিজস্ব ঘর যেসব রেকর্ডে বসে — বুট-টাইমেই যাচাই।
     *
     * ── কেন drill_sources-এর সাথে মেলানো হয় ─────────────────────────
     * নামটা ভুল লিখলে (customers বনাম customer) সেটিংসে সারিটা দেখা
     * যেত, ঘর বানানোও যেত — শুধু কোনো ফর্মে কোনোদিন দেখা যেত না।
     * আর ব্যবহারকারী ভাবতেন ব্যবস্থাটাই কাজ করে না।
     *
     * @param  array<mixed>  $entities
     * @param  array<string, mixed>  $drillSources
     * @return list<string>
     */
    private static function validateCustomFields(array $entities, array $drillSources, string $path): array
    {
        foreach ($entities as $entity) {
            if (! is_string($entity) || ! array_key_exists($entity, $drillSources)) {
                throw new InvalidArgumentException(
                    "{$path}: custom fields are declared for '"
                    .(is_string($entity) ? $entity : gettype($entity))
                    ."', which this module does not register as a drill source. Without that the form would "
                    .'never find the record, and the fields would be invisible everywhere.'
                );
            }
        }

        return array_values($entities);
    }

    /**
     * অনুমোদনযোগ্য কাজগুলো — নাম ও লেবেল, দুইটাই লেখা।
     *
     * লেবেল ছাড়া ছকের পর্দায় কাঁচা চাবি দেখা যেত ("discount"), আর
     * ব্যবহারকারী বুঝতেন না কোনটা বাছছেন।
     *
     * @param  array<string, mixed>  $approvals
     * @return array<string, string>
     */
    /**
     * ⛔ যে কাজগুলোতে টাকা নড়ে — আর প্রতিটাকে সত্যিকারের কাজ হতে হবে।
     *
     * ── ⚠️ কেন নামটা `approvals`-এ থাকতেই হবে ────────────────
     * ⓘ একটা বানান ভুল হলে সেটা **কোথাও মিলত না**, আর
     * `BulkApproval` ওই কাজটাকে নিরাপদ ভাবত। ⛔ অর্থাৎ একটা
     * টাইপোই টাকার কাগজকে bulk-এ ঢুকিয়ে দিত, নীরবে।
     *
     * @param  array<int, mixed>  $movesMoney
     * @param  array<string, mixed>  $approvals
     * @return list<string>
     */
    private static function validateMovesMoney(array $movesMoney, array $approvals, string $path): array
    {
        $out = [];

        foreach ($movesMoney as $action) {
            if (! is_string($action) || ! array_key_exists($action, $approvals)) {
                throw new InvalidArgumentException(
                    "{$path}: moves_money lists '".(is_string($action) ? $action : gettype($action))
                    ."', which is not one of this module's approval actions. A name that matches nothing "
                    .'would let that paper into bulk approval without anyone noticing.'
                );
            }

            $out[] = $action;
        }

        return $out;
    }

    private static function validateApprovals(array $approvals, string $path): array
    {
        foreach ($approvals as $action => $label) {
            if (! is_string($action) || ! preg_match('/^[a-z][a-z0-9_]*$/', $action)) {
                throw new InvalidArgumentException(
                    "{$path}: approval action '".(is_string($action) ? $action : gettype($action))
                    ."' must be lowercase snake_case — it is stored in a column and matched exactly."
                );
            }

            if (! is_string($label) || ! str_contains($label, '::')) {
                throw new InvalidArgumentException(
                    "{$path}: approval action '{$action}' needs a translation key as its label, so the flow screen "
                    .'can name it in both languages.'
                );
            }
        }

        return $approvals;
    }

    /**
     * ⛔ দুই দিকই এই মডিউলের ঘোষিত কাজ, আর নিজের দিকে ফেরা নয় — ভুল নাম নীরবে কিছুই ধরত না, আর সই চাওয়া বন্ধ হয়ে যেত।
     *
     * @param  array<mixed, mixed>  $fallbacks
     * @param  array<mixed, mixed>  $approvals
     * @return array<string, string>
     */
    private static function validateApprovalFallbacks(array $fallbacks, array $approvals, string $path): array
    {
        foreach ($fallbacks as $action => $to) {
            if (! is_string($action) || ! is_string($to) || ! array_key_exists($action, $approvals)
                || ! array_key_exists($to, $approvals) || $action === $to) {
                throw new InvalidArgumentException(
                    "{$path}: approval_fallbacks '".(is_string($action) ? $action : gettype($action))
                    ."' must map one of this module's approval actions to another of them."
                );
            }
        }

        return $fallbacks;
    }

    /**
     * রোল-টেমপ্লেট — রোল-নাম => এই মডিউলের অনুমতির তালিকা।
     *
     * ⚠️ প্রতিটা অনুমতি এই মডিউলেই ঘোষিত হতে হবে। টাইপো বা অন্য মডিউলের
     * নাম এখানে এলে বুট ভাঙে — আর সেটাই ঠিক, কারণ মডিউল কেবল নিজের অনুমতি
     * কোনো রোলকে দেয় (§১৯.৭)। ভুলটা টেস্টে নয়, শুরুতেই ধরা পড়ুক।
     *
     * @param  array<array-key, mixed>  $templates
     * @param  list<string>  $permissions  এই মডিউলের ঘোষিত অনুমতি
     * @return array<string, list<string>>
     */
    /**
     * ⓘ নিজের ভূমিকা কেবল সেই নাম, যা এই মডিউলের role_templates-এ আছে — টাইপো বুটেই ধরা পড়ে।
     *
     * @param  array<array-key, mixed>  $roles
     * @param  array<array-key, mixed>  $templates
     * @return list<string>
     */
    private static function validateOwnRoles(array $roles, array $templates, string $path): array
    {
        foreach ($roles as $role) {
            if (! is_string($role) || ! array_key_exists($role, $templates)) {
                throw new InvalidArgumentException(
                    "{$path}: own_roles names '".(is_string($role) ? $role : gettype($role))."', which is not one of this "
                    .'module\'s role_templates. A module can only own a role it starts.'
                );
            }
        }

        return array_values($roles);
    }

    private static function validateRoleTemplates(array $templates, array $permissions, string $path): array
    {
        $clean = [];

        foreach ($templates as $role => $perms) {
            if (! is_string($role) || trim($role) === '') {
                throw new InvalidArgumentException(
                    "{$path}: a role_templates key must be a non-empty role name."
                );
            }

            if (! is_array($perms)) {
                throw new InvalidArgumentException(
                    "{$path}: role_templates['{$role}'] must be a list of this module's permissions."
                );
            }

            foreach ($perms as $perm) {
                if (! in_array($perm, $permissions, true)) {
                    throw new InvalidArgumentException(
                        "{$path}: role_templates['{$role}'] names '{$perm}', which this module does not declare. "
                        .'A module gives only its own permissions to a role (§19.7).'
                    );
                }
            }

            $clean[$role] = array_values($perms);
        }

        return $clean;
    }

    /**
     * উইজেট সরবরাহকারীরা — বুট-টাইমেই যাচাই।
     *
     * ── কেন অনুমতিগুলোও এখানে মিলিয়ে দেখা হয় না ─────────────────────
     * দেখা হয়, আর কারণটা মেনুর মতোই: উইজেট এমন কোনো অনুমতি চাইলে যা
     * মডিউল ঘোষণাই করেনি, সেটা কাউকে কখনো দেওয়া হত না — ফলে সংখ্যাটা
     * চিরকাল অদৃশ্য থাকত, কোনো ভুলের বার্তা ছাড়াই। কিন্তু উইজেটের
     * অনুমতি জানা যায় কেবল widgets() ডাকলে, আর সেটা বুট-টাইমে ডাকা
     * চলে না (কোয়েরি চালাবে, তখনো ডাটাবেজ প্রসঙ্গ নেই)। তাই এখানে
     * কেবল ক্লাস ও চুক্তি, আর অনুমতির মিলটা DashboardTest ধরে।
     *
     * @param  array<mixed>  $widgets
     * @param  array<mixed>  $permissions
     * @return list<class-string<DashboardWidgets>>
     */
    private static function validateWidgets(array $widgets, array $permissions, string $path): array
    {
        foreach ($widgets as $class) {
            if (! is_string($class) || ! self::classIs($class)) {
                throw new InvalidArgumentException(
                    "{$path}: dashboard widget provider '".(is_string($class) ? $class : gettype($class))."' does not exist."
                );
            }

            if (! self::subclassIs($class, DashboardWidgets::class)) {
                throw new InvalidArgumentException(
                    "{$path}: widget provider {$class} must implement the DashboardWidgets contract."
                );
            }
        }

        if ($widgets !== [] && $permissions === []) {
            throw new InvalidArgumentException(
                "{$path}: a module offering dashboard widgets must declare permissions — every widget names one, "
                .'and a permission nobody can be granted makes the figure invisible to everyone.'
            );
        }

        return array_values($widgets);
    }

    /**
     * রিপোর্ট সরবরাহকারীরা সত্যিই নিবন্ধন করতে পারে কি না — বুট-টাইমে।
     *
     * ভুল ক্লাসের নাম বা পদ্ধতি না থাকা ধরা না পড়লে রিপোর্টগুলো নীরবে
     * অনুপস্থিত থাকত, আর কেউ খুঁজতে গিয়ে বুঝত মেনুতে আছে কিন্তু খোলে না।
     *
     * @param  array<mixed>  $reports
     * @return list<class-string>
     */
    private static function validateReports(array $reports, string $path): array
    {
        foreach ($reports as $class) {
            if (! is_string($class) || ! self::classIs($class)) {
                throw new InvalidArgumentException(
                    "{$path}: report provider '".(is_string($class) ? $class : gettype($class))."' does not exist."
                );
            }

            if (! self::methodIs($class, 'registerAll')) {
                throw new InvalidArgumentException(
                    "{$path}: report provider {$class} needs a static registerAll(ReportEngine) method."
                );
            }
        }

        return array_values($reports);
    }

    /**
     * `report_lists` ঠিকমতো লেখা কি না — বুট-টাইমে; অর্ধেক লেখা তালিকা মানে নীরবে হারানো রিপোর্ট।
     *
     * @param  array<mixed>  $lists
     * @param  list<string>  $permissions  মডিউলের নিজের চাবি — বানান ভুল হলে এখানেই ধরা
     * @return list<array{route: string, permission: string, report_group?: string, slugs: array<string, string>}>
     */
    private static function validateReportLists(array $lists, array $permissions, string $path): array
    {
        $out = [];

        foreach ($lists as $list) {
            if (! is_array($list) || ! is_string($list['route'] ?? null) || ! is_string($list['permission'] ?? null)
                || ! is_array($list['slugs'] ?? null) || $list['slugs'] === []) {
                throw new InvalidArgumentException("{$path}: each report_lists entry needs route, permission and slugs (slug => label key).");
            }

            if (! in_array($list['permission'], $permissions, true)) {
                throw new InvalidArgumentException("{$path}: report_lists names an unknown permission '{$list['permission']}'.");
            }

            $slugs = [];
            foreach ($list['slugs'] as $slug => $label) {
                $slugs[(string) $slug] = (string) $label;
            }

            $entry = ['route' => $list['route'], 'permission' => $list['permission'], 'slugs' => $slugs];
            if (is_string($list['report_group'] ?? null)) {
                $entry['report_group'] = $list['report_group'];
            }
            $out[] = $entry;
        }

        return $out;
    }

    /**
     * নকল-ঠেকানোর ঘোষণা যাচাই — মডেল সত্যি, ঘরের তালিকা খালি নয়।
     *
     * ম্যালফর্মড এন্ট্রি (মডেল নেই, বা name ঘর নেই) এখানেই ধরা হয়, যাতে
     * ভুলটা মডিউল লোডের সময় পথ-সহ বেরোয় — নকল-পরীক্ষার গভীরে গিয়ে নীরবে
     * কিছু না-করা হয়ে নয়।
     *
     * @param  array<int, mixed>  $duplicates
     * @return list<array{model: class-string, name: array<array-key, string>, phone?: array<array-key, string>}>
     */
    private static function validateDuplicates(array $duplicates, string $path): array
    {
        foreach ($duplicates as $rule) {
            $model = is_array($rule) ? ($rule['model'] ?? null) : null;

            if (! is_string($model) || ! self::classIs($model)) {
                throw new InvalidArgumentException(
                    "{$path}: duplicate rule names a model that does not exist: "
                    .(is_string($model) ? $model : gettype($model)).'.'
                );
            }

            $names = $rule['name'] ?? [];

            if (! is_array($names) || $names === [] || array_filter($names, 'is_string') !== $names) {
                throw new InvalidArgumentException(
                    "{$path}: duplicate rule for {$model} needs a non-empty 'name' list of columns to compare."
                );
            }

            $phones = $rule['phone'] ?? [];

            if (! is_array($phones) || array_filter($phones, 'is_string') !== $phones) {
                throw new InvalidArgumentException(
                    "{$path}: duplicate rule for {$model} has a 'phone' that is not a list of columns."
                );
            }
        }

        return array_values($duplicates);
    }

    /**
     * ⭐ একই কোড, দুই ব্র্যান্ড — মালিক, ১২ ডিসেম্বর ২০২৬ (E:\ABOS\মালিকের-ফাইল\রিটেইল-ম্যানেজমেন্ট-পরিকল্পনা-চূড়ান্ত-১২-ডিসেম্বর.html)।
     *
     * ABOS/আদিতে দোকানের মডিউল "POS" (কাস্টমার, সাপ্লায়ার, পারচেজ সেখানে আলাদা মডিউল); Managio-তে একই মডিউল "রিটেইল
     * ম্যানেজমেন্ট" (সব এক পর্দায়)। module.php-র `editions.<edition>.name` থাকলে আর `config('abos.edition')` সেটাই হলে নামটা
     * বদলায় — কোড (`pos`), অনুমতি, রুট, হিসাব কিছুই না।
     * ⓘ নাম এখানেই বদলায় (এক জায়গায়), কারণ ড্যাশবোর্ড, অনুমোদন, কোপাইলট সবাই সরাসরি `->name` পড়ে।
     * ⚠️ ভুল আকারের `editions` চুপচাপ বাদ নয় — বুট থামে, `name`-এর মতোই (দুই ভাষা বাধ্যতামূলক)।
     *
     * @param  array<string, mixed>  $raw
     * @param  array<string, string>  $name
     * @return array<string, string>
     */
    private static function editionName(array $raw, array $name, string $path): array
    {
        $editions = $raw['editions'] ?? [];

        if (! is_array($editions)) {
            throw new InvalidArgumentException("{$path}: 'editions' must be a map of edition => settings.");
        }

        foreach ($editions as $edition => $settings) {
            $editionName = is_array($settings) ? ($settings['name'] ?? null) : null;

            if (! in_array($edition, self::EDITIONS, true) || ! is_array($editionName) || ! isset($editionName['en'], $editionName['bn'])) {
                throw new InvalidArgumentException(
                    "{$path}: editions.{$edition} needs a known edition (".implode(', ', self::EDITIONS).") and a name with both 'en' and 'bn'."
                );
            }
        }

        $current = self::currentEdition();

        return isset($editions[$current]) ? $editions[$current]['name'] : $name;
    }

    /**
     * ⭐ ব্র্যান্ডের নিজের মেনু — মালিক, ১২ ডিসেম্বর ২০২৬ (নমুনা ২ "ওকে, শুরু করো কাজ"): Managio-তে রিটেইল ম্যানেজমেন্টের ৮টা মেনু
     * (ড্যাশবোর্ড, POS, পারচেজ, সাপ্লায়ার, কাস্টমার, পণ্য ও দাম, রিপোর্ট, সেটিং) — অন্য মডিউলের পাতা অতিথি সারি হয়ে (`from`)।
     * ⓘ ফেরত null মানে এই ব্র্যান্ডের মেনু নেই — মডিউলের নিজের `menu` থাকে। মেনুটা নিচের একই পাহারা পেরোয় (অনুমতি, অতিথি, সুইচ)।
     * ⚠️ আকার ভুল হলে বুট থামে — চুপচাপ পুরনো মেনুতে ফিরলে ব্র্যান্ডের মেনু হারাত আর কেউ জানত না।
     *
     * @param  array<string, mixed>  $raw
     * @return array<string, list<array<string, mixed>>>|null
     */
    private static function editionMenu(array $raw, string $path): ?array
    {
        $editions = is_array($raw['editions'] ?? null) ? $raw['editions'] : [];

        foreach ($editions as $edition => $settings) {
            if (is_array($settings) && array_key_exists('menu', $settings) && ! is_array($settings['menu'])) {
                throw new InvalidArgumentException("{$path}: editions.{$edition}.menu must be a map of menu group => rows, like 'menu'.");
            }
        }

        $settings = $editions[self::currentEdition()] ?? null;

        return is_array($settings) && isset($settings['menu']) ? $settings['menu'] : null;
    }

    /**
     * ⭐ ব্র্যান্ডের নিজের মেনুর ভাগ — `editions.<edition>.panel_sections` থাকলে মডিউলের nav-এ সেই ভাগ, আর একা সারির ভাগ
     * মাথা ছাড়া (`lone_rows_plain`)। মালিক, ১২ ডিসেম্বর ২০২৬ (ক্রয় কাউন্টারের নমুনা "ওকে"): Managio-র বাঁয়ের মেনুতে পারচেজ,
     * সাপ্লায়ার, পণ্য ও দাম চাপলে ভিতরের মেনু নিচে খোলে। ⓘ অন্য ব্র্যান্ডে nav যেমন ছিল তেমনই।
     *
     * @param  array<string, mixed>  $raw
     */
    private static function editionNav(array $raw, string $path): mixed
    {
        $nav = $raw['nav'] ?? null;
        $editions = is_array($raw['editions'] ?? null) ? $raw['editions'] : [];

        foreach ($editions as $edition => $settings) {
            if (is_array($settings) && array_key_exists('panel_sections', $settings) && ! isset($settings['menu'])) {
                throw new InvalidArgumentException(
                    "{$path}: editions.{$edition}.panel_sections needs editions.{$edition}.menu — the sections divide that menu."
                );
            }
        }

        $settings = $editions[self::currentEdition()] ?? null;
        if (! is_array($nav) || ! is_array($settings) || ! array_key_exists('panel_sections', $settings)) {
            return $nav;
        }

        $nav['panel_sections'] = $settings['panel_sections'];
        $nav['lone_rows_plain'] = true;

        return $nav;
    }

    /** এখন চলা ব্র্যান্ড — config না থাকলে (বুটের আগে) abos। */
    /** ⓘ এই সংস্করণে মডিউলটা মেনু ছাড়া চলে কি না (`nav.headless_in`) */
    public function isHeadless(): bool
    {
        return in_array(self::currentEdition(), (array) ($this->nav['headless_in'] ?? []), true);
    }

    private static function currentEdition(): string
    {
        return function_exists('app') && app()->bound('config') ? (string) config('abos.edition', 'abos') : 'abos';
    }

    /** ব্যবহারকারীর ভাষায় মডিউলের নাম। */
    public function label(?string $locale = null): string
    {
        $locale = $locale ?? app()->getLocale();

        return $this->name[$locale] ?? $this->name['en'];
    }

    public function dir(string ...$segments): string
    {
        return dirname($this->path).($segments ? DIRECTORY_SEPARATOR.implode(DIRECTORY_SEPARATOR, $segments) : '');
    }

    private static function requireString(array $raw, string $key, string $path): string
    {
        if (! isset($raw[$key]) || ! is_string($raw[$key]) || $raw[$key] === '') {
            throw new InvalidArgumentException("{$path}: '{$key}' is required.");
        }

        return $raw[$key];
    }

    /*
     * ⭐ ক্লাসের যাচাই কেবল কমান্ড লাইনে — লাইভের গতি (মালিক, ২৪ ডিসেম্বর ২০২৬: "সফটওয়্যারটা অনেক বেশি স্লো")।
     *
     * ⛔ আগে প্রতিটা ওয়েব-অনুরোধে সব মডিউলের module.php পড়ার সময় প্রতিটা ঘোষিত ক্লাসে `class_exists` / `is_subclass_of`
     *   চলত — আর ওই প্রশ্নটাই ক্লাসের ফাইল লোড করে। ফল: লগইন পাতাতেই ১৭০০ ফাইল (রিপোর্ট ১০০, শ্রোতা ৭৮, চুক্তি ১০২…), আর
     *   লাইভের ভরা opcache-এ প্রতিবার নতুন করে কম্পাইল।
     * ⓘ যাচাইটা হারায়নি: টেস্ট, ডিপ্লয়ের `artisan` (config:cache, migrate) আর প্রতিটা কমান্ড কমান্ড লাইনে চলে, আর সেখানে
     *   পুরো যাচাই হয় — ভুল ঘোষণা ডিপ্লয়েই থামে, ব্যবহারকারীর পর্দায় পৌঁছানোর আগে। ওয়েবে ঘোষণা কেবল পড়া হয়।
     */
    private static function checksClasses(): bool
    {
        return PHP_SAPI === 'cli' || PHP_SAPI === 'phpdbg';
    }

    private static function classIs(mixed $class): bool
    {
        return ! self::checksClasses() || class_exists($class);
    }

    private static function interfaceIs(mixed $interface): bool
    {
        return ! self::checksClasses() || interface_exists($interface);
    }

    private static function subclassIs(mixed $class, string $parent): bool
    {
        return ! self::checksClasses() || is_subclass_of($class, $parent);
    }

    private static function methodIs(mixed $class, string $method): bool
    {
        return ! self::checksClasses() || method_exists($class, $method);
    }
}
