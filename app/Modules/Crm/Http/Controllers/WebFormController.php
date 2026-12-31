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
use App\Modules\Crm\Models\WebForm;
use App\Modules\Crm\Models\WebFormEntry;
use App\Modules\Crm\Services\WebForms;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use InvalidArgumentException;

/**
 * CRM C5 — ওয়েবসাইটের লিড-ফর্ম: তালিকা, নতুন, জমার খাতা, বন্ধ করা। জমা নেওয়া অতিথির পথে ([[WebFormSubmitController]]);
 * নিয়ম [[WebForms]]-এ। ⓘ চাবি: দেখা crm.campaign.view, বাকি crm.campaign.manage।
 * ⛔ শাখার দেয়াল মডেলে ([[WebForm]]) — অন্য শাখার ফর্ম আর তার জমা সব পথে ৪০৪।
 * ⓘ ফর্মের পাতায় ওয়েবসাইটে বসানোর HTML — ঠিকানা আর ঘরের নাম, যাতে কেউ অনুমান না করে বসান।
 */
class WebFormController extends Controller implements HasMiddleware
{
    public function __construct(
        private readonly WebForms $forms,
        private readonly MenuBuilder $menu,
    ) {}

    public static function middleware(): array
    {
        return [
            new Middleware('can:crm.campaign.view'),
            new Middleware('can:crm.campaign.manage', only: ['create', 'store', 'close']),
        ];
    }

    public function index(Request $request): View
    {
        // ⭐ ABOS-এর তালিকার ছাঁচ (CO ২০ ডিসেম্বর ২০২৬) — খোঁজা, চালু/বন্ধ প্যানেলে (গোনাসহ), সাজানো
        $base = fn () => WebForm::query()
            ->when(CompanyContext::branchId() !== null, fn ($q) => $q->where('branch_id', CompanyContext::branchId()))
            ->when(trim(PhoneInput::text($request, 'q')) !== '', fn ($q) => $q->where('name', 'like', '%'.addcslashes(trim(PhoneInput::text($request, 'q')), '%_\\').'%'));
        $filters = Columns::set([
            Columns::is('active', __('crm::webform.active'), 'is_active', ['1' => __('crm::webform.active'), '0' => __('crm::webform.closed')]),
        ]);
        $query = $base();
        $filters = $filters->plus(Standard::facets($base(), dates: 'created_at', branch: 'branch_id'));
        $filters->apply($query, $request);
        $forms = ListSort::apply($query, $request, ['name_az' => [['is_active', 'desc'], ['name', 'asc']], 'newest' => ['id', 'desc']])
            ->paginate(PerPage::of())->withQueryString();

        return view('crm::webform.index', [
            'menu' => $this->menu->forUser($request->user()),
            'filters' => Panel::of($filters, $base, $request),
            'forms' => $forms,
            'entries' => WebFormEntry::query()->whereIn('form_id', $forms->getCollection()->pluck('id'))
                ->selectRaw('form_id, count(*) as n')->groupBy('form_id')->pluck('n', 'form_id'),
        ]);
    }

    public function create(Request $request): View
    {
        return view('crm::webform.create', [
            'menu' => $this->menu->forUser($request->user()),
            'branches' => CompanyContext::branchId() === null
                ? Branch::query()->orderBy('name_en')->get()->mapWithKeys(fn ($b) => [$b->id => $b->name()])
                : collect(),
            'people' => $this->people(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $companyId = (int) CompanyContext::id();
        $data = $request->validate([
            'branch_id' => [CompanyContext::branchId() === null ? 'required' : 'nullable', 'integer',
                Rule::exists('branches', 'id')->where('company_id', $companyId)],
            'name' => ['required', 'string', 'max:150'],
            'owner_user_id' => ['required', 'integer'],
            'consent_text' => ['nullable', 'string', 'max:500'],
            'thank_you' => ['nullable', 'string', 'max:500'],
            'per_hour_limit' => ['nullable', 'integer', 'between:1,500'],
        ]);
        $data['branch_id'] = CompanyContext::branchId() ?? (int) $data['branch_id'];

        /* ⛔ লিডের মালিক এই কোম্পানির, লিড দেখার চাবিওয়ালা মানুষ */
        if (! $this->people()->has((int) $data['owner_user_id'])) {
            throw ValidationException::withMessages(['owner_user_id' => __('crm::webform.owner_not_allowed')]);
        }

        try {
            $form = $this->forms->create($companyId, $data);
        } catch (InvalidArgumentException $e) {
            throw ValidationException::withMessages(['name' => $e->getMessage()]);
        }

        return redirect()->route('crm.webform.show', $form->id)->with('saved', __('crm::campaign.saved'));
    }

    public function show(Request $request, int $form): View
    {
        $record = WebForm::query()->findOrFail($form);

        return view('crm::webform.show', [
            'menu' => $this->menu->forUser($request->user()),
            'form' => $record,
            'owner' => User::query()->whereKey($record->owner_user_id)->value('name'),
            'entries' => WebFormEntry::query()->where('form_id', $record->id)->orderByDesc('at')->orderByDesc('id')
                ->paginate(PerPage::of())->withQueryString(),
            'postUrl' => url('/api/v1/crm/forms/'.$record->token),
            'canManage' => $request->user()->can('crm.campaign.manage'),
        ]);
    }

    public function close(Request $request, int $form): RedirectResponse
    {
        $this->forms->close(WebForm::query()->findOrFail($form));

        return back()->with('saved', __('crm::webform.closed_now'));
    }

    /** কোম্পানির সচল মানুষ যাঁরা লিড দেখতে পান */
    private function people(): Collection
    {
        return User::query()
            ->whereHas('companies', fn ($q) => $q->whereKey(CompanyContext::id()))
            ->where('is_active', true)
            ->orderBy('name')
            ->get()
            ->filter(fn (User $u) => $u->can('sales.lead.view'))
            ->mapWithKeys(fn (User $u) => [(int) $u->id => $u->name]);
    }
}
