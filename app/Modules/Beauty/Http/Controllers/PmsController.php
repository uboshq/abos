<?php

declare(strict_types=1);

namespace App\Modules\Beauty\Http\Controllers;

use App\Core\ListFilter\Facets;
use App\Core\ListFilter\Standard;
use App\Core\Security\PublicAddress;
use App\Core\Services\DataScope;
use App\Core\Services\MenuBuilder;
use App\Core\Support\CompanyContext;
use App\Core\Support\PerPage;
use App\Http\Controllers\Controller;
use App\Models\Branch;
use App\Models\UserDataScope;
use App\Modules\Beauty\Imports\ImportCells;
use App\Modules\Beauty\Models\PmsLink;
use App\Modules\Beauty\Models\RoomCharge;
use App\Modules\Beauty\Pms\RoomCharges;
use App\Modules\Beauty\Support\BranchClock;
use App\Modules\Beauty\Support\BranchWall;
use App\Modules\Sales\Models\SalesInvoice;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * ⭐ হোটেলের স্পা (পরিকল্পনার সারি 95; [[RoomCharges]]) — দিন-শেষে রুমের চার্জ মেলানো (পাঠানো, গৃহীত, ব্যর্থ) আর শাখার PMS সংযোগ।
 * ⛔ দেখা `beauty.pms.view`; মেলানো, আবার পাঠানো আর সংযোগ বদলানো `beauty.pms.manage` (রুটে)। শাখা কর্মীর নিজের নাগালের।
 */
final class PmsController extends Controller
{
    public function __construct(private readonly MenuBuilder $menu, private readonly RoomCharges $charges) {}

    public function index(Request $request): View
    {
        $branches = $this->branches($request);
        $data = $request->validate([
            'branch' => ['nullable', 'integer', Rule::in(array_keys($branches))],
            'state' => ['nullable', 'array'], 'state.*' => ['string', Rule::in(RoomCharge::LISTED)],
            'day' => ['nullable', 'date_format:Y-m-d'],
        ]);
        $here = (int) CompanyContext::branchId();
        $branch = (int) ($data['branch'] ?? (isset($branches[$here]) ? $here : array_key_first($branches)));
        $day = (string) ($data['day'] ?? BranchClock::today($branch)->toDateString());
        $states = array_values($data['state'] ?? []);

        $base = RoomCharge::query()->where('branch_id', $branch)->whereIn('state', RoomCharge::LISTED)->whereDate('created_at', $day)
            ->tap(Standard::on(by: 'created_by', money: 'amount', find: ['room_no', 'guest_name', 'pms_ref']));
        $counts = (clone $base)->reorder()->selectRaw('state, COUNT(*) as n, SUM(amount) as amount')->groupBy('state')->get()->keyBy('state');
        $rows = (clone $base)->when($states !== [], fn ($q) => $q->whereIn('state', $states))
            ->orderByRaw("FIELD(state, 'failed', 'retrying', 'sent', 'accepted')")->orderBy('id')
            ->paginate(PerPage::of())->withQueryString();
        $bills = SalesInvoice::acrossBranches()->whereIn('id', $rows->getCollection()->pluck('sales_invoice_id')->all() ?: [0])->pluck('document_no', 'id');

        return view('beauty::pms.index', [
            'menu' => $this->menu->forUser($request->user()),
            'rows' => $rows, 'bills' => $bills, 'counts' => $counts, 'branch' => $branch, 'branches' => $branches, 'day' => $day,
            'link' => PmsLink::query()->where('branch_id', $branch)->first(),
            'filters' => Facets::panel([
                Facets::one('branch', __('beauty::pms.branch'), $branches, (string) $branch),
                Facets::day('day', __('beauty::pms.day'), $day),
                Facets::pick('state', __('beauty::pms.state'), collect(RoomCharge::LISTED)->mapWithKeys(fn ($s) => [$s => __('beauty::pms.states.'.$s)])->all()),
            ], $request),
        ]);
    }

    /** একটা চার্জ — বিস্তারিত আর মেলানোর কাজ (গৃহীত নম্বরসহ, ব্যর্থ কারণসহ, আবার পাঠাও) */
    public function settle(Request $request, RoomCharge $charge): View
    {
        BranchWall::guard($request->user(), $charge->branch_id);

        return view('beauty::pms.settle', [
            'menu' => $this->menu->forUser($request->user()),
            'charge' => $charge,
            'bill' => SalesInvoice::acrossBranches()->find($charge->sales_invoice_id),
        ]);
    }

    public function retry(Request $request, RoomCharge $charge): RedirectResponse
    {
        BranchWall::guard($request->user(), $charge->branch_id);
        $this->charges->retry($charge);
        $state = (string) RoomCharge::query()->whereKey($charge->id)->value('state');

        return back()->with('status', __('beauty::pms.retried', ['state' => __('beauty::pms.states.'.$state)]));
    }

    public function accept(Request $request, RoomCharge $charge): RedirectResponse
    {
        BranchWall::guard($request->user(), $charge->branch_id);
        $data = $request->validate(['pms_ref' => ['nullable', 'string', 'max:80']]);
        $this->charges->markAccepted($charge, $data['pms_ref'] ?? null, (int) $request->user()->id);

        return redirect()->route('beauty.pms.charges', ['branch' => $charge->branch_id])->with('status', __('beauty::pms.accepted_saved'));
    }

    public function fail(Request $request, RoomCharge $charge): RedirectResponse
    {
        BranchWall::guard($request->user(), $charge->branch_id);
        $data = $request->validate(['reason' => ['required', 'string', 'max:255']]);
        $this->charges->markFailed($charge, $data['reason'], (int) $request->user()->id);

        return redirect()->route('beauty.pms.charges', ['branch' => $charge->branch_id])->with('status', __('beauty::pms.failed_saved'));
    }

    public function edit(Request $request): View
    {
        $branches = $this->branches($request);
        $data = $request->validate(['branch' => ['nullable', 'integer', Rule::in(array_keys($branches))]]);
        $branch = (int) ($data['branch'] ?? array_key_first($branches));
        $link = PmsLink::query()->where('branch_id', $branch)->first();

        return view('beauty::pms.edit', [
            'menu' => $this->menu->forUser($request->user()),
            'branches' => $branches, 'branch' => $branch, 'link' => $link,
            'hotel' => $link?->hotel,
            'callback' => $link?->callback_token === null ? null : route('api.beauty.pms.callback', ['pmsToken' => $link->callback_token]),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $branches = $this->branches($request);
        $data = $request->validate([
            'branch' => ['required', 'integer', Rule::in(array_keys($branches))],
            'enabled' => ['nullable', 'boolean'],
            'driver' => ['required', Rule::in(PmsLink::DRIVERS)],
            'hotel_code' => ['nullable', 'string', 'max:40', 'required_if_accepted:enabled'],
            'endpoint' => ['nullable', 'url:https', 'max:255', Rule::requiredIf(fn () => $request->input('driver') === PmsLink::HTTP && $request->boolean('enabled'))],
            'secret' => ['nullable', 'string', 'min:16', 'max:200'],
        ]);
        // ⛔ নিরাপত্তা-নিরীক্ষা, ২৩ ডিসেম্বর ২০২৬ (SSRF) — কেবল সাধারণ ইন্টারনেটের ঠিকানা; পাঠানোর আগে আবার দেখা হয় ([[HttpPmsDriver]])
        if (filled($data['endpoint'] ?? null) && ! PublicAddress::ok((string) $data['endpoint'])) {
            return back()->withInput()->withErrors(['endpoint' => __('beauty::pms.endpoint_not_public')]);
        }
        $hotel = null;
        if (filled($data['hotel_code'] ?? null)) {
            $hotel = ImportCells::customerByCode((string) $data['hotel_code']);
            if ($hotel === null) {
                return back()->withInput()->withErrors(['hotel_code' => __('beauty::pms.hotel_unknown')]);
            }
        }
        $link = $this->charges->linkFor((int) $data['branch']);
        if ($data['driver'] === PmsLink::HTTP && blank($data['secret'] ?? null) && blank($link->secret)) {
            return back()->withInput()->withErrors(['secret' => __('beauty::pms.secret_needed')]);
        }
        $link->fill([
            'enabled' => (bool) ($data['enabled'] ?? false), 'driver' => $data['driver'], 'hotel_customer_id' => $hotel?->id,
            'endpoint' => $data['endpoint'] ?? null,
        ]);
        // ⓘ ফাঁকা রাখলে আগের গোপন চাবিই থাকে — পাতায় চাবি কখনো দেখানো হয় না
        if (filled($data['secret'] ?? null)) {
            $link->secret = (string) $data['secret'];
        }
        $link->save();

        return redirect()->route('beauty.pms.settings', ['branch' => $link->branch_id])->with('status', __('beauty::pms.settings_saved'));
    }

    /** @return array<int, string> কর্মীর নাগালের শাখা */
    private function branches(Request $request): array
    {
        $reach = app(DataScope::class)->idsFor($request->user(), UserDataScope::BRANCH);
        $options = Branch::query()->where('company_id', CompanyContext::id())
            ->when($reach !== null, fn ($q) => $q->whereIn('id', $reach))->orderBy('name_en')->get();
        abort_if($options->isEmpty(), 404);

        return $options->mapWithKeys(fn ($b) => [(int) $b->id => $b->name()])->all();
    }
}
