<?php

declare(strict_types=1);

namespace App\Modules\Accounts\Http\Controllers;

use App\Core\ListFilter\Columns;
use App\Core\ListFilter\ListSort;
use App\Core\ListFilter\Panel;
use App\Core\ListFilter\Standard;
use App\Core\Services\DataScope;
use App\Core\Services\MenuBuilder;
use App\Core\Services\PartyRegistry;
use App\Core\Support\CompanyContext;
use App\Core\Support\PerPage;
use App\Core\Support\PhoneInput;
use App\Http\Controllers\Controller;
use App\Models\Attachment;
use App\Models\Branch;
use App\Models\UserDataScope;
use App\Modules\Accounts\Models\AssetVerification;
use App\Modules\Accounts\Models\AssetVerificationLine;
use App\Modules\Accounts\Services\AssetVerificationService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * ⭐ সরেজমিন গোনার অভিযান — শাখা ধরে, ফল আর ছবিসহ, শেষে পার্থক্য (স্থায়ী সম্পদ ধাপ ৪)।
 *
 * ⓘ দেখা `accounts.asset.view`; গোনা, খোলা আর বন্ধ করা `accounts.asset.verify` — গুদামের মানুষ গুনতে পারেন, সম্পদ বদলাতে
 * পারেন না। শাখার দেয়াল অভিযানের মডেলের নিজের ([[ScopedToUserBranch]])।
 */
class AssetVerificationController extends Controller implements HasMiddleware
{
    public function __construct(
        private readonly MenuBuilder $menu,
        private readonly AssetVerificationService $verify,
    ) {}

    public static function middleware(): array
    {
        return [
            new Middleware('can:accounts.asset.view', only: ['index', 'show']),
            new Middleware('can:accounts.asset.verify', only: ['store', 'mark', 'close']),
            // ⓘ গোনার সারির নীতি — ছবির দরজাও এটাই জিজ্ঞেস করে ([[AssetVerificationLinePolicy]])
            new Middleware('can:view,line', only: ['mark']),
        ];
    }

    public function index(Request $request): View
    {
        // ⭐ সব তালিকার একই ছাঁকনি আর কাজের খোঁজা (মালিকের অডিট, ২৫ নভেম্বর ২০২৬; [[Columns]])
        $base = fn () => AssetVerification::query()
            ->when(trim(PhoneInput::text($request, 'q')) ?: null, fn ($q, $term) => $q->where('title', 'like', "%{$term}%"));
        $filters = Columns::set([
            Columns::between(__('accounts::asset.verify_started'), 'started_on'),
            Columns::is('branch', __('accounts::asset.branch'), 'branch_id', Branch::query()->orderBy('code')->get()->mapWithKeys(fn ($b) => [$b->id => $b->name()])->all()),
        ]);
        $query = $base();
        $filters = $filters->plus(Standard::facets($base(), by: 'created_by'));
        $filters->apply($query, $request);

        return view('accounts::asset.verify.index', [
            'menu' => $this->menu->forUser($request->user()),
            'filters' => Panel::of($filters, $base, $request),
            'campaigns' => $query->with(['branch', 'creator'])->withCount([
                'lines',
                'lines as checked_count' => fn ($q) => $q->whereNotNull('result'),
                'lines as exception_count' => fn ($q) => $q->whereNotNull('result')->where('result', '!=', AssetVerificationLine::FOUND),
            ])->tap(fn ($q) => ListSort::apply($q, $request, ['newest' => ['started_on', 'desc'], 'oldest' => ['started_on', 'asc']]))->paginate(PerPage::of())->withQueryString(),
            'branches' => Branch::query()->orderBy('code')->get(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            // ⛔ কোম্পানির আর নিজের নাগালের শাখা — শাখার মডেলে শাখার দেয়াল নেই; অন্য শাখার গণনা খুলে তার আসল গণনা আটকানো যেত (রিভিউ, ১১ অক্টোবর ২০২৬)
            'branch_id' => ['required', 'integer', Rule::exists('branches', 'id')->where('company_id', CompanyContext::id()),
                function (string $attribute, mixed $value, \Closure $fail) use ($request): void {
                    if (! app(DataScope::class)->allows($request->user(), UserDataScope::BRANCH, (int) $value)) {
                        $fail(__('accounts::asset.branch_out_of_reach'));
                    }
                }],
            'title' => ['nullable', 'string', 'max:191'],
            'started_on' => ['required', 'date', 'before_or_equal:today'],
        ]);

        $campaign = $this->verify->open((int) $data['branch_id'], $data['title'] ?? null, $data['started_on']);

        return redirect()->route('accounts.asset.verify.show', $campaign)->with('status', __('accounts::asset.verify_opened'));
    }

    public function show(Request $request, AssetVerification $verification): View
    {
        $variance = $this->verify->variance($verification);
        $lines = $verification->lines()->with(['asset', 'checker'])->get();

        return view('accounts::asset.verify.show', [
            'menu' => $this->menu->forUser($request->user()),
            'campaign' => $verification->load(['branch', 'creator']),
            'lines' => $lines,
            'variance' => $variance,
            'people' => app(PartyRegistry::class)->labelsOf($lines->whereNotNull('expected_custodian_id')
                ->map(fn ($l) => ['employee', (int) $l->expected_custodian_id])->values()->all()),
            // ⓘ প্রতিটা সারির ছবি — সংযুক্তির ইঞ্জিনের সারি, খোলা হয় তার নিজের দরজা দিয়ে
            'photos' => Attachment::query()->where('source_module', 'accounts')
                ->where('source_entity', AssetVerificationLine::ATTACHMENT_ENTITY)
                ->whereIn('source_entity_id', $lines->pluck('id'))->get()->groupBy('source_entity_id'),
        ]);
    }

    public function mark(Request $request, AssetVerificationLine $line): RedirectResponse
    {
        $data = $request->validate([
            'result' => ['required', Rule::in(AssetVerificationLine::RESULTS)],
            'found_location' => ['nullable', 'string', 'max:120'],
            'note' => ['nullable', 'string', 'max:500'],
            'photo' => ['nullable', 'file', 'image', 'max:8192'],
        ]);

        $this->verify->mark($line, $data['result'], $data['found_location'] ?? null, $data['note'] ?? null, $request->file('photo'));

        return back()->with('status', __('accounts::asset.verify_marked'));
    }

    public function close(AssetVerification $verification): RedirectResponse
    {
        $this->verify->close($verification);

        return back()->with('status', __('accounts::asset.verify_closed_now'));
    }
}
