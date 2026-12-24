<?php

declare(strict_types=1);

namespace App\Modules\Customer\Http\Controllers;

use App\Core\Concerns\AuthorizesResource;
use App\Core\Concerns\GrandTotals;
use App\Core\Concerns\SortsLists;
use App\Core\ListFilter\Panel;
use App\Core\Panels\FactRegistry;
use App\Core\Services\CustomFieldService;
use App\Core\Services\MenuBuilder;
use App\Core\Services\SettingsService;
use App\Core\Support\PartyLedger;
use App\Core\Support\PerPage;
use App\Core\Support\PhoneInput;
use App\Core\Support\ViewedBranch;
use App\Http\Controllers\Controller;
use App\Models\Branch;
use App\Models\LedgerEntry;
use App\Modules\Customer\Http\Requests\CustomerRequest;
use App\Modules\Customer\Models\Customer;
use App\Modules\Customer\Services\CustomerService;
use App\Modules\Customer\Support\CustomerListFilters;
use App\Modules\MasterData\Models\Location;
use App\Modules\MasterData\Models\PartyType;
use App\Modules\MasterData\Models\SalesChannel;
use App\Modules\MasterData\Support\PartyKinds;
use Illuminate\Contracts\Database\Query\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\View\View;

/**
 * গ্রাহকের স্ক্রিন।
 *
 * কন্ট্রোলার শুধু অনুরোধ নেয় ও উত্তর দেয় — সেকশন ১৯.৬। কোড কীভাবে তৈরি
 * হয়, বাংলা নাম লাগবে কি না, খোলা ব্যালেন্স কেন সম্পাদনায় বদলানো যায় না:
 * সবই CustomerService-এ।
 */
class CustomerController extends Controller implements HasMiddleware
{
    use AuthorizesResource;
    use GrandTotals;
    use SortsLists;

    public function __construct(
        private readonly CustomerService $customers,
        private readonly MenuBuilder $menu,
        private readonly SettingsService $settings,

        /*
         * বাকি মডিউলরা এই গ্রাহক সম্পর্কে যা জানে।
         *
         * Customer নিজে কারও ভেতরে হাত দেয় না — কোরকে জিজ্ঞেস করে,
         * আর কোর রেজিস্ট্রি হেঁটে উত্তর জোগাড় করে। কে কী দিল তা এই
         * কন্ট্রোলার জানে না, জানার দরকারও নেই।
         */
        private readonly FactRegistry $facts,
    ) {}

    /** সাতটা পদ্ধতির সাতটা অনুমতি — একটাও হাতে লেখা নয়। */
    public static function middleware(): array
    {
        return [
            ...static::resourcePermissions(Customer::class, 'customer'),

            // ফিরিয়ে আনাও নিষ্ক্রিয় করার অনুমতিতেই — নাহলে সুইচের
            // একদিকে তালা থাকত, অন্যদিকে নয়
            new Middleware('can:delete,customer', only: ['activate']),
        ];
    }

    public function index(Request $request): View
    {
        /*
         * ⭐ তালিকার নিজের কোয়েরি, ছাঁকনি ছাড়া — শাখা, খোঁজা, ধরন। ⓘ ছাঁকনি প্যানেলের সংখ্যাও এটা থেকেই গোনা হয়
         *   ([[Panel::of()]]), তাই সংখ্যা আর তালিকা কখনো আলাদা কথা বলে না (১৪ নভেম্বর ২০২৬)।
         */
        $base = fn () => Customer::query()->inViewedBranch()
            ->search($request->query('q'))
            ->when($request->boolean('over_limit'), fn ($q) => $q->overCreditLimit())
            ->when($request->filled('party_type'), fn ($q) => $q->where('party_type_id', $request->integer('party_type')))
            // ⭐ মেনুর ধরন-সারি (`?kind=CONSUMER`, ১৬ ডিসেম্বর ২০২৬) — কোড ধরে, এই কোম্পানির ধরনের তালিকা থেকে
            ->when($request->filled('kind'), fn ($q) => $q->whereIn('party_type_id', PartyType::query()->where('code', PhoneInput::text($request, 'kind'))->select('id')))
            // ⭐ a whole group (`?segment=chn|b2b|b2c`, owner 20 Dec 2026: "all channel partners") - the kinds of that group in this
            //   company's list; ⛔ a kind this edition never shows (the channel in Managio) stays out; an unknown group = no rows
            ->when($request->filled('segment'), fn ($q) => $q->whereIn('party_type_id', PartyType::query()
                ->where('segment', in_array($request->query('segment'), [PartyKinds::B2C, PartyKinds::B2B, PartyKinds::CHANNEL], true) ? PhoneInput::text($request, 'segment') : '-')
                ->whereNotIn('code', PartyKinds::offInThisEdition())->select('id')));

        $query = $base()
            /*
             * এলাকা ও পয়েন্ট — সারির সাথেই, আর গাছের উপরের ধাপগুলোসহ।
             *
             * ── কেন এতগুলো `parent` ──────────────────────────────────
             * তালিকায় দুইটা কলাম: গ্রাহকের নিজের অবস্থান, আর তার
             * **এলাকা**। এলাকাটা সরাসরি বসানো থাকে না — গ্রাহক বসেন
             * রুট, পয়েন্ট বা টেরিটরিতে, আর সেখান থেকে
             * [[Customer::area()]] গাছ বেয়ে উপরে উঠে এলাকা খোঁজে
             * ([[Location::ancestors()]])।
             *
             * আগে থেকে না আনলে প্রতিটা সারি নিজে নিজে উপরে উঠত — ৫০
             * সারির পাতায় কয়েকশো কোয়েরি, আর কোনো লক্ষণ নেই, শুধু
             * পাতাটা ধীরে খোলে। preventLazyLoading চালু করার পর এটা
             * ৩১ আগস্ট ২০২৬-এ পর্দা খুলতেই ধরা পড়েছে।
             *
             * ধাপগুলো আগে থেকে আনলে Eloquent **প্রতি ধাপে একটা** কোয়েরি
             * করে, সারি যত বেশিই হোক। ছয় ধাপ নেওয়া হয়েছে কারণ মইটা
             * সাতটা: দেশ › বিভাগ › অঞ্চল › এলাকা › টেরিটরি › পয়েন্ট ›
             * রুট — সবচেয়ে নিচ থেকে সবচেয়ে উপরে ছয় লাফ।
             */
            ->with([
                'partyType',
                'location.parent.parent.parent.parent.parent.parent',
                // ⭐ শাখার কলাম — মালিক, ১৯ অক্টোবর ২০২৬; গোটা পাতার এক প্রশ্নে
                'branch',
            ])
            // বকেয়া সারির সাথেই আসে, নাহলে ৫০ সারিতে ৫০টা কোয়েরি
            // ⭐ হেডারে বাছা শাখায় (৩০ সেপ্টেম্বর ২০২৬) — [[Customer::scopeWithOutstandingInView()]]
            // ⓘ সীমা-পেরোনো (`over_limit`, হোমের সারি থেকে) আর পরিবেশক ধরন (`party_type`, ১৬ সেপ্টেম্বর ২০২৬) এখন `$base`-এ
            ->withOutstandingInView();

        $sort = $this->applySort($query, $request, $this->sorts());

        /*
         * ⭐ ছাঁকনি — মালিক, ১ অক্টোবর ২০২৬: তারিখ, বকেয়া, অগ্রিম, এরিয়া, পয়েন্ট, অবস্থা, দ্রুত দৃশ্য, টপ/বটম
         * ([[CustomerListFilters]])। ⓘ সাজানোর **পরে**, কারণ টপ/বটম নিজের ক্রম বসায়; অবস্থার ছাঁকনিও ওখানে
         * (পুরনো `?inactive=1` লিংক এখনো "সব" খোলে)।
         */
        $filters = app(CustomerListFilters::class);
        $rankTitle = $filters->apply($query, $request);

        // ⭐ সর্বমোট — ছাঁকা তালিকার সব পাতা মিলে, পাতা ভাঙার আগে ([[GrandTotals]])
        $grand = $this->grandTotals($query, ['outstanding' => 't.outstanding_in_view']);

        $customers = $query
            // পেজিনেশন বাধ্যতামূলক (সেকশন ৯) — শেয়ার্ড হোস্টে পুরো তালিকা
            // এক রেসপন্সে পাঠানো মানে টাইমআউট।
            ->paginate(PerPage::of())
            ->withQueryString();

        /*
         * ⓘ পরিবেশক ধরনটা কোন সারি — তালিকার বোতামটার জন্য।
         *
         * ⚠️ id-টা কোডে লেখা যায় না: প্রতিটা কোম্পানির নিজের সারি, আর
         * কেউ ধরনটা মুছেও ফেলতে পারেন। ⓘ না পেলে বোতামটা আঁকাই হয় না —
         * একটা ভাঙা লিংক দেখানোর চেয়ে কিছু না দেখানো ভালো।
         */
        $distributorType = PartyType::query()
            ->where('code', PartyType::DISTRIBUTOR)
            ->active()
            ->first();

        return view('customer::index', [
            'menu' => $this->menu->forUser($request->user()),
            'customers' => $customers,
            'grand' => $grand,
            'q' => $request->query('q'),
            'showInactive' => $request->boolean('inactive'),
            'sortOptions' => $this->sortLabels(),
            'sort' => $sort,
            'distributorType' => $distributorType,
            'partyTypeFilter' => $request->integer('party_type') ?: null,
            'rankTitle' => $rankTitle,
            // ⭐ ছাঁকনি প্যানেল — ইঞ্জিন থেকে (১৪ নভেম্বর ২০২৬; [[FilterSet]], [[filter-layout]])
            'filters' => Panel::of($filters->set($request), $base, $request),
            // ⭐ দেখার শাখার এলাকা ([[Location::scopeInViewedBranch()]], ৬ অক্টোবর ২০২৬)
            'areas' => Location::query()->inViewedBranch()->atLevel(Location::TERRITORY)->where('is_active', true)->orderBy('name_en')->get(),
            'points' => Location::query()->inViewedBranch()->atLevel(Location::POINT)->where('is_active', true)->orderBy('name_en')->get(),
        ]);
    }

    public function create(Request $request): View
    {
        return view('customer::form', [
            'menu' => $this->menu->forUser($request->user()),
            'customer' => new Customer(['credit_limit' => 0, 'credit_days' => 0, 'is_active' => true]),
            ...$this->options(),
        ]);
    }

    public function store(CustomerRequest $request): RedirectResponse
    {
        $customer = $this->customers->create($request->validated(), companyRules: true);

        /*
         * নিজস্ব ঘরগুলো আলাদা করে — সেবার ভেতরে নয়।
         *
         * CustomerService জানে গ্রাহকের কী কী ঘর আছে; নিজস্ব ঘরগুলো
         * কোম্পানি চালানোর সময় বানায়, তাই সেবার কোনো ধারণাই নেই ওগুলোর
         * সম্পর্কে। সেবায় ঢোকালে প্রতিটা মডিউলের প্রতিটা সেবায় একই
         * কোড বসত।
         */
        app(CustomFieldService::class)->save($customer, $request->input('custom', []));

        return redirect()
            ->route('customer.show', $customer)
            ->with('saved', __('customer::message.created', ['name' => $customer->name()]));
    }

    /**
     * একজন গ্রাহক ও তার লেনদেন।
     *
     * বকেয়ার অঙ্কটার সাথে সেই লেনদেনগুলোও আসে যেগুলো যোগ হয়ে অঙ্কটা
     * হয়েছে — নিয়ম ১। অঙ্কটা দেখিয়ে "কোথা থেকে এল" না বললে ব্যবহারকারীকে
     * বিশ্বাস করতে বলা হয়, দেখতে দেওয়া হয় না।
     */
    public function show(Request $request, Customer $customer): View
    {
        /*
         * ⭐ খাতার সারি আর মাথার বকেয়া — হেডারে বাছা শাখায় (৩০ সেপ্টেম্বর ২০২৬)।
         * ⚠️ দুটো একই ছাঁকনিতে, নাহলে শেষ সারির চলমান জের মাথার অঙ্কের সাথে মিলত না।
         * ⛔ সীমার ঘরগুলো ([[Customer::availableLimit()]]) গোটা কোম্পানিতেই থাকে।
         */
        $ledger = ViewedBranch::narrow(LedgerEntry::query(), 'ledger_entries.branch_id')
            ->forParty(Customer::drillSourceType(), $customer->id)
            ->orderBy('trx_date')
            ->orderBy('id');

        /*
         * ⭐ খোঁজা আর ছাঁকনি — মালিক, ৩ অক্টোবর ২০২৬: "ফিল্টার অপশন দিতে হবে সার্চ অপশন দিতে হবে"।
         * ⓘ প্রতিটা সারির জের খাতার সব সারি থেকে, ছাঁকনিতেও — কখনো শূন্য থেকে নয় ([[PartyLedger::page()]])।
         * ⓘ `net_balance` খাতার নিয়মে (ডেবিট − ক্রেডিট), পর্দা লেখে "(Dr)/(Cr)" ([[Money::drCr()]]);
         * `running_balance` পাতার পুরনো অর্থেই থাকে — অন্য কোনো পড়ুয়া যেন না ভাঙে।
         */
        // ⭐ তারিখের ক্রমে, খুললে শেষ পাতা — মালিক, ৬ অক্টোবর ২০২৬ ([[PartyLedger::page()]])
        $entries = PartyLedger::page($ledger, $request, openAtEnd: true);

        $entries->getCollection()->each(function (LedgerEntry $entry) {
            $entry->setAttribute('running_balance', $entry->net_balance);
        });

        /*
         * খোলা ব্যালেন্সের কৃত্রিম সারিটা এখানে আর নেই।
         *
         * আগে ছিল, কারণ অঙ্কটা শুধু গ্রাহকের রেকর্ডে লেখা একটা সংখ্যা
         * ছিল — লেজারে কিছু ছিল না। না দেখালে যোগফল মিলত না: করিমের
         * প্রথম বিল ১১,৫০০ অথচ ব্যালেন্স ২৩,৫০০, আর বাকি ১২,০০০ কোথা
         * থেকে এল তার উত্তর পর্দায় নেই — নিয়ম ১ ঠিক এটাই নিষেধ করে।
         *
         * কিন্তু ওটা উপসর্গের চিকিৎসা ছিল। আসল সমস্যা ছিল অঙ্কটা খাতায়
         * না বসা, আর সেটা এই পাতাতেই থামত না — ট্রায়াল ব্যালেন্স ও
         * বকেয়া তালিকাতেও সংখ্যাটা উধাও থাকত। এখন খোলা ব্যালেন্স
         * সত্যিকারের দাখিলা, তাই সারিটা নিজে থেকেই আসে।
         */

        return view('customer::show', [
            'menu' => $this->menu->forUser($request->user()),
            'customer' => $customer,
            'outstanding' => $this->dueInView($customer),
            /* ⓘ এক শাখা বাছা থাকলে সব শাখা মিলিয়ে বকেয়াও — সীমা ওটা দিয়েই মাপা হয় */
            'outstandingAll' => ViewedBranch::one() !== null ? $customer->outstanding() : null,
            'entries' => $entries,
            'creditLimitOn' => $this->settings->enabled('customer.credit_limit_enabled'),
            'facts' => $this->facts->forRecord(Customer::drillSourceType(), $customer->id),
        ]);
    }

    /** মাথার বকেয়া — খাতার সারির ঠিক সেই ছাঁকনিতে ([[show()]])। */
    private function dueInView(Customer $customer): string
    {
        $net = ViewedBranch::narrow(LedgerEntry::query(), 'ledger_entries.branch_id')
            ->forParty(Customer::drillSourceType(), $customer->id)
            ->selectRaw('COALESCE(SUM(debit) - SUM(credit), 0) as net')
            ->value('net') ?? 0;

        return bcadd((string) $net, '0', 4);
    }

    public function edit(Request $request, Customer $customer): View
    {
        return view('customer::form', [
            'menu' => $this->menu->forUser($request->user()),
            'customer' => $customer,
            ...$this->options(),
        ]);
    }

    /**
     * কোন বাছাই কী করে।
     *
     * প্রথমটাই ডিফল্ট, আর সেটা "সবচেয়ে বেশি বকেয়া আগে": তালিকাটা
     * খোলার আসল কারণ প্রায় সবসময় "কার কাছে টাকা আটকে আছে", বর্ণ
     * অনুযায়ী কে কোথায় তা নয়।
     *
     * @return array<string, callable(Builder): mixed>
     */
    private function sorts(): array
    {
        return [
            'due_desc' => fn ($q) => $q->orderByDesc('outstanding_in_view')->orderBy('name_en'),
            'due_asc' => fn ($q) => $q->orderBy('outstanding_in_view')->orderBy('name_en'),
            'name' => fn ($q) => $q->orderBy('name_en'),
            'code' => fn ($q) => $q->orderBy('code'),
            'recent' => fn ($q) => $q->orderByDesc('created_at'),
        ];
    }

    /** @return array<string, string> */
    private function sortLabels(): array
    {
        return [
            'due_desc' => __('customer::sort.due_desc'),
            'due_asc' => __('customer::sort.due_asc'),
            'name' => __('customer::sort.name'),
            'code' => __('customer::sort.code'),
            'recent' => __('customer::sort.recent'),
        ];
    }

    /**
     * ফর্মের ড্রপডাউন ও সুইচগুলো — তৈরি ও সম্পাদনা দুই জায়গায় এক।
     *
     * আগে দুইবার লেখা ছিল, আর ধরনের ড্রপডাউন যোগ করতে গিয়ে দেখা গেল
     * একটায় বসিয়ে অন্যটায় ভুলে যাওয়া কতটা সহজ — সেটাই One Form
     * Standard-এর পেছনের যুক্তি (সেকশন ১৫.২৪)।
     *
     * @return array<string, mixed>
     */
    private function options(): array
    {
        return [
            'branches' => Branch::query()->active()->orderBy('name_en')->get(),

            /*
             * দোকান বসে গাছের নিচের ধাপে, তাই কেবল সেগুলোই দেখানো হয়।
             *
             * পুরো গাছ দেখালে কেউ একদিন একটা দোকানকে "বাংলাদেশ"-এ বসিয়ে
             * দিতেন, আর তালিকায় তার এরিয়া ফাঁকা থাকত — কারণ দেশের উপরে
             * এরিয়া খুঁজে পাওয়া যায় না।
             *
             * টেরিটরি ও রুটও আছে: কোনো ডিপো পয়েন্ট পর্যন্ত নামে না, আবার
             * কেউ রুট পর্যন্ত যায়। ধাপটা কড়া করে বাঁধলে যে কোম্পানির
             * পয়েন্ট নেই তার গ্রাহক কোথাও বসানো যেত না।
             */
            // ⭐ কেবল দেখার শাখার পয়েন্ট — অন্য শাখারটা [[CustomerService::assertPointIsInTheCustomersBranch()]] ফেরায়
            'locations' => Location::query()
                ->inViewedBranch()
                ->atLevel([Location::TERRITORY, Location::POINT, Location::ROUTE])
                ->active()
                ->orderBy('name_en')
                ->get(),
            // "both" ধরনগুলোও আসে: একটা প্রতিষ্ঠান একইসাথে গ্রাহক ও
            // সরবরাহকারী হতে পারে, আর দুইবার লিখতে বলার মানে নেই
            'partyTypes' => PartyType::query()->for(PartyType::CUSTOMER)->active()->shownHere()->orderBy('code')->get(),
            'salesChannels' => SalesChannel::query()->active()->defaultFirst()->get(),
            'requireBangla' => $this->settings->enabled('customer.require_bn_name'),
            'creditLimitOn' => $this->settings->enabled('customer.credit_limit_enabled'),
        ];
    }

    public function update(CustomerRequest $request, Customer $customer): RedirectResponse
    {
        $this->customers->update($customer, $request->validated(), companyRules: true);

        app(CustomFieldService::class)->save($customer, $request->input('custom', []));

        return redirect()
            ->route('customer.show', $customer)
            ->with('saved', __('customer::message.updated', ['name' => $customer->name()]));
    }

    /**
     * মোছা নয়, নিষ্ক্রিয় করা — নিয়ম ৫।
     *
     * রুটটার নাম destroy, কারণ Laravel-এর resource ছক তাই; কিন্তু কাজটা
     * নিষ্ক্রিয় করা, আর বার্তাটাও সেটাই বলে।
     */
    public function destroy(Customer $customer): RedirectResponse
    {
        $this->customers->deactivate($customer);

        return redirect()
            ->route('customer.index')
            ->with('saved', __('customer::message.deactivated', ['name' => $customer->name()]));
    }

    /**
     * আবার সক্রিয় করা।
     *
     * নিষ্ক্রিয় করা একমুখী দরজা হলে ব্যবহারকারী ভুল করে বন্ধ করা
     * গ্রাহকের জন্য দ্বিতীয় একটা রেকর্ড খুলত — একই দোকান দুইবার,
     * দুইটা আলাদা বকেয়া নিয়ে। সেটাই সবচেয়ে খারাপ ফল।
     */
    public function activate(Customer $customer): RedirectResponse
    {
        $this->customers->activate($customer);

        return redirect()
            ->route('customer.show', $customer)
            ->with('saved', __('customer::message.activated'));
    }
}
