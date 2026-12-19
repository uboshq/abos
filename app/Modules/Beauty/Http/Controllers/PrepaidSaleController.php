<?php

declare(strict_types=1);

namespace App\Modules\Beauty\Http\Controllers;

use App\Core\Engines\Prepaid\Contracts\PrepaidStore;
use App\Core\Engines\Prepaid\Holding;
use App\Core\Engines\Prepaid\PrepaidEngine;
use App\Core\Engines\Prepaid\PrepaidRefused;
use App\Core\Services\MenuBuilder;
use App\Core\Support\CompanyContext;
use App\Http\Controllers\Controller;
use App\Modules\Accounts\Models\Voucher;
use App\Modules\Accounts\Services\StandardChart;
use App\Modules\Accounts\Services\VoucherService;
use App\Modules\Beauty\Models\MembershipPlan;
use App\Modules\Beauty\Models\PackagePlan;
use App\Modules\Beauty\Models\Service;
use App\Modules\Customer\Models\Customer;
use App\Modules\MasterData\Models\Tax;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * ⭐ বিউটি — ডেস্কে প্যাকেজ, সদস্যপদ বেচা আর ওয়ালেটে টাকা ভরা (গ্রাহকের পাতা থেকে), আর পরিকল্পনার তালিকা।
 *
 * ⓘ ক্রম, এক লেনদেনে: ১. টাকার রসিদ (ডেবিট টাকার খাত / ক্রেডিট গ্রাহকের পাওনা, গ্রাহকের নামে — অগ্রিম) ২. বিক্রি কেবল
 *   [[PrepaidEngine::issue()]] দিয়ে (ডেবিট পাওনা / ক্রেডিট দায় + ভ্যাট) — অনলাইনের বিক্রিও একই দরজা।
 * ⛔ দুবার চাপলে একবারই (ফর্মের এককালীন চাবি `desk:<key>`); পর্দার দাম আর খাতার দাম না মিললে থামে (price_changed)।
 */
final class PrepaidSaleController extends Controller
{
    public const SOURCE = 'bw_desk_receipt';

    public function __construct(
        private readonly MenuBuilder $menu,
        private readonly PrepaidEngine $engine,
    ) {}

    public function create(Request $request, Customer $customer): View
    {
        abort_unless($this->maySell($request), 403);
        $branch = $this->branchId($request);
        $offer = fn (string $kind, $plans) => $plans->mapWithKeys(function ($p) use ($kind, $branch) {
            $quote = app(PrepaidStore::class)->quote($kind, (int) $p->id, $branch);

            return $quote === null ? [] : [$kind.':'.$p->id => ['name' => $p->name_en, 'quote' => $quote]];
        })->all();

        return view('beauty::prepaid.sell', [
            'menu' => $this->menu->forUser($request->user()),
            'customer' => $customer,
            'packages' => $request->user()->can('beauty.package.sell') ? $offer(Holding::PACKAGE, PackagePlan::query()->where('is_active', true)->orderBy('name_en')->get()) : [],
            'memberships' => $request->user()->can('beauty.membership.sell') ? $offer(Holding::MEMBERSHIP, MembershipPlan::query()->where('is_active', true)->orderBy('name_en')->get()) : [],
            'wallet' => $request->user()->can('beauty.package.sell'),
            'accounts' => app(VoucherService::class)->moneyAccounts()->mapWithKeys(fn ($a) => [$a->id => $a->code.' · '.$a->name()])->all(),
            'saleKey' => Str::random(32),
        ]);
    }

    public function store(Request $request, Customer $customer): RedirectResponse
    {
        $data = $request->validate([
            'item' => ['required', 'string', 'regex:/^(package|membership):\d+$|^wallet$/'],
            'amount' => ['nullable', 'numeric', 'gt:0', 'max:9999999'],
            'total' => ['required_unless:item,wallet', 'nullable', 'numeric', 'gt:0'],
            'money_account_id' => ['required', 'integer', Rule::in(app(VoucherService::class)->moneyAccounts()->pluck('id')->all())],
            'sale_key' => ['required', 'string', 'regex:/^[A-Za-z0-9]{32}$/'],
        ]);
        [$kind, $planId] = $data['item'] === 'wallet' ? [Holding::WALLET, null] : [explode(':', $data['item'])[0], (int) explode(':', $data['item'])[1]];
        abort_unless($request->user()->can($kind === Holding::MEMBERSHIP ? 'beauty.membership.sell' : 'beauty.package.sell'), 403);
        $branch = $this->branchId($request);
        $key = 'desk:'.$data['sale_key'];

        try {
            DB::transaction(function () use ($kind, $planId, $customer, $branch, $data, $key, $request): void {
                if (app(PrepaidStore::class)->findSale($key) !== null) {
                    return;
                }
                $quote = $this->engine->quote($kind, $planId, $branch, $kind === Holding::WALLET ? (string) ($data['amount'] ?? '') : null);
                if ($kind !== Holding::WALLET && bccomp($quote['total'], bcadd((string) $data['total'], '0', 4), 4) !== 0) {
                    throw new PrepaidRefused('price_changed');
                }
                $vouchers = app(VoucherService::class);
                $receipt = $vouchers->post($vouchers->create([
                    'type' => Voucher::RECEIPT, 'trx_date' => now()->toDateString(), 'branch_id' => $branch,
                    'narration' => __('beauty::prepaid.receipt_narration', ['name' => $customer->name()]),
                    'origin' => Voucher::ORIGIN_COUNTER, 'party_type' => 'customer', 'party_id' => $customer->id,
                ], $vouchers->twoLineEntry(Voucher::RECEIPT, (int) StandardChart::accountFor(StandardChart::RECEIVABLE)->id,
                    (int) $data['money_account_id'], $quote['total'])));

                $this->engine->issue($kind, $planId, (int) $customer->id, $branch, $quote['total'], self::SOURCE, (int) $receipt->id, $key, (int) $request->user()->id);
            });
        } catch (PrepaidRefused $e) {
            throw ValidationException::withMessages(['item' => $e->getMessage()]);
        }

        return redirect()->route('beauty.customer.show', $customer)->with('status', __('beauty::prepaid.sold'));
    }

    public function plans(Request $request): View
    {
        return view('beauty::prepaid.plans', [
            'menu' => $this->menu->forUser($request->user()),
            'packages' => PackagePlan::query()->orderByDesc('is_active')->orderBy('name_en')->paginate(50, ['*'], 'pp'),
            'memberships' => MembershipPlan::query()->orderByDesc('is_active')->orderBy('name_en')->paginate(50, ['*'], 'mp'),
            'services' => Service::query()->where('active', true)->orderBy('name_en')->pluck('name_en', 'id')->all(),
            'taxes' => Tax::query()->where('kind', 'vat')->orderBy('rate')->get()->mapWithKeys(fn ($t) => [$t->id => $t->name_en.' · '.(float) $t->rate.'%'])->all(),
        ]);
    }

    public function storePlan(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'kind' => ['required', Rule::in([Holding::PACKAGE, Holding::MEMBERSHIP])],
            'name_en' => ['required', 'string', 'max:120'],
            'name_bn' => ['nullable', 'string', 'max:120'],
            'price' => ['required', 'numeric', 'gt:0', 'max:99999999'],
            'vat_rate_id' => ['nullable', 'integer', Rule::exists('taxes', 'id')->where('company_id', CompanyContext::id())],
            'validity_days' => ['nullable', 'integer', 'between:1,1825'],
            'period' => ['nullable', Rule::in(array_keys(\App\Modules\Beauty\Prepaid\BeautyPrepaidStore::PERIOD_MONTHS))],
            'service_id' => ['array', 'max:6'],
            'service_id.*' => ['nullable', 'integer', Rule::exists('bw_services', 'id')->where('company_id', CompanyContext::id())],
            'sessions' => ['array', 'max:6'],
            'sessions.*' => ['nullable', 'integer', 'between:1,100'],
            // ⭐ সদস্যের সুবিধা আর স্থগিত (পরিকল্পনা §৭-১০; [[MembershipBenefits]])
            'discount_percent' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'freeze_max_days' => ['nullable', 'integer', 'between:0,365'],
        ]);
        $common = ['name_en' => trim($data['name_en']), 'name_bn' => $data['name_bn'] ?? null, 'price' => $data['price'],
            'vat_rate_id' => $data['vat_rate_id'] ?? null, 'is_active' => true];

        $lines = [];
        foreach ((array) ($data['service_id'] ?? []) as $i => $sid) {
            if ($sid !== null && ($data['sessions'][$i] ?? null) !== null) {
                $lines[(string) $sid] = ($lines[(string) $sid] ?? 0) + (int) $data['sessions'][$i];
            }
        }
        if ($data['kind'] === Holding::PACKAGE) {
            if ($lines === []) {
                throw ValidationException::withMessages(['service_id' => __('beauty::prepaid.plan_needs_lines')]);
            }
            PackagePlan::query()->create([...$common, 'lines' => $lines, 'validity_days' => $data['validity_days'] ?? null]);
        } else {
            if (($data['period'] ?? null) === null) {
                throw ValidationException::withMessages(['period' => __('beauty::prepaid.plan_needs_period')]);
            }
            // ⓘ সদস্যপদে সেবার সারি = এই মেয়াদের ফ্রি সেশন
            $benefits = array_filter([
                'discount_percent' => isset($data['discount_percent']) && bccomp((string) $data['discount_percent'], '0', 2) > 0 ? bcadd((string) $data['discount_percent'], '0', 2) : null,
                'free' => $lines === [] ? null : $lines,
            ], fn ($v) => $v !== null);
            MembershipPlan::query()->create([...$common, 'period' => $data['period'], 'benefits' => $benefits === [] ? null : $benefits,
                'freeze_max_days' => (int) ($data['freeze_max_days'] ?? 0)]);
        }

        return back()->with('status', __('beauty::guest.saved'));
    }

    public function togglePlan(Request $request, string $kind, string $plan): RedirectResponse
    {
        $model = match ($kind) {
            Holding::PACKAGE => PackagePlan::query()->where('public_id', $plan)->firstOrFail(),
            Holding::MEMBERSHIP => MembershipPlan::query()->where('public_id', $plan)->firstOrFail(),
            default => abort(404),
        };
        $model->forceFill(['is_active' => ! $model->is_active])->save();

        return back()->with('status', __('beauty::guest.saved'));
    }

    private function maySell(Request $request): bool
    {
        return $request->user()->can('beauty.package.sell') || $request->user()->can('beauty.membership.sell');
    }

    private function branchId(Request $request): int
    {
        return (int) (CompanyContext::branchId() ?? $request->user()->branch_id);
    }
}
