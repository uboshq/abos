<?php

declare(strict_types=1);

namespace App\Modules\Beauty\Http\Controllers\Masters;

use App\Core\ListFilter\ListSort;
use App\Core\ListFilter\Panel;
use App\Core\ListFilter\Standard;
use App\Core\Services\MenuBuilder;
use App\Core\Support\CompanyContext;
use App\Core\Support\PerPage;
use App\Core\Support\PhoneInput;
use App\Http\Controllers\Controller;
use App\Models\Branch;
use App\Modules\Beauty\Models\BranchClosure;
use App\Modules\Beauty\Models\BranchProfile;
use App\Modules\Beauty\Models\Brand;
use App\Modules\Beauty\Support\Lists\BranchListFilters;
use App\Modules\Inventory\Models\Warehouse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * ⭐ বিউটি B1 — শাখার প্রোফাইল (abos-64): খোলার সময় (৭ দিন, দিনে ৩টা পর্যন্ত সময়-খণ্ড), রমজান/ঈদের আলাদা সময়,
 *   ছুটির দিন, অনলাইনের lead আর horizon, বাতিলের সময়সীমা, শুধু-মহিলা শাখা, ব্র্যান্ড আর টাইমজোন।
 *
 * ⓘ opens = {"0":[["10:00","20:00"]], … "6":[…], "special":[{"label":"Ramadan","from":"2027-02-08","to":"2027-03-09","slots":[["10:00","16:00"]]}]}
 *   (০ = রবিবার) — [[BeautyWorkingTime::branchOpen()]] আগে "special" দেখে, তারপর সপ্তাহের দিন; ছুটির দিন সবার আগে।
 * ⓘ সময়-খণ্ড একে অপরের ওপর পড়লে বা শেষ ≤ শুরু হলে ফেরত — নইলে বুকিং ইঞ্জিন অদ্ভুত খালি সময় দেখাত।
 */
final class BranchProfileController extends Controller
{
    public const SLOTS = 3;

    public const SPECIALS = 4;

    public function __construct(private readonly MenuBuilder $menu) {}

    public function index(Request $request): View
    {
        $q = trim(PhoneInput::text($request, 'q', ''));
        $list = Branch::query()
            ->when($q !== '', fn ($w) => $w->where(fn ($x) => $x->where('code', 'like', '%'.$q.'%')->orWhere('name_en', 'like', '%'.$q.'%')->orWhere('name_bn', 'like', '%'.$q.'%')))
            ->tap(fn ($w) => ListSort::apply($w, $request, BranchListFilters::SORTS));
        // ⭐ পুরো মান-বার (মালিকের আদেশ, 19 ডিসেম্বর 2026) — ছাঁকনি নিজের শ্রেণিতে ([[BranchListFilters]])
        $filters = BranchListFilters::set();
        $whole = clone $list;
        $filters = $filters->plus(Standard::facets(clone $whole, dates: 'created_at', picks: ['type' => [__('core.list_filter.kind'), 'type', 'core.branch_type.']]));
        $filters->apply($list, $request);
        $branches = $list->paginate(PerPage::of())->withQueryString();

        return view('beauty::masters.branch.index', [
            'menu' => $this->menu->forUser($request->user()),
            'rows' => $branches,
            'filters' => Panel::of($filters, fn () => clone $whole, $request),
            'q' => $q,
            'profiles' => BranchProfile::query()->whereIn('branch_id', $branches->pluck('id'))->get()->keyBy('branch_id'),
            'brands' => Brand::query()->get()->keyBy('id'),
        ]);
    }

    public function edit(Request $request, Branch $branch): View
    {
        $profile = BranchProfile::query()->firstOrNew(['branch_id' => $branch->id]);
        $opens = json_decode((string) ($profile->getRawOriginal('opens') ?? ''), true) ?: [];

        return view('beauty::masters.branch.form', [
            'menu' => $this->menu->forUser($request->user()),
            'branch' => $branch,
            'profile' => $profile,
            'week' => array_map(fn (int $d): array => (array) ($opens[(string) $d] ?? []), range(0, 6)),
            'specials' => array_values((array) ($opens['special'] ?? [])),
            'closures' => BranchClosure::query()->where('branch_id', $branch->id)->where('date', '>=', now()->subDays(30)->toDateString())->orderBy('date')->get(),
            'brands' => Brand::query()->orderBy('name_en')->get(['id', 'name_en']),
            'warehouses' => self::branchWarehouses((int) $branch->id),
        ]);
    }

    public function update(Request $request, Branch $branch): RedirectResponse
    {
        $data = $request->validate([
            'brand_id' => ['nullable', 'integer', ServiceController::mine(Brand::class)],
            'timezone' => ['required', 'timezone:all'],
            'booking_lead_min' => ['required', 'integer', 'between:0,10080'],
            'booking_horizon_days' => ['required', 'integer', 'between:1,365'],
            'cancel_window_min' => ['required', 'integer', 'between:0,10080'],
            'female_only' => ['nullable', 'boolean'],
            // ⭐ ব্যাকবারের গুদাম (§13-66) — কেবল এই শাখার, মোছা নয়; না দিলে প্রধান গুদাম থেকে কাটে
            'backbar_warehouse_id' => ['nullable', 'integer', Rule::in(array_keys(self::branchWarehouses((int) $branch->id)))],
            // ⭐ গুগল রিভিউর লিংক (পরিকল্পনা ৭৫) — কেবল https আর গুগলের ঠিকানা; অন্য কোথাও পাঠানোর দরজা নয়
            'google_review_url' => ['nullable', 'string', 'max:300', 'url:https', 'regex:#^https://(([a-z0-9-]+\.)*google\.[a-z.]+|g\.page|maps\.app\.goo\.gl|goo\.gl)(/|$)#i'],
            'open' => ['nullable', 'array'],
            'open.*.*' => ['nullable', 'date_format:H:i'],
            'close' => ['nullable', 'array'],
            'close.*.*' => ['nullable', 'date_format:H:i'],
            'special' => ['nullable', 'array', 'max:'.self::SPECIALS],
            'special.*.label' => ['nullable', 'string', 'max:60'],
            'special.*.from' => ['nullable', 'date'],
            'special.*.to' => ['nullable', 'date'],
            'special.*.open.*' => ['nullable', 'date_format:H:i'],
            'special.*.close.*' => ['nullable', 'date_format:H:i'],
        ]);

        $opens = [];
        for ($d = 0; $d <= 6; $d++) {
            $opens[(string) $d] = self::slots((array) ($data['open'][$d] ?? []), (array) ($data['close'][$d] ?? []), 'open.'.$d);
        }
        $special = [];
        foreach ((array) ($data['special'] ?? []) as $i => $sp) {
            if (blank($sp['from'] ?? null) && blank($sp['to'] ?? null)) {
                continue;
            }
            if (blank($sp['from'] ?? null) || blank($sp['to'] ?? null) || $sp['to'] < $sp['from']) {
                throw ValidationException::withMessages(['special.'.$i.'.to' => __('beauty::master.branch.special_dates')]);
            }
            $special[] = ['label' => (string) ($sp['label'] ?? ''), 'from' => (string) $sp['from'], 'to' => (string) $sp['to'],
                'slots' => self::slots((array) ($sp['open'] ?? []), (array) ($sp['close'] ?? []), 'special.'.$i)];
        }
        if ($special !== []) {
            $opens['special'] = $special;
        }

        DB::transaction(function () use ($branch, $data, $opens, $request): void {
            $profile = BranchProfile::query()->where('branch_id', $branch->id)->lockForUpdate()->first() ?? new BranchProfile(['branch_id' => $branch->id]);
            $profile->fill([
                'brand_id' => $data['brand_id'] ?? null, 'timezone' => $data['timezone'],
                'booking_lead_min' => $data['booking_lead_min'], 'booking_horizon_days' => $data['booking_horizon_days'],
                'cancel_window_min' => $data['cancel_window_min'], 'female_only' => $request->boolean('female_only'),
                'backbar_warehouse_id' => filled($data['backbar_warehouse_id'] ?? null) ? (int) $data['backbar_warehouse_id'] : null,
                'google_review_url' => filled($data['google_review_url'] ?? null) ? trim((string) $data['google_review_url']) : null,
                'opens' => json_encode($opens),
            ])->save();
        });

        return redirect()->route('beauty.branch.edit', $branch->public_id)->with('status', __('beauty::master.saved'));
    }

    public function addClosure(Request $request, Branch $branch): RedirectResponse
    {
        $data = $request->validate([
            'date' => ['required', 'date', Rule::unique('bw_branch_closures', 'date')->where('branch_id', $branch->id)],
            'reason' => ['nullable', 'string', 'max:160'],
        ]);
        BranchClosure::query()->create([...$data, 'branch_id' => $branch->id]);

        return redirect()->route('beauty.branch.edit', $branch->public_id)->with('status', __('beauty::master.saved'));
    }

    public function dropClosure(Branch $branch, string $closure): RedirectResponse
    {
        BranchClosure::query()->where('branch_id', $branch->id)->where('public_id', $closure)->firstOrFail()->delete();

        return redirect()->route('beauty.branch.edit', $branch->public_id)->with('status', __('beauty::master.removed'));
    }

    /**
     * খোলা/বন্ধের জোড়া → [["10:00","13:00"],["14:00","20:00"]]; খালি জোড়া বাদ, অর্ধেক ভরা বা উল্টো বা একে অপরের ওপর পড়লে ভুল।
     *
     * @param  array<int|string, mixed>  $open
     * @param  array<int|string, mixed>  $close
     * @return list<array{0: string, 1: string}>
     */
    /** @return array<int, string> শাখার গুদাম (মোছা নয়) — ব্যাকবারের গুদাম বাছতে */
    public static function branchWarehouses(int $branchId): array
    {
        return Warehouse::query()->withoutGlobalScopes()->where('company_id', CompanyContext::id())
            ->where('branch_id', $branchId)->whereNull('deleted_at')->orderBy('name_en')->get(['id', 'name_en'])
            ->mapWithKeys(fn ($w) => [(int) $w->id => (string) $w->name_en])->all();
    }

    public static function slots(array $open, array $close, string $field): array
    {
        $out = [];
        for ($i = 0; $i < self::SLOTS; $i++) {
            $a = $open[$i] ?? null;
            $b = $close[$i] ?? null;
            if (blank($a) && blank($b)) {
                continue;
            }
            if (blank($a) || blank($b) || (string) $b <= (string) $a) {
                throw ValidationException::withMessages([$field => __('beauty::master.branch.slot_bad')]);
            }
            $out[] = [(string) $a, (string) $b];
        }
        usort($out, fn ($x, $y) => strcmp($x[0], $y[0]));
        for ($i = 1; $i < count($out); $i++) {
            if ($out[$i][0] < $out[$i - 1][1]) {
                throw ValidationException::withMessages([$field => __('beauty::master.branch.slot_overlap')]);
            }
        }

        return $out;
    }
}
