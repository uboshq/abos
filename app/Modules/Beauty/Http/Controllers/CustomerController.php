<?php

declare(strict_types=1);

namespace App\Modules\Beauty\Http\Controllers;

use App\Core\Engines\Booking\BookingFlow;
use App\Core\ListFilter\ListSort;
use App\Core\ListFilter\Panel;
use App\Core\Services\MenuBuilder;
use App\Core\Support\CompanyContext;
use App\Http\Controllers\Controller;
use App\Modules\Beauty\Customers\BeautyProfileCard;
use App\Modules\Beauty\Customers\CustomerProfiles;
use App\Modules\Beauty\Models\CustomerProfile;
use App\Modules\Beauty\Models\ProfileConsent;
use App\Modules\Beauty\Support\Lists\GuestListFilters;
use App\Modules\Customer\Models\Customer;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * ⭐ বিউটির গ্রাহক-পাতা (CRM-এর অংশ; মালিকের নমুনা B0 ট্যাব ৬ আর ৮) — তালিকা আর একজনের পাতা; লেখা সব [[BeautyProfileCard]] আর
 * [[CustomerProfiles]]-এ (চাবি সেখানেও দেখা হয়)। ফোনের API একই উৎস পড়ে ([[Api\CustomerProfileApiController]])।
 */
final class CustomerController extends Controller
{
    public function __construct(
        private readonly MenuBuilder $menu,
        private readonly BeautyProfileCard $card,
        private readonly CustomerProfiles $profiles,
    ) {}

    public function index(Request $request): View
    {
        $q = trim((string) $request->query('q', ''));
        $visits = fn ($w) => $w->selectRaw('COUNT(*)')->from('bw_appointments')->whereColumn('bw_appointments.customer_id', 'customers.id')
            ->where('bw_appointments.state', BookingFlow::COMPLETED);

        $list = Customer::query()->inViewedBranch() // the salon's guest list follows the branch chosen in the header
            ->when($q !== '', function ($w) use ($q): void {
                $like = '%'.str_replace(['%', '_'], ['\%', '\_'], $q).'%';
                $w->where(fn ($x) => $x->where('name_en', 'like', $like)->orWhere('name_bn', 'like', $like)->orWhere('phone', 'like', $like));
            })
            ->tap(fn ($w) => ListSort::apply($w, $request, GuestListFilters::SORTS, 'customers.id'));
        // ⭐ পুরো মান-বার (মালিকের আদেশ, 19 ডিসেম্বর 2026) — ছাঁকনি নিজের শ্রেণিতে ([[GuestListFilters]])
        $filters = GuestListFilters::set();
        $whole = clone $list;
        $filters->apply($list, $request);
        $rows = $list->select('customers.*')->selectSub($visits, 'beauty_visits')
            ->paginate(\App\Core\Support\PerPage::of())->withQueryString();

        return view('beauty::customer.index', [
            'menu' => $this->menu->forUser($request->user()),
            'rows' => $rows,
            'q' => $q,
            'filters' => Panel::of($filters, fn () => clone $whole, $request),
            'totals' => ['count' => $rows->total(), 'visits' => (int) $rows->getCollection()->sum('beauty_visits')],
        ]);
    }

    /** ⭐ কে নিয়ে এলেন — ফোন দিয়ে ([[\App\Modules\Beauty\Customers\GuestReferrals::setReferrer()]]) */
    public function referrer(Request $request, Customer $customer): RedirectResponse
    {
        abort_unless((int) $customer->company_id === (int) CompanyContext::id(), 404);
        $data = $request->validate(['referrer_phone' => ['required', 'string', 'max:20']]);
        $by = app(\App\Modules\Beauty\Customers\GuestReferrals::class)->setReferrer($customer, (string) $data['referrer_phone']);

        return back()->with('status', __('beauty::guest.referral.saved', ['name' => $by->name()]));
    }

    public function show(Request $request, Customer $customer): View
    {
        $card = $this->card->card((int) $customer->id, $request->user());

        return view('beauty::customer.show', [
            'menu' => $this->menu->forUser($request->user()),
            'customer' => $customer,
            'card' => $card,
            // ⭐ জন্মদিন, প্রথমবার, VIP (পরিকল্পনা ৪৪; [[GuestFlags]])
            'flags' => app(\App\Modules\Beauty\Customers\GuestFlags::class)->for([(int) $customer->id],
                \App\Modules\Beauty\Support\BranchClock::today(CompanyContext::branchId() ?? $request->user()->branch_id))[(int) $customer->id] ?? null,
            'anniversary' => \App\Modules\Beauty\Models\CustomerProfile::query()->where('customer_id', $customer->id)->value('anniversary_on'),
            // ⓘ পরিবারের সদস্যের public_id — সারি-প্রতি খোঁজ নয়, এক খোঁজে
            'members' => Customer::query()->whereIn('id', array_column($card['family'], 'customer_id'))->get()->keyBy('id'),
            // ⭐ নিজের সদস্যপদ — চালু বা স্থগিত, স্থগিত/খোলার জন্য (পরিকল্পনা §৭-১০)
            'memberships' => $request->user()->can('beauty.membership.view')
                ? \App\Modules\Beauty\Models\Membership::query()->where('customer_id', $customer->id)
                    ->whereIn('state', [\App\Core\Engines\Prepaid\Holding::ACTIVE, \App\Modules\Beauty\Services\MembershipBenefits::FROZEN])
                    ->orderBy('id')->limit(20)->get()
                : collect(),
            // ⭐ জীবনভর মূল্য (পরিকল্পনা ৭৯) — রিপোর্টের চাবি যাঁর, আর তাঁর শাখা-দেয়ালের ভেতরের বিল/বিক্রি ([[\App\Modules\Beauty\Reports\BeautyReports::guests()]])
            'lifetime' => $request->user()->can('beauty.report.view')
                ? (app(\App\Modules\Beauty\Reports\BeautyReports::class)->guests(\Carbon\CarbonImmutable::now()->endOfDay(),
                    app(\App\Core\Services\DataScope::class)->idsFor($request->user(), \App\Models\UserDataScope::BRANCH), (int) $customer->id, 1)[0] ?? null)
                : null,
            // ⭐ কে নিয়ে এলেন, আর ইনি কতজনকে এনেছেন (পরিকল্পনা ৪৫)
            'referral' => app(\App\Modules\Beauty\Customers\GuestReferrals::class)->forGuest($customer),
            'professionals' => \Illuminate\Support\Facades\DB::table('bw_professionals')->where('company_id', CompanyContext::id())
                ->orderBy('display_name')->pluck('display_name', 'id')->all(),
        ]);
    }

    public function preferences(Request $request, Customer $customer): RedirectResponse
    {
        $data = $request->validate([
            'preferences' => ['nullable', 'string', 'max:500'],
            'anniversary_on' => ['nullable', 'date'],
            'favourite_professional_id' => ['nullable', 'integer', Rule::exists('bw_professionals', 'id')->where('company_id', CompanyContext::id())],
        ]);
        $profile = $this->card->savePreferences((int) $customer->id, $data['preferences'] ?? null, isset($data['favourite_professional_id']) ? (int) $data['favourite_professional_id'] : null, $request->user());
        // ⓘ বিবাহবার্ষিকী — শুভেচ্ছার জন্য (B4; সম্মতি ছাড়া কিছু যায় না)
        $profile->forceFill(['anniversary_on' => $data['anniversary_on'] ?? null])->save();

        return back()->with('status', __('beauty::guest.saved'));
    }

    public function sensitive(Request $request, Customer $customer): RedirectResponse
    {
        $data = $request->validate([
            'allergies' => ['nullable', 'string', 'max:500'],
            'patch_test_on' => ['nullable', 'date'],
            'patch_test_result' => ['nullable', Rule::in(CustomerProfile::PATCH_RESULTS)],
            'note' => ['nullable', 'string', 'max:1000'],
        ]);
        $this->card->saveSensitive((int) $customer->id, $data['allergies'] ?? null, $data['patch_test_on'] ?? null,
            $data['patch_test_result'] ?? null, $data['note'] ?? null, $request->user());

        return back()->with('status', __('beauty::guest.saved'));
    }

    public function formula(Request $request, Customer $customer): RedirectResponse
    {
        $data = $request->validate([
            'shades' => ['required', 'string', 'max:120'],
            'done_on' => ['nullable', 'date'],
            'shade_grams' => ['nullable', 'numeric', 'min:0', 'max:9999'],
            'developer_percent' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'developer_grams' => ['nullable', 'numeric', 'min:0', 'max:9999'],
            'processing_minutes' => ['nullable', 'integer', 'min:0', 'max:600'],
            'note' => ['nullable', 'string', 'max:500'],
            'professional_id' => ['nullable', 'integer', Rule::exists('bw_professionals', 'id')->where('company_id', CompanyContext::id())],
        ]);
        $this->card->addFormula((int) $customer->id, (int) (CompanyContext::branchId() ?? $request->user()->branch_id), $data, $request->user());

        return back()->with('status', __('beauty::guest.formula_added'));
    }

    public function freeze(Request $request, Customer $customer, string $membership): RedirectResponse
    {
        $data = $request->validate(['days' => ['required', 'integer', 'between:1,365']]);
        app(\App\Modules\Beauty\Services\MembershipBenefits::class)->freeze($this->membershipOf($customer, $membership), (int) $data['days'],
            $request->user(), \App\Modules\Beauty\Support\BranchClock::today(CompanyContext::branchId() ?? $request->user()->branch_id));

        return back()->with('status', __('beauty::prepaid.frozen_saved'));
    }

    public function unfreeze(Request $request, Customer $customer, string $membership): RedirectResponse
    {
        app(\App\Modules\Beauty\Services\MembershipBenefits::class)->unfreeze($this->membershipOf($customer, $membership),
            $request->user(), \App\Modules\Beauty\Support\BranchClock::today(CompanyContext::branchId() ?? $request->user()->branch_id));

        return back()->with('status', __('beauty::prepaid.unfrozen_saved'));
    }

    /** ⛔ এই গ্রাহকেরই সদস্যপদ — অন্যেরটা ৪০৪ */
    private function membershipOf(Customer $customer, string $publicId): \App\Modules\Beauty\Models\Membership
    {
        return \App\Modules\Beauty\Models\Membership::query()->where('public_id', $publicId)->where('customer_id', $customer->id)->firstOrFail();
    }

    public function family(Request $request, Customer $customer): RedirectResponse
    {
        $data = $request->validate([
            'member_phone' => ['required', 'string', 'max:30'],
            'relation' => ['nullable', 'string', 'max:20'],
            'may_use' => ['nullable', 'boolean'],
        ]);
        $member = app(\App\Core\Contracts\CustomerByPhone::class)->forPhone((int) CompanyContext::id(), $data['member_phone'], null,
            (int) (CompanyContext::branchId() ?? $request->user()->branch_id));
        $this->profiles->addFamily((int) $customer->id, $member, $data['relation'] ?? null, $request->boolean('may_use'), $request->user());

        return back()->with('status', __('beauty::guest.saved'));
    }

    public function unfamily(Request $request, Customer $customer, Customer $member): RedirectResponse
    {
        $this->profiles->removeFamily((int) $customer->id, (int) $member->id, $request->user());
        $this->profiles->removeFamily((int) $member->id, (int) $customer->id, $request->user());

        return back()->with('status', __('beauty::guest.saved'));
    }

    public function consent(Request $request, Customer $customer): RedirectResponse
    {
        abort_unless($request->user()->can('beauty.appointment.update'), 403);
        $data = $request->validate([
            'channel' => ['required', Rule::in(ProfileConsent::CHANNELS)],
            'granted' => ['required', 'boolean'],
        ]);
        $this->profiles->consent((int) $customer->id, $data['channel'], (bool) $data['granted'], 'reception',
            CompanyContext::branchId(), (int) $request->user()->id);

        return back()->with('status', __('beauty::guest.saved'));
    }
}
