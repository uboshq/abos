<?php

declare(strict_types=1);

namespace App\Modules\Crm\Http\Controllers;

use App\Core\ListFilter\Columns;
use App\Core\ListFilter\ListSort;
use App\Core\ListFilter\Panel;
use App\Core\ListFilter\Standard;
use App\Core\Services\CustomFieldService;
use App\Core\Services\DataScope;
use App\Core\Services\ListExport;
use App\Core\Services\MenuBuilder;
use App\Core\Support\CompanyContext;
use App\Core\Support\PerPage;
use App\Core\Support\PhoneInput;
use App\Http\Controllers\Controller;
use App\Models\Branch;
use App\Models\CustomField;
use App\Models\CustomFieldValue;
use App\Models\User;
use App\Modules\Crm\Models\CustomObject;
use App\Modules\Crm\Models\CustomRecord;
use App\Modules\Crm\Services\CustomObjects;
use App\Modules\Customer\Models\Customer;
use App\Modules\Sales\Models\Lead;
use App\Modules\Sales\Services\LeadService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use InvalidArgumentException;

/**
 * নিজের ধরনের রেকর্ড — ধরন বানানো, ঘর যোগ/অবসর, সারি লেখা ও বদল ([[CustomObjects]])।
 *
 * ⛔ চাবি: crm.object.view দেখা (নিজের দায়িত্বের সারি); crm.object.all সবার সারি; crm.object.write লেখা-বদল;
 *   crm.object.design ধরন আর ঘর। দেখার শাখার সারিই; তালিকা x-ui.table — তাই "তালিকা নামানো" চাবিতে CSV।
 */
final class CustomObjectController extends Controller implements HasMiddleware
{
    public const SCREEN_MAX = 1000;

    public const EXPORT_MAX = 20000;

    public function __construct(
        private readonly CustomObjects $objects,
        private readonly CustomFieldService $fields,
        private readonly LeadService $leads,
        private readonly MenuBuilder $menu,
    ) {}

    public static function middleware(): array
    {
        return [
            new Middleware('can:crm.object.view'),
            new Middleware('can:crm.object.write', only: ['store', 'edit', 'update', 'destroy']),
            new Middleware('can:crm.object.design', only: ['define', 'addField', 'retireField', 'retire']),
        ];
    }

    public function index(Request $request): View
    {
        // ⭐ ABOS-এর তালিকার ছাঁচ (CO ২০ ডিসেম্বর ২০২৬) — খোঁজা (নাম), কীসের সাথে জোড়া প্যানেলে (গোনাসহ), সাজানো, পাতা
        $list = fn () => CustomObject::query()->when(trim(PhoneInput::text($request, 'q')) !== '',
            fn ($q) => $q->where(fn ($w) => $w->where('name_en', 'like', '%'.addcslashes(trim(PhoneInput::text($request, 'q')), '%_\\').'%')->orWhere('name_bn', 'like', '%'.addcslashes(trim(PhoneInput::text($request, 'q')), '%_\\').'%')));
        $filters = Columns::set([
            Columns::is('links_to', __('crm::object.links_to'), 'links_to',
                collect(CustomObject::LINKS)->mapWithKeys(fn ($l) => [$l => __('crm::object.links.'.$l)])->all()),
        ]);
        $query = $list();
        $filters = $filters->plus(Standard::facets($list(), dates: 'created_at', active: 'is_active', by: 'created_by'));
        $filters->apply($query, $request);

        return view('crm::object.index', [
            'menu' => $this->menu->forUser($request->user()),
            'filters' => Panel::of($filters, $list, $request),
            'objects' => ListSort::apply($query, $request, ['name_az' => ['name_en', 'asc'], 'name_za' => ['name_en', 'desc'], 'newest' => ['id', 'desc']])
                ->paginate(PerPage::of())->withQueryString(),
            'counts' => $this->records($request->user())->selectRaw('object_id, COUNT(*) as n')->groupBy('object_id')->pluck('n', 'object_id')->all(),
            'canDesign' => $request->user()->can('crm.object.design'),
        ]);
    }

    public function define(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'name_en' => ['required', 'string', 'max:120'],
            'name_bn' => ['nullable', 'string', 'max:120'],
            'links_to' => ['required', Rule::in(CustomObject::LINKS)],
        ]);
        $object = $this->step(fn () => $this->objects->define((int) CompanyContext::id(), $data, (int) $request->user()->id), 'name_en');

        return redirect()->route('crm.object.show', $object->id)->with('saved', __('crm::object.defined'));
    }

    public function show(Request $request, int $object): View
    {
        $kind = CustomObject::query()->findOrFail($object);
        $user = $request->user();
        $fields = $this->fields->fieldsFor($kind->entity());
        /* ⓘ পর্দায় ১০০০ (বেশি হলে বলা হয়); নামানো ফাইলে পুরোটা (২০,০০০ পর্যন্ত) — abos-64 */
        $cap = app(ListExport::class)->wanted() ? self::EXPORT_MAX : self::SCREEN_MAX;
        $rows = $this->records($user)->where('object_id', $kind->id)->orderByDesc('id')->limit($cap + 1)->get();
        $cut = $rows->count() > $cap;
        $rows = $rows->take($cap);
        $values = CustomFieldValue::query()->where('entity', $kind->entity())->whereIn('entity_id', $rows->pluck('id'))->get()
            ->groupBy('entity_id')->map(fn ($g) => $g->pluck('value', 'custom_field_id')->all())->all();

        return view('crm::object.show', [
            'menu' => $this->menu->forUser($user),
            'kind' => $kind,
            'fields' => $fields,
            'retired' => CustomField::query()->where('entity', $kind->entity())->where('is_active', false)->orderBy('sort')->get(),
            'rows' => $rows,
            'values' => $values,
            'customers' => $kind->links_to === 'customer' ? $this->customers($rows->pluck('customer_id')->filter()->all()) : [],
            'leads' => $kind->links_to === 'lead' ? $this->leadOptions($user, $rows->pluck('lead_id')->filter()->all()) : [],
            'owners' => User::query()->whereHas('companies', fn ($q) => $q->whereKey(CompanyContext::id()))->whereIn('id', $rows->pluck('owner_user_id')->filter()->unique())->pluck('name', 'id')->all(),
            'branches' => CompanyContext::branchId() === null
                ? Branch::query()->orderBy('name_en')->get()->mapWithKeys(fn ($b) => [$b->id => $b->name()])->all() : [],
            'canWrite' => $user->can('crm.object.write'),
            'canDesign' => $user->can('crm.object.design'),
            'cut' => $cut ? $cap : null,
            'types' => collect(CustomFieldService::TYPES)->mapWithKeys(fn ($t) => [$t => __('crm::object.types.'.$t)])->all(),
        ]);
    }

    public function addField(Request $request, int $object): RedirectResponse
    {
        $kind = CustomObject::query()->findOrFail($object);
        $data = $request->validate([
            'key' => ['required', 'string', 'max:64'],
            'label_en' => ['required', 'string', 'max:120'],
            'label_bn' => ['nullable', 'string', 'max:120'],
            'type' => ['required', Rule::in(CustomFieldService::TYPES)],
            'options' => ['nullable', 'string', 'max:1000'],
            'is_required' => ['nullable', 'boolean'],
        ]);
        $this->step(fn () => $this->objects->addField($kind, $data + ['is_required' => $request->boolean('is_required')]), 'key');

        return back()->with('saved', __('crm::object.field_added'));
    }

    public function retireField(int $object, int $field): RedirectResponse
    {
        $this->objects->retireField(CustomObject::query()->findOrFail($object), $field);

        return back()->with('saved', __('crm::object.field_retired'));
    }

    public function store(Request $request, int $object): RedirectResponse
    {
        $kind = CustomObject::query()->findOrFail($object);
        $data = $this->validated($request);
        $branchId = CompanyContext::branchId() ?? (int) ($data['branch_id'] ?? 0);
        /* ⛔ "সব শাখা" হেডারেও — কেবল নিজের দেখার শাখায় লেখা (abos-64) */
        $allowed = app(DataScope::class)->viewBranchIds($request->user());
        if ($allowed !== null && ! in_array($branchId, array_map('intval', $allowed), true)) {
            throw ValidationException::withMessages(['branch_id' => __('crm::object.branch_wrong')]);
        }
        $this->step(fn () => $this->objects->write($kind, $branchId, $data,
            (array) $request->input('custom', []), (int) $request->user()->id), 'title');

        return back()->with('saved', __('crm::object.saved'));
    }

    public function edit(Request $request, int $object, int $record): View
    {
        $kind = CustomObject::query()->findOrFail($object);
        $row = $this->records($request->user())->where('object_id', $kind->id)->findOrFail($record);

        return view('crm::object.edit', [
            'menu' => $this->menu->forUser($request->user()),
            'kind' => $kind,
            'row' => $row,
            'fields' => $this->fields->fieldsFor($kind->entity()),
            'values' => $this->fields->valuesFor($row),
            'customers' => $kind->links_to === 'customer' ? $this->customers([], (int) $row->branch_id) : [],
            'leads' => $kind->links_to === 'lead' ? $this->leadOptions($request->user(), array_filter([$row->lead_id])) : [],
            'people' => $request->user()->can('crm.object.all')
                ? User::query()->whereHas('companies', fn ($q) => $q->whereKey(CompanyContext::id()))->where('is_active', true)->orderBy('name')->pluck('name', 'id')->all()
                : [],
        ]);
    }

    public function update(Request $request, int $object, int $record): RedirectResponse
    {
        $kind = CustomObject::query()->findOrFail($object);
        $row = $this->records($request->user())->where('object_id', $kind->id)->findOrFail($record);
        $data = $this->validated($request, false);
        $this->step(fn () => $this->objects->write($kind, (int) $row->branch_id, $data, (array) $request->input('custom', []), (int) $request->user()->id, $row), 'title');

        return redirect()->route('crm.object.show', $kind->id)->with('saved', __('crm::object.saved'));
    }

    public function retire(int $object): RedirectResponse
    {
        $this->objects->retire(CustomObject::query()->findOrFail($object));

        return redirect()->route('crm.object.index')->with('saved', __('crm::object.retired_now'));
    }

    public function destroy(Request $request, int $object, int $record): RedirectResponse
    {
        $kind = CustomObject::query()->findOrFail($object);
        $this->objects->delete($this->records($request->user())->where('object_id', $kind->id)->findOrFail($record));

        return redirect()->route('crm.object.show', $kind->id)->with('saved', __('crm::object.deleted'));
    }

    /** ⛔ দেখার শাখার; crm.object.all না থাকলে কেবল নিজের দায়িত্বের সারি (বিক্রয়কর্মী নিজেরটাই দেখেন) */
    private function records(User $user): Builder
    {
        return CustomRecord::query()
            ->when(CompanyContext::branchId() !== null, fn ($q) => $q->where('branch_id', CompanyContext::branchId()))
            ->when(! $user->can('crm.object.all'), fn ($q) => $q->where('owner_user_id', $user->id));
    }

    /** @return array<string, mixed> */
    private function validated(Request $request, bool $new = true): array
    {
        /* ⛔ জোড়া লিড — যিনি লিখছেন তাঁর দেখার দেয়ালের ভেতরের হতে হবে */
        if ($request->filled('lead_id') && ! $this->leads->visibleTo($request->user())->whereKey((int) $request->input('lead_id'))->exists()) {
            throw ValidationException::withMessages(['lead_id' => __('crm::object.lead_wrong')]);
        }

        $data = $request->validate([
            'title' => ['required', 'string', 'max:191'],
            'branch_id' => [CompanyContext::branchId() === null && $new ? 'required' : 'nullable', 'integer',
                Rule::exists('branches', 'id')->where('company_id', CompanyContext::id())],
            'customer_id' => ['nullable', 'integer'],
            'lead_id' => ['nullable', 'integer'],
            'custom' => ['nullable', 'array'],
            'owner_user_id' => ['nullable', 'integer'],
        ]);

        /* ⛔ দায়িত্ব বদল কেবল crm.object.all চাবিতে — নইলে ঘরটা ফেলে দেওয়া হয় (abos-64) */
        if (! $request->user()->can('crm.object.all')) {
            unset($data['owner_user_id']);
        }

        return $data;
    }

    /**
     * @param  list<int>  $also
     * @return array<int, string>
     */
    private function customers(array $also, ?int $branchId = null): array /* ⓘ $also: জোড়া সারিগুলোর গ্রাহক — এখন কেবল নথির জন্য */
    {
        $branchId ??= CompanyContext::branchId();

        /* ⓘ কোম্পানি আর ডিলারের দেয়াল মডেলের নিজের স্কোপে (আগে withoutGlobalScopes ডিলারের দেয়াল খুলে দিত);
           বদলের পাতায় রেকর্ডের শাখা, নইলে হেডারে বাছা শাখা */
        return Customer::query()
            ->when($branchId !== null, fn ($q) => $q->where('branch_id', $branchId), fn ($q) => $q->inViewedBranch())
            ->orderBy('name_en')->limit(500)->get(['id', 'code', 'name_en'])
            ->mapWithKeys(fn ($c) => [(int) $c->id => $c->code.' · '.$c->name_en])->all();
    }

    /**
     * ⛔ লিড দেখার দেয়াল — বিক্রয়কর্মী নিজের লিডই বাছতে পারেন
     *
     * @param  list<int>  $also
     * @return array<int, string>
     */
    private function leadOptions(User $user, array $also): array
    {
        return $this->leads->visibleTo($user)
            ->where(fn ($q) => $q->whereIn('status', [Lead::NEW, Lead::CONTACTED, Lead::QUALIFIED])->orWhereIn('id', $also))
            ->orderByDesc('id')->limit(300)->get(['id', 'document_no', 'name'])
            ->mapWithKeys(fn (Lead $l) => [(int) $l->id => $l->document_no.' · '.$l->name])->all();
    }

    /**
     * @template T
     *
     * @param  callable(): T  $fn
     * @return T
     */
    private function step(callable $fn, string $field): mixed
    {
        try {
            return $fn();
        } catch (InvalidArgumentException $e) {
            throw ValidationException::withMessages([$field => $e->getMessage()]);
        }
    }
}
