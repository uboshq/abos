<?php

declare(strict_types=1);

namespace App\Modules\SystemAdmin\Http\Controllers;

use App\Core\ListFilter\ListSort;
use App\Core\ListFilter\Standard;
use App\Core\Services\DataScope;
use App\Core\Services\MenuBuilder;
use App\Core\Support\CompanyContext;
use App\Core\Support\PerPage;
use App\Core\Support\PhoneInput;
use App\Http\Controllers\Controller;
use App\Models\Branch;
use App\Models\Company;
use App\Models\UserDataScope;
use App\Modules\SystemAdmin\Services\BranchDesk;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * শাখার নিজের পাতা — "সিস্টেম প্রশাসন → শাখা" (মালিকের নির্দেশ, ২৭ সেপ্টেম্বর ২০২৬)।
 *
 * ── ⭐ চাবি নতুন নয় ───────────────────────────────────────────────────
 * ⓘ `system_admin.company.manage` — কোম্পানির পাতার একই চাবি, কারণ শাখা খোলা
 * এতদিন ঐ পাতাতেই হত। ⚠️ নতুন চাবি হলে লাইভের চলতি ভূমিকায় হাতে বসাতে হত
 * (ছাঁচ পুরনো ভূমিকা চওড়া করে না), আর সেই দিন পর্যন্ত মালিক নিজেই মেনুটা
 * দেখতেন না।
 *
 * ── ⛔ কেবল **আপনার** কোম্পানিগুলোর শাখা ────────────────────────────────
 * ⓘ বহু-কোম্পানির ইনস্টলে প্রতিটা কোম্পানির নিজের super_admin এই চাবি ধরে
 * রাখেন ([[CompanyController::index()]]-এর ২১ সেপ্টেম্বরের শিক্ষা)। তাই তালিকা
 * আর প্রতিটা দরজা [[User::canAccessCompany()]] দিয়ে বাঁধা; অন্য কোম্পানির
 * শাখা ৪০৪।
 */
final class BranchController extends Controller implements HasMiddleware
{
    public function __construct(
        private readonly MenuBuilder $menu,
        private readonly BranchDesk $desk,
    ) {}

    /** ⓘ দরজার চাবি — চলতি কোম্পানিতে দরজায়, আর প্রতিটা কোম্পানিতে আলাদা করে [[yourBranch()]]-এ */
    private const KEY = 'system_admin.company.manage';

    public static function middleware(): array
    {
        return [new Middleware('can:'.self::KEY)];
    }

    public function index(Request $request): View
    {
        $mine = $this->myCompanyIds($request);
        $companyId = (int) $request->query('company');
        $q = trim(PhoneInput::text($request, 'q'));

        $rows = Branch::query()
            /* ⓘ সব কোম্পানির শাখা একসাথে — তাই গ্লোবাল স্কোপ সরিয়ে, নিজের কোম্পানিগুলো দিয়ে বাঁধা */
            ->withoutGlobalScopes()
            ->whereNull('deleted_at') // ⚠️ withoutGlobalScopes() soft-delete-এর ছাঁকনিও সরায়
            ->with(['company' => fn ($c) => $c->withoutGlobalScopes()])
            ->whereIn('company_id', $mine)
            ->when($companyId > 0, fn ($b) => $b->where('company_id', $companyId))
            ->ofTypes(Branch::typesFrom($request->query('type')))
            ->when($q !== '', function ($b) use ($q) {
                $like = '%'.str_replace(['%', '_'], ['\%', '\_'], $q).'%';
                $b->where(fn ($w) => $w->where('code', 'like', $like)
                    ->orWhere('name_en', 'like', $like)
                    ->orWhere('name_bn', 'like', $like));
            })
            // ⭐ পুরো বারের সাজানো ([[ListSort]], ২৭ নভেম্বর ২০২৬) — প্রথমটা আগের ক্রম
            ->tap(fn ($q) => ListSort::apply($q, $request, ['code' => [['company_id', 'asc'], ['is_default', 'desc'], ['code', 'asc']], 'name_az' => ['name_en', 'asc'], 'name_za' => ['name_en', 'desc'], 'newest' => ['id', 'desc']]))
            ->tap(Standard::on(dates: 'created_at', active: 'is_active'))
            ->paginate(PerPage::of())
            ->withQueryString();

        return view('system_admin::branch.index', [
            'menu' => $this->menu->forUser($request->user()),
            'rows' => $rows,
            'companies' => $this->myCompanies($request),
        ]);
    }

    public function create(Request $request): View
    {
        return view('system_admin::branch.form', [
            'menu' => $this->menu->forUser($request->user()),
            'branch' => new Branch,
            'companies' => $this->myCompanies($request),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'company_id' => ['required', 'integer', Rule::in($this->myCompanyIds($request))],
            ...BranchDesk::RULES,
        ]);

        $company = Company::query()->findOrFail((int) $data['company_id']);
        unset($data['company_id']);

        $this->desk->open($company, $data);

        return redirect()->route('system_admin.branch.index', ['company' => $company->id])
            ->with('saved', __('system_admin::message.branch_created'));
    }

    public function edit(Request $request, int $branch): View
    {
        return view('system_admin::branch.form', [
            'menu' => $this->menu->forUser($request->user()),
            'branch' => $this->yourBranch($request, $branch),
            'companies' => $this->myCompanies($request),
        ]);
    }

    public function update(Request $request, int $branch): RedirectResponse
    {
        $row = $this->yourBranch($request, $branch);
        $data = $request->validate(BranchDesk::RULES);

        $this->desk->update($row, $data);

        return redirect()->route('system_admin.branch.index', ['company' => $row->company_id])
            ->with('saved', __('system_admin::message.branch_updated'));
    }

    public function toggle(Request $request, int $branch): RedirectResponse
    {
        $row = $this->desk->toggle($this->yourBranch($request, $branch));

        return back()->with('saved', $row->is_active
            ? __('system_admin::message.branch_enabled')
            : __('system_admin::message.branch_disabled'));
    }

    /** ⭐ মুছে ফেলা — নিয়ম [[BranchDesk::remove()]]-এ; ব্যবহৃত শাখা হলে "নিষ্ক্রিয় করুন" বার্তা */
    public function destroy(Request $request, int $branch): RedirectResponse
    {
        $this->desk->remove($this->yourBranch($request, $branch));

        return back()->with('saved', __('system_admin::message.branch_deleted'));
    }

    /**
     * ⛔ শাখাটা আপনার কোনো কোম্পানির — নাহলে ৪০৪, ৪০৩ নয়।
     *
     * ⓘ ৪০৩ বললে অন্যের শাখার অস্তিত্ব ফাঁস হত; ৪০৪ কিছুই বলে না।
     */
    private function yourBranch(Request $request, int $id): Branch
    {
        $branch = Branch::query()->withoutGlobalScopes()->whereNull('deleted_at')->findOrFail($id);

        /*
         * ⛔ সদস্যপদ যথেষ্ট নয় — চাবিটা **ওই** কোম্পানিতে লাগে (৩০ সেপ্টেম্বর ২০২৬)।
         * আগে A-র চাবিতে B-র শাখা বদলানো যেত ([[User::canInCompany()]])।
         */
        abort_unless($request->user()?->canInCompany((int) $branch->company_id, self::KEY), 404);

        /*
         * ⛔ আর শাখাটা মানুষটার শাখা-নাগালে — সিস্টেম-অ্যাডমিন লাইন-ধরে নিরীক্ষা, ১৪ অক্টোবর ২০২৬। ⓘ চাবিটা কোম্পানির, তাই আগে
         * শাখা X-এ সীমিত প্রশাসক শাখা Y-এর নাম বদলাতে, বন্ধ করতে বা মুছতে পারতেন — মালিকের "প্রতিটা শাখা পুরোপুরি আলাদা"
         * (১ অক্টোবর ২০২৬) ঠিক এখানে ফাঁকা। নাগাল পড়া হয় ঐ শাখার কোম্পানিতে দাঁড়িয়ে; সীমাহীন মানুষ আগের মতোই।
         */
        $reach = CompanyContext::forCompany((int) $branch->company_id,
            fn () => app(DataScope::class)->idsFor($request->user(), UserDataScope::BRANCH));

        abort_if($reach !== null && ! in_array((int) $branch->id, $reach, true), 404);

        return $branch;
    }

    /**
     * যে কোম্পানিগুলোয় আপনি শাখা চালাতে পারেন — সদস্যপদ **আর** সেখানে চাবি।
     *
     * @return list<int>
     */
    private function myCompanyIds(Request $request): array
    {
        $user = $request->user();

        if ($user === null) {
            return [];
        }

        return $user->companies()->pluck('companies.id')
            ->map(fn ($id) => (int) $id)
            ->filter(fn (int $id) => $user->canInCompany($id, self::KEY))
            ->values()
            ->all();
    }

    private function myCompanies(Request $request)
    {
        return Company::query()->whereIn('id', $this->myCompanyIds($request))->orderBy('name_en')->get();
    }
}
