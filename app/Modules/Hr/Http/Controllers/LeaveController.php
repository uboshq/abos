<?php

declare(strict_types=1);

namespace App\Modules\Hr\Http\Controllers;

use App\Core\Concerns\SortsLists;
use App\Core\Engines\Duplication\DuplicationEngine;
use App\Core\Engines\NumberSeries\NumberSeriesEngine;
use App\Core\ListFilter\Standard;
use App\Core\Services\MenuBuilder;
use App\Core\Support\CompanyContext;
use App\Core\Support\PerPage;
use App\Core\Support\PhoneInput;
use App\Http\Controllers\Controller;
use App\Modules\Hr\Models\Employee;
use App\Modules\Hr\Models\LeaveApplication;
use App\Modules\Hr\Models\LeaveType;
use App\Modules\Hr\Models\MaternityDelivery;
use App\Modules\Hr\Services\LeaveService;
use App\Modules\Hr\Services\LeaveTypeDefaults;
use App\Modules\Hr\Services\MaternityDeliveryService;
use App\Modules\Hr\Support\BranchReach;
use App\Modules\Hr\Support\LeaveSigner;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * ছুটির আবেদন ও তার ধরন।
 */
class LeaveController extends Controller implements HasMiddleware
{
    use SortsLists;

    public function __construct(
        private readonly LeaveService $leave,
        private readonly MenuBuilder $menu,
    ) {}

    public static function middleware(): array
    {
        return [
            // ⓘ তালিকার দরজা নীতিতে ([[LeaveApplicationPolicy::viewAny()]]) — চাবি, বা দল থাকা ব্যবস্থাপক; মেনুর সারিও তাই
            new Middleware('can:viewAny,'.LeaveApplication::class, only: ['index']),
            new Middleware('can:hr.leave.view', only: ['create', 'types']),
            new Middleware('can:hr.leave.manage', only: ['store', 'cancel', 'storeType', 'updateType', 'switchType', 'installTypes']),
            // ⓘ চাবি দরজায়; "কার ছুটি" — কর্মীর নিজের ব্যবস্থাপক বা HR — সেবায় ([[LeaveSigner]], ঘাটতির তালিকা #১৫)
            new Middleware('can:hr.leave.approve', only: ['approve', 'reject', 'recordDelivery', 'signDelivery', 'rejectDelivery']),
        ];
    }

    public function index(Request $request): View
    {
        // ⭐ শাখার দেয়াল — কেবল নাগালের কর্মীদের আবেদন (চূড়ান্ত অডিট ⛔১৭, [[BranchReach]])
        // ⭐ আর হেডারের বাছা শাখা ([[BranchReach::viewing()]], fe, ২১ অক্টোবর ২০২৬)
        // ⭐ সাথে নিজের দলের আবেদন, নাগালের বাইরে হলেও — সারিতে বোতামের বদলে "HR-এর কাছে গেছে" ([[LeaveSigner::fallsToHr()]])
        // ⭐ চাবি ছাড়া ব্যবস্থাপক — কেবল নিজের দলের আবেদন, শাখার বাকিদের নয় (a6, ২১ অক্টোবর ২০২৬)
        $query = ($request->user()->can('hr.leave.view')
                ? LeaveSigner::listFor($request->user())
                : LeaveApplication::query()->whereIn('hr_leave_applications.employee_id', app(LeaveSigner::class)->teamOf($request->user())))
            ->with(['employee', 'leaveType', 'decider'])
            ->when($request->boolean('pending'), fn ($q) => $q->pending())
            // ⭐ কর্মীর নাম, কোড বা মোবাইলে খোঁজা — কর্মীর তালিকার একই খোঁজা ([[Employee::scopeSearch()]]); নাগালের দেয়াল ওপরেই
            ->when(is_string($request->query('q')) && filled($request->query('q')), fn ($q) => $q->whereHas('employee', fn ($e) => $e->search($request->query('q'))))
            ->tap(Standard::on(dates: 'created_at', picks: ['status' => [__('core.list_filter.status'), 'status', 'hr::kind.']], of: ['employee_id'], by: 'created_by'));

        $sort = $this->applySort($query, $request, $this->sorts());

        $applications = $query->paginate(PerPage::of())->withQueryString();

        return view('hr::leave.index', [
            'menu' => $this->menu->forUser($request->user()),
            'applications' => $applications,
            'onlyPending' => $request->boolean('pending'),
            'sortOptions' => $this->sortLabels(),
            'sort' => $sort,
        ]);
    }

    /**
     * আসন্ন ছুটি আগে — তালিকাটা খোলা হয় "কে কবে থাকবে না" জানতে।
     *
     * আবেদনের ক্রম দিয়েও সাজানো যায়: কে আগে চেয়েছিল, যেটা একই দিনে
     * দুইজন চাইলে কাজে লাগে।
     *
     * @return array<string, \Closure>
     */
    private function sorts(): array
    {
        return [
            'from_date' => fn ($q) => $q->orderByDesc('from_date')->orderByDesc('id'),
            'applied' => fn ($q) => $q->orderByDesc('id'),
            'employee' => fn ($q) => $q->orderBy('employee_id')->orderByDesc('from_date'),
        ];
    }

    /** @return array<string, string> */
    private function sortLabels(): array
    {
        return [
            'from_date' => __('hr::field.from_date'),
            'applied' => __('hr::sort.applied'),
            'employee' => __('hr::field.employee'),
        ];
    }

    public function create(Request $request): View
    {
        return view('hr::leave.create', [
            'menu' => $this->menu->forUser($request->user()),
            'employees' => $this->reach()->employees(Employee::query(), $request->user())->active()->orderBy('code')->get(),
            'types' => LeaveType::query()->active()->orderBy('code')->get(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $companyId = CompanyContext::id();

        $data = $request->validate([
            'employee_id' => ['required', 'integer',
                Rule::exists('hr_employees', 'id')->where('company_id', $companyId)],
            // ⛔ কেবল চালু ধরন — ফোনের একই নিয়ম (ec, Hr লাইন-নিরীক্ষা, ১৪ অক্টোবর ২০২৬, ⓘ১৭); ⓘ বানানো POST বন্ধ করা ধরনেও আবেদন বসাত
            'leave_type_id' => ['required', 'integer',
                Rule::exists('hr_leave_types', 'id')->where('company_id', $companyId)->where('is_active', true)->whereNull('deleted_at')],
            'from_date' => ['required', 'date'],
            'to_date' => ['required', 'date'],
            // ⛔ সাধারণ সংখ্যা, দশমিকের পরে বড়জোর এক ঘর — ec, Hr লাইন-নিরীক্ষা, ১৪ অক্টোবর ২০২৬ (ⓘ৯; [[LeaveIsCountedWhenItIsApprovedTest]]);
            // ⓘ "1e1" পরের হিসাবে (bcmath) ৫০০ দিত, আর "1.55" এক ঘরে মাপা হয়ে কোটা পার হত অথচ খাতায় 1.6 বসত
            'days' => ['required', 'decimal:0,1', 'regex:/^\d+(\.\d)?$/', 'gt:0', 'max:'.LeaveService::MAX_SPAN_DAYS],
            'reason' => ['nullable', 'string', 'max:500'],
            // ⭐ মাতৃত্বকালীন ছুটিতে প্রসবের সম্ভাব্য দিন (ধারা ৪৭; সেবা দেখে কখন লাগে)
            'expected_delivery_date' => ['nullable', 'date'],
        ], [
            'days.decimal' => __('hr::validation.days_format'),
            'days.regex' => __('hr::validation.days_format'),
            'leave_type_id.exists' => __('hr::validation.leave_type_closed'),
        ]);

        // ⓘ নাগাল পরের লাইনে; তালিকাটা নাগাল ধরে (দেখার শাখা নয়), তাই দেয়ালে খুঁজলে তালিকার নামেই ৪০৪
        $employee = Employee::acrossBranches()->findOrFail($data['employee_id']);
        abort_unless($this->reach()->reaches($request->user(), $employee), 403);

        $this->leave->apply(
            $employee,
            LeaveType::query()->findOrFail($data['leave_type_id']),
            $data['from_date'],
            $data['to_date'],
            (string) $data['days'],
            $data['reason'] ?? null,
            $data['expected_delivery_date'] ?? null,
        );

        return redirect()->route('hr.leave.index')
            ->with('saved', __('hr::message.leave_applied'));
    }

    public function approve(Request $request, int $application): RedirectResponse
    {
        $this->leave->approve(
            $this->reachable($request, $application),
            $request->user(),
            str(PhoneInput::posted($request, 'remarks'))->toString() ?: null,
        );

        return back()->with('saved', __('hr::message.leave_approved'));
    }

    public function reject(Request $request, int $application): RedirectResponse
    {
        $remarks = $request->validate([
            'remarks' => ['required', 'string', 'max:500'],
        ])['remarks'];

        $this->leave->reject(
            $this->reachable($request, $application),
            $request->user(),
            $remarks,
        );

        return back()->with('saved', __('hr::message.leave_rejected'));
    }

    public function cancel(Request $request, int $application): RedirectResponse
    {
        $this->leave->cancel($this->reachable($request, $application), $request->user());

        return back()->with('saved', __('hr::message.leave_cancelled'));
    }

    /**
     * ⭐ প্রসবের আসল দিন লেখা — কিছুই সরে না, অনুরোধ "সইয়ের অপেক্ষায়" (ধারা ৪৫; [[MaternityDeliveryService::record()]])।
     */
    public function recordDelivery(Request $request, int $application): RedirectResponse
    {
        $date = $request->validate(['actual_delivery_date' => ['required', 'date']])['actual_delivery_date'];

        app(MaternityDeliveryService::class)->record($this->reachable($request, $application)->load('leaveType'), (string) $date, $request->user());

        return back()->with('saved', __('hr::message.delivery_recorded'));
    }

    /** ⭐ "সই দিন" — তবেই ছুটির শেষ দিন সরে ([[MaternityDeliveryService::sign()]]) */
    public function signDelivery(Request $request, int $delivery): RedirectResponse
    {
        app(MaternityDeliveryService::class)->sign($this->reachableDelivery($request, $delivery), $request->user());

        return back()->with('saved', __('hr::message.delivery_signed_short'));
    }

    public function rejectDelivery(Request $request, int $delivery): RedirectResponse
    {
        $remarks = $request->validate(['remarks' => ['required', 'string', 'max:500']])['remarks'];

        app(MaternityDeliveryService::class)->reject($this->reachableDelivery($request, $delivery), $request->user(), $remarks);

        return back()->with('saved', __('hr::message.delivery_rejected'));
    }

    /** অনুরোধটা — কেবল কর্মী নাগালে থাকলে; নইলে ৪০৩ ([[reachable()]]-এর একই দেয়াল) */
    private function reachableDelivery(Request $request, int $delivery): MaternityDelivery
    {
        $found = MaternityDelivery::query()->findOrFail($delivery);
        $this->reachable($request, (int) $found->leave_application_id);

        return $found;
    }

    // ── ছুটির ধরন ─────────────────────────────────────────────────────

    public function types(Request $request): View
    {
        $find = is_string($request->query('q')) ? '%'.addcslashes(trim(PhoneInput::text($request, 'q')), '%_\\').'%' : '%%';
        $types = LeaveType::query()
            ->when($find !== '%%', fn ($q) => $q->where(fn ($w) => $w->where('code', 'like', $find)->orWhere('name_en', 'like', $find)->orWhere('name_bn', 'like', $find)))
            ->when(in_array($request->query('paid'), ['yes', 'no'], true), fn ($q) => $q->where('is_paid', $request->query('paid') === 'yes'))
            ->when($request->query('sort') === 'name', fn ($q) => $q->orderBy('name_en'))
            ->when($request->query('sort') === 'days', fn ($q) => $q->orderByDesc('days_per_year'))
            ->orderBy('code')->get();

        return view('hr::leave.types', [
            'menu' => $this->menu->forUser($request->user()),
            'types' => $types,
            'editing' => $editing = $request->user()->can('hr.leave.manage') && ctype_digit(PhoneInput::text($request, 'edit'))
                ? $this->ownType((int) PhoneInput::text($request, 'edit')) : null,
            'paidLocked' => $editing !== null && $this->typeIsUsed($editing),
            // ⭐ কোনো প্রমিত ধরন বাকি থাকলেই — নতুন প্রমিত ধরন (মাতৃত্বকালীন) চলতি কোম্পানিতেও পৌঁছায় ([[LeaveTypeDefaults]], a6, ২১ অক্টোবর ২০২৬)
            'canInstallDefaults' => app(LeaveTypeDefaults::class)->anyMissing(),
        ]);
    }

    public function storeType(Request $request): RedirectResponse
    {
        $data = $request->validate([
            // খালি রাখলে সিরিজ থেকে বসে — মালিকের নির্দেশ (২০২৬-০৮-০৭)
            'code' => ['nullable', 'string', 'max:32'],
            'name_en' => ['required', 'string', 'max:120'],
            'name_bn' => ['nullable', 'string', 'max:120'],
            'days_per_year' => ['required', 'numeric', 'min:0', 'max:365'],
            'is_paid' => ['nullable', 'boolean'],
        ]);

        /*
         * কোডটা এখানেই বসে, সার্ভিসে নয় — ছুটির ধরনের নিজের কোনো
         * সার্ভিস নেই, আর কেবল কোডের জন্য একটা বানানো মানে একটা ফাইল
         * বাড়ানো যাতে আর কিছুই থাকবে না।
         */
        $data['code'] = trim((string) ($data['code'] ?? '')) !== ''
            ? trim((string) $data['code'])
            : app(NumberSeriesEngine::class)->next('LVT');

        // ⭐ একই নামের ধরন দুবার নয় — নিশ্চিত করলে তবেই ([[DuplicationEngine]], Hr module.php-র duplicates)
        app(DuplicationEngine::class)->check(LeaveType::class, $data);

        LeaveType::create([
            ...$data,
            'is_paid' => $request->boolean('is_paid'),
            'is_active' => true,
            'created_by' => $request->user()?->id,
        ]);

        return back()->with('saved', __('hr::message.leave_type_created'));
    }

    /**
     * ⭐ ধরন শুধরানো — নাম, বছরের দিন; আগে ভুল লেখা ধরন শুধরানোর কোনো পথই ছিল না (২ জানুয়ারি ২০২৭)।
     *
     * ⛔ কোড বদলায় না — অর্জিত আর মাতৃত্বকালীন ছুটির নিয়ম কোড ধরে চলে ([[LeaveType::EARNED]])।
     * ⛔ আবেদন হয়ে গেলে "বেতনসহ" বদলায় না: বেতনের হিসাব সেটা ধরন থেকেই পড়ে, তাই বদলালে পুরনো ছুটির বেতন কাটা উল্টে যেত।
     */
    public function updateType(Request $request, int $type): RedirectResponse
    {
        $row = $this->ownType($type);
        $data = $request->validate([
            'name_en' => ['required', 'string', 'max:120'],
            'name_bn' => ['nullable', 'string', 'max:120'],
            // ⓘ মাতৃত্বকালীন ছুটি আইনের দিনের কম নয়
            'days_per_year' => ['required', 'numeric', 'min:'.($row->isMaternity() ? LeaveType::MATERNITY_DAYS : 0), 'max:365'],
            'is_paid' => ['nullable', 'boolean'],
        ]);
        $paid = $request->boolean('is_paid');

        if ($paid !== $row->is_paid && $this->typeIsUsed($row)) {
            throw ValidationException::withMessages(['is_paid' => __('hr::validation.leave_type_paid_locked')]);
        }

        app(DuplicationEngine::class)->check(LeaveType::class, $data, (int) $row->id);
        $row->fill([...$data, 'is_paid' => $paid])->save();

        return redirect()->route('hr.leave_type.index')->with('saved', __('hr::message.leave_type_updated'));
    }

    /** বন্ধ বা আবার চালু — ⓘ বন্ধ ধরনে নতুন আবেদন হয় না, পুরনো আবেদন আর হিসাব যেমন ছিল তেমনই */
    public function switchType(int $type): RedirectResponse
    {
        $row = $this->ownType($type);
        $row->forceFill(['is_active' => ! $row->is_active])->save();

        return back()->with('saved', __($row->is_active ? 'hr::message.leave_type_opened' : 'hr::message.leave_type_closed'));
    }

    /** ⛔ কেবল এই কোম্পানির নিজের ধরন — ভাগ করা তালিকার অন্য কোম্পানির ধরন দেখা যায়, বদলানো যায় না */
    private function ownType(int $type): LeaveType
    {
        return LeaveType::query()->where('company_id', CompanyContext::id())->findOrFail($type);
    }

    private function typeIsUsed(LeaveType $type): bool
    {
        // ⓘ দেয়াল ছাড়া গোনা — অন্য শাখার বা অন্য কোম্পানির আবেদনও এই ধরনের
        return LeaveApplication::query()->withoutGlobalScopes()->where('leave_type_id', $type->id)->exists();
    }

    /**
     * প্রমিত ছুটির ধরনগুলো — তালিকা [[LeaveTypeDefaults]]-এ (নতুন কোম্পানি আর কনসোলের একই তালিকা; a6, ২১ অক্টোবর ২০২৬)।
     *
     * বাংলাদেশের শ্রম আইনের প্রচলিত ভাগ। প্রতিষ্ঠান নিজের নীতি অনুযায়ী দিন বদলে নেবে — কিন্তু খালি তালিকা থেকে শুরু করতে হবে না।
     * ⓘ যা আছে তা আবার বসে না; কেবল বাকিগুলো।
     */
    public function installTypes(): RedirectResponse
    {
        app(LeaveTypeDefaults::class)->install();

        return back()->with('saved', __('hr::message.leave_types_installed'));
    }

    /**
     * আবেদনটা — কেবল কর্মী নাগালে থাকলে; নইলে ৪০৩ (চূড়ান্ত অডিট ⛔১৭)।
     *
     * ⛔ আগে `findOrFail` যেকোনো শাখার আবেদন খুলত: ঢাকায় সীমিত ব্যবস্থাপক নেত্রকোনার ছুটি অনুমোদন করতে পারতেন।
     */
    private function reachable(Request $request, int $application): LeaveApplication
    {
        $found = LeaveApplication::query()->with('employee')->findOrFail($application);

        abort_unless($this->reach()->reaches($request->user(), $found->employee), 403);

        return $found;
    }

    private function reach(): BranchReach
    {
        return app(BranchReach::class);
    }
}
