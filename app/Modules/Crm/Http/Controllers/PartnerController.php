<?php

declare(strict_types=1);

namespace App\Modules\Crm\Http\Controllers;

use App\Core\ListFilter\Columns;
use App\Core\ListFilter\ListSort;
use App\Core\ListFilter\Panel;
use App\Core\ListFilter\Standard;
use App\Core\Services\MenuBuilder;
use App\Core\Support\CompanyContext;
use App\Core\Support\PerPage;
use App\Core\Support\PhoneInput;
use App\Http\Controllers\Controller;
use App\Models\Branch;
use App\Models\User;
use App\Modules\Crm\Models\DealRegistration;
use App\Modules\Crm\Models\Partner;
use App\Modules\Crm\Services\FieldGuard;
use App\Modules\Crm\Services\PartnerDesk;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use LogicException;

/**
 * ⭐ CRM তৃতীয় ফাঁক ২০ — কর্মীর দিক: পার্টনার আমন্ত্রণ, নতুন লিংক, চালু-বন্ধ; রেজিস্ট্রেশন অনুমোদন বা ফেরত (crm.partners.manage)।
 *
 * ⓘ লিংকের চাবি দেখানো হয় একবারই, ঠিক তৈরির পরে — ডাটাবেজে কেবল sha256। হারালে "নতুন লিংক"; আগেরটা তখনই বাতিল।
 * ⓘ শাখার দেয়াল: পার্টনার আর রেজিস্ট্রেশন দুটোই শাখা ধরে ([[ScopedToUserBranch]]); অন্য শাখার সারি ৪০৪।
 */
class PartnerController extends Controller implements HasMiddleware
{
    public function __construct(
        private readonly MenuBuilder $menu,
        private readonly PartnerDesk $desk,
    ) {}

    public static function middleware(): array
    {
        return [new Middleware('can:crm.partners.manage')];
    }

    public function index(Request $request): View
    {
        $base = Partner::query()->where('company_id', CompanyContext::id())->inViewedBranch();
        // ⭐ ABOS-এর তালিকার ছাঁচ (CO ২০ ডিসেম্বর ২০২৬) — খোঁজা (নাম), চালু/বন্ধ প্যানেলে (গোনাসহ), সাজানো, পাতা
        $list = fn () => (clone $base)->when(trim(PhoneInput::text($request, 'q')) !== '',
            fn ($q) => $q->where(fn ($w) => $w->where('name', 'like', '%'.addcslashes(trim(PhoneInput::text($request, 'q')), '%_\\').'%')->orWhere('contact_name', 'like', '%'.addcslashes(trim(PhoneInput::text($request, 'q')), '%_\\').'%')));
        $filters = Columns::set([
            Columns::is('active', __('crm::partners.state'), 'is_active', ['1' => __('crm::page.state.on'), '0' => __('crm::page.state.off')]),
        ]);
        $query = $list()->with(['branch', 'owner'])->withCount(['registrations as pending_count' => fn ($q) => $q->where('status', DealRegistration::PENDING)]);
        $filters = $filters->plus(Standard::facets($list(), dates: 'created_at', branch: 'branch_id', by: 'created_by'));
        $filters->apply($query, $request);

        return view('crm::partners.index', [
            'menu' => $this->menu->forUser($request->user()),
            'filters' => Panel::of($filters, $list, $request),
            'rows' => ListSort::apply($query, $request, ['name_az' => ['name', 'asc'], 'name_za' => ['name', 'desc'], 'newest' => ['id', 'desc']])
                ->paginate(PerPage::of())->withQueryString(),
            'totals' => ['all' => (clone $base)->count(), 'on' => (clone $base)->where('is_active', true)->count()],
            'branches' => $this->branches(),
            'people' => $this->people(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'contact_name' => ['nullable', 'string', 'max:150'],
            'email' => ['required', 'email', 'max:190', Rule::unique('crm_partners', 'email')->where('company_id', CompanyContext::id())],
            'phone' => ['nullable', 'string', 'max:32'],
            'branch_id' => ['required', 'integer', Rule::in(array_keys($this->branches()))],
            'owner_user_id' => ['required', 'integer', Rule::in(array_keys($this->people()))],
        ]);
        [$partner, $door] = $this->desk->invite($data, $request->user());

        return redirect()->route('crm.partners.index')->with('saved', __('crm::partners.invited', ['name' => $partner->name]))
            ->with('door_link', route('crm.partner.door', $door));
    }

    public function door(int $partner): RedirectResponse
    {
        $row = $this->find($partner);
        $door = $this->desk->newDoor($row);

        return redirect()->route('crm.partners.index')->with('saved', __('crm::partners.new_door_made', ['name' => $row->name]))
            ->with('door_link', route('crm.partner.door', $door));
    }

    public function toggle(int $partner): RedirectResponse
    {
        $row = $this->find($partner);
        $row->forceFill(['is_active' => ! $row->is_active])->save();

        return back()->with('saved', __($row->is_active ? 'crm::partners.turned_on' : 'crm::partners.turned_off'));
    }

    public function registrations(Request $request): View
    {
        $status = in_array($request->query('status'), DealRegistration::STATUSES, true) ? PhoneInput::text($request, 'status') : null;
        // ⭐ ABOS-এর তালিকার ছাঁচ (CO ২০ ডিসেম্বর ২০২৬) — অবস্থা এখন প্যানেলে (?status= আগের মতোই, গোনাসহ), খোঁজা (প্রার্থী), সাজানো
        $all = fn () => DealRegistration::query()->where('company_id', CompanyContext::id())->inViewedBranch()
            ->when(trim(PhoneInput::text($request, 'q')) !== '', fn ($q) => $q->where('prospect', 'like', '%'.addcslashes(trim(PhoneInput::text($request, 'q')), '%_\\').'%'));
        $filters = Columns::set([
            Columns::is('status', __('crm::partners.state'), 'status',
                collect(DealRegistration::STATUSES)->mapWithKeys(fn ($s) => [$s => __('crm::partners.status.'.$s)])->all()),
        ]);
        $base = $all();
        $filters = $filters->plus(Standard::facets($all(), dates: 'created_at', branch: 'branch_id'));
        $filters->apply($base, $request);

        return view('crm::partners.registrations', [
            'menu' => $this->menu->forUser($request->user()),
            'filters' => Panel::of($filters, $all, $request),
            'rows' => ListSort::apply((clone $base)->with(['partner', 'branch', 'decider']), $request, ['newest' => ['id', 'desc'], 'oldest' => ['id', 'asc'], 'amount_high' => ['expected_value', 'desc']])
                ->paginate(PerPage::of())->withQueryString(),
            'totals' => [
                'count' => (clone $base)->count(),
                /* ⛔ ঘরের পাহারা (চতুর্থ ফাঁক ২৬) — সারিতে ঢাকা অঙ্ক যোগফলে ফাঁস হত (রিভিউ abos-64) */
                'value' => app(FieldGuard::class)->money((string) ((clone $base)->selectRaw('COALESCE(SUM(expected_value), 0) as s')->value('s')), $request->user()),
            ],
            'status' => $status,
        ]);
    }

    public function approve(Request $request, int $registration): RedirectResponse
    {
        $row = $this->registration($registration);
        $data = $request->validate(['note' => ['nullable', 'string', 'max:300']]);
        try {
            $this->desk->approve($row, $request->user(), $data['note'] ?? null);
        } catch (LogicException $e) {
            throw ValidationException::withMessages(['note' => __($e->getMessage() === 'protected' ? 'crm::partners.someone_protected' : 'crm::partners.already_decided')]);
        }

        return back()->with('saved', __('crm::partners.approved_done'));
    }

    public function reject(Request $request, int $registration): RedirectResponse
    {
        $row = $this->registration($registration);
        $data = $request->validate(['note' => ['required', 'string', 'max:300']]);
        try {
            $this->desk->reject($row, $request->user(), $data['note']);
        } catch (LogicException) {
            throw ValidationException::withMessages(['note' => __('crm::partners.already_decided')]);
        }

        return back()->with('saved', __('crm::partners.rejected_done'));
    }

    private function find(int $id): Partner
    {
        return Partner::query()->where('company_id', CompanyContext::id())->inViewedBranch()->findOrFail($id);
    }

    private function registration(int $id): DealRegistration
    {
        return DealRegistration::query()->where('company_id', CompanyContext::id())->inViewedBranch()->findOrFail($id);
    }

    /** @return array<int, string> */
    private function branches(): array
    {
        return Branch::query()->where('company_id', CompanyContext::id())->ordered()->get()
            ->mapWithKeys(fn (Branch $b) => [(int) $b->id => $b->name()])->all();
    }

    /** @return array<int, string> কোম্পানির চালু কর্মী — পার্টনারের দেখভাল আর লিডের মালিক */
    private function people(): array
    {
        return User::query()->whereHas('companies', fn ($q) => $q->whereKey(CompanyContext::id()))->where('is_active', true)
            ->orderBy('name')->pluck('name', 'id')->mapWithKeys(fn ($n, $id) => [(int) $id => (string) $n])->all();
    }
}
