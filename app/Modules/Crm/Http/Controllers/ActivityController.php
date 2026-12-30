<?php

declare(strict_types=1);

namespace App\Modules\Crm\Http\Controllers;

use App\Core\ListFilter\Facets;
use App\Core\Services\MenuBuilder;
use App\Core\Support\CompanyContext;
use App\Core\Support\PhoneInput;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Crm\Models\Activity;
use App\Modules\Crm\Services\Activities;
use App\Modules\Customer\Models\Customer;
use App\Modules\Sales\Models\Lead;
use App\Modules\Sales\Services\LeadService;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use InvalidArgumentException;
use LogicException;

/**
 * "আমার দিন" — করণীয়, ফোন, সাক্ষাৎ, দেখা ([[Activities]]); ফোনে এক চাপে কল (tel:) আর কলের খাতা।
 *
 * ⛔ crm.activity.view — কেবল নিজের কাজ (বিক্রয়কর্মী কেবল নিজেরটা); crm.activity.manage — দলের যে কারো দিন দেখা আর
 *    কারো নামে কাজ লেখা। লিড কেবল যেটা তিনি দেখতে পান ([[LeadService::visibleTo()]]), গ্রাহক কেবল দেখার শাখার আর
 *    customer.view চাবিতে — অন্যের লিডের নামে কাজ লেখা যায় না।
 * ⓘ "হয়ে গেছে" টিক দিলে কাজটা লেখার সাথে সাথেই শেষ, ফলসহ — কলের খাতা এভাবেই (কল করে ফল লেখা)।
 * ⓘ আসল টেলিফোন-লাইন (CTI/VoIP) জোড়া নেই: tel: লিংক ফোনে বা কম্পিউটারের ফোন-অ্যাপে ডায়াল করে, ফল হাতে লেখা।
 */
final class ActivityController extends Controller implements HasMiddleware
{
    public function __construct(
        private readonly Activities $activities,
        private readonly LeadService $leads,
        private readonly MenuBuilder $menu,
    ) {}

    public static function middleware(): array
    {
        return [new Middleware('can:crm.activity.view')];
    }

    public function index(Request $request): View
    {
        $user = $request->user();
        $all = $user->can('crm.activity.manage');
        $team = $all ? $this->people() : collect([(int) $user->id => $user->name]);
        $who = $all && $team->has((int) $request->query('who')) ? (int) $request->query('who') : (int) $user->id;
        $today = CarbonImmutable::today();
        $kind = in_array($request->query('kind'), Activities::KINDS, true) ? PhoneInput::text($request, 'kind') : null;
        $mine = fn () => Activity::query()->where('owner_user_id', $who)->when($kind, fn ($q) => $q->where('kind', $kind));

        $due = $mine()->where('status', 'open')->where('due_at', '<=', $today->endOfDay())->orderBy('due_at')->orderBy('id')->limit(200)->get();
        $coming = $mine()->where('status', 'open')->whereBetween('due_at', [$today->addDay()->startOfDay(), $today->addDays(7)->endOfDay()])
            ->orderBy('due_at')->limit(200)->get();
        $done = $mine()->where('status', 'done')->where('done_at', '>=', $today->startOfDay())->orderByDesc('done_at')->limit(50)->get();
        $rows = $due->concat($coming)->concat($done);

        return view('crm::activity.index', [
            'menu' => $this->menu->forUser($user),
            'due' => $due,
            'coming' => $coming,
            'done' => $done,
            'who' => $who,
            // ⭐ ছাঁকনি — কার দিন (আগের চাবি `who`, কেবল দলের কাজ দেখার চাবিতে) আর কাজের ধরন
            'filters' => Facets::panel([
                $all ? Facets::one('who', (string) __('crm::activity.whose'), $team->all(), (string) $who) : null,
                Facets::pick('kind', (string) __('crm::activity.filter_kind'), collect(Activities::KINDS)->mapWithKeys(fn (string $k) => [$k => (string) __('crm::activity.kind.'.$k)])->all()),
            ], $request),
            'team' => $team->all(),
            'all' => $all,
            'leads' => Lead::query()->withoutGlobalScopes()->where('company_id', CompanyContext::id())->whereKey($rows->pluck('lead_id')->filter()->unique()->all())->get()->keyBy('id'),
            'customers' => Customer::query()->withoutGlobalScopes()->where('company_id', CompanyContext::id())->whereKey($rows->pluck('customer_id')->filter()->unique()->all())->get()->keyBy('id'),
            'myLeads' => $this->leadsFor($user)->whereIn('status', [Lead::NEW, Lead::CONTACTED, Lead::QUALIFIED])
                ->orderByDesc('id')->limit(200)->get(['id', 'document_no', 'name'])
                ->mapWithKeys(fn (Lead $l) => [(int) $l->id => $l->document_no.' · '.$l->name])->all(),
            'kinds' => Activities::KINDS,
            'feed' => \App\Modules\Crm\Models\CalendarFeed::query()->where('user_id', $user->id)->first(),
            // ⓘ নিজের Google/Outlook ক্যালেন্ডারের দুই-দিকের জোড়া ([[CalendarSync]]); কোম্পানির অ্যাপ না থাকলে বোতাম নেই
            // ⓘ কলের রেকর্ড ([[CallRecordings]]) — সেটিং বন্ধ থাকলেও আগে রাখা রেকর্ড শোনা যায়, নতুন রাখা যায় না
            'recordings' => app(\App\Modules\Crm\Services\CallRecordings::class)->forCalls($rows->where('kind', 'call')->pluck('id')->map(fn ($id) => (int) $id)->all()),
            'recordingOn' => app(\App\Modules\Crm\Services\CallRecordings::class)->on(),
            'recordingDays' => app(\App\Modules\Crm\Services\CallRecordings::class)->days(),
            'calendarLinks' => \App\Modules\Crm\Models\CalendarLink::query()->where('user_id', $user->id)->get()->keyBy('provider'),
            'calendarReady' => collect(\App\Modules\Crm\Services\CalendarSync::PROVIDERS)->mapWithKeys(fn (string $p) => [$p => app(\App\Modules\Crm\Services\CalendarSync::class)->configured($p)])->all(),
            'today' => $today,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $user = $request->user();
        $data = $request->validate([
            'kind' => ['required', Rule::in(Activities::KINDS)],
            'subject' => ['required', 'string', 'max:200'],
            'due_at' => ['required', 'date'],
            'duration_minutes' => ['nullable', 'integer', 'between:1,1440'],
            'call_direction' => ['nullable', Rule::in(['in', 'out'])],
            'location' => ['nullable', 'string', 'max:200'],
            'lead_id' => ['nullable', 'integer', 'required_without:customer_id'],
            'customer_id' => ['nullable', 'integer'],
            'owner_user_id' => ['nullable', 'integer'],
            'happened' => ['nullable', 'boolean'],
            'outcome' => ['nullable', 'string', 'max:500', 'required_if:happened,1'],
            'description' => ['nullable', 'string', 'max:2000'],
        ]);

        /* ⛔ কেবল যে লিড বা গ্রাহক তিনি দেখতে পান */
        if (! empty($data['lead_id']) && ! $this->leadsFor($user)->whereKey((int) $data['lead_id'])->exists()) {
            throw ValidationException::withMessages(['lead_id' => __('crm::activity.not_yours')]);
        }
        if (! empty($data['customer_id']) && (! $user->can('customer.view')
            || ! Customer::query()->inViewedBranch()->whereKey((int) $data['customer_id'])->exists())) {
            throw ValidationException::withMessages(['customer_id' => __('crm::activity.not_yours')]);
        }
        $owner = (int) $user->id;
        if (! empty($data['owner_user_id']) && (int) $data['owner_user_id'] !== $owner) {
            if (! $user->can('crm.activity.manage') || ! $this->people()->has((int) $data['owner_user_id'])) {
                throw ValidationException::withMessages(['owner_user_id' => __('crm::activity.not_yours')]);
            }
            $owner = (int) $data['owner_user_id'];
        }
        if ($data['kind'] === 'call') {
            $data['call_direction'] ??= 'out';
        }

        try {
            DB::transaction(function () use ($data, $owner, $user) {
                $activity = $this->activities->schedule([
                    ...array_intersect_key($data, array_flip(['kind', 'subject', 'duration_minutes', 'call_direction', 'location', 'lead_id', 'customer_id', 'description'])),
                    'due_at' => CarbonImmutable::parse((string) $data['due_at']),
                    'owner_user_id' => $owner,
                ], (int) $user->id);
                if (! empty($data['happened'])) {
                    $this->activities->complete($activity, (string) $data['outcome'], CarbonImmutable::parse((string) $data['due_at']));
                }
            });
        } catch (InvalidArgumentException $e) {
            throw ValidationException::withMessages(['subject' => $e->getMessage()]);
        }

        return back()->with('saved', __('crm::activity.saved'));
    }

    public function done(Request $request, int $activity): RedirectResponse
    {
        $row = $this->own($request)->findOrFail($activity);
        $data = $request->validate(['outcome' => ['required', 'string', 'max:500']]);
        $this->guard(fn () => $this->activities->complete($row, $data['outcome']));

        return back()->with('saved', __('crm::activity.done_now'));
    }

    public function cancel(Request $request, int $activity): RedirectResponse
    {
        $row = $this->own($request)->findOrFail($activity);
        $data = $request->validate(['reason' => ['required', 'string', 'max:500']]);
        $this->guard(fn () => $this->activities->cancel($row, $data['reason']));

        return back()->with('saved', __('crm::activity.cancelled'));
    }

    /** ⭐ কলের রেকর্ড রাখা — অডিও আর "গ্রাহককে বলা হয়েছিল" টিক ([[CallRecordings]]) */
    public function keepRecording(Request $request, int $activity, \App\Modules\Crm\Services\CallRecordings $recordings): RedirectResponse
    {
        $row = $this->own($request)->findOrFail($activity);
        $data = $request->validate(['recording' => ['required', 'file', 'max:'.intdiv(\App\Modules\Crm\Services\CallRecordings::MAX_BYTES, 1024)], 'told' => ['accepted']]);

        try {
            $recordings->attach($row, $data['recording'], $request->boolean('told'), (int) $request->user()->id);
        } catch (InvalidArgumentException|\App\Core\Engines\Attachment\AttachmentException|\Illuminate\Validation\ValidationException $e) {
            throw ValidationException::withMessages(['recording' => $e instanceof ValidationException ? collect($e->errors())->flatten()->first() : __('crm::activity.rec_cannot')]);
        }

        return back()->with('saved', __('crm::activity.rec_kept'));
    }

    /** কেবল নিজের বা দলের কাজের রেকর্ড; ব্রাউজারে চলে, নামে না */
    public function playRecording(Request $request, int $activity, \App\Modules\Crm\Services\CallRecordings $recordings): \Symfony\Component\HttpFoundation\Response
    {
        $row = $this->own($request)->findOrFail($activity);
        $file = $recordings->of($row);
        abort_if($file === null || ! app(\App\Core\Engines\Attachment\AttachmentEngine::class)->exists($file), 404);
        $mime = array_key_exists((string) $file->mime_type, \App\Modules\Crm\Services\CallRecordings::AUDIO) ? (string) $file->mime_type : 'application/octet-stream';

        return response(app(\App\Core\Engines\Attachment\AttachmentEngine::class)->contents($file), 200, [
            'Content-Type' => $mime,
            'Content-Disposition' => 'inline; filename="call-'.(int) $row->id.'.'.preg_replace('/[^a-z0-9]/', '', (string) $file->extension).'"',
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    public function forgetRecording(Request $request, int $activity, \App\Modules\Crm\Services\CallRecordings $recordings): RedirectResponse
    {
        $row = $this->own($request)->findOrFail($activity);
        $file = $recordings->of($row);
        if ($file !== null) {
            $recordings->forget($file);
        }

        return back()->with('saved', __('crm::activity.rec_forgotten'));
    }

    /** কোম্পানির নিয়ম: রেকর্ড রাখা চালু/বন্ধ আর কত দিন — দলের manage চাবিতে */
    public function recordingRules(Request $request, \App\Modules\Crm\Services\CallRecordings $recordings): RedirectResponse
    {
        abort_unless($request->user()->can('crm.activity.manage'), 403);
        $data = $request->validate(['on' => ['nullable', 'boolean'], 'days' => ['required', 'integer', 'min:1', 'max:3650']]);
        $recordings->configure($request->boolean('on'), (int) $data['days']);

        return back()->with('saved', __('crm::activity.rec_rules_saved'));
    }

    /** @return Builder<Activity> নিজের, বা manage চাবিতে দলের */
    private function own(Request $request): Builder
    {
        return Activity::query()
            ->when(! $request->user()->can('crm.activity.manage'), fn ($q) => $q->where('owner_user_id', $request->user()->id))
            ->when($request->user()->can('crm.activity.manage'), fn ($q) => $q->whereIn('owner_user_id', $this->people()->keys()->all()));
    }

    /** @return Builder<Lead> */
    private function leadsFor(User $user): Builder
    {
        return $this->leads->visibleTo($user);
    }

    private function guard(callable $work): void
    {
        try {
            $work();
        } catch (InvalidArgumentException|LogicException $e) {
            throw ValidationException::withMessages(['outcome' => __('crm::activity.cannot')]);
        }
    }

    /** @return Collection<int, string> কোম্পানির সচল মানুষ যাঁদের কাজের খাতার চাবি আছে */
    private function people(): Collection
    {
        return User::query()
            ->whereHas('companies', fn ($q) => $q->whereKey(CompanyContext::id()))
            ->where('is_active', true)
            ->orderBy('name')
            ->get()
            ->filter(fn (User $u) => $u->can('crm.activity.view'))
            ->mapWithKeys(fn (User $u) => [(int) $u->id => $u->name]);
    }
}
