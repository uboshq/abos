<?php

declare(strict_types=1);

namespace App\Modules\Service\Http\Controllers;

use App\Core\Services\MenuBuilder;
use App\Http\Controllers\Controller;
use App\Modules\Service\Models\FieldVisit;
use App\Modules\Service\Models\JobCard;
use App\Modules\Service\Models\Technician;
use App\Modules\Service\Services\FieldService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * ⭐ S6 ধাপ ৩ — মাঠের সেবা ([[FieldService]]): দিনের তালিকা (টেকনিশিয়ান নিজেরটা দেখেন), একটা যাওয়ার পাতা
 * (ফোনে: ফোন করা, মানচিত্র, পথে/পৌঁছেছি, শেষে গ্রাহকের সই), আর জবের পাতা থেকে সময় দেওয়া।
 */
class FieldVisitController extends Controller implements HasMiddleware
{
    public function __construct(private readonly MenuBuilder $menu, private readonly FieldService $field) {}

    public static function middleware(): array
    {
        return [
            new Middleware('can:viewAny,'.FieldVisit::class, only: ['index']),
            new Middleware('can:view,visit', only: ['show']),
            new Middleware('can:create,'.FieldVisit::class, only: ['schedule']),
            new Middleware('can:work,visit', only: ['start', 'arrive', 'finish', 'fail', 'photo']),
            new Middleware('can:cancel,visit', only: ['cancel']),
        ];
    }

    public function index(Request $request): View
    {
        $request->validate(['date' => ['nullable', 'date'], 'technician' => ['nullable', 'integer']]);
        $user = $request->user();
        $day = $request->filled('date') ? Carbon::parse((string) $request->query('date')) : today();
        $mine = Technician::query()->where('user_id', $user->id)->value('id');
        // ⓘ ব্যবস্থাপক সবার তালিকা দেখেন (চাইলে একজনের); টেকনিশিয়ান কেবল নিজেরটা
        $technician = $user->can('service.field.manage') ? ($request->integer('technician') ?: null) : $mine;
        $restricted = ! $user->can('service.field.manage') && $mine !== null;

        $visits = FieldVisit::query()->with(['job', 'technician.user'])
            ->when($technician !== null, fn ($q) => $q->where('technician_id', $technician))
            ->where(fn ($q) => $q->whereDate('scheduled_at', $day)
                ->orWhere(fn ($w) => $w->whereIn('state', FieldVisit::OPEN)->whereDate('scheduled_at', '<', $day)))
            ->orderBy('scheduled_at')->get();

        return view('service::field.index', [
            'menu' => $this->menu->forUser($user), 'visits' => $visits, 'day' => $day, 'technician' => $technician,
            'restricted' => $restricted, 'technicians' => $restricted ? collect() : Technician::query()->with('user')->where('is_active', true)->get(),
        ]);
    }

    public function show(Request $request, FieldVisit $visit): View
    {
        $visit->load(['job.customer', 'technician.user']);

        return view('service::field.show', ['menu' => $this->menu->forUser($request->user()), 'visit' => $visit,
            'signature' => $visit->state === FieldVisit::DONE ? $visit->getRawOriginal('signature') : null,
            'checklist' => FieldService::checklist(), 'photos' => FieldService::photos($visit)]); // ⭐ ফাঁক ৬৮
    }

    public function schedule(Request $request, JobCard $job): RedirectResponse
    {
        $data = $request->validate([
            'technician_id' => ['required', 'integer'],
            'address' => ['required', 'string', 'max:500'],
            'contact_phone' => ['nullable', 'string', 'max:30'],
            'scheduled_at' => ['required', 'date', 'after_or_equal:today'],
            'duration_minutes' => ['nullable', 'integer', 'min:15', 'max:720'],
            'purpose' => ['nullable', 'string', 'max:300'],
        ]);
        $this->field->schedule($job, $data);

        return redirect()->route('service.job.show', ['job' => $job->id])->with('saved', __('service::message.visit_planned'));
    }

    public function start(FieldVisit $visit): RedirectResponse
    {
        $this->field->start($visit);

        return $this->back($visit, 'visit_started');
    }

    public function arrive(Request $request, FieldVisit $visit): RedirectResponse
    {
        $data = $request->validate(['lat' => ['nullable', 'numeric', 'between:-90,90'], 'lng' => ['nullable', 'numeric', 'between:-180,180']]);
        $this->field->arrive($visit, isset($data['lat']) ? (float) $data['lat'] : null, isset($data['lng']) ? (float) $data['lng'] : null);

        return $this->back($visit, 'visit_arrived');
    }

    public function finish(Request $request, FieldVisit $visit): RedirectResponse
    {
        $data = $request->validate([
            'work_done' => ['required', 'string', 'max:2000'],
            'signer_name' => ['required', 'string', 'max:120'],
            'signature' => ['required', 'string', 'max:'.FieldService::SIGNATURE_MAX],
            'checks' => ['nullable', 'array', 'max:20'], // ⭐ ফাঁক ৬৮
            'checks.*' => ['nullable', 'string', 'in:'.implode(',', JobCard::CHECK_RESULTS)],
            'checklist_hash' => ['nullable', 'string', 'max:64'],
        ]);
        $this->field->finish($visit, $data['work_done'], $data['signer_name'], $data['signature'], (array) ($data['checks'] ?? []), $data['checklist_hash'] ?? null);

        return $this->back($visit, 'visit_done');
    }

    /** ⭐ ফাঁক ৬৮ — ভিজিটের আগে/পরের ছবি, কাজের কাগজে (কাজের পাতার কাগজের তালিকায় দেখা যায়); কেবল পৌঁছানোর পরে */
    public function photo(Request $request, FieldVisit $visit, \App\Core\Engines\Attachment\AttachmentEngine $attachments, \App\Core\Engines\Drill\DrillResolver $drill): RedirectResponse
    {
        $data = $request->validate([
            'photo' => ['required', 'image', 'max:10240'],
            'when' => ['required', 'in:before,after'],
        ]);
        abort_unless($visit->state === FieldVisit::ARRIVED, 422);
        $stored = $attachments->store(file: $request->file('photo'), module: (string) $drill->moduleFor(JobCard::drillSourceType()),
            entity: JobCard::drillSourceType(), entityId: (int) $visit->job_card_id);
        \App\Models\Attachment::query()->whereKey($stored->id)
            ->update(['original_name' => mb_substr(FieldService::photoPrefix($visit, $data['when']).$stored->original_name, 0, 250)]);
        $this->field->keepPhoto($visit, $data['when'], (int) $stored->id);

        return $this->back($visit, 'photo_kept');
    }

    public function fail(Request $request, FieldVisit $visit): RedirectResponse
    {
        $data = $request->validate(['fail_reason' => ['required', 'string', 'max:300']]);
        $this->field->fail($visit, $data['fail_reason'], false);

        return $this->back($visit, 'visit_failed');
    }

    public function cancel(Request $request, FieldVisit $visit): RedirectResponse
    {
        $data = $request->validate(['fail_reason' => ['required', 'string', 'max:300']]);
        $this->field->fail($visit, $data['fail_reason'], true);

        return $this->back($visit, 'visit_cancelled');
    }

    private function back(FieldVisit $visit, string $message): RedirectResponse
    {
        return redirect()->route('service.field.show', ['visit' => $visit->id])->with('saved', __('service::message.'.$message));
    }
}
