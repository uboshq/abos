<?php

declare(strict_types=1);

namespace App\Modules\Pos\Http\Controllers;

use App\Core\Services\MenuBuilder;
use App\Core\Support\CompanyContext;
use App\Modules\Customer\Models\Customer;
use App\Modules\Promotion\Models\CustomerTier;
use App\Modules\Promotion\Models\MemberTier;
use App\Modules\Promotion\Models\TierChange;
use App\Modules\Promotion\Services\MemberTiers;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * ⭐ রিটেইল › সদস্যপদ ও স্তর — "শীঘ্রই" থেকে আসল পাতা (মালিক, ১৭ ডিসেম্বর ২০২৬; ১৫ ডিসেম্বরের নমুনা)।
 * ⓘ নিয়ম সব [[MemberTiers]]-এ (প্রমোশন মডিউলের পয়েন্টের পাশে); এই পাতা কেবল দেখায় আর পাঠায়।
 * ⛔ দেখা `pos.view`, বদল `pos.membership.manage`; হাতে স্তর বদল সইয়ে।
 */
final class MembershipController implements HasMiddleware
{
    public function __construct(private readonly MenuBuilder $menu, private readonly MemberTiers $tiers) {}

    public static function middleware(): array
    {
        return [new Middleware('can:pos.membership.manage', except: ['index'])];
    }

    public function index(Request $request): View
    {
        $tiers = $this->tiers->tiers();
        $tierId = (int) $request->query('tier', 0);
        $q = trim((string) $request->query('q', ''));

        $members = CustomerTier::query()->with(['tier', 'customer'])
            ->when($tierId > 0, fn ($w) => $w->where('tier_id', $tierId))
            ->when($q !== '', fn ($w) => $w->whereHas('customer', fn ($c) => $c->where(fn ($s) => $s
                ->where('name_en', 'like', '%'.$q.'%')->orWhere('name_bn', 'like', '%'.$q.'%')
                ->orWhere('code', 'like', '%'.$q.'%')->orWhere('phone', 'like', '%'.$q.'%'))))
            ->orderByDesc('spend_12m')
            ->paginate(\App\Core\Support\PerPage::of())->withQueryString();

        return view('pos::memberships', [
            'menu' => $this->menu->forUser($request->user()),
            'tiers' => $tiers,
            'counts' => CustomerTier::query()->selectRaw('tier_id, COUNT(*) AS n')->groupBy('tier_id')->pluck('n', 'tier_id'),
            'members' => $members,
            'changes' => TierChange::query()->with(['customer', 'fromTier', 'toTier', 'requester'])->latest('id')->limit(20)->get(),
            'tierId' => $tierId,
            'q' => $q,
            'canManage' => (bool) $request->user()?->can('pos.membership.manage'),
        ]);
    }

    public function saveTier(Request $request): RedirectResponse
    {
        $companyId = CompanyContext::id();
        $id = (int) $request->input('id', 0);
        $data = $request->validate([
            'code' => ['required', 'string', 'max:20', 'regex:/^[A-Z0-9_-]+$/i',
                Rule::unique('promotion_member_tiers', 'code')->where('company_id', $companyId)->ignore($id ?: null)],
            'name_bn' => ['nullable', 'string', 'max:60'],
            'name_en' => ['required', 'string', 'max:60'],
            'min_spend' => ['required', 'numeric', 'min:0', 'max:9999999999'],
            'points_multiplier' => ['required', 'numeric', 'min:0', 'max:100'],
            'discount_percent' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'colour' => ['nullable', 'string', 'regex:/^#[0-9a-fA-F]{6}$/'],
        ]);

        $values = ['code' => strtoupper((string) $data['code']), 'name_bn' => $data['name_bn'] ?? null, 'name_en' => (string) $data['name_en'],
            'min_spend' => (string) $data['min_spend'], 'points_multiplier' => (string) $data['points_multiplier'],
            'discount_percent' => (string) ($data['discount_percent'] ?? '0'), 'colour' => $data['colour'] ?? null,
            'is_active' => $request->boolean('is_active', $id === 0)];

        if ($id > 0) {
            MemberTier::query()->findOrFail($id)->update($values);
        } else {
            MemberTier::query()->create($values + ['company_id' => $companyId, 'sort' => (int) MemberTier::query()->max('sort') + 1]);
        }

        return redirect()->route('pos.memberships')->with('status', __('promotion::tiers.saved'));
    }

    public function recalculate(): RedirectResponse
    {
        $moved = $this->tiers->recalculate();

        return redirect()->route('pos.memberships')->with('status', __('promotion::tiers.recalculated', ['n' => $moved]));
    }

    public function change(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'customer' => ['required', 'string', 'max:40'],
            'tier_id' => ['nullable', 'integer'],
            'reason' => ['required', 'string', 'max:500'],
        ]);

        $key = trim((string) $data['customer']);
        $customer = Customer::query()->inViewedBranch()->where(fn ($w) => $w->where('code', $key)->orWhere('phone', $key))->first();
        if ($customer === null) {
            throw ValidationException::withMessages(['customer' => __('validation.exists', ['attribute' => __('promotion::tiers.change_customer')])]);
        }

        $to = ! empty($data['tier_id']) ? MemberTier::query()->where('is_active', true)->findOrFail((int) $data['tier_id']) : null;
        $change = $this->tiers->requestChange($customer, $to, (string) $data['reason'], $request->user());

        return redirect()->route('pos.memberships')->with('status', __($change->status === TierChange::APPLIED ? 'promotion::tiers.applied_now' : 'promotion::tiers.requested'));
    }
}
