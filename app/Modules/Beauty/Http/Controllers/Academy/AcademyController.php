<?php

declare(strict_types=1);

namespace App\Modules\Beauty\Http\Controllers\Academy;

use App\Core\Concerns\GrandTotals;
use App\Core\Engines\Enrolment\EnrolmentEngine;
use App\Core\Engines\Enrolment\EnrolmentRefused;
use App\Core\ListFilter\Panel;
use App\Core\ListFilter\Standard;
use App\Core\Services\DataScope;
use App\Core\Services\MenuBuilder;
use App\Core\Support\CompanyContext;
use App\Core\Support\Money;
use App\Core\Support\PerPage;
use App\Core\Support\PhoneInput;
use App\Http\Controllers\Controller;
use App\Models\Branch;
use App\Models\Company;
use App\Modules\Accounts\Models\CashTill;
use App\Modules\Accounts\Services\VoucherService;
use App\Modules\Beauty\Models\Academy\Batch;
use App\Modules\Beauty\Models\Academy\Course;
use App\Modules\Beauty\Models\Academy\Enrolment;
use App\Modules\Beauty\Models\Academy\Student;
use App\Modules\Beauty\Models\BranchProfile;
use App\Modules\Beauty\Models\Professional;
use App\Modules\Beauty\Support\BeautyListFilters;
use App\Modules\Beauty\Support\BeautyLists;
use App\Modules\Beauty\Support\BranchWall;
use App\Modules\MasterData\Models\Tax;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * ⭐ বিউটি একাডেমি — পর্দা ([[EnrolmentEngine]] দিয়ে লেখে): ব্যাচের তালিকা, কোর্স, ব্যাচের পাতা (ভর্তি, কিস্তি আদায়, হাজিরা,
 *   সার্টিফিকেট, বাদ, শুরু/শেষ), সার্টিফিকেট ছাপা।
 * ⛔ শাখার দেয়াল (Tab2-এর review, CO ১৯ ডিসেম্বর ২০২৬): ঠিকানায় public_id; ব্যাচের শাখা মানুষের নাগালের বাইরে হলে ৪০৪
 *   ([[BranchWall]]); টাকার খাত কেবল ব্যাচের শাখার (অন্য শাখার টিলের খাত বাদ); ফেরত/বাজেয়াপ্তের তারিখ শাখার ঘড়িতে আজ।
 */
final class AcademyController extends Controller implements HasMiddleware
{
    use GrandTotals;

    private const MONEY = ['nullable', 'regex:/^\d{1,14}(\.\d{1,4})?$/'];

    private const KEY = ['nullable', 'string', 'max:64', 'regex:/^[A-Za-z0-9-]+$/'];

    public function __construct(private readonly MenuBuilder $menu, private readonly EnrolmentEngine $engine) {}

    public static function middleware(): array
    {
        return [new Middleware('can:beauty.academy.manage')];
    }

    public function index(Request $request): View
    {
        $state = PhoneInput::text($request, 'state', '');
        $reach = app(DataScope::class)->viewBranchIds($request->user());
        $branches = Branch::query()->when($reach !== null, fn ($q) => $q->whereIn('id', $reach ?: [0]))->orderBy('name_en')->get()
            ->mapWithKeys(fn ($b) => [(int) $b->id => $b->name()])->all();
        $set = BeautyListFilters::batches($branches);
        // ⓘ শাখার দেয়াল base-এ — তালিকা আর প্রতিটা বিকল্পের সংখ্যা একই দেয়ালে
        $base = fn () => Batch::query()->when($reach !== null, fn ($q) => $q->whereIn('branch_id', $reach ?: [0]));
        $rows = $base()->with('course')->withCount(['enrolments as students' => fn ($q) => $q->where('state', '!=', 'dropped')]);
        $set->apply($rows, $request);
        $sort = BeautyLists::sort($rows, $request, [
            'recent' => fn ($q) => $q->orderByDesc('starts_on')->orderByDesc('id'),
            'oldest' => fn ($q) => $q->orderBy('starts_on')->orderBy('id'),
            'name' => fn ($q) => $q->orderBy('name'),
        ]);

        return view('beauty::academy.index', ['menu' => $this->menu->forUser($request->user()), 'state' => $state, 'sort' => $sort,
            'filters' => Panel::of($set, $base, $request),
            'rows' => $rows->tap(fn ($q) => \App\Core\ListFilter\FindBox::offer($q, ['name', 'course']))->paginate(PerPage::of())->withQueryString(), 'courses' => Course::query()->where('active', true)->orderBy('name')->pluck('name', 'id')->all(),
            'branches' => Branch::query()->orderBy('name_en')->get()->mapWithKeys(fn ($b) => [(int) $b->id => $b->name()])->all(),
            'trainers' => Professional::query()->where('active', true)->orderBy('display_name')->pluck('display_name', 'id')->all()]);
    }

    public function courses(Request $request): View
    {
        $set = BeautyListFilters::courses();
        $q = trim(PhoneInput::text($request, 'q', ''));
        $base = fn () => Course::query()->when($q !== '', fn ($w) => $w->where(fn ($x) => $x->where('name', 'like', '%'.$q.'%')->orWhere('code', 'like', '%'.$q.'%')));
        $rows = $base();
        $set = $set->plus(Standard::facets($base(), dates: 'created_at'));
        $set->apply($rows, $request);
        $sort = BeautyLists::sort($rows, $request, ['name' => fn ($w) => $w->orderBy('name'), 'recent' => fn ($w) => $w->orderByDesc('id')]);

        return view('beauty::academy.courses', ['menu' => $this->menu->forUser($request->user()), 'sort' => $sort,
            'courses' => $rows->paginate(PerPage::of())->withQueryString(), 'filters' => Panel::of($set, $base, $request),
            'taxes' => Tax::query()->orderBy('name_en')->get()->mapWithKeys(fn ($t) => [$t->id => $t->name_en.' · '.$t->rate.'%'])->all()]);
    }

    public function storeCourse(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'code' => ['required', 'string', 'max:30', Rule::unique('bw_courses', 'code')->where('company_id', CompanyContext::id())],
            'name' => ['required', 'string', 'max:150'], 'hours' => ['nullable', 'integer', 'min:1', 'max:5000'],
            'fee' => ['required', 'regex:/^\d{1,14}(\.\d{1,4})?$/'], 'installments' => ['required', 'integer', 'min:1', 'max:24'],
            'min_attendance' => ['required', 'numeric', 'min:0', 'max:100'],
            // ⓘ কোর্সের ভ্যাট সেবার মতো (CO ১৯ ডিসেম্বর) — না বাছলে ভ্যাট নেই
            'vat_rate_id' => ['nullable', 'integer', Rule::exists('mdm_taxes', 'id')->where('company_id', CompanyContext::id())],
        ]);
        Course::query()->create($data + ['active' => true]);

        return redirect()->route('beauty.academy.courses')->with('saved', __('beauty::academy.m.course_saved'));
    }

    public function storeBatch(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'course_id' => ['required', 'integer', Rule::exists('bw_courses', 'id')->where('company_id', CompanyContext::id())],
            'branch_id' => ['required', 'integer', Rule::exists('branches', 'id')->where('company_id', CompanyContext::id())],
            'name' => ['required', 'string', 'max:120'], 'starts_on' => ['required', 'date_format:Y-m-d'], 'ends_on' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:starts_on'],
            'capacity' => ['required', 'integer', 'min:1', 'max:500'],
            'trainer_id' => ['nullable', 'integer', Rule::exists('bw_professionals', 'id')->where('company_id', CompanyContext::id())],
        ]);
        BranchWall::guard($request->user(), (int) $data['branch_id']);
        $batch = Batch::query()->create($data + ['state' => 'open']);

        return redirect()->route('beauty.academy.batch', ['batch' => $batch->public_id])->with('saved', __('beauty::academy.m.batch_saved'));
    }

    public function batch(Request $request, Batch $batch): View
    {
        BranchWall::guard($request->user(), $batch->branch_id);
        $batch->load('course');
        $set = BeautyListFilters::students();
        $base = fn () => Enrolment::query()->where('batch_id', $batch->id);
        $rows = $base()->with('student')
            ->withSum('payments as paid', 'amount')
            ->withSum(['payments as held' => fn ($q) => $q->whereIn('booked_to', ['advance', 'refund'])->whereNull('recognized_ref')], 'amount')
            ->withCount(['attendances as days' => fn ($q) => $q, 'attendances as present_days' => fn ($q) => $q->where('present', true)])
            ->orderBy('id');
        $set->apply($rows, $request);
        $totals = $this->studentTotals(clone $rows); // ⓘ পাতা ভাগের আগে — paginate কোয়েরিতে limit বসায়
        // ⓘ আসন আর হাজিরার ঘর পুরো ব্যাচ ধরে — ছাঁকনি কেবল তালিকার
        $all = Enrolment::query()->with('student')->where('batch_id', $batch->id)->orderBy('id')->get(['id', 'student_id', 'state']);

        return view('beauty::academy.batch', ['menu' => $this->menu->forUser($request->user()), 'batch' => $batch, 'all' => $all,
            'filters' => Panel::of($set, $base, $request),
            'rows' => $rows->paginate(PerPage::of())->withQueryString(), 'totals' => $totals, 'accounts' => $this->accounts($batch), 'today' => $this->today($batch)->toDateString()]);
    }

    public function enrol(Request $request, Batch $batch): RedirectResponse
    {
        BranchWall::guard($request->user(), $batch->branch_id);
        $data = $request->validate(['name' => ['required', 'string', 'max:120'], 'phone' => ['nullable', 'string', 'max:30'], 'discount' => self::MONEY]);
        $student = filled($data['phone'] ?? null) ? Student::query()->where('phone', $data['phone'])->first() : null;
        $student ??= Student::query()->create(['name' => $data['name'], 'phone' => $data['phone'] ?? null]);
        $this->engine(fn () => $this->engine->enrol((int) $batch->id, (int) $student->id, (string) ($data['discount'] ?? '0') ?: '0', $request->user()?->id));

        return $this->back($batch, 'enrolled');
    }

    public function pay(Request $request, Batch $batch, Enrolment $enrolment): RedirectResponse
    {
        $this->wall($request, $batch, $enrolment);
        $data = $request->validate(['amount' => ['required', 'regex:/^\d{1,14}(\.\d{1,4})?$/'], 'money_account_id' => $this->accountRule($batch), 'key' => self::KEY]);
        $this->engine(fn () => $this->engine->pay((int) $enrolment->id, (string) $data['amount'], (int) $data['money_account_id'], $request->user()?->id, $data['key'] ?? null));

        return $this->back($batch, 'paid');
    }

    /** ছেড়ে যাওয়া ছাত্রের অগ্রিম ফেরত (ভাগে ভাগে, ফর্মের চাবিতে একবারই) */
    public function refund(Request $request, Batch $batch, Enrolment $enrolment): RedirectResponse
    {
        $this->wall($request, $batch, $enrolment);
        $data = $request->validate(['amount' => ['required', 'regex:/^\d{1,14}(\.\d{1,4})?$/'], 'money_account_id' => $this->accountRule($batch), 'key' => self::KEY]);
        $this->engine(fn () => $this->engine->refund((int) $enrolment->id, (string) $data['amount'], (int) $data['money_account_id'], $request->user()?->id, $data['key'] ?? null, $this->today($batch)));

        return $this->back($batch, 'refunded');
    }

    /** ছেড়ে যাওয়া ছাত্রের বাকি অগ্রিম রেখে দেওয়া — নিট আয়ে */
    public function forfeit(Request $request, Batch $batch, Enrolment $enrolment): RedirectResponse
    {
        $this->wall($request, $batch, $enrolment);
        $data = $request->validate(['key' => self::KEY]);
        $this->engine(fn () => $this->engine->forfeit((int) $enrolment->id, $request->user()?->id, $this->today($batch), $data['key'] ?? null));

        return $this->back($batch, 'forfeited');
    }

    public function attendance(Request $request, Batch $batch): RedirectResponse
    {
        BranchWall::guard($request->user(), $batch->branch_id);
        $data = $request->validate(['date' => ['required', 'date_format:Y-m-d'], 'present' => ['nullable', 'array'], 'present.*' => ['integer']]);
        $n = $this->engine(fn () => $this->engine->mark((int) $batch->id, $data['date'], array_map('intval', $data['present'] ?? [])));

        return redirect()->route('beauty.academy.batch', ['batch' => $batch->public_id])->with('saved', __('beauty::academy.m.marked', ['n' => $n]));
    }

    public function certify(Request $request, Batch $batch, Enrolment $enrolment): RedirectResponse
    {
        $this->wall($request, $batch, $enrolment);
        $no = $this->engine(fn () => $this->engine->certify((int) $enrolment->id));

        return redirect()->route('beauty.academy.batch', ['batch' => $batch->public_id])->with('saved', __('beauty::academy.m.certified', ['no' => $no]));
    }

    public function drop(Request $request, Batch $batch, Enrolment $enrolment): RedirectResponse
    {
        $this->wall($request, $batch, $enrolment);
        $this->engine(fn () => $this->engine->drop((int) $enrolment->id));

        return $this->back($batch, 'dropped');
    }

    public function start(Request $request, Batch $batch): RedirectResponse
    {
        BranchWall::guard($request->user(), $batch->branch_id);
        $this->engine(fn () => $this->engine->start((int) $batch->id));

        return $this->back($batch, 'started');
    }

    public function close(Request $request, Batch $batch): RedirectResponse
    {
        BranchWall::guard($request->user(), $batch->branch_id);
        $total = $this->engine(fn () => $this->engine->close((int) $batch->id));

        return redirect()->route('beauty.academy.batch', ['batch' => $batch->public_id])->with('saved', __('beauty::academy.m.closed', ['amount' => Money::format($total)]));
    }

    public function certificate(Request $request, Batch $batch, Enrolment $enrolment): View
    {
        $this->wall($request, $batch, $enrolment);
        abort_unless($enrolment->certificate_no !== null, 404);
        $batch->load('course');

        return view('beauty::academy.certificate', ['batch' => $batch, 'enrolment' => $enrolment->load('student'),
            'company' => Company::query()->find(CompanyContext::id())]);
    }

    private function back(Batch $batch, string $message): RedirectResponse
    {
        return redirect()->route('beauty.academy.batch', ['batch' => $batch->public_id])->with('saved', __('beauty::academy.m.'.$message));
    }

    /** ভর্তি এই ব্যাচের, আর ব্যাচের শাখা মানুষের নাগালে — নইলে ৪০৪ */
    private function wall(Request $request, Batch $batch, Enrolment $enrolment): void
    {
        abort_unless((int) $enrolment->batch_id === (int) $batch->id, 404);
        BranchWall::guard($request->user(), $batch->branch_id);
    }

    /** ব্যাচের শাখার টাকার খাত — অন্য শাখার টিলে বাঁধা খাত বাদ (এই শাখার টিলেও বাঁধা হলে থাকে) */
    /**
     * ছাঁকা তালিকার মোট — নিট (ফি − ছাড়), পাওয়া, বাকি; কলামে যা দেখায় তারই যোগ, bcmath-এ
     *
     * @return array{net: string, paid: string, due: string}
     */
    private function studentTotals(Builder $rows): array
    {
        $net = '0';
        $paid = '0';
        foreach ($rows->get() as $e) {
            $net = bcadd($net, bcsub((string) $e->fee, (string) $e->discount, 4), 4);
            $paid = bcadd($paid, (string) ($e->paid ?? '0'), 4);
        }

        return ['net' => $net, 'paid' => $paid, 'due' => bcsub($net, $paid, 4)];
    }

    private function accounts(Batch $batch): Collection
    {
        $tills = CashTill::acrossBranches()->whereNotNull('account_id')->whereNotNull('branch_id')->get(['account_id', 'branch_id']);
        $here = $tills->where('branch_id', (int) $batch->branch_id)->pluck('account_id')->map(fn ($id): int => (int) $id)->all();
        $elsewhere = $tills->where('branch_id', '!=', (int) $batch->branch_id)->pluck('account_id')->map(fn ($id): int => (int) $id)
            ->reject(fn (int $id): bool => in_array($id, $here, true))->all();

        return app(VoucherService::class)->moneyAccounts()->reject(fn ($a): bool => in_array((int) $a->id, $elsewhere, true))->values();
    }

    /** @return list<mixed> */
    private function accountRule(Batch $batch): array
    {
        return ['required', 'integer', Rule::in($this->accounts($batch)->pluck('id')->map(fn ($id): int => (int) $id)->all())];
    }

    /** শাখার ঘড়িতে আজ */
    private function today(Batch $batch): CarbonImmutable
    {
        $tz = (string) (BranchProfile::query()->where('branch_id', $batch->branch_id)->value('timezone') ?: config('app.timezone'));

        return CarbonImmutable::now($tz)->startOfDay();
    }

    /** ভর্তি ইঞ্জিনের "না" — কারণের কোড বিউটির ভাষায় */
    private function engine(callable $call): mixed
    {
        try {
            return $call();
        } catch (EnrolmentRefused $e) {
            throw ValidationException::withMessages(['academy' => __('beauty::academy.v.'.$e->reason, $e->params)]);
        }
    }
}
