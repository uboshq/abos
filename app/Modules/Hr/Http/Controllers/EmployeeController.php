<?php

declare(strict_types=1);

namespace App\Modules\Hr\Http\Controllers;

use App\Core\Concerns\SortsLists;
use App\Core\ListFilter\Standard;
use App\Core\Security\FieldSecurity;
use App\Core\Services\DataScope;
use App\Core\Services\MenuBuilder;
use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Core\Support\PerPage;
use App\Core\Support\PhoneInput;
use App\Http\Controllers\Controller;
use App\Models\Branch;
use App\Models\User;
use App\Models\UserDataScope;
use App\Modules\Hr\Models\Employee;
use App\Modules\Hr\Models\LeaveType;
use App\Modules\Hr\Models\PaymentChange;
use App\Modules\Hr\Services\AttendanceService;
use App\Modules\Hr\Services\EmployeePhotoService;
use App\Modules\Hr\Services\EmployeeService;
use App\Modules\Hr\Services\JobHistory;
use App\Modules\Hr\Services\LeaveService;
use App\Modules\Hr\Services\PaymentChanges;
use App\Modules\Hr\Services\ProvidentFund;
use App\Modules\Hr\Services\SalaryStructureService;
use App\Modules\Hr\Services\SensitiveViews;
use App\Modules\Hr\Support\BranchReach;
use App\Modules\MasterData\Models\Department;
use App\Modules\MasterData\Models\Designation;
use App\Modules\MasterData\Models\EmploymentType;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * কর্মীর তালিকা ও ফর্ম।
 */
class EmployeeController extends Controller implements HasMiddleware
{
    use SortsLists;

    public function __construct(
        private readonly EmployeeService $employees,
        private readonly SalaryStructureService $salaries,
        private readonly MenuBuilder $menu,
        private readonly SettingsService $settings,
        private readonly AttendanceService $attendance,
        private readonly LeaveService $leaves,
    ) {}

    public static function middleware(): array
    {
        return [
            new Middleware('can:hr.employee.view', only: ['index', 'show']),
            new Middleware('can:hr.employee.manage', only: ['create', 'store', 'edit', 'update', 'destroy']),
            // ⓘ সই আর ফেরানো — কর্মীর পাতা দেখার চাবি; বাকিটা [[PaymentChanges]] নিজে দেখে (সইয়ের চাবি, লেখক নন)
            new Middleware('can:hr.employee.view', only: ['approvePaymentChange', 'rejectPaymentChange']),
        ];
    }

    public function index(Request $request): View
    {
        $query = Employee::query()
            ->search($request->query('q'))
            ->with(['department', 'designation', 'employmentType'])
            ->tap(Standard::on(dates: 'created_at', active: 'is_active', branch: 'branch_id', by: 'created_by'));

        /*
         * ⓘ শাখায় সীমিত ব্যবহারকারী কেবল নিজের শাখার কর্মী দেখেন — ঠিক
         * [[EmployeePolicy]]-র নিয়মেই। ⚠️ তালিকা আর পাতা দুই নিয়মে চললে
         * তালিকায় এমন সারি থাকত যেটা চাপলে ৪০৩ আসে।
         */
        // ⭐ আর হেডারের বাছা শাখা — একটা শাখা বাছা থাকলে কেবল তার কর্মী (মালিকের নিয়ম; [[BranchReach::viewing()]], fe, ২১ অক্টোবর ২০২৬)
        app(BranchReach::class)->employeesInView($query, $request->user());

        /*
         * ছেড়ে যাওয়া কর্মীরা ডিফল্টে তালিকায় নেই।
         *
         * সুইচটা কোম্পানির, কিন্তু পর্দার চেকবক্সও আছে — কারণ "গত বছর
         * কে কে ছিল" প্রশ্নটা মাঝে মাঝে ওঠে, আর তার জন্য সেটিংসে গিয়ে
         * সুইচ বদলে আবার ফিরে আসাটা কাজের পথ নয়।
         */
        $showLeft = $request->boolean('left')
            || (bool) $this->settings->get('hr.show_left_employees');

        if (! $showLeft) {
            $query->whereNull('leaving_date');
        }

        $sort = $this->applySort($query, $request, [
            'code' => fn ($q) => $q->orderBy('code'),
            'name' => fn ($q) => $q->orderBy('name_en'),
            'newest' => fn ($q) => $q->orderByDesc('joining_date')->orderByDesc('id'),
            'department' => fn ($q) => $q->orderBy('department_id')->orderBy('code'),
        ]);

        return view('hr::employee.index', [
            'menu' => $this->menu->forUser($request->user()),
            'employees' => $query->paginate(PerPage::of())->withQueryString(),
            'q' => $request->query('q'),
            'sort' => $sort,
            'sortOptions' => $this->sortLabels(),
            'showLeft' => $showLeft,
        ]);
    }

    public function create(Request $request): View
    {
        /*
         * ⓘ আলাদা ভেরিয়েবল, কারণ `formData()`-রও ওটা লাগে — সম্পাদনার
         * সময় কর্মীর নিজের ব্যবহারকারীকে ড্রপডাউনে রাখতে।
         */
        $employee = new Employee([
            'joining_date' => now()->toDateString(),
            'payment_method' => 'cash',
            'is_active' => true,
        ]);

        return view('hr::employee.form', [
            'menu' => $this->menu->forUser($request->user()),
            'employee' => $employee,
            ...$this->formData($employee),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $this->checkPhoto($request);
        $employee = $this->employees->create($this->validated($request));
        $this->savePhoto($request, $employee);

        // ⓘ প্রথম ব্যাংক/MFS তথ্য দ্বিতীয় সইয়ের অপেক্ষায় — সেটাই বলা (fe, ২১ অক্টোবর ২০২৬; [[EmployeeService::create()]])
        return redirect()
            ->route('hr.employee.salary', $employee)
            ->with('saved', app(PaymentChanges::class)->pendingFor($employee) === null
                ? __('hr::message.employee_created')
                : __('hr::payment_change.waiting_saved'));
    }

    public function show(Request $request, Employee $employee): View
    {
        $this->authorize('view', $employee);

        $seesSalary = (bool) $request->user()?->can('viewSalary', $employee);

        // ⭐ কে কার বেতন বা পরিচয় দেখলেন — নিরীক্ষায়, অঙ্ক ছাড়া (ঘাটতির তালিকা #১৮; [[SensitiveViews]])
        if ($seesSalary) {
            app(SensitiveViews::class)->seen($employee, 'salary_viewed', $employee);
        }
        if (FieldSecurity::visible($employee, 'national_id')) {
            app(SensitiveViews::class)->seen($employee, 'identity_viewed', $employee);
        }

        $employee->load(['department', 'designation', 'employmentType', 'branch', 'creator', 'user', 'photo',
            'reportsTo.designation', 'reports' => fn ($q) => $q->active()->with('designation')->orderBy('name_en')]);

        /*
         * ⭐ হাজিরা ও ছুটি — প্রোফাইলের দ্বিতীয় কার্ড, মালিকের অনুমোদিত নকশা (১ অক্টোবর ২০২৬)।
         *
         * ⓘ মাসটা ঠিকানায় (`?month=2026-09`), যাতে "সেপ্টেম্বরটা দেখো" বলে লিংক পাঠানো যায়; ভুল লেখা
         * এলে চলতি মাস। ⚠️ নিজ নিজ চাবি — হাজিরা `hr.attendance.view`, ছুটি `hr.leave.view`; প্রোফাইল
         * খোলার চাবি দিয়ে বাকি দুইটা খোলে না। শাখার বেড়া উপরের `authorize('view')`-এ আগেই পেরোনো।
         */
        $month = preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', PhoneInput::text($request, 'month'))
            ? Carbon::parse(PhoneInput::moment(PhoneInput::text($request, 'month').'-01') ?? 'now')->startOfMonth()
            : now()->startOfMonth();

        $seesAttendance = (bool) $request->user()?->can('hr.attendance.view');
        $seesLeave = (bool) $request->user()?->can('hr.leave.view');

        return view('hr::employee.show', [
            'menu' => $this->menu->forUser($request->user()),
            'employee' => $employee,
            'components' => $seesSalary ? $this->salaries->componentsOn($employee, now()) : [],
            'totals' => $seesSalary ? $this->salaries->totalsOn($employee, now()) : null,
            // ⭐ ভবিষ্য তহবিলের খাতা — বেতনের চাবিতে, নিশ্চিত রানের স্লিপ থেকে (a6, ২১ অক্টোবর ২০২৬; [[ProvidentFund::ledgerOf()]])
            'pfLedger' => $seesSalary ? app(ProvidentFund::class)->ledgerOf($employee) : [],
            'month' => $month,
            'attendance' => $seesAttendance ? [
                'summary' => $this->attendance->monthlySummary($employee, $month),
                'days' => $this->attendance->days($employee, $month),
            ] : null,
            'leave' => $seesLeave
                ? LeaveType::query()->active()->orderBy('code')->get()
                    ->map(fn (LeaveType $type) => ['type' => $type] + $this->leaves->balance($employee, $type, $month->copy()->endOfMonth()))
                    ->all()
                : null,

            /*
             * ⭐ চাকরি ছাড়লে না-নেওয়া অর্জিত ছুটির টাকা — বেতন আর ছুটির দুই চাবিতেই (টাকার অঙ্ক বেতনের চাবির পেছনে); ছাড়ার তারিখ বসানো থাকলে
             * সেদিনের, নইলে আজকের ([[LeaveService::earnedLeaveEncashment()]]; ধারা ১১, ১১৭, ২(৪৫); a6, ২১ অক্টোবর ২০২৬)।
             */
            'encashment' => $seesSalary && $seesLeave
                ? ['on' => ($employee->leaving_date ?? now())->toDateString()]
                    + $this->leaves->earnedLeaveEncashment($employee, ($employee->leaving_date ?? now())->copy())
                : null,

            // ⭐ চাকরির ইতিহাস — নিরীক্ষার খাতা থেকে ([[JobHistory]]); প্রোফাইল খোলার চাবিতেই, কারণ পদবি-বিভাগ এখানে আগে থেকেই খোলা
            'history' => app(JobHistory::class)->of($employee),

            // ⭐ বেতনের ঠিকানার অপেক্ষার বদল (#৮) — পাতার মাথায়, সই আর ফেরানোর বোতামসহ
            'paymentChange' => app(PaymentChanges::class)->pendingFor($employee),
        ]);
    }

    /** ⭐ দ্বিতীয় হাতের সই — বেতনের ঠিকানা এখন বসে (#৮, ২০ অক্টোবর ২০২৬) */
    public function approvePaymentChange(Request $request, Employee $employee, PaymentChange $change): RedirectResponse
    {
        $this->authorize('view', $employee);
        abort_unless((int) $change->employee_id === (int) $employee->id, 404);

        $after = app(PaymentChanges::class)->approve($change, $request->user());

        // ⓘ কোম্পানির নিজের কয়েক ধাপের ছকে এটা শেষ সই না-ও হতে পারে — তখন "বসেছে" বলা মিথ্যা (a6, ২১ অক্টোবর ২০২৬)
        return redirect()->route('hr.employee.show', $employee)->with('saved', $after->status === PaymentChange::APPLIED
            ? __('hr::payment_change.applied')
            : __('hr::payment_change.signed_waiting'));
    }

    /** না — বা লেখক নিজে ফিরিয়ে নিলেন; কর্মীর সারি যেমন ছিল */
    public function rejectPaymentChange(Request $request, Employee $employee, PaymentChange $change): RedirectResponse
    {
        $this->authorize('view', $employee);
        abort_unless((int) $change->employee_id === (int) $employee->id, 404);

        app(PaymentChanges::class)->reject($change, $request->user(), str(PhoneInput::posted($request, 'note'))->toString());

        return redirect()->route('hr.employee.show', $employee)->with('saved', __('hr::payment_change.rejected'));
    }

    public function edit(Request $request, Employee $employee): View
    {
        $this->authorize('update', $employee);

        return view('hr::employee.form', [
            'menu' => $this->menu->forUser($request->user()),
            'employee' => $employee,
            ...$this->formData($employee),
        ]);
    }

    public function update(Request $request, Employee $employee): RedirectResponse
    {
        $this->authorize('update', $employee);

        $this->checkPhoto($request, $employee);

        // ⓘ বেতনের ঠিকানার নতুন অপেক্ষার বদল হলে সেটাই বলা — "সংশোধিত" বললে মানুষ ভাবতেন নতুন হিসাবে বেতন যাবে
        $before = app(PaymentChanges::class)->pendingFor($employee)?->id;
        $this->employees->update($employee, $this->validated($request, $employee));
        $after = app(PaymentChanges::class)->pendingFor($employee)?->id;
        $this->savePhoto($request, $employee);

        return redirect()
            ->route('hr.employee.show', $employee)
            ->with('saved', $after !== null && $after !== $before
                ? __('hr::payment_change.waiting_saved')
                : __('hr::message.employee_updated'));
    }

    /**
     * ⭐ ছবি — মালিক, ২ অক্টোবর ২০২৬। সারি সেভের **আগে** যাচাই, যাতে ভুল ফাইলে ফর্মের বাকিটাও না বসে আর মানুষ
     * একবারেই ভুলটা দেখেন। ⚠️ `mimes` ব্রাউজারের কথা মানে; [[EmployeePhotoService::looksLikeAnImage()]] ফাইলের ভেতরটা পড়ে।
     */
    private function checkPhoto(Request $request, ?Employee $employee = null): void
    {
        if (! $request->hasFile('photo')) {
            /*
             * ⛔ ছবি বাধ্যতামূলক — মালিক, ৩ অক্টোবর ২০২৬: "Chobi Mendetory"।
             * ⓘ নতুন কর্মী ছবি ছাড়া নয়; পুরনো কর্মীর ছবি না থাকলে পরের সম্পাদনায় দিতে হয় — এভাবে সবার ছবি ধীরে
             * ধীরে আসে। ছবি একবার থাকলে প্রতিবার আবার তুলতে হয় না।
             */
            if ($employee?->photo_attachment_id === null) {
                throw ValidationException::withMessages(['photo' => __('hr::validation.photo_required')]);
            }

            return;
        }

        $request->validate([
            'photo' => ['file', 'mimes:jpeg,jpg,png,webp', 'max:'.(int) (EmployeePhotoService::MAX_BYTES / 1024)],
        ]);

        if (! app(EmployeePhotoService::class)->looksLikeAnImage($request->file('photo'))) {
            throw ValidationException::withMessages(['photo' => __('hr::validation.photo_only')]);
        }
    }

    private function savePhoto(Request $request, Employee $employee): void
    {
        if ($request->hasFile('photo')) {
            app(EmployeePhotoService::class)->replace($employee, $request->file('photo'), $request->user()?->id);
        }
    }

    /** চাকরির অবসান — মোছা নয়, কারণ পুরনো বেতনশিটে নামটা লাগে। */
    public function destroy(Request $request, Employee $employee): RedirectResponse
    {
        $this->authorize('delete', $employee);

        $date = $request->validate([
            'leaving_date' => ['required', 'date'],
        ])['leaving_date'];

        $this->employees->endEmployment($employee, $date);

        return redirect()
            ->route('hr.employee.show', $employee)
            ->with('saved', __('hr::message.employment_ended'));
    }

    /**
     * @return array<string, mixed>
     */
    private function validated(Request $request, ?Employee $employee = null): array
    {
        $companyId = CompanyContext::id();

        /*
         * পরিচয়ের ঘরগুলো দেখার অনুমতি না থাকলে সেগুলো এখানেই ঝরে যায়।
         *
         * ── কেন কেবল ফর্ম থেকে তুলে দেওয়া যথেষ্ট নয় ─────────────────
         * ফর্মে ঘরটা না থাকলেও একটা হাতে বানানো POST-এ `national_id`
         * পাঠিয়ে দেওয়া যায় — আর তাতে **কেউ না দেখেই একজনের জাতীয়
         * পরিচয়পত্রের নম্বর বদলে দিতে পারতেন**, যেটা ফাঁসের চেয়েও
         * খারাপ: ভুল তথ্যটা তখন খাতায় বসে থাকে।
         *
         * অনুপস্থিত চাবি `$employee->update($data)` ছোঁয় না, তাই
         * আগের মানটা যেমন ছিল তেমনই থাকে।
         */
        foreach (Employee::GUARDED as $guarded) {
            if (! FieldSecurity::visible(Employee::class, $guarded)) {
                $request->request->remove($guarded);
            }
        }

        $data = $request->validate([
            // খালি রাখলে সিরিজ থেকে বসে — EmployeeService::create() দেখুন
            'code' => ['nullable', 'string', 'max:32'],
            'name_en' => ['required', 'string', 'max:120'],
            'name_bn' => ['nullable', 'string', 'max:120'],
            'father_name' => ['nullable', 'string', 'max:120'],
            'mobile' => ['nullable', 'string', 'max:32'],
            'email' => ['nullable', 'email', 'max:120'],
            'national_id' => ['nullable', 'string', 'max:32'],
            // ⭐ e-TIN — বাংলাদেশের করদাতা নম্বর, ১২ অঙ্ক (আয়কর আইন ২০২৩; a6, ২১ অক্টোবর ২০২৬)
            'e_tin' => ['nullable', 'string', 'regex:/^\d{12}$/'],

            // ⭐ প্রোফাইলের মানুষটা — মালিকের অনুমোদিত নকশা, ২ অক্টোবর ২০২৬। সবই ঐচ্ছিক: পুরনো কর্মীদের এগুলো কেউ লেখেনি।
            'date_of_birth' => ['nullable', 'date', 'before:today'],
            'mother_name' => ['nullable', 'string', 'max:150'],
            'blood_group' => ['nullable', Rule::in(Employee::BLOOD_GROUPS)],
            // ⭐ লিঙ্গ — পরিচয়ের চাবির পেছনে, উপরের দুই পাহারায় ([[Employee::GUARDED]]; a6, ২১ অক্টোবর ২০২৬)
            'gender' => ['nullable', Rule::in(Employee::GENDERS)],
            // ⭐ জীবিত সন্তান — মাতৃত্বকালীন সুবিধার শর্ত (ধারা ৪৬(৩)); খালি = তথ্য নেই
            'surviving_children' => ['nullable', 'integer', 'min:0', 'max:30'],
            'present_address' => ['nullable', 'string', 'max:500'],
            'permanent_address' => ['nullable', 'string', 'max:500'],
            'emergency_name' => ['nullable', 'string', 'max:150'],
            'emergency_relation' => ['nullable', 'string', 'max:60'],
            'emergency_mobile' => ['nullable', 'string', 'max:20'],

            /*
             * ⭐ যাঁর অধীনে — একই কোম্পানির কর্মী, নিজে নন, আর চক্র নয়।
             * ⛔ কোম্পানির দেয়াল ছাড়া এক কোম্পানির কর্মীকে অন্য কোম্পানির ম্যানেজারের নিচে বসানো যেত, আর প্রোফাইলে
             * সেই ম্যানেজারের নাম-পদবি পড়া যেত। ⛔ চক্র (ক→খ→ক) হলে রিপোর্টিং লাইন আঁকতে গিয়ে ঘুরতেই থাকত।
             */
            'reports_to_employee_id' => ['nullable', 'integer',
                Rule::exists('hr_employees', 'id')->where('company_id', $companyId)->whereNull('deleted_at'),
                // ⛔ শাখার দেয়াল — নাগালের বাইরের কর্মীকে ম্যানেজার বানানো যায় না (পুনঃঅডিট ৯ অক্টোবর ২০২৬, HR ১০; [[formData()]]-এর তালিকার একই নিয়ম)
                function (string $attribute, mixed $value, \Closure $fail) use ($request, $employee): void {
                    // ⓘ আগে থেকে বসানো ম্যানেজার অপরিবর্তিত থাকলে আটকায় না — নাম শুধরাতে গিয়ে সেভ আটকে যেত
                    if ($employee !== null && (int) $value === (int) $employee->reports_to_employee_id) {
                        return;
                    }

                    if (! app(BranchReach::class)->reaches($request->user(), Employee::acrossBranches()->find($value))) {
                        $fail(__('hr::validation.manager_out_of_reach'));
                    }
                },
                function (string $attribute, mixed $value, \Closure $fail) use ($employee): void {
                    if ($employee === null) {
                        return;
                    }

                    $seen = [];
                    for ($id = (int) $value; $id > 0 && ! isset($seen[$id]); $id = (int) Employee::acrossBranches()->whereKey($id)->value('reports_to_employee_id')) {
                        if ($id === (int) $employee->id) {
                            $fail(__('hr::validation.reports_to_loop'));

                            return;
                        }
                        $seen[$id] = true;
                    }
                }],

            /*
             * ⛔ সীমিত নাগালের মানুষ কর্মীকে "কোনো শাখা নয়"-তে সরাতে পারেন না — ec, Hr লাইন-নিরীক্ষা, ১৪ অক্টোবর ২০২৬
             * ([[TheSmallHrWallsHoldTest]])। ⓘ ঘরটা `nullable`, আর খালি মানে নিচের নাগালের পাহারা চলেই না; শাখাহীন কর্মী সব শাখার
             * নাগালে ([[BranchReach]]), তাই এক শাখার HR খালি পাঠিয়ে নিজের কর্মীকে সবার চোখে খুলে দিতেন। আগে থেকেই শাখাহীন (প্রধান
             * অফিসের) কর্মী শাখাহীন রেখে সেভ করা আটকায় না — সেটা সরানো নয়।
             */
            'branch_id' => [
                Rule::requiredIf(fn (): bool => app(BranchReach::class)->branches($request->user()) !== null
                    && ! ($employee !== null && $employee->branch_id === null)),
                'nullable', 'integer',
                Rule::exists('branches', 'id')->where('company_id', $companyId),
                // ⓘ নিজের নাগালের বাইরের শাখায় কর্মী বসানো যায় না — নাহলে
                // বসিয়েই তিনি আর তাঁকে দেখতে পেতেন না
                function (string $attribute, mixed $value, \Closure $fail) use ($request): void {
                    if (! app(DataScope::class)->allows($request->user(), UserDataScope::BRANCH, (int) $value)) {
                        $fail(__('hr::validation.branch_out_of_reach'));
                    }
                }],
            'department_id' => ['nullable', 'integer',
                Rule::exists('mdm_departments', 'id')->where('company_id', $companyId)],
            'designation_id' => ['nullable', 'integer',
                Rule::exists('mdm_designations', 'id')->where('company_id', $companyId)],
            'employment_type_id' => ['nullable', 'integer',
                Rule::exists('mdm_employment_types', 'id')->where('company_id', $companyId)],

            /*
             * ব্যবহারকারীর সাথে জোড়া একটাই কর্মীতে।
             *
             * দুইজন কর্মী এক লগইনে বাঁধা থাকলে "এই এন্ট্রিটা কে করেছে"
             * প্রশ্নের দুইটা উত্তর হত।
             */
            /*
             * ⛔ এই কোম্পানির ব্যবহারকারীই — পুরো-ERP পুনঃঅডিট, ৯ অক্টোবর ২০২৬ (HR ১০; [[AnEmployeeIsTiedOnlyToThisCompanysPeopleTest]])।
             * ⓘ `exists:users,id` যেকোনো কোম্পানির লগইন মেনে নিত — অন্য কোম্পানির মানুষ এই কোম্পানির কর্মী হয়ে তাঁর দাবি আর অগ্রিম
             * চাইতে পারতেন। [[User]] কোম্পানির ছাঁকনি পায় না, তাই পিভট ধরে হাতে ([[taggableUsers()]]-এর একই নিয়ম)।
             */
            'user_id' => ['nullable', 'integer',
                function (string $attribute, mixed $value, \Closure $fail) use ($companyId): void {
                    if (! User::query()->whereKey($value)->whereHas('companies', fn ($q) => $q->whereKey($companyId))->exists()) {
                        $fail(__('hr::validation.user_not_in_company'));
                    }
                },
                Rule::unique('hr_employees', 'user_id')
                    ->where('company_id', $companyId)
                    ->ignore($employee?->id)
                    ->whereNull('deleted_at')],

            'joining_date' => ['required', 'date'],
            'leaving_date' => ['nullable', 'date'],

            'payment_method' => ['required', Rule::in(Employee::PAYMENT_METHODS)],
            'bank_name' => ['nullable', 'string', 'max:120'],
            'bank_branch' => ['nullable', 'string', 'max:120'],
            'bank_account_name' => ['nullable', 'string', 'max:120'],
            'bank_account_no' => ['nullable', 'string', 'max:64'],
            'bank_routing_no' => ['nullable', 'string', 'max:32'],
            'mfs_number' => ['nullable', 'string', 'max:32'],
        ], [
            'branch_id.required' => __('hr::validation.branch_required'),
            'e_tin.regex' => __('hr::validation.e_tin_shape'),
        ]);

        /*
         * ⛔ যাচাইয়ের পরেও আবার — ec, Hr লাইন-নিরীক্ষা, ১৪ অক্টোবর ২০২৬। ⓘ উপরের ছাঁকনি কেবল ফর্মের ঘর সরায়, অথচ `validate()`
         * ঠিকানার query-ও পড়ে: `PUT /hr/employees/12?bank_account_no=…` পাঠালে পরিচয়ের চাবি ছাড়াই ব্যাংকের নম্বর বদলাত, আর পরের
         * ব্যাংক-ফাইল বেতন সেই হিসাবে পাঠাত — যিনি বদলালেন তিনি আগের নম্বরটা কখনো দেখেননি।
         */
        foreach (Employee::GUARDED as $guarded) {
            if (! FieldSecurity::visible(Employee::class, $guarded)) {
                unset($data[$guarded]);
            }
        }

        return $data;
    }

    /**
     * @return array<string, mixed>
     */
    /**
     * ⓘ `$employee` লাগে শুধু একটা কারণে: সম্পাদনার সময় তাঁর নিজের
     * ব্যবহারকারীটা ড্রপডাউনে রাখতে (`taggableUsers`)। নতুন কর্মীর
     * বেলায় খালি মডেলটাই যথেষ্ট, তার `id` নেই।
     *
     * @return array<string, mixed>
     */
    private function formData(Employee $employee): array
    {
        return [
            'branches' => Branch::query()->orderBy('code')->get(),
            'departments' => Department::query()->active()->orderBy('code')->get(),
            'designations' => Designation::query()->active()->orderBy('code')->get(),
            'employmentTypes' => EmploymentType::query()->active()->orderBy('code')->get(),
            'paymentMethods' => Employee::PAYMENT_METHODS,
            'taggableUsers' => $this->taggableUsers($employee),
            'bloodGroups' => Employee::BLOOD_GROUPS,
            'genders' => Employee::GENDERS,

            // ⓘ যাঁর অধীনে বসানো যায় — এই কোম্পানির চালু কর্মীরা, নিজে বাদ
            // ⛔ শাখার দেয়াল — কর্মী মডেলে শাখার স্কোপ নেই, তাই তালিকায় অন্য শাখার সবার নাম-পদবি আসত (পুনঃঅডিট ৯ অক্টোবর ২০২৬, HR ১০)
            // ⓘ নাগাল ঠিক করে whereIn; দেয়ালে পড়লে অন্য শাখার এখনকার ম্যানেজার তালিকা থেকে পড়ে সেভে সংযোগ মুছত
            'managers' => Employee::acrossBranches()->active()
                ->where(fn ($q) => $q->whereIn('id', app(BranchReach::class)->employees(Employee::query(), request()->user())->select('id'))
                    // ⓘ এখনকার ম্যানেজার নাগালের বাইরে হলেও তালিকায় থাকেন — নইলে সেভ চাপলেই সংযোগটা নীরবে মুছত
                    ->when($employee->reports_to_employee_id, fn ($w, $id) => $w->orWhere('id', $id)))
                ->when($employee->exists, fn ($q) => $q->whereKeyNot($employee->id))
                ->with('designation')->orderBy('name_en')->get(),
        ];
    }

    /**
     * ⛔ যে ব্যবহারকারীদের সাথে এই কর্মীকে জোড়া যায় — ১৩ সেপ্টেম্বর ২০২৬।
     *
     * ── কী ভাঙা ছিল ─────────────────────────────────────────────────
     * `hr_employees.user_id` কলামটা **২০২৬-০৮-০৯ থেকেই আছে**, মডেলের
     * `$fillable`-এ আছে, `user()` সম্পর্ক আছে, আর নিচে `validated()`-এ
     * তার জন্য একটা যত্ন করে লেখা নিয়মও আছে (nullable + exists +
     * unique), পাশে মন্তব্য: *"দুইজন কর্মী এক লগইনে বাঁধা থাকলে 'এই
     * এন্ট্রিটা কে করেছে' প্রশ্নের দুইটা উত্তর হত।"*
     *
     * ⛔ কিন্তু **ফর্মে ঘরটা কোনোদিন আঁকা হয়নি**, আর তালিকাটাও কখনো
     * পাঠানো হয়নি। ⚠️ অর্থাৎ ভ্যালিডেশনটা এমন একটা ঘর পাহারা দিচ্ছিল
     * **যা কেউ পাঠাতেই পারত না** — নিয়ম লেখা, অথচ অপৌঁছানো।
     *
     * ⓘ ফলটা কেবল এই পর্দার নয়: ফুটারে কর্মীর **পদবি** দেখাতে হলে এই
     * সংযোগটাই লাগে, আর সংযোগ না থাকায় কারও পদবিই জানা যেত না।
     *
     * ── ⚠️ কোম্পানির ছাঁকনি — এটা ঐচ্ছিক নয় ─────────────────────────
     * [[User]] [[BaseEntity]]-র গ্লোবাল স্কোপ পায় না; সে `companies`
     * পিভটে ঝোলে, তাই ছাঁকনিটা **হাতে বসাতে হয়**। ⛔ না বসালে এক
     * কোম্পানির HR অন্য কোম্পানির প্রতিটা ব্যবহারকারীর নাম ও ইমেইল
     * দেখতেন — আর CLAUDE.md-তে টেন্যান্ট বিচ্ছিন্নতা সুবিধা নয়,
     * **আইনি বাধ্যবাধকতা**। ⓘ ছাঁচটা রিপোতে বহু জায়গায় আছে, আর
     * [[EveryUserListAsksWhichCompanyTest]] সেটা পাহারা দেয়।
     *
     * ── ⭐ কেন ইতিমধ্যে জোড়া ব্যবহারকারীরা তালিকায় নেই ───────────────
     * একটা লগইন একজন কর্মীর সাথেই জোড়া যায় (নিচের `unique` নিয়ম)।
     * ⚠️ তালিকায় রাখলে মানুষ একজনকে বেছে নিয়ে সেভ চেপে ধমক খেতেন —
     * *"যে বোতাম মিথ্যা বলে সেটা না থাকা বোতামের চেয়ে খারাপ"*।
     *
     * ⛔ তবে **এই কর্মীর নিজের জোড়াটা বাদ দেওয়া যাবে না** — নাহলে নাম
     * শুধরাতে গিয়ে সেভ করলেই সংযোগটা নীরবে মুছে যেত, কারণ ড্রপডাউনে
     * তাঁর নিজের ব্যবহারকারীই থাকত না।
     *
     * @return Collection<int, User>
     */
    private function taggableUsers(Employee $employee): Collection
    {
        // ⓘ অন্য শাখার কর্মীর সাথে বাঁধা ব্যবহারকারীও "বাঁধা" — নইলে একজন দুই কর্মীতে
        $taken = Employee::acrossBranches()
            ->whereNotNull('user_id')
            ->whereKeyNot($employee->id)
            ->pluck('user_id');

        return User::query()
            ->whereHas('companies', fn ($q) => $q->whereKey(CompanyContext::id()))
            ->whereNotIn('id', $taken)
            ->orderBy('name')
            ->get();
    }

    /**
     * @return array<string, string>
     */
    private function sortLabels(): array
    {
        return [
            'code' => __('hr::sort.code'),
            'name' => __('hr::sort.name'),
            'newest' => __('hr::sort.newest'),
            'department' => __('hr::sort.department'),
        ];
    }
}
