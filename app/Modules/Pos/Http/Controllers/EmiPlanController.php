<?php

declare(strict_types=1);

namespace App\Modules\Pos\Http\Controllers;

use App\Core\ListFilter\ChoiceFacet;
use App\Core\ListFilter\Columns;
use App\Core\ListFilter\ListSort;
use App\Core\ListFilter\Panel;
use App\Core\ListFilter\Standard;
use App\Core\Services\MenuBuilder;
use App\Core\Support\PerPage;
use App\Core\Support\PhoneInput;
use App\Modules\MasterData\Models\EmiPlan;
use App\Modules\MasterData\Models\PaymentMethod;
use App\Modules\MasterData\Services\EmiPlanService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\View\View;

/**
 * ⭐ EMI প্ল্যান — ব্যাংকের কার্ড-পদ্ধতি × মেয়াদ × দোকানের চার্জ (মালিক, ১৭ ডিসেম্বর ২০২৬: "শীঘ্রই লেখা যেগুলো, করে ফেলো")।
 *
 * ⓘ নিয়ম আর খাতা আগেই তৈরি ([[EmiPlanService]], [[CounterEmiService]]); এই পাতা কেবল প্ল্যান বসায়, চার্জ বদলায়, চালু/বন্ধ করে।
 * ⭐ ২০ ডিসেম্বর ২০২৬ (CO): তালিকা নিয়মের ছাঁচে — অবস্থার ছাঁকনি, খোঁজা (কার্ডের নাম), সাজানো, প্রতি সারিতে ⋮ (চার্জ বদল, চালু/বন্ধ),
 *   বদল নিজের পাতায় ([[edit()]])।
 * ⓘ প্ল্যান মুছে না — পুরনো বিলে প্ল্যানের নকল থাকে, তবু বন্ধ করাই আন্তর্জাতিক রীতি (খাতার সূত্র ভাঙে না)।
 */
final class EmiPlanController implements HasMiddleware
{
    public function __construct(private readonly MenuBuilder $menu, private readonly EmiPlanService $plans) {}

    public static function middleware(): array
    {
        return [new Middleware('can:pos.settings.manage')];
    }

    public function index(Request $request): View
    {
        $methods = PaymentMethod::query()->active()->with('account')->orderBy('code')->get()
            ->filter(fn (PaymentMethod $m): bool => EmiPlanService::takesEmi($m))->values();

        $q = trim(PhoneInput::text($request, 'q', ''));
        $list = fn () => EmiPlan::query()->with('paymentMethod')
            ->when($q !== '', function (Builder $w) use ($q): void {
                $like = '%'.str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $q).'%';
                $w->where(fn (Builder $any) => $any->whereHas('paymentMethod', fn (Builder $m) => $m->where('name_en', 'like', $like)
                    ->orWhere('name_bn', 'like', $like)->orWhere('code', 'like', $like))
                    ->orWhere('months', ctype_digit($q) ? (int) $q : -1));
            });

        $filters = Columns::set([
            (new ChoiceFacet('state', __('pos::emi.state'), [
                'on' => ['label' => __('pos::emi.on'), 'tone' => 'success', 'apply' => fn (Builder $w) => $w->where('is_active', true)],
                'off' => ['label' => __('pos::emi.off'), 'apply' => fn (Builder $w) => $w->where('is_active', false)],
            ]))->look('teal', '●'),
        ]);
        $query = $list();
        $filters = $filters->plus(Standard::facets($list(), dates: 'created_at', by: 'created_by'));
        $filters->apply($query, $request);
        ListSort::apply($query, $request, [
            // ⓘ চাবিগুলো সাজানোর সাধারণ তালিকার ([[ListSort::KEYS]]) — "কোড" = কার্ড ধরে, মেয়াদের ক্রমে; "অঙ্ক" = দোকানের চার্জ
            'code' => [['payment_method_id', 'asc'], ['months', 'asc']],
            'newest' => ['id', 'desc'],
            'oldest' => ['id', 'asc'],
            'amount_high' => [['merchant_rate', 'desc'], ['months', 'asc']],
            'amount_low' => [['merchant_rate', 'asc'], ['months', 'asc']],
        ]);

        return view('pos::emi-plans', [
            'menu' => $this->menu->forUser($request->user()),
            'plans' => $query->paginate(PerPage::of())->withQueryString(),
            'filters' => Panel::of($filters, $list, $request),
            'methods' => $methods,
            'months' => EmiPlan::MONTHS,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $this->plans->save($request->only(['payment_method_id', 'months', 'merchant_rate', 'min_amount']) + ['is_active' => true]);

        return redirect()->route('pos.emi_plans')->with('saved', __('pos::emi.saved'));
    }

    /** ⓘ চার্জ, ন্যূনতম বিল আর চালু/বন্ধ — কার্ড আর মেয়াদ বদলায় না (নতুন প্ল্যান বসান) */
    public function edit(Request $request, EmiPlan $plan): View
    {
        return view('pos::emi-plan-edit', ['menu' => $this->menu->forUser($request->user()), 'plan' => $plan->load('paymentMethod')]);
    }

    /** ⓘ ⋮ থেকে এক চাপে চালু/বন্ধ — চার্জ যেমন ছিল */
    public function toggle(EmiPlan $plan): RedirectResponse
    {
        $this->plans->save([
            'payment_method_id' => $plan->payment_method_id,
            'months' => $plan->months,
            'merchant_rate' => $plan->merchant_rate,
            'min_amount' => $plan->min_amount,
            'is_active' => ! $plan->is_active,
        ], $plan);

        return back()->with('saved', __('pos::emi.saved'));
    }

    public function update(Request $request, EmiPlan $plan): RedirectResponse
    {
        $data = [
            'payment_method_id' => $plan->payment_method_id,
            'months' => $plan->months,
            'merchant_rate' => $request->input('merchant_rate', $plan->merchant_rate),
            'min_amount' => $request->input('min_amount', $plan->min_amount),
            'is_active' => $request->boolean('is_active'),
        ];
        $this->plans->save($data, $plan);

        return redirect()->route('pos.emi_plans')->with('saved', __('pos::emi.saved'));
    }
}
