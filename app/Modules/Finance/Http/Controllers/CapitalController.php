<?php

declare(strict_types=1);

namespace App\Modules\Finance\Http\Controllers;

use App\Core\Concerns\GrandTotals;
use App\Core\Engines\Attachment\AttachmentEngine;
use App\Core\Engines\Attachment\AttachmentException;
use App\Core\ListFilter\ListDates;
use App\Core\ListFilter\ListSort;
use App\Core\ListFilter\Standard;
use App\Core\Services\MenuBuilder;
use App\Core\Services\Ownership;
use App\Core\Support\CompanyContext;
use App\Core\Support\PerPage;
use App\Core\Support\PhoneInput;
use App\Http\Controllers\Controller;
use App\Models\Branch;
use App\Models\Company;
use App\Modules\Accounts\Models\Account;
use App\Modules\Accounts\Services\BalanceSheetService;
use App\Modules\Accounts\Services\StandardChart;
use App\Modules\Finance\Models\CapitalEntry;
use App\Modules\Finance\Services\CapitalService;
use App\Modules\Finance\Services\OwnerCapital;
use App\Modules\MasterData\Models\Person;
use App\Modules\MasterData\Services\PersonResolver;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * মূলধন ও বিনিয়োগ — কে ব্যবসায় টাকা দিলেন, আর কে কোথায় দাঁড়িয়ে।
 *
 * ── কেন এই পর্দাটা ───────────────────────────────────────────────────
 * মালিক ব্যবসার পথটা ক্রমে বললেন, আর প্রথম ধাপেই ABOS-এ কিছু ছিল না।
 * খাত ছিল, ভাউচার ছিল — পর্দা ছিল না, তাই ব্যবসার প্রথম কাজটা হত একটা
 * হাতে লেখা জাবেদা।
 */
class CapitalController extends Controller implements HasMiddleware
{
    use GrandTotals;

    public function __construct(
        private readonly MenuBuilder $menu,
        private readonly CapitalService $capital,
        private readonly PersonResolver $people,
        private readonly AttachmentEngine $attachments,
    ) {}

    /** @return list<Middleware> */
    public static function middleware(): array
    {
        return [
            new Middleware('can:finance.capital.view', only: ['index']),
            /*
             * ⭐ সম্পাদনা `create`-এর চাবিতেই, নতুন কোনো চাবি নয়।
             *
             * যিনি একটা খসড়া বসাতে পারেন, তিনি সেটা শুধরাতেও পারেন —
             * দুইটা একই কাজের দুই ধাপ। ⓘ আলাদা চাবি দিলে কাউকে ভুল
             * বসানোর অধিকার দেওয়া হত, শোধরানোর নয়।
             */
            new Middleware('can:finance.capital.create', only: ['create', 'store', 'edit', 'update']),

            /*
             * ⛔ মোছা আলাদা, আর সেটা ইচ্ছাকৃত।
             *
             * বসানো আর ফেলে দেওয়া এক অধিকার নয়: হিসাবরক্ষক রোজ খসড়া
             * বসান, কিন্তু একটা সারি মুছে ফেলা মানে নথির নম্বরটা খাতা
             * থেকে উধাও হওয়া — আর সেটা ব্যাখ্যা করতে হয়।
             */
            new Middleware('can:finance.capital.delete', only: ['destroy']),

            // ⭐ কোম্পানির মালিক ঠিক করা — দেখার চাবি দরজায়, আর সুপার অ্যাডমিন [[setOwner()]]-এ (মালিকের আদেশ, ৫ অক্টোবর ২০২৬)
            new Middleware('can:finance.capital.view', only: ['setOwner']),
        ];
    }

    /**
     * ⭐ কোম্পানির মালিক ঠিক করা — বাছা ব্যক্তি, বা নতুন নাম (মালিকের আদেশ, ৫ অক্টোবর ২০২৬)।
     *
     * ⓘ ঠিক হওয়ার মুহূর্তেই খাতায় বসা খোলা জের মালিকের নামে শুরুর মূলধন হয়ে রেজিস্টারে আসে, শাখা ধরে
     * ([[OwnerCapital::reconcile()]])। ⛔ কেবল এই কোম্পানির সুপার অ্যাডমিন — মালিক কে, সেটা মালিকেরই কথা।
     */
    public function setOwner(Request $request): RedirectResponse
    {
        abort_unless(app(Ownership::class)->isOwnerIn($request->user(), (int) CompanyContext::id()), 403);

        $data = $request->validate([
            'person_id' => ['nullable', 'integer', Rule::exists('mdm_people', 'id')->where('company_id', CompanyContext::id())],
            'person_new' => ['nullable', 'string', 'max:120'],
        ]);

        $id = app(PersonResolver::class)->resolve($data);

        if ($id === null) {
            throw ValidationException::withMessages(['person_id' => __('finance::message.owner_need_one')]);
        }

        $person = Person::query()->findOrFail($id);
        $owners = app(OwnerCapital::class);
        $owners->choose($person);
        $owners->reconcile();

        return redirect()->route('finance.capital.index', ['tab' => 'owners'])
            ->with('saved', __('finance::message.owner_saved', ['name' => $person->name()]));
    }

    public function index(Request $request): View
    {
        /*
         * ⭐ দুইটা ট্যাব — লেনদেন, আর মালিক ও বিনিয়োগকারী (১৯ সেপ্টেম্বর ২০২৬)।
         *
         * ── মালিকের প্রস্তাব ─────────────────────────────────────────────
         * *"মূলধন ও বিনিয়োগের ভিতরে একটা ট্যাবে 'মালিক ও বিনিয়োগকারী'…
         * বাকি বোতামগুলোতেও একই ভাবে।"* ⓘ অর্থাৎ নাম আলাদা খাতায় যায় না —
         * মানুষ থাকেন একটাই তালিকায় (মাস্টার ডেটার ব্যক্তি), আর এই ট্যাব
         * কেবল এই খাতার লেনদেন থেকে প্রতি জনের হিসাব দেখায়।
         *
         * ⓘ নামে ক্লিক করলে লেনদেন ট্যাবে কেবল তাঁর সারি (`?person=`)।
         * ⚠️ অচেনা ট্যাব চুপচাপ মানা হয় না — লেনদেনেই ফেরে।
         */
        $tab = $request->query('tab') === 'owners' ? 'owners' : 'entries';

        // ⭐ মালিক আর শাখা ধরে মূলধন — মালিকের আদেশ, ৫ অক্টোবর ২০২৬ ([[OwnerCapital]])
        $owners = app(OwnerCapital::class);
        $owner = $owners->owner();
        $personId = $request->integer('person') ?: null;

        // ⓘ ভুল তারিখ ছাঁকনি নয়, ৫০০-ও নয়
        $day = function (string $key) use ($request): ?string {
            try {
                return filled($request->query($key)) ? Carbon::parse(PhoneInput::moment($request->query($key)) ?? 'now')->toDateString() : null;
            } catch (\Throwable) {
                return null;
            }
        };

        return view('finance::capital.index', [
            'menu' => $this->menu->forUser($request->user()),
            'tab' => $tab,
            'owner' => $owner,
            'ownerChoices' => $owner === null ? Person::query()->where('is_active', true)->orderBy('name_en')->get() : collect(),
            'mayChooseOwner' => app(Ownership::class)->isOwnerIn($request->user(), (int) CompanyContext::id()),
            'branchCapital' => $this->capital->byBranch(),
            'person' => $personId === null ? null : Person::query()->find($personId),
            /*
             * ⓘ `person`-ও সাথেই — প্রতিটা সারিতে নামটা দেখানো হয়, আর
             * আলাদা করে আনলে পঞ্চাশ সারির পাতায় পঞ্চাশটা বাড়তি কোয়েরি হত।
             */
            // ⭐ সর্বমোট — ছাঁকা তালিকার সব পাতা মিলে ([[GrandTotals]]); পাতা ভাঙার আগে, কারণ paginate() কোয়েরিতে সীমা বসায়
            'grand' => $this->grandTotals($list = CapitalEntry::query()->inViewedBranch()->with(['account', 'person'])
                ->when($personId, fn ($q, $id) => $q->where('person_id', $id))
                // ⭐ প্যানেলের ছাঁকনি — তারিখ, কে, কী
                ->tap(fn ($dated) => ListDates::within($dated, 'trx_date', $day('from'), $day('to')))
                ->when(in_array($request->query('who'), CapitalEntry::WHO, true), fn ($q) => $q->where('contributor_type', $request->query('who')))
                ->when(in_array($request->query('type'), CapitalEntry::KINDS, true), fn ($q) => $q->where('entry_type', $request->query('type')))
                /*
                 * ⭐ খোঁজা — টুলবারের ঘরটা সত্যিই কাজ করে (১৯ সেপ্টেম্বর ২০২৬)।
                 *
                 * ⓘ নম্বর, বিবরণ, আর মানুষের নাম/কোড (মাস্টার ডেটা থেকে)।
                 * ⛔ খোঁজার ঘর যা খোঁজে না, সেটা মৃত বোতাম।
                 */
                ->when(trim(PhoneInput::text($request, 'q')) ?: null, fn ($q, $term) => $q->where(
                    fn ($w) => $w->where('document_no', 'like', "%{$term}%")
                        ->orWhere('narration', 'like', "%{$term}%")
                        ->orWhereHas('person', fn ($p) => $p->where('name_en', 'like', "%{$term}%")
                            ->orWhere('name_bn', 'like', "%{$term}%")
                            ->orWhere('code', 'like', "%{$term}%")),
                ))
                // ⭐ পুরো বারের সাজানো ([[ListSort]], ২৭ নভেম্বর ২০২৬) — প্রথমটা আগের ক্রম
                ->tap(fn ($q) => ListSort::apply($q, $request, ['newest' => ['trx_date', 'desc'], 'oldest' => ['trx_date', 'asc'],
                    'amount_high' => ['amount', 'desc'], 'amount_low' => ['amount', 'asc']]))
                ->tap(Standard::on(picks: ['status' => [__('core.list_filter.status'), 'status', 'finance::state.']], branch: 'branch_id', by: 'created_by', money: 'amount')), ['amount' => 't.amount']),
            'entries' => $list->paginate(PerPage::of())->withQueryString(),
            /*
             * ⓘ মুনাফাটা স্থিতিপত্র থেকে — **একটাই উৎস**।
             *
             * ⛔ এখানে নতুন করে হিসাব করা যেত, কিন্তু তখন দুই পর্দায়
             * দুইটা মুনাফা থাকত, আর একদিন ওরা আলাদা কথা বলত।
             * ⚠️ চলতি বছরের ফল খতিয়ানেই আছে, তাই সেটাই পড়া হয়
             * ([[BalanceSheetService::build()]])।
             */
            'positions' => $this->capital->positions(
                (string) (app(BalanceSheetService::class)->build()['profit'] ?? '0'),
            ),

            /*
             * কে দিতে পারেন — মালিক, অংশীদার, আত্মীয়।
             *
             * ⓘ কেবল সক্রিয়রা: নিষ্ক্রিয় করা মানুষ আর নতুন কাগজে বসেন
             * না, কিন্তু তাঁর পুরনো সারিগুলো অটুট থাকে (সফট-ডিলিট)।
             */
            'people' => $this->peopleForPicker(),

            /*
             * টাকা যেখানে আসতে পারে — নগদ, ব্যাংক, টিল।
             *
             * গোটা ছক দিলে কেউ "বিক্রয়" খাতে মূলধন বসিয়ে দিতে পারতেন,
             * আর সেটা সারানোর একমাত্র উপায় হত একটা বিপরীত এন্ট্রি।
             */
            /*
             * নগদ ও ব্যাংকের নিচের খাতগুলো — আদায়ের পর্দা যেভাবে বাছে।
             *
             * ── কেন `is_cash` পতাকা দিয়ে নয় ─────────────────────────
             * প্রথমে ওটাই লেখা হয়েছিল, আর তালিকা খালি এল: বসানো ছকে
             * পতাকাটা কেউ তোলে না। মাথার নিচে খোঁজাটা ছকের গড়ন ধরে
             * চলে, আর ওই গড়নটা `StandardChart` নিজেই বসায়।
             */
            'accounts' => Account::query()
                ->where('is_group', false)
                ->whereIn('parent_id', Account::query()
                    ->whereIn('code', StandardChart::MONEY_PARENTS)->select('id'))
                ->orderBy('code')->get(),
        ]);
    }

    /**
     * লেখার নিয়ম — `store()` আর `update()` দুইটাই এখান থেকে নেয়।
     *
     * ⚠️ দুই জায়গায় হাতে লিখলে একদিন একটা বদলাত আর অন্যটা না — আর তখন
     * সম্পাদনার পথ দিয়ে এমন একটা মান বসানো যেত যা তৈরির পথে আটকাত।
     * ⓘ আজকের দিনের রোগটাই: একই প্রশ্নের দুইটা উত্তর।
     *
     * @return array<string, mixed>
     */
    private function rules(): array
    {
        $companyId = CompanyContext::id();

        return [
            /*
             * ⓘ দুইটা পথ, একটাই লাগে: তালিকা থেকে বাছা, নয় নতুন নাম
             * লেখা ([[App\Modules\MasterData\Services\PersonResolver]])।
             *
             * ⚠️ `exists`-এ `company_id` — নাহলে ঠিকানায় অন্য কোম্পানির
             * একটা আইডি বসিয়ে দিলে সেই মানুষের নামে এই কোম্পানির মূলধন
             * বসে যেত, আর কোনো পর্দায় সেটা দেখা যেত না।
             */
            'person_id' => ['nullable', 'integer', 'required_without:person_new',
                Rule::exists('mdm_people', 'id')->where('company_id', $companyId)],
            'person_new' => ['nullable', 'string', 'max:120', 'required_without:person_id'],
            'person_mobile' => ['nullable', 'string', 'max:32'],
            /*
             * ⭐ পক্ষের তিনটা ঘর — মানুষটার সাথে যায়, সারির সাথে নয়
             * ([[App\Modules\MasterData\Services\PersonResolver]])।
             *
             * ⛔ এগুলো `validate()`-এ না থাকলে **নীরবে হারায়**: Laravel
             * কেবল যাচাই করা চাবিগুলোই ফেরায়, তাই ফর্ম পাঠালেও
             * PersonResolver ঘরগুলো পেত না আর সারি বসত `NULL` নিয়ে।
             * ⓘ ১৫ সেপ্টেম্বর ২০২৬-এ লোকালে জমা দিয়ে ধরা পড়েছে।
             */
            'person_relationship' => ['nullable', 'string', 'max:60'],
            'person_address' => ['nullable', 'string', 'max:191'],
            'person_nid_tin' => ['nullable', 'string', 'max:40'],
            'contributor_type' => ['required', 'string', 'in:'.implode(',', CapitalEntry::WHO)],
            'entry_type' => ['required', 'string', 'in:'.implode(',', CapitalEntry::KINDS)],

            /*
             * ⭐ নমুনার তিনটা ঘর — ১৫ সেপ্টেম্বর ২০২৬।
             *
             * ⓘ `received_into_account_id` ঐচ্ছিক, আর সেটাই মূল কথা:
             * খালি রাখলে রসিদের পর্দাই খাতটা ঠিক করে। ⚠️ `exists`-এ
             * `company_id`, নাহলে অন্য কোম্পানির খাতে টাকা বসত।
             */
            'in_kind' => ['nullable', Rule::in(CapitalEntry::IN_KINDS)],
            'received_into_account_id' => ['nullable', 'integer',
                Rule::exists('accounts', 'id')->where('company_id', $companyId)],

            /*
             * ⛔ কাগজের সীমা এখানে **লেখা হয় না** — নিয়মটা এক জায়গায়,
             * [[App\Core\Engines\Attachment\AttachmentEngine]]-এ। ⓘ এখানে
             * দ্বিতীয় সীমা বসালে একদিন দুইটা আলাদা সংখ্যা হত, আর
             * ব্যবহারকারী দুই রকম বার্তা পেতেন।
             */
            'paper' => ['nullable', 'file'],
            'trx_date' => ['required', 'date', 'before_or_equal:today'],
            'amount' => ['required', 'numeric', 'regex:/^\d+(\.\d{1,4})?$/', 'gt:0'],
            'share_percent' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'narration' => ['nullable', 'string', 'max:500'],
        ];
    }

    /**
     * নতুন সারির পর্দা।
     *
     * ⓘ তালিকার ভেতরে গোঁজা ফর্মটা এখান থেকে সরানো হয়েছে, আর উপরে
     * "+ নতুন" বোতাম বসেছে — বাকি পর্দাগুলোর মতোই।
     */
    public function create(Request $request): View
    {
        return view('finance::capital.form', [
            'menu' => $this->menu->forUser($request->user()),
            'people' => $this->peopleForPicker(),
            'entry' => null,
            'writingFor' => $this->writingFor(),
            'moneyAccounts' => $this->moneyAccountsForForm(),
            'carriers' => $this->carriers(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate($this->rules());

        /*
         * ⛔ নতুন নাম আর সারি এক লেনদেনে — সারি থামলে (অন্য শাখার বাক্স) নামটাও থাকে না। RCV-0143 / মালিক: কোনোভাবেই অন্য শাখায় নয়
         * (ec, ২০ অক্টোবর ২০২৬)। ⓘ আগে থামা ফর্মের নতুন নামটা রয়ে যেত, আর ঠিক শাখায় ফিরে আবার জমা দিলে "এই নামে আগে থেকেই একটা পক্ষ আছে"।
         */
        $entry = DB::transaction(function () use ($data) {
            $data['person_id'] = $this->people->resolve($data);

            return $this->capital->record($data);
        });

        $this->keepThePaper($request, $entry);

        return redirect()->route('finance.capital.index')
            ->with('saved', __('finance::message.capital_recorded', ['no' => $entry->document_no]));
    }

    /**
     * সম্পাদনার পর্দা — ⛔ কেবল খসড়া।
     *
     * ── কেন পোস্ট হওয়ার পর নয় ─────────────────────────────────────
     * পোস্ট মানে টাকাটা খাতায় বসে গেছে: একটা ভাউচার, দুইটা দাখিলা,
     * আর সম্ভবত একটা ব্যাংক রেফারেন্স। ⚠️ সারিটা পরে বদলালে খাতা আর
     * তালিকা দুই কথা বলত — আর কোনটা সত্যি তা বলার উপায় থাকত না।
     *
     * ⭐ নিয়মটা এই রিপোর নিজেরই, আর অন্য দুইটা মডিউলে হুবহু লেখা আছে
     * ([[Purchase\order
orm]], [[Sales\challan
orm]]): *"সম্পাদনা
     * কেবল খসড়া অবস্থায়। নিশ্চিত হওয়ার পর বদলাতে হলে বাতিল করে নতুন
     * করে।"* নতুন কিছু আবিষ্কার করা হয়নি।
     */
    public function edit(Request $request, CapitalEntry $entry): View
    {
        $this->assertStillADraft($entry);

        return view('finance::capital.form', [
            'menu' => $this->menu->forUser($request->user()),
            'people' => $this->peopleForPicker(),
            'entry' => $entry,
            'writingFor' => $this->writingFor(),
            'moneyAccounts' => $this->moneyAccountsForForm(),
            'carriers' => $this->carriers(),
        ]);
    }

    public function update(Request $request, CapitalEntry $entry): RedirectResponse
    {
        $this->assertStillADraft($entry);

        $data = $request->validate($this->rules());
        $data['person_id'] = $this->people->resolve($data);

        $this->capital->revise($entry, $data);

        return redirect()->route('finance.capital.index')
            ->with('saved', __('finance::message.capital_updated', ['no' => $entry->document_no]));
    }

    /**
     * ⛔ মোছা — আর সেটাও কেবল খসড়া।
     *
     * ⓘ পোস্ট হওয়া সারি মোছার কোনো পথ নেই, আর থাকবেও না: খতিয়ানে বসে
     * যাওয়া টাকা মুছলে ট্রায়াল ব্যালেন্স মেলে না, আর নিরীক্ষায় একটা
     * গর্ত থাকে যার কোনো ব্যাখ্যা নেই। ভুল হলে বিপরীত দাখিলা, মোছা নয়।
     */
    public function destroy(CapitalEntry $entry): RedirectResponse
    {
        $this->assertStillADraft($entry);

        $no = $entry->document_no;
        $this->capital->discard($entry);

        return redirect()->route('finance.capital.index')
            ->with('saved', __('finance::message.capital_discarded', ['no' => $no]));
    }

    /**
     * ⚠️ পাহারাটা কন্ট্রোলারে, পর্দায় নয়।
     *
     * পর্দা পোস্ট হওয়া সারির বোতামগুলো লুকায়, কিন্তু সেটা সৌজন্য —
     * ঠিকানা টাইপ করে বা পুরনো ট্যাব থেকে জমা দিলে পর্দাটা কিছুই
     * আটকাত না। ⓘ আজ ঠিক এই পার্থক্যটা মালিকানার পর্দাতেও ধরা পড়েছে:
     * **মেনুতে লুকানো আর দরজায় তালা দেওয়া এক জিনিস নয়।**
     */
    /**
     * বাছাইয়ের তালিকা — তিন জায়গা থেকে ডাকা হয়, তাই এক জায়গায়।
     *
     * ⓘ নিষ্ক্রিয় ব্যক্তি তালিকায় আসেন না, কিন্তু তাঁর পুরনো সারিগুলো
     * অটুট থাকে (সফট-ডিলিট)। ⚠️ তিন জায়গায় হাতে লিখলে একদিন একটায়
     * `active()` থাকত আর অন্যটায় না — আর তখন এক পর্দায় যাঁকে বাছা যায়
     * অন্য পর্দায় তাঁকে যেত না, কোনো ব্যাখ্যা ছাড়াই।
     *
     * @return Collection<int, string>
     */
    private function peopleForPicker(): Collection
    {
        return Person::query()->active()->orderBy('name_en')->pluck('name_en', 'id');
    }

    private function assertStillADraft(CapitalEntry $entry): void
    {
        /*
         * ⛔ ভাউচারে বাঁধা বা লাভ/খোলা জের থেকে আসা খসড়া হাতে বদলায় না — Finance লাইন-নিরীক্ষা, ১৩ অক্টোবর ২০২৬। ⓘ লাভ মূলধনে নেওয়া
         * সইয়ের অপেক্ষায় থাকলে তার সারি মুছলে শেষ সই তবু গোটা ভাউচার বসাত, অথচ পাওনা থেকে আর কাটা হত না — একই লাভ দুবার দেওয়া যেত।
         */
        if ($entry->status !== CapitalEntry::DRAFT || $entry->voucher_id !== null
            || in_array($entry->in_kind, [CapitalEntry::PROFIT, CapitalEntry::OPENING], true)) {
            throw ValidationException::withMessages([
                'status' => __('finance::validation.capital_already_posted', [
                    'no' => $entry->document_no,
                ]),
            ]);
        }

        // ⛔ সইয়ের অপেক্ষার মূলধনে-নেওয়া লাভ — সেবার একই পাহারা ([[CapitalService::assertStillADraft()]])
        if ($entry->in_kind === CapitalEntry::PROFIT || $entry->voucher_id !== null) {
            throw ValidationException::withMessages([
                'status' => __('finance::validation.capital_held_for_signature', ['no' => $entry->document_no]),
            ]);
        }
    }

    /*
     * ⛔ `post()` আর নেই — অডিট গ১৫, ৪ অক্টোবর ২০২৬।
     *
     * ⓘ পর্দা মূলধন নেয় রসিদের ভাউচারে (রসিদের সই সহ, [[capital/partials/state]]), অথচ এই পুরনো ঠিকানা
     * (`POST /finance/capital/{entry}/post`) টাইপ করলে যেকোনো খাতে, সই ছাড়া মূলধন বসত — বিক্রয় খাতেও।
     * কোনো পর্দা এটা ডাকত না; তাই দরজাটাই তুলে দেওয়া হলো। সেবার পথ ([[CapitalService::post()]]) এখন
     * টাকার খাত আর রসিদের সই মানে।
     */

    /**
     * কোন কোম্পানির, কোন শাখার খাতায় লেখা হচ্ছে।
     *
     * ── ⛔ কেন এটা একটা বাছাইয়ের ঘর নয় ─────────────────────────────
     * নকশার কাগজে ঘরটা ড্রপডাউন। ⚠️ কিন্তু লাইভে কোম্পানি ও শাখা আগেই
     * বাছা হয়ে আছে — শেলের উপরে, আর পুরো সেশন ধরে
     * ([[App\Core\Support\CompanyContext]])।
     *
     * ⛔ এখানে দ্বিতীয় একটা বাছাই বসালে **দুই জায়গায় দুই উত্তর** থাকত,
     * আর একদিন কেউ শেলে এক কোম্পানি দেখে অন্য কোম্পানির খাতায় লিখে
     * ফেলতেন — কিছুই ভাঙত না, শুধু টাকাটা ভুল বইয়ে বসত।
     *
     * ⓘ তাই তথ্যটা দেখানো হয়, বাছাই নয়: *"আপনি কার খাতায় লিখছেন"*।
     */
    private function writingFor(): string
    {
        $company = Company::query()->find(CompanyContext::id());
        $branch = Branch::query()->find(CompanyContext::branchId());

        return trim(implode(' — ', array_filter([
            $company?->name(),
            $branch?->name(),
        ]))) ?: '—';
    }

    /**
     * টাকার খাত — নমুনার "যে খাতে জমা"।
     *
     * ── ⭐ মালিকের নির্দেশ, ১৫ সেপ্টেম্বর ২০২৬ ───────────────────────
     * *"sample er 100% lagbe, 99.99% o na"* — সাতবার বলা।
     *
     * ⓘ আমার আপত্তি ছিল: খাতটা রসিদেও চাওয়া হয়, তাই দুই জায়গায় দুই
     * উত্তর থাকতে পারে। ⚠️ সেই ঝুঁকিটা কমানো হয়েছে **ঘরটা ঐচ্ছিক রেখে**
     * — খালি রাখলে আগের মতোই রসিদই ঠিক করে, আর ভরলে সেটা রসিদের
     * পর্দায় আগে থেকে বসানো থাকে।
     *
     * ⛔ অর্থাৎ ঘরটা **প্রস্তাব**, দ্বিতীয় দরজা নয়। টাকা নড়ে এখনো
     * একটাই জায়গা থেকে — রসিদ ভাউচার।
     *
     * @return Collection<int, Account>
     */
    private function moneyAccountsForForm(): Collection
    {
        return Account::query()
            ->money()
            ->where('is_group', false)
            ->orderBy('code')
            ->get(['id', 'code', 'name_en', 'name_bn']);
    }

    /**
     * ফর্মের সাথে আসা কাগজটা — সারিটা বসার **পরেই**।
     *
     * ── ⛔ কেন আগে নয় ───────────────────────────────────────────────
     * কাগজ বসে `(উৎস, আইডি)` জোড়ার উপর, আর সারিটা তৈরি হওয়ার আগে
     * আইডিটাই নেই। ⓘ তাই নমুনার ঘরটা ফর্মে থাকলেও কাজটা হয় পরে।
     *
     * ── ⚠️ কাগজ আটকালে সারিটা কী হবে ────────────────────────────────
     * ⭐ সারিটা থাকে, আর ব্যবহারকারী একটা সতর্কবার্তা পান।
     *
     * ⛔ পুরোটা ফিরিয়ে দিলে যা হত: মূলধনের তথ্যটা — কে, কত, কবে —
     * হারিয়ে যেত একটা **ছবির দোষে**। ⓘ টাকার খবরটা কাগজের চেয়ে দামি,
     * আর কাগজটা পরে সারির নিজের পাতা থেকে তোলা যায়।
     */
    private function keepThePaper(Request $request, CapitalEntry $entry): void
    {
        if (! $request->hasFile('paper')) {
            return;
        }

        try {
            $this->attachments->store(
                file: $request->file('paper'),
                module: 'finance',
                entity: CapitalEntry::drillSourceType(),
                entityId: (int) $entry->getKey(),
            );
        } catch (AttachmentException $refused) {
            /*
             * ⓘ `saved` নয়, `warning` — কাজটা হয়েছে, কিন্তু অর্ধেক।
             * ⚠️ নীরবে গিলে ফেললে ব্যবহারকারী ভাবতেন কাগজটা জমা আছে,
             * আর ঝগড়ার দিন খুঁজে পেতেন না।
             */
            session()->flash('warning', __('core.attachment.refused', [
                'reason' => $refused->getMessage(),
            ]));
        }
    }

    /**
     * কে টাকাটা বয়ে এনেছেন — নমুনার "কার মাধ্যমে"।
     *
     * ⓘ তালিকাটা পক্ষের নিবন্ধন থেকেই আসে, আলাদা কোনো তালিকা নয়:
     * ক্যাশিয়ার, ডেলিভারি ম্যান, হিসাবরক্ষক — সবাই ঐ একই তালিকার সারি।
     *
     * ⚠️ দ্বিতীয় তালিকা বানালে একই মানুষ দুই জায়গায় দুই নামে থাকতেন।
     *
     * @return array<int, string>
     */
    private function carriers(): array
    {
        return Person::query()->active()->orderBy('name_en')
            ->pluck('name_en', 'id')->all();
    }
}
