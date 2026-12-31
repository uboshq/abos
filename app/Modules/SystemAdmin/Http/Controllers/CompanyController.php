<?php

declare(strict_types=1);

namespace App\Modules\SystemAdmin\Http\Controllers;

use App\Core\Engines\Image\ImageEngine;
use App\Core\Engines\Image\SafeSvg;
use App\Core\ListFilter\ListSort;
use App\Core\ListFilter\Standard;
use App\Core\Platform\Models\PlatformEvent;
use App\Core\Platform\PlatformLimits;
use App\Core\Platform\PlatformRole;
use App\Core\Security\WholeDatabaseAccess;
use App\Core\Services\CompanyProvisioner;
use App\Core\Services\MenuBuilder;
use App\Core\Services\PermissionSyncer;
use App\Core\Services\SettingsService;
use App\Core\Support\BarName;
use App\Core\Support\CodeFromName;
use App\Core\Support\CompanyContext;
use App\Core\Support\PerPage;
use App\Core\Support\PhoneInput;
use App\Core\Support\UploadLimit;
use App\Http\Controllers\Controller;
use App\Models\Branch;
use App\Models\Company;
use App\Models\User;
use App\Modules\SystemAdmin\Services\BranchDesk;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * কোম্পানি ও শাখা — খোলা, সম্পাদনা, আর নতুন শাখা যোগ।
 *
 * ── কেন এই পর্দাটা এতদিন ছিল না, আর কেন থাকা দরকার ─────────────────
 * কোম্পানি বসত কেবল সিডারে। অর্থাৎ ABOS চালু করতে গেলে কাউকে কমান্ড
 * লাইনে গিয়ে কোড লিখে দিতে হত — লগইন করা মালিক নিজে পারতেন না।
 * পরীক্ষায় ধাপ ১ ঠিক এখানেই আটকে গিয়েছিল: "একাধিক কোম্পানি, একাধিক
 * শাখা" লেখা থাকা সত্ত্বেও কোথাও তৈরির কোনো পথ নেই।
 *
 * ── কোম্পানি মোছা যায় না, আর সেটা ইচ্ছাকৃত ──────────────────────────
 * একটা কোম্পানি মানে তার প্রতিটা বিল, চালান, খতিয়ানের সারি আর
 * ব্যাংকের মিলান। ওটা মুছে ফেলার কোনো বোতাম থাকা উচিত নয় — ভুল করে
 * চাপলে ফেরার পথ নেই। নিষ্ক্রিয় করা যায়: তখন সুইচারে আর আসে না,
 * কিন্তু পুরনো সব কাগজ অক্ষত থাকে।
 */
class CompanyController extends Controller implements HasMiddleware
{
    public function __construct(private readonly MenuBuilder $menu) {}

    public static function middleware(): array
    {
        return [new Middleware('can:system_admin.company.manage')];
    }

    public function index(Request $request): View
    {
        return view('system_admin::company.index', [
            'menu' => $this->menu->forUser($request->user()),
            'canOpen' => $this->mayOpenACompany($request),

            /*
             * সব কোম্পানি, কেবল চলতিটা নয়।
             *
             * Company-তে টেন্যান্ট স্কোপ নেই — থাকলে এই পর্দাটাই
             * অসম্ভব হত, কারণ অন্য কোম্পানিতে যেতে হলে আগে তাকে দেখতে
             * পাওয়া লাগে। যিনি দেখেন তিনি system_admin.company.manage
             * ধারী, অর্থাৎ প্রতিষ্ঠানের মালিক।
             */
            /*
             * শাখা গোনার সময় টেন্যান্ট স্কোপ সরাতে হয়।
             *
             * ── কী ভুল দেখাচ্ছিল ───────────────────────────────────
             * Branch-এ BelongsToCompany গ্লোবাল স্কোপ আছে, তাই
             * withCount('branches') চুপচাপ "AND company_id = চলতি
             * কোম্পানি" জুড়ে দিত। ফল: নিজের সারিতে ঠিক সংখ্যা, আর
             * বাকি প্রতিটা কোম্পানির সারিতে **শূন্য** — যদিও তাদের
             * শাখা আছে।
             *
             * পরীক্ষায় ধরা পড়েছে: তিনটা শাখা বানানোর পরেও তালিকায়
             * ০ দেখাচ্ছিল। কোনো ত্রুটিবার্তা নেই, শুধু ভুল সংখ্যা।
             *
             * স্কোপটা এখানেই সরানো নিরাপদ: এই পাতাটা খোলেন
             * system_admin.company.manage ধারী, যাঁর কাছে সব কোম্পানিই
             * নিজের — আর গোনা হচ্ছে কেবল সংখ্যা, কারো ডাটা নয়।
             */
            'companies' => Company::query()
                /*
                 * ⛔⛔ কেবল **আপনার** কোম্পানিগুলো — ২১ সেপ্টেম্বর ২০২৬।
                 *
                 * ⚠️ উপরের মন্তব্যটা লেখা ছিল "যাঁর কাছে সব কোম্পানিই নিজের",
                 * আর ঐ অনুমানটাই ভুল ছিল: বহু-কোম্পানির ইনস্টলে **প্রতিটা
                 * কোম্পানির নিজের super_admin** এই অনুমতি ধরে রাখেন। ⛔ ফলে
                 * ক কোম্পানির মালিক খ কোম্পানির নাম, কোড, বিআইএন ও টিআইএন
                 * তালিকাতেই পড়ে ফেলতেন।
                 *
                 * ⓘ সুইচ করার যুক্তিটা এতে ভাঙে না — যে কোম্পানিতে আপনি
                 * সত্যিই আছেন, সেটা তালিকায় থাকেই ([[User::canAccessCompany()]]
                 * একই প্রশ্ন, একই উত্তর)।
                 */
                ->whereIn('id', $request->user()?->companies()->pluck('companies.id') ?? [])
                // ⓘ ছাঁকনি "অবস্থা" — উপরের দেয়ালের ভিতরে
                ->when(in_array($request->query('status'), ['active', 'inactive'], true), fn ($q) => $q->where('is_active', $request->query('status') === 'active'))
                ->withCount(['branches' => fn ($q) => $q->withoutGlobalScopes()->whereNull('deleted_at')])

                /*
                 * টুলবারের খোঁজা — কোড বা নাম (ইংরেজি ও বাংলা দুইটাই),
                 * ১৯ সেপ্টেম্বর ২০২৬।
                 *
                 * ⓘ পর্দায় নামটা ভাষা ধরে বদলায় ([[Company::name()]]), তাই
                 * খোঁজাও দুই ঘরেই — নাহলে বাংলা পর্দায় যে নামটা চোখে দেখা
                 * যাচ্ছে সেটা লিখে কিছুই মিলত না।
                 */
                ->when(trim(PhoneInput::text($request, 'q')) !== '', function ($query) use ($request) {
                    $like = '%'.str_replace(['%', '_'], ['\%', '\_'], trim(PhoneInput::text($request, 'q'))).'%';

                    $query->where(fn ($inner) => $inner
                        ->where('code', 'like', $like)
                        ->orWhere('name_en', 'like', $like)
                        ->orWhere('name_bn', 'like', $like));
                })
                // ⭐ পুরো বারের সাজানো ([[ListSort]], ২৭ নভেম্বর ২০২৬) — প্রথমটা আগের ক্রম
                ->tap(fn ($q) => ListSort::apply($q, $request, ['name_az' => ['name_en', 'asc'], 'name_za' => ['name_en', 'desc'], 'code' => ['code', 'asc'], 'newest' => ['id', 'desc']]))
                ->tap(Standard::on(dates: 'created_at'))
                ->paginate(PerPage::of())->withQueryString(),
        ]);
    }

    public function create(Request $request): View
    {
        if (PlatformRole::enabled() && PlatformRole::of($request->user()) === null) {
            abort_if($this->opensOnItsPackage($request) === null, 403, __('platform.moved_to_platform'));
        } else {
            // ⓘ store()-এর একই দরজা — আগে পাতা খুলত, জমায় ৪০৩ (TCL-এর ফর্ম-হাঁটা, ২৩ ডিসেম্বর ২০২৬)
            $this->mustOwnTheWholeSystem($request);
        }

        return view('system_admin::company.form', [
            'menu' => $this->menu->forUser($request->user()),
            'company' => new Company,
            'year' => CompanyProvisioner::currentBangladeshiYear(),
        ]);
    }

    public function store(Request $request, CompanyProvisioner $provisioner): RedirectResponse
    {
        // ⭐ ভাড়ার ইনস্টলে গ্রাহক নিজের প্যাকেজে খোলেন ([[opensOnItsPackage()]]); বাকি সব ক্ষেত্রে আগের মতো — গোটা ব্যবস্থার মালিক
        $customer = PlatformRole::enabled() && PlatformRole::of($request->user()) === null ? $this->opensOnItsPackage($request) : null;
        if ($customer === null) {
            $this->mustOwnTheWholeSystem($request);
        }

        $data = $request->validate([
            /*
             * খালি রাখা যায় — নাম থেকে বসে (২ সেপ্টেম্বর ২০২৬)।
             *
             * কোম্পানির কোড লগইনের পর্দায় ও প্রতিটা ডকুমেন্ট নম্বরে
             * বসে, তাই ওটা পড়ার মতো হওয়া দরকার — `Trade Depot` →
             * `TRA`, `CMP-0002` নয়।
             */
            'code' => ['nullable', 'string', 'max:16', 'alpha_dash', Rule::unique('companies', 'code')],
            'name_en' => ['required', 'string', 'max:160'],
            'name_bn' => ['nullable', 'string', 'max:160'],
            'legal_name' => ['nullable', 'string', 'max:191'],
            'address_en' => ['nullable', 'string', 'max:500'],
            'address_bn' => ['nullable', 'string', 'max:500'],
            'phone' => ['nullable', 'string', 'max:32'],
            'email' => ['nullable', 'email', 'max:191'],
            'bin' => ['nullable', 'string', 'max:32'],
            'tin' => ['nullable', 'string', 'max:32'],

            // প্রধান শাখা — কোম্পানির সাথেই, পরে নয়
            // শাখার কোডও — খালি হলে শাখার নাম থেকে
            'branch_code' => ['nullable', 'string', 'max:16', 'alpha_dash'],
            'branch_name_en' => ['required', 'string', 'max:160'],
            'branch_name_bn' => ['nullable', 'string', 'max:160'],

            'year_name' => ['required', 'string', 'max:32'],
            'year_starts_on' => ['required', 'date'],
            'year_ends_on' => ['required', 'date', 'after:year_starts_on'],

            /* ⭐ লোগো — সম্পাদনার একই দরজা ([[logoRules()]], [[keepLogo()]]); ⛔ আগে পর্দায় ঘর ছিল, অথচ এখানে ফাইলটা পড়াই হত না */
            'logo' => $this->logoRules($request),
        ], $this->logoMessages($request));

        /*
         * কোড না লিখলে নাম থেকে — মালিকের নিয়ম, ২ সেপ্টেম্বর ২০২৬।
         *
         * ⚠️ কোম্পানির কোড টেন্যান্টের সীমার **বাইরে** অনন্য হতে হয়,
         * কারণ তখনো কোনো কোম্পানি প্রসঙ্গ নেই — এটাই তো প্রথম কোম্পানি
         * বানানোর মুহূর্ত। তাই [[CodeSuggester]] নয়,
         * [[CodeFromName::forQuery()]] সরাসরি: স্কোপটা এখানে গোটা
         * টেবিল, আর সেটা এখানে **ইচ্ছাকৃত**।
         */
        $companyCode = trim((string) ($data['code'] ?? '')) !== ''
            ? strtoupper($data['code'])
            : CodeFromName::forQuery($data['name_en'], Company::query());

        $branchCode = trim((string) ($data['branch_code'] ?? '')) !== ''
            ? strtoupper($data['branch_code'])
            : CodeFromName::forQuery(
                $data['branch_name_en'],
                Branch::query()->withoutGlobalScopes(),
            );

        /*
         * ⚠️ নাম থেকে কোড না বসলে **থামা** — খালি স্ট্রিং সংরক্ষণ নয়।
         *
         * ── কী ঘটত ───────────────────────────────────────────────────
         * `CodeFromName::base()` ইংরেজি অক্ষর ছাড়া সব ফেলে দেয় (তার
         * নিজের মন্তব্যে: "বাংলা নামে কিছুই টেকে না")। তাই পুরো বাংলা
         * নাম দিয়ে কোডের ঘর খালি রাখলে সে **খালি স্ট্রিং** ফেরত দিত,
         * আর সেটা নীরবে বসে যেত।
         *
         * কোথাও কিছু ভাঙত না। শুধু কোম্পানির কোড প্রতিটা ডকুমেন্ট
         * নম্বরে বসে, তাই **প্রতিটা চালান-বিলের নম্বর একটা হাইফেন দিয়ে
         * শুরু হত** — আর ধরা পড়ত ছয় মাস পর, যখন নম্বরগুলো আর বদলানো
         * যায় না।
         *
         * ── কেন কোড বানানোর চেষ্টা করা হয় না ─────────────────────────
         * মালিকের সিদ্ধান্ত, ৩ সেপ্টেম্বর ২০২৬: **"কোনো কোড বাংলাতে
         * দেওয়ার দরকার নাই"** — কোড সবসময় ইংরেজি অক্ষরে, কারণ ওটা
         * রিপোর্ট, ছাপা আর রপ্তানির ফাইলে যায়। বাংলা নাম থেকে ASCII
         * সংক্ষেপ বানানো যায় না, আর `CMP-0001` বসানোও নিষেধ। তাই
         * একমাত্র সৎ পথ: **মানুষকে কোডটা জিজ্ঞেস করা**।
         *
         * ── কেন এটা এখানে নতুন করে লেখা ──────────────────────────────
         * নিয়মটা রিপোতে আগে থেকেই আছে আর ঠিকভাবেই লেখা —
         * [[MasterListService::assertCodeIsFree()]] খালি কোডে
         * `ValidationException` ছোঁড়ে। **শুধু এই কন্ট্রোলারটাই ওটা
         * মানত না** (৩ সেপ্টেম্বর ২০২৬-এ গুনে দেখা: বাকি চারটা ব্যবহারই
         * সুরক্ষিত)।
         */
        $this->assertCodeExists($companyCode, 'code', $data['name_en']);
        $this->assertCodeExists($branchCode, 'branch_code', $data['branch_name_en']);

        /*
         * ⓘ লোগো আগে — কোম্পানি তৈরির আগেই ছাঁকা ও ছোট করা হয়: খারাপ SVG হলে এখানেই ফেরত, অর্ধেক-তৈরি কোম্পানি থাকে না।
         * ⓘ বসে তৈরির **পরে**, আলাদা হালনাগাদে — তাই অডিটে `logo_path` খালি → নতুন ফাইল, সম্পাদনার মতোই।
         */
        /*
         * ⛔ প্যাকেজের কোম্পানির সীমা — গ্রাহক নিজে সিস্টেম থেকে কোম্পানি খুললে সেটা তাঁর চলতি কোম্পানির প্যাকেজে গোনা
         * ([[PlatformLimits]]; CO, মালিকের OK ২০ ডিসেম্বর ২০২৬)। block-এ থামে, charge-এ চলে; প্ল্যাটফর্ম বন্ধ ইনস্টলে কিছুই করে না।
         */
        $limits = app(PlatformLimits::class);
        $from = CompanyContext::id() === null ? null : Company::query()->with('platformPlan')->find(CompanyContext::id());
        if ($from !== null) {
            $limits->assertRoom($from, 'companies', 'name_en', 1, $request->user());
        }

        $logo = $this->keepLogo($request, $companyCode);

        /*
         * ⛔ তৈরি আর মালিকের অধিকার এক লেনদেনে — সিস্টেম-অ্যাডমিন লাইন-ধরে নিরীক্ষা, ১৪ অক্টোবর ২০২৬ ([[FirstRun::open()]]-এর একই
         * নিয়ম)। ⓘ আগে কোম্পানি নিজের লেনদেনে কমিট হত, আর অধিকার দেওয়া চলত তার বাইরে: সেটা ভাঙলে কোম্পানি থাকত শাখা, বছর আর
         * নম্বর-সিরিজসহ, কিন্তু কোনো সদস্য বা সুপার অ্যাডমিন ছাড়া — আর [[WholeDatabaseAccess]] সব কোম্পানি গোনে বলে মালিক সাথে
         * সাথে কোম্পানি বানানো আর পুরো ব্যাকআপ হারাতেন, অ্যাপের ভেতর থেকে ফেরানোর পথ ছাড়া।
         */
        $company = DB::transaction(fn () => tap($provisioner->create(
            data: [
                'code' => $companyCode,
                'name_en' => $data['name_en'],
                'name_bn' => $data['name_bn'] ?? null,
                'legal_name' => $data['legal_name'] ?? null,
                'address_en' => $data['address_en'] ?? null,
                'address_bn' => $data['address_bn'] ?? null,
                'phone' => $data['phone'] ?? null,
                'email' => $data['email'] ?? null,
                'bin' => $data['bin'] ?? null,
                'tin' => $data['tin'] ?? null,
            ],
            branch: [
                'code' => $branchCode,
                'name_en' => $data['branch_name_en'],
                'name_bn' => $data['branch_name_bn'] ?? null,
                'is_default' => true,
            ],
            year: [
                'name' => $data['year_name'],
                'starts_on' => $data['year_starts_on'],
                'ends_on' => $data['year_ends_on'],
            ],
            /*
             * যিনি বানালেন, তিনি ঢুকতে পারবেন।
             *
             * এটা না করলে নতুন কোম্পানিটা তালিকায় দেখা যেত কিন্তু সুইচারে
             * আসত না — আর কেন আসছে না তার কোনো ব্যাখ্যাও পর্দায় থাকত না।
             */
        ), function (Company $created) use ($provisioner, $request, $logo, $from, $limits): void {
            $provisioner->grantAccess($created, $request->user());

            // ⓘ গ্রাহকের খোলা কোম্পানি তাঁর মূল কোম্পানির প্যাকেজে — প্ল্যাটফর্মের কর্মী খুললে নিজেই মূল (প্ল্যাটফর্ম আলাদা প্ল্যান দেয়)
            if ($from !== null && $limits->applies($from) && PlatformRole::of($request->user()) === null) {
                $created->forceFill(['platform_parent_id' => $limits->root($from)->id])->save();
            }

            if (($logo['logo_path'] ?? null) !== null) {
                $created->update($logo);
            }
        }));

        if ($from !== null) {
            $limits->noticeIfNear($from);
        }

        if ($customer !== null) {
            // ⓘ অডিট — কে, কোন প্যাকেজ থেকে, কোন কোম্পানি খুললেন (প্ল্যাটফর্মের খাতায়; কোম্পানির নিজের অডিট IsAudited আলাদা)
            PlatformEvent::write($request->user(), (int) $limits->root($customer)->id, 'company_opened', 'companies', null,
                $company->code.' #'.$company->id);

            // ⓘ কোম্পানির তালিকা প্ল্যাটফর্মের পাতা (গ্রাহকের ৪০৩) — তাই নিজের প্রোফাইলে ফেরা
            return redirect()
                ->route('system_admin.company.profile')
                ->with('saved', __('system_admin::message.company_created', ['name' => $company->name()]));
        }

        return redirect()
            ->route('system_admin.company.index')
            ->with('saved', __('system_admin::message.company_created', ['name' => $company->name()]));
    }

    /**
     * কোডটা সত্যিই বসেছে কি — না বসলে কারণসহ থামা।
     *
     * ── কেন বার্তাটা নামটা ফেরত বলে ──────────────────────────────────
     * "কোড দিতে হবে" পড়ে মানুষ ভাবেন ঘরটা বাধ্যতামূলক, অথচ পাশের
     * কোম্পানিটা কোড ছাড়াই খুলেছিল। **নিয়মটা ঘরের নয়, নামের** — তাই
     * বার্তায় নামটা দেখিয়ে বলা হয় কেন এই নামটা থেকে কোড বসল না।
     *
     * @throws ValidationException
     */
    private function assertCodeExists(string $code, string $field, string $name): void
    {
        if ($code !== '') {
            return;
        }

        throw ValidationException::withMessages([
            $field => __('system_admin::validation.code_needs_latin', ['name' => $name]),
        ]);
    }

    /**
     * ⛔⛔ এই কোম্পানিটা কি আদৌ আপনার — ২১ সেপ্টেম্বর ২০২৬।
     *
     * ── ⚠️ যা ভাঙা ছিল ──────────────────────────────────────────
     * `Company`-তে টেন্যান্ট স্কোপ নেই, আর সেটা ইচ্ছাকৃত (অন্য কোম্পানিতে
     * যেতে হলে আগে তাকে দেখতে পাওয়া লাগে)। ⛔ কিন্তু তার মানে রুট
     * বাইন্ডিং ইনস্টলের **যেকোনো** কোম্পানি ধরে আনত, আর একমাত্র পাহারা
     * ছিল `can:system_admin.company.manage` — যেটা **প্রতিটা কোম্পানির
     * নিজের super_admin ধরে রাখেন**।
     *
     * ⓘ ফল: ক কোম্পানির মালিক খ কোম্পানির নাম, বিআইএন, টিআইএন ও ঠিকানা
     * পড়তে ও বদলাতে পারতেন, ভিতরে শাখা বানাতে পারতেন, আর নিষ্ক্রিয়
     * করে খ-এর সব ব্যবহারকারীকে তালাবন্ধ করে দিতে পারতেন।
     *
     * ── কেন "চলতি কোম্পানি" নয়, "আপনার কোম্পানিগুলো" ──────────
     * ⓘ একজন মানুষ সত্যিই দুইটা কোম্পানি চালাতে পারেন, আর তখন অন্যটার
     * সেটিংস খোলার জন্য আগে সেখানে সুইচ করা অর্থহীন হত। ⚠️ তাই প্রশ্নটা
     * "এটা কি চলতি কোম্পানি" নয় — "এটা কি আপনারগুলোর একটা"।
     *
     * ⭐ আর সেই প্রশ্নটার উত্তর আগে থেকেই ছিল: [[User::canAccessCompany()]],
     * ঠিক যেটা কোম্পানি বদলানোর সময় মাপা হয়। দুই দরজায় দুই নিয়ম থাকলে
     * একদিন একটা শিথিল হত।
     *
     * ⚠️ ৪০৪, ৪০৩ নয় — যে কোম্পানিতে আপনার কিছু নেই, তার অস্তিত্ব আছে
     * কি না সেটাও আপনার জানার কথা নয়।
     */
    /**
     * ⛔ নতুন কোম্পানি খোলা আর কোম্পানি চালু/বন্ধ — কেবল গোটা ব্যবস্থার মালিক ([[WholeDatabaseAccess]]: প্রতিটা কোম্পানিতে
     * super_admin) — পুরো ERP অডিট, ৬ অক্টোবর ২০২৬ (SystemAdmin ⛔১)।
     *
     * ⓘ আগে company.manage-ই যথেষ্ট ছিল (শাখার মেনুও এই চাবিতে): খোলার মানুষ নতুন কোম্পানির super_admin হতেন, তারপর
     * বাকিগুলো বন্ধ করে "সব কোম্পানির মালিক" হয়ে পুরো ব্যাকআপ নামাতে পারতেন। ⭐ শাখার কাজ আগের চাবিতেই থাকে।
     */
    /**
     * ⭐ গ্রাহক নিজে কোম্পানি খোলেন, তাঁর প্যাকেজে গোনা — মালিক, ২০ ডিসেম্বর ২০২৬ (4fce8bae6); দরজা আটকে ছিল, CO-র হ্যাঁ ২৩ ডিসেম্বর।
     *
     * ⛔ শর্ত কড়া, সবগুলো একসাথে: প্ল্যাটফর্ম চালু · চলতি কোম্পানিতে সীমা খাটে ([[PlatformLimits::applies()]]) · মানুষটা **চলতি
     *   কোম্পানির** super_admin। সীমা গোনা আর block/charge store-এই ([[PlatformLimits::assertRoom()]]), নতুন কোম্পানি একই মূল
     *   কোম্পানির নিচে (`platform_parent_id` = [[PlatformLimits::root()]]) — অন্য গ্রাহকের প্যাকেজে কখনো নয়। বাকি সব ক্ষেত্রে
     *   [[mustOwnTheWholeSystem()]] আগের মতো।
     *
     * @return Company|null যে কোম্পানির প্যাকেজে খোলা হবে; null = এই পথ নয়
     */
    private function opensOnItsPackage(Request $request): ?Company
    {
        $user = $request->user();
        $from = CompanyContext::id() === null ? null : Company::query()->with('platformPlan')->find(CompanyContext::id());

        if ($user === null || $from === null || ! app(PlatformLimits::class)->applies($from)) {
            return null;
        }

        $isSuperAdminHere = DB::table('model_has_roles as mhr')
            ->join('roles as r', 'r.id', '=', 'mhr.role_id')
            ->where('mhr.model_type', User::class)
            ->where('mhr.model_id', $user->id)
            ->where('mhr.company_id', $from->id)
            ->where('r.name', PermissionSyncer::SUPER_ADMIN_ROLE)
            ->exists();

        return $isSuperAdminHere ? $from : null;
    }

    /** ⓘ নতুন কোম্পানির বোতাম — create()/store() যাকে ঢুকতে দেয়, কেবল তাঁর পর্দায় */
    private function mayOpenACompany(Request $request): bool
    {
        if (PlatformRole::enabled() && PlatformRole::of($request->user()) === null) {
            return $this->opensOnItsPackage($request) !== null;
        }

        return app(WholeDatabaseAccess::class)->allows($request->user());
    }

    private function mustOwnTheWholeSystem(Request $request, int $status = 403): void
    {
        abort_unless(app(WholeDatabaseAccess::class)->allows($request->user()), $status, __('system_admin::message.only_owner_companies'));
    }

    private function mustBeYourCompany(Request $request, Company $company): void
    {
        /*
         * ⛔ সদস্যপদ যথেষ্ট নয় — কোম্পানি চালানোর চাবি **ওই** কোম্পানিতে লাগে
         * (৩০ সেপ্টেম্বর ২০২৬)। আগে A-তে অ্যাডমিন আর B-তে সাধারণ সদস্য B-র নাম
         * বদলাতে, বন্ধ করতে, শাখা খুলতে পারতেন ([[User::canInCompany()]])।
         */
        abort_unless($request->user()?->canInCompany((int) $company->id, 'system_admin.company.manage'), 404);
    }

    /**
     * ⭐ নিজের কোম্পানির প্রোফাইল — মালিক, ১৭ ডিসেম্বর ২০২৬: "কোম্পানির নাম নিজে এডিট করার ব্যবস্থা … আমারটাই নাই কেন?"
     * ⓘ ভাড়ার ইনস্টলে (প্ল্যাটফর্ম চালু) "কোম্পানি" তালিকা প্ল্যাটফর্মে যায়, তাই কোম্পানির নিজের মানুষ নিজের নাম, লোগো, ঠিকানা,
     *   BIN/TIN বদলানোর পথ পেতেন না। Zoho/Odoo/D365-এর "Organisation profile"-এর মতো এই সারি সবসময় — চলতি কোম্পানির সম্পাদনার পাতা।
     *   ⛔ অন্য কোম্পানি নয় ([[mustBeYourCompany()]] সম্পাদনাতেই পাহারা দেয়); নতুন কোম্পানি খোলা, চালু/বন্ধ আগের মতোই কেবল মালিকের।
     */
    public function profile(Request $request): RedirectResponse
    {
        $id = CompanyContext::id();
        abort_if($id === null, 404);

        return redirect()->route('system_admin.company.edit', ['company' => $id]);
    }

    public function edit(Request $request, Company $company): View
    {
        $this->mustBeYourCompany($request, $company);

        return view('system_admin::company.form', [
            'menu' => $this->menu->forUser($request->user()),
            'company' => $company,
            'year' => null,
            'branches' => CompanyContext::forCompany(
                $company->id,
                fn () => Branch::query()->orderBy('code')->get(),
            ),
            // ⓘ টপ বারে কোম্পানির নাম — এই কোম্পানির বাছাই (সেটিং কোম্পানি ধরে, [[BarName]])
            'barName' => CompanyContext::forCompany($company->id, fn (): array => [
                'font' => (string) app(SettingsService::class)->get(BarName::FONT, ''),
                'colour' => (string) app(SettingsService::class)->get(BarName::COLOUR, ''),
                'branch' => (string) app(SettingsService::class)->get(BarName::BRANCH_COLOUR, ''),
            ]),
        ]);
    }

    public function update(Request $request, Company $company): RedirectResponse
    {
        $this->mustBeYourCompany($request, $company);

        $data = $request->validate([
            /*
             * ⭐ কোডটা বদলানো যায় — কিন্তু কেবল কাগজ বেরোনোর আগে পর্যন্ত।
             *
             * ⓘ আগে একদম আটকানো ছিল, আর কারণটা ন্যায্য: ছাপা কাগজে, রপ্তানি
             * করা ফাইলে আর ব্যাংকের বিবরণীতে কোডটা বসে যায়। ⛔ কিন্তু ঐ
             * কারণটা কেবল তখনই সত্যি যখন একটা নম্বরও ইস্যু হয়েছে — খালি
             * কোম্পানিতে নিয়মটা কেবল বিরক্তি। মালিক: *"code poriborton
             * hoyna keno?"* (২০ সেপ্টেম্বর ২০২৬)।
             *
             * ⚠️ শর্তটা [[Company::canChangeCode()]]-এ, আর সেটাই একমাত্র
             * জায়গা: পর্দা ঘরটা লুকায় ঐ উত্তর দেখে, আর এখানেও একই উত্তর।
             */
            'code' => [
                Rule::excludeIf(! $this->mayChangeCode($request, $company)),
                'required', 'string', 'max:16', 'alpha_dash',
                Rule::unique('companies', 'code')->ignore($company->id),
            ],

            /*
             * ⚠️ কাগজ বেরিয়ে যাওয়ার পরে কোড বদলাতে হলে পুরনো কোডটা হুবহু
             * লিখতে হয় — বছর খোলার মতোই। ⛔ শর্তটা না থাকলে একটা ভুল ক্লিকে
             * প্রতিষ্ঠানের পরিচয় বদলে যেত, আর ছাপা কাগজের সাথে আর মিলত না।
             */
            'code_confirm' => [
                Rule::requiredIf(fn () => $company->codeChangeNeedsSuperAdmin()
                    && filled($request->input('code'))
                    && strtoupper(trim(PhoneInput::posted($request, 'code'))) !== $company->code),
                'nullable', 'string',
            ],

            'name_en' => ['required', 'string', 'max:160'],
            'name_bn' => ['nullable', 'string', 'max:160'],
            'legal_name' => ['nullable', 'string', 'max:191'],
            'address_en' => ['nullable', 'string', 'max:500'],
            'address_bn' => ['nullable', 'string', 'max:500'],
            'phone' => ['nullable', 'string', 'max:32'],
            'email' => ['nullable', 'email', 'max:191'],
            'bin' => ['nullable', 'string', 'max:32'],
            'tin' => ['nullable', 'string', 'max:32'],

            /*
             * প্রতিষ্ঠানের লোগো — ৫ সেপ্টেম্বর ২০২৬।
             *
             * ── কী ছিল, আর কী ছিল না ────────────────────────────────
             * পড়ার দিকটা অনেক আগেই সম্পূর্ণ: `companies.logo_path`
             * কলাম, [[Company::logoUrl()]] পর্দার জন্য, আর
             * [[Company::logoData()]] ছাপার জন্য (base64, কারণ নামে
             * স্পেস থাকলে mPDF পথটা ভেঙে ফেলত)।
             *
             * ⛔ **কেবল ভরার কোনো উপায় ছিল না।** গোটা রিপোতে
             * `logo_path`-এ কিছু লেখা হত এমন একটাও জায়গা ছিল না —
             * ডেমো সিডার ছাড়া। অর্থাৎ যে গ্রাহক ABOS কিনতেন, তাঁর
             * প্রতিটা চালান-বিল ছাপা হত **লোগো ছাড়া**, আর সেটা বসানোর
             * কোনো পথও থাকত না।
             *
             * ⚠️ এটা বিক্রির পণ্যে ছোট ফাঁক নয় — প্রথম দিনেই ধরা পড়ে।
             *
             * ── কেন এখানে, `Attachment` ইঞ্জিনে নয় ──────────────────
             * ⓘ ঐ ইঞ্জিনটা **কাগজের সাথে জোড়া নথি**র জন্য (চালানের
             * ছবি, চুক্তিপত্র) — সেখানে চেকসাম, একাধিক ফাইল, ইতিহাস
             * সবই দরকার। লোগো তার কোনোটাই নয়: একটাই ফাইল, একটাই পথ,
             * আর সেটা কোম্পানির **পরিচয়ের অংশ**, তার কোনো নথি নয়।
             *
             * ⚠️ `svg` এতদিন ইচ্ছাকৃতভাবে বাদ ছিল: SVG-তে স্ক্রিপ্ট বসানো যায়,
             * আর ফাইলটা পরে সরাসরি ব্রাউজারে পরিবেশিত হয়।
             *
             * ⭐ ২১ অক্টোবর ২০২৬ থেকে SVG নেওয়া হয় — মালিক: লোগো এখন বারের
             * বাঁ কোণে, আর লোগো সাধারণত SVG-তেই আসে (যেকোনো মাপে ধারালো)।
             * ⛔ কাঁচা নয়: [[SafeSvg::clean()]] স্ক্রিপ্ট, `on…`, `javascript:`,
             * `<foreignObject>` ছেঁটে তবে রাখে; যা SVG হিসেবে পড়াই যায় না তা
             * ফেরত যায়। সীমা ১ MB (মালিকের মাপ) — SVG ইঞ্জিনে ছোট হয় না।
             */
            // ⓘ ছবি (PNG/JPG/WebP) ১২ MB — ইঞ্জিন নিজেই নামিয়ে আনে বলে দরজাটা আর সরু রাখার
            // দরকার নেই; সীমাটা কেবল অস্বাভাবিক ফাইল ঠেকাতে। ⓘ SVG কি না, নামের শেষাংশ দেখে — MIME-এ
            // SVG কখনো text/xml, কখনো text/plain আসে; আসল যাচাই পরে, ভেতরটা পড়ে।
            'logo' => $this->logoRules($request),

            /*
             * লোগো সরানোর ঘর — আলাদা, কারণ "নতুন ফাইল দিইনি" আর
             * "লোগোটা তুলে দাও" এক কথা নয়। ⛔ এক করলে প্রতিবার সেভ
             * করলেই লোগো মুছে যেত।
             */
            'remove_logo' => ['nullable', 'boolean'],
        ], $this->logoMessages($request));

        $logo = $this->keepLogo($request, $company->code);

        unset($data['logo'], $data['remove_logo']);

        /* ⓘ কোডটা সবসময় বড় হাতের — তালিকা, ছাপা কাগজ আর রপ্তানিতে একরকম দেখায় */
        if (isset($data['code'])) {
            $data['code'] = strtoupper(trim($data['code']));

            if ($data['code'] !== $company->code && $company->codeChangeNeedsSuperAdmin()
                && trim(PhoneInput::posted($request, 'code_confirm')) !== $company->code) {
                return back()->withInput()->withErrors([
                    'code_confirm' => __('system_admin::message.code_confirm_old', ['code' => $company->code]),
                ]);
            }
        }

        unset($data['code_confirm']);

        $company->update([...$data, ...$logo]);

        // ⛔ সেভের পরে একই প্রোফাইলে ফেরা — সব কোম্পানির তালিকা দোকানের মালিকের নয় (প্ল্যাটফর্মের), সেখানে পাঠালে সেভ হয়েও 403 দেখাত
        //   (MRG, ২০ ডিসেম্বর ২০২৬: "কোম্পানির প্রোফাইল আপডেট করতে গিয়ে চাপ দেওয়ার পরে 403")
        return redirect()
            ->route('system_admin.company.edit', ['company' => $company->id])
            ->with('saved', __('system_admin::message.company_updated'));
    }

    /**
     * লোগোর ফাইলটা রাখা — বা তুলে দেওয়া।
     *
     * ── ⚠️ পুরনো ফাইলটা মোছা হয় না, ইচ্ছাকৃতভাবে ────────────────────
     * নতুন লোগো বসালে পুরনোটা ডিস্কে থেকে যায়। প্রথম ঝোঁক হয় ওটা মুছে
     * ফেলার — জায়গা বাঁচে। ⛔ কিন্তু [[IsAudited]] `logo_path`-এর
     * আগের ও পরের মান রাখে, আর ফাইলটা মুছে ফেললে ঐ অডিট সারিটা এমন
     * একটা পথের দিকে দেখাত যেখানে কিছুই নেই।
     *
     * ⓘ "গত বছরের চালানে কোন লোগো ছিল" — এই প্রশ্নটা বিরল, কিন্তু
     * যেদিন ওঠে সেদিন উত্তরটা না থাকলে আর কোনোদিন পাওয়া যায় না। একটা
     * PNG-র দাম তার চেয়ে কম।
     *
     * ── নামটা কেন নতুন করে বানানো হয় ────────────────────────────────
     * ব্যবহারকারীর ফাইলের নাম যা-ই হোক (`লোগো (১).png`, `Trade
     * Depot.png`), সংরক্ষিত নামটা কোম্পানির কোড + সময় + এক্সটেনশন।
     * ⚠️ পুরনো একটা বাগ ঠিক এখানেই ছিল: নামে স্পেস থাকায় mPDF পথটা
     * মাঝপথে কেটে ফেলত ([[Company::logoData()]] দেখুন)। নাম নিজে
     * বানালে ঐ শ্রেণির ভুল আর জন্মায়ই না।
     *
     * @return array<string, string|null>
     */
    private function keepLogo(Request $request, string $code): array
    {
        if ($request->boolean('remove_logo')) {
            return ['logo_path' => null];
        }

        $file = $request->file('logo');

        if ($file === null) {
            return [];
        }

        /* ⭐ SVG — স্ক্রিপ্ট ছেঁটে, তবেই রাখা; পড়া না গেলে পুরনো লোগো অক্ষত রেখে ফেরত */
        if ($this->sentAnSvg($request)) {
            $clean = SafeSvg::clean((string) file_get_contents((string) $file->getRealPath()));

            if ($clean === null) {
                throw ValidationException::withMessages(['logo' => __('validation.image', ['attribute' => 'logo'])]);
            }

            $path = 'logos/'.$code.'-'.now()->format('Ymd-His').'.svg';
            Storage::disk('public')->put($path, $clean);

            return ['logo_path' => $path];
        }

        /*
         * ⭐ ১৪ সেপ্টেম্বর ২০২৬: এখানে আগে কাঁচা ফাইলটাই বসত।
         *
         * ⓘ মালিকের কথা ছিল *"যেকোনো ফটো আপলোডের সময়"* — লোগোও একটা ফটো
         * আপলোড। ⚠️ আর এই একটা ফাইলের ওজন সবচেয়ে বেশি ছড়ায়, কারণ ওটা
         * **প্রতিটা ছাপা কাগজে** base64 হয়ে যায়।
         *
         * ⛔ ব্যর্থ হলে ফেরত — fail-closed (fe, ২২ অক্টোবর ২০২৬)। আগে কাঁচা ফাইলটাই বসত ("লোগো না থাকার চেয়ে ভালো"), কিন্তু
         * ইঞ্জিন যে ফাইল পড়তে পারে না সেটা যে ছবি, কেউ প্রমাণ করেনি — PNG/HTML-মেশানো ফাইল একটা জানা আক্রমণের পথ, আর ভাঙা
         * ফাইলটা প্রতিটা ছাপা কাগজে বসত। ⓘ পুরনো লোগো অক্ষত থাকে।
         */
        $source = $file->getRealPath();

        if ($source !== false) {
            try {
                $mark = (new ImageEngine)->mark($source);

                $name = $code.'-'.now()->format('Ymd-His').'.'.$mark['extension'];
                $path = 'logos/'.$name;

                Storage::disk('public')->put($path, $mark['bytes']);

                return ['logo_path' => $path];
            } catch (\Throwable) {
                // নিচে — ফেরত।
            }
        }

        throw ValidationException::withMessages([
            'logo' => __('core.image.logo_unreadable'),
        ]);
    }

    /**
     * লোগোর দরজার নিয়ম — তৈরি আর সম্পাদনা দুই পর্দাতেই একটাই (⛔ ২১ অক্টোবর ২০২৬ পর্যন্ত তৈরির পর্দা লোগোটা নিতই না)।
     * ⓘ SVG ১ MB (ইঞ্জিনে ছোট হয় না); ছবি সার্ভার যতটা নিতে পারে — বড়জোর ১২ MB ([[UploadLimit::pictureBytes()]]; ইঞ্জিন নামিয়ে
     * ৫০০KB-র নিচে রাখে)। ⛔ আগে "১২ MB" হাতে লেখা ছিল, অথচ লাইভের post_max_size ৮ MB — মাঝের ফাইল কোনোদিন দরজায় পৌঁছাত না।
     *
     * @return list<string>
     */
    private function logoRules(Request $request): array
    {
        return $this->sentAnSvg($request)
            ? ['nullable', 'file', 'max:'.UploadLimit::kilobytes(UploadLimit::svgBytes())]
            : ['nullable', 'image', 'mimes:png,jpg,jpeg,webp', 'max:'.UploadLimit::kilobytes(UploadLimit::pictureBytes())];
    }

    /**
     * ⭐ বড় ফাইলের বাংলা বার্তা — ঘরের পাশের "সর্বোচ্চ X MB"-এর একই সংখ্যা (fe, ২১ অক্টোবর ২০২৬)।
     * ⓘ `uploaded` — PHP নিজেই ফাইলটা ফেলে দিলে (upload_max_filesize) Laravel এটাই বলে; বার্তা একই।
     *
     * @return array<string, string>
     */
    private function logoMessages(Request $request): array
    {
        $tooBig = __('system_admin::message.logo_too_big', [
            'mb' => UploadLimit::megabytes($this->sentAnSvg($request) ? UploadLimit::svgBytes() : UploadLimit::pictureBytes()),
        ]);

        return ['logo.max' => $tooBig, 'logo.uploaded' => $tooBig];
    }

    /** ⓘ পাঠানো লোগোটা SVG কি না — নামের শেষাংশ ধরে (MIME-এ SVG নানা নামে আসে); ভেতরটা যাচাই করে [[SafeSvg::clean()]] */
    private function sentAnSvg(Request $request): bool
    {
        $file = $request->file('logo');

        return $file !== null && ! is_array($file) && strtolower($file->getClientOriginalExtension()) === 'svg';
    }

    /** নতুন শাখা — চলতি নয়, যে কোম্পানির পাতা খোলা আছে তার। */
    /**
     * ⭐ টপ বারে কোম্পানির নাম — ফন্ট আর রং, এই কোম্পানির সেটিং ([[BarName]]; মালিক, ২০ ডিসেম্বর ২০২৬)। খালি = রূপের নিজের।
     * ⓘ কেবল তালিকার ফন্ট আর #rrggbb বা ধাতব নামের রং — CSS-এ বাইরের লেখা ঢোকে না।
     */
    public function barName(Request $request, Company $company): RedirectResponse
    {
        $this->mustBeYourCompany($request, $company);

        $data = $request->validate([
            'bar_name_font' => ['nullable', 'string', Rule::in(BarName::fontOptions())],
            // ⓘ #rrggbb বা ধাতব নাম ('metal:gold') — [[BarName::validColour()]]
            'bar_name_colour' => ['nullable', 'string', 'max:20', function (string $attribute, mixed $value, \Closure $fail): void {
                if (! BarName::validColour((string) $value)) {
                    $fail(__('system_admin::bar_name.bad_colour'));
                }
            }],
            // ⭐ শাখার পিলের রং — কেবল #rrggbb, খালি = সাদা (মালিক, ২০ ডিসেম্বর ২০২৬)
            'bar_branch_colour' => ['nullable', 'string', 'regex:/^#[0-9a-fA-F]{6}$/'],
        ], ['bar_branch_colour.regex' => __('system_admin::bar_name.bad_colour')]);

        CompanyContext::forCompany((int) $company->id, function () use ($data): void {
            $settings = app(SettingsService::class);
            $settings->set(BarName::FONT, (string) ($data['bar_name_font'] ?? ''));
            $settings->set(BarName::COLOUR, BarName::cleanColour((string) ($data['bar_name_colour'] ?? '')));
            $settings->set(BarName::BRANCH_COLOUR, BarName::branchColour((string) ($data['bar_branch_colour'] ?? '')));
        });

        return redirect()->route('system_admin.company.edit', ['company' => $company->id])
            ->withFragment('bar-name')->with('saved', __('system_admin::bar_name.saved'));
    }

    public function storeBranch(Request $request, Company $company): RedirectResponse
    {
        $this->mustBeYourCompany($request, $company);

        /*
         * ⓘ নিয়মগুলো এখন [[BranchDesk]]-এ — "শাখা" মেনুর পাতাও একই সেবা ডাকে
         * (২৭ সেপ্টেম্বর ২০২৬)। ⚠️ নকল কোড আগে `abort(422)`-এ একটা খালি ভুলের
         * পাতা দিত; এখন ঘরের পাশে বার্তা।
         */
        app(BranchDesk::class)->open($company, $request->validate(BranchDesk::RULES));

        return back()->with('saved', __('system_admin::message.branch_created'));
    }

    /**
     * নিষ্ক্রিয় করা — মোছা নয়।
     *
     * চলতি কোম্পানিটা নিষ্ক্রিয় করা যায় না: করলে ব্যবহারকারী ঠিক ওই
     * মুহূর্তে এমন একটা কোম্পানিতে বসে থাকতেন যেটা আর নেই, আর পরের
     * ক্লিকেই সব পর্দা ভাঙত।
     */
    public function toggle(Request $request, Company $company): RedirectResponse
    {
        // ⓘ বন্ধ কোম্পানিতে আর ঢোকা যায় না ([[User::canAccessCompany()]]), তাই "নিজের কোম্পানি" যাচাই নয় — মালিকের যাচাই;
        // অন্যের কোম্পানি আগের মতোই অদৃশ্য (৪০৪)
        $this->mustOwnTheWholeSystem($request, 404);

        if ($company->id === CompanyContext::id() && $company->is_active) {
            return back()->withErrors([
                'is_active' => __('system_admin::message.cannot_disable_current'),
            ]);
        }

        /*
         * ⛔ শেষ সচল কোম্পানিটা নিষ্ক্রিয় করা যায় না — ২২ সেপ্টেম্বর ২০২৬।
         *
         * ── ⚠️ কেন উপরের পাহারাটা যথেষ্ট নয় ─────────────────────────
         * ওটা কেবল **চলতি** কোম্পানিকে বাঁচায়। ⓘ কিন্তু কেউ A-তে
         * দাঁড়িয়ে B নিষ্ক্রিয় করতে পারেন, তারপর B-তে গিয়ে A — আর
         * দুই ধাপে দুইটাই বন্ধ।
         *
         * ⛔ তখন **কেউ কোথাও ঢুকতে পারতেন না**: [[ResolveCompanyContext]]
         * কোনো সচল কোম্পানি না পেলে প্রসঙ্গ খালি রাখে, আর প্রতিটা
         * পর্দা ফাঁকা। ⚠️ ফেরার একমাত্র পথ তখন ডাটাবেজ — অর্থাৎ
         * একটা ক্লিকে নিজেকে বাইরে তালাবদ্ধ করে ফেলা।
         *
         * ⓘ পাহারাটা এখানে, পর্দায় নয়: বোতামটা লুকিয়ে রাখলে ঠিকানা
         * দিয়ে পাঠালে কাজটা তবু হত — আজ রাতেই শাখার মডিউলে ঠিক ঐ
         * ভুলটা ধরা পড়েছে (সুইচ ছিল আড়াল, বাধা নয়)।
         */
        if ($company->is_active && Company::query()->where('is_active', true)->count() <= 1) {
            return back()->withErrors([
                'is_active' => __('system_admin::message.cannot_disable_last_company'),
            ]);
        }

        $company->update(['is_active' => ! $company->is_active]);

        return back()->with('saved', $company->is_active
            ? __('system_admin::message.company_enabled')
            : __('system_admin::message.company_disabled'));
    }

    /**
     * এই অনুরোধে কোডটা বদলানো যাবে কি না।
     *
     * ⓘ দুইটা পথ: কোম্পানিতে এখনো কিছু ঘটেনি (তখন যে কেউ), অথবা
     * সুপার অ্যাডমিন — আর তখন পুরনো কোডটা হুবহু লিখে নিশ্চিত করতে হয়।
     */
    private function mayChangeCode(Request $request, Company $company): bool
    {
        // ⛔ ভাড়ার ইনস্টলে কোড প্ল্যাটফর্মের — ঠিকানা-বাঁধা (ABOS_HOST_COMPANIES=mgc…=MRG) কোড ধরেই চলে; কোম্পানির নিজের মানুষ বদলালে ঢোকাই বন্ধ হত
        if (PlatformRole::enabled() && PlatformRole::of($request->user()) === null) {
            return false;
        }

        if ($company->canChangeCode()) {
            return true;
        }

        /*
         * ⛔ সুপার অ্যাডমিন **এই** কোম্পানির — হেডারের চলতি কোম্পানির নয় (সিস্টেম-অ্যাডমিন লাইন-ধরে নিরীক্ষা, ১৪ অক্টোবর ২০২৬)।
         * ⓘ `roles` ভূমিকা পড়ে চলতি কোম্পানির দল থেকে; ক-তে সুপার অ্যাডমিন আর খ-তে কেবল ম্যানেজার মানুষটা খ-এর ছাপা-হয়ে-যাওয়া
         * কোড বদলে দিতে পারতেন, আর খ-এর আসল মালিক ক-তে দাঁড়িয়ে থাকলে আটকাতেন।
         */
        $user = $request->user();

        return $user !== null && DB::table('model_has_roles as mhr')
            ->join('roles as r', 'r.id', '=', 'mhr.role_id')
            ->where('mhr.model_type', $user->getMorphClass())
            ->where('mhr.model_id', $user->getKey())
            ->where('mhr.company_id', $company->id)
            ->where('r.name', PermissionSyncer::SUPER_ADMIN_ROLE)
            ->exists();
    }
}
