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
use App\Modules\Crm\Models\LandingPage;
use App\Modules\Crm\Models\WebForm;
use App\Modules\Crm\Services\LandingPages;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use InvalidArgumentException;

/**
 * ল্যান্ডিং পেজ — কর্মীর দিক ([[LandingPages]]): তালিকা, দেখা-লিড-হার, নতুন, বন্ধ।
 *
 * ⛔ প্রচারণার চাবিই: crm.campaign.view দেখা; crm.campaign.manage বানানো আর বন্ধ। দেখার শাখার পাতা।
 */
final class LandingPageController extends Controller implements HasMiddleware
{
    public function __construct(
        private readonly LandingPages $pages,
        private readonly MenuBuilder $menu,
    ) {}

    public static function middleware(): array
    {
        return [
            new Middleware('can:crm.campaign.view'),
            new Middleware('can:crm.campaign.manage', only: ['store', 'close']),
        ];
    }

    public function index(Request $request): View
    {
        // ⭐ ABOS-এর তালিকার ছাঁচ (CO ২০ ডিসেম্বর ২০২৬) — খোঁজা (নাম), চালু/বন্ধ প্যানেলে (গোনাসহ), সাজানো, পাতা
        $list = fn () => LandingPage::query()
            ->when(CompanyContext::branchId() !== null, fn ($q) => $q->where('branch_id', CompanyContext::branchId()))
            ->when(trim(PhoneInput::text($request, 'q')) !== '', fn ($q) => $q->where('title', 'like', '%'.addcslashes(trim(PhoneInput::text($request, 'q')), '%_\\').'%'));
        $filters = Columns::set([
            Columns::is('active', __('crm::landing.state'), 'is_active', ['1' => __('crm::page.state.on'), '0' => __('crm::page.state.off')]),
        ]);
        $query = $list();
        $filters = $filters->plus(Standard::facets($list(), dates: 'created_at', branch: 'branch_id', by: 'created_by'));
        $filters->apply($query, $request);
        $pages = ListSort::apply($query, $request, ['newest' => [['is_active', 'desc'], ['id', 'desc']], 'oldest' => ['id', 'asc'], 'name_az' => ['title', 'asc']])
            ->paginate(PerPage::of())->withQueryString();

        return view('crm::landing.index', [
            'menu' => $this->menu->forUser($request->user()),
            'filters' => Panel::of($filters, $list, $request),
            'pages' => $pages,
            'stats' => $pages->getCollection()->mapWithKeys(fn (LandingPage $p) => [$p->id => $this->pages->stats($p)])->all(),
            'forms' => WebForm::query()->where('is_active', true)
                ->when(CompanyContext::branchId() !== null, fn ($q) => $q->where('branch_id', CompanyContext::branchId()))
                ->orderBy('name')->pluck('name', 'id')->all(),
            'branches' => CompanyContext::branchId() === null
                ? Branch::query()->orderBy('name_en')->get()->mapWithKeys(fn ($b) => [$b->id => $b->name()])->all() : [],
            'canManage' => $request->user()->can('crm.campaign.manage'),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $companyId = (int) CompanyContext::id();
        $data = $request->validate([
            'branch_id' => [CompanyContext::branchId() === null ? 'required' : 'nullable', 'integer',
                Rule::exists('branches', 'id')->where('company_id', $companyId)],
            'web_form_id' => ['required', 'integer'],
            'title' => ['required', 'string', 'max:150'],
            'intro' => ['nullable', 'string', 'max:3000'],
            'points' => ['nullable', 'string', 'max:1500'],
            'button_label' => ['nullable', 'string', 'max:60'],
        ]);
        try {
            $this->pages->create($companyId, CompanyContext::branchId() ?? (int) $data['branch_id'], $data, (int) $request->user()->id);
        } catch (InvalidArgumentException) {
            throw ValidationException::withMessages(['web_form_id' => __('crm::landing.form_wrong')]);
        }

        return back()->with('saved', __('crm::landing.saved'));
    }

    public function close(Request $request, int $page): RedirectResponse
    {
        $this->pages->close(LandingPage::query()
            ->when(CompanyContext::branchId() !== null, fn ($q) => $q->where('branch_id', CompanyContext::branchId()))->findOrFail($page));

        return back()->with('saved', __('crm::landing.closed_now'));
    }
}
