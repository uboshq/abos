<?php

declare(strict_types=1);

namespace App\Modules\Service\Http\Controllers;

use App\Core\Engines\Attachment\AttachmentEngine;
use App\Core\Engines\Drill\DrillResolver;
use App\Core\Services\MenuBuilder;
use App\Core\Services\NotificationService;
use App\Core\Support\CompanyContext;
use App\Http\Controllers\Controller;
use App\Models\Attachment;
use App\Models\User;
use App\Modules\Service\Models\JobCard;
use App\Modules\Service\Models\JobEvent;
use App\Modules\Service\Models\Technician;
use App\Modules\Service\Services\JobWorkflow;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Support\Carbon;
use Illuminate\View\View;

/**
 * ⭐ সার্ভিস — টেকনিশিয়ানের হাতের পর্দা (১৯ ডিসেম্বর ২০২৬): ফোনে এক হাতে, ৩৬০px চওড়ায়
 *   (Zoho FSM / RepairDesk-এর technician mobile view)। নিজের হাতের কাজ, ধাপ বদল, আগে/পরের ছবি, যন্ত্রাংশ চাওয়া।
 *
 * ⓘ নতুন নিয়ম নেই — ধাপ বদল সেই [[JobWorkflow::move()]]-এ (একই পাহারা), ছবি সেই সাধারণ কাগজের দরজায় ([[AttachmentEngine]])।
 *   "প্রস্তুত" এখানে নেই: তাতে ফলাফল আর মেরামতের পরের পরীক্ষা লাগে — পুরো পাতায়।
 */
class MyJobsController extends Controller implements HasMiddleware
{
    public const WHEN = ['before', 'after'];

    public function __construct(private readonly MenuBuilder $menu) {}

    public static function middleware(): array
    {
        return [
            new Middleware('can:viewAny,'.JobCard::class, only: ['index', 'next']),
            new Middleware('can:view,job', only: ['take']),
            new Middleware('can:update,job', only: ['photo', 'askPart', 'askCall']),
        ];
    }

    public function index(Request $request, JobWorkflow $workflow): View
    {
        $tech = Technician::acrossBranches()->where('user_id', $request->user()->id)->first();
        $jobs = $tech === null ? collect() : JobCard::query()
            ->where('technician_id', $tech->id)
            ->whereIn('status', array_values(array_diff(JobCard::OPEN_STATES, [JobCard::READY])))
            ->orderByDesc('express')->orderBy('stage_since')->orderBy('id')
            ->with('contract')->limit(50)->get();

        return view('service::my.index', [
            'menu' => $this->menu->forUser($request->user()),
            'tech' => $tech,
            'jobs' => $jobs,
            'next' => $jobs->mapWithKeys(fn (JobCard $j) => [$j->id => array_values(array_diff($workflow->nextFor($j), [JobCard::READY]))])->all(),
            'free' => $this->freeJobs($tech),
            // ⭐ ফাঁক ৭৮ — আজকের (আর আগের দিনের না-শেষ হওয়া) বাড়ির ভিজিট, সময় ধরে
            'visits' => $tech === null ? collect() : \App\Modules\Service\Models\FieldVisit::query()->with('job')
                ->where('technician_id', $tech->id)->whereIn('state', \App\Modules\Service\Models\FieldVisit::OPEN)
                ->whereDate('scheduled_at', '<=', \Illuminate\Support\Carbon::today()->toDateString())
                ->orderBy('scheduled_at')->limit(20)->get(),
            // ⓘ হেডারে অন্য শাখা বাছা থাকলে নিজের কয়টা ভিজিট লুকিয়ে আছে — দেয়াল ভাঙা নয়, কেবল জানানো (CRM রিভিউ)
            'visitsHidden' => $tech === null ? 0 : max(0, \App\Modules\Service\Models\FieldVisit::acrossBranches()
                ->where('technician_id', $tech->id)->whereIn('state', \App\Modules\Service\Models\FieldVisit::OPEN)
                ->whereDate('scheduled_at', '<=', \Illuminate\Support\Carbon::today()->toDateString())
                ->when(app(\App\Core\Services\DataScope::class)->idsFor($request->user(), \App\Models\UserDataScope::BRANCH), fn ($q, array $ids) => $q->where(fn ($w) => $w->whereIn('branch_id', $ids)->orWhereNull('branch_id')))
                ->count() - \App\Modules\Service\Models\FieldVisit::query()->where('technician_id', $tech->id)->whereIn('state', \App\Modules\Service\Models\FieldVisit::OPEN)
                ->whereDate('scheduled_at', '<=', \Illuminate\Support\Carbon::today()->toDateString())->count()),
        ]);
    }

    /**
     * ⭐ ফাঁক ৭২ — কারো হাতে নেই এমন কাজ (সেটিং `service.self_take` চালু থাকলে; ডিফল্ট বন্ধ): যন্ত্রের দক্ষতা মেলা আগে, তারপর তাড়া আর পুরনো।
     *
     * @return \Illuminate\Support\Collection<int, JobCard>
     */
    private function freeJobs(?Technician $tech): \Illuminate\Support\Collection
    {
        if (! $this->mayTake($tech)) {
            return collect();
        }

        // ⓘ দক্ষতা মেলা কাজ আগে — সাজানো প্রশ্নেই, যাতে ৩০-এর বাইরের মেলা কাজ বাদ না পড়ে (CRM রিভিউ)
        $skills = $tech->liveSkills(); // ⭐ ফাঁক ৯৮ — মেয়াদ যাওয়া সনদ বাদ

        return JobCard::query()->whereNull('technician_id')->where('status', JobCard::RECEIVED)
            ->when($tech->branch_id !== null, fn ($q) => $q->where('branch_id', $tech->branch_id))
            ->when($skills !== [], fn ($q) => $q->orderByRaw('CASE WHEN device_type IN ('.implode(',', array_fill(0, count($skills), '?')).') THEN 0 ELSE 1 END', $skills))
            ->orderByDesc('express')->orderBy('received_at')->limit(30)->get();
    }

    /** @phpstan-assert-if-true Technician $tech */
    private function mayTake(?Technician $tech): bool
    {
        return $tech !== null && $tech->is_active && ! $tech->onLeave() && (bool) app(\App\Core\Services\SettingsService::class)->get('service.self_take', false);
    }

    /**
     * ⭐ ফাঁক ১৯২ — এক চাপে পরের কাজ (ServiceTitan-এর "next job", Salesforce Field Service-এর "get next work"): খালি কাজের তালিকার
     *   প্রথমটা — দক্ষতা মেলা, তাড়ার, পুরনো আগে ([[freeJobs()]]-এর একই ক্রম)। কেউ একই মুহূর্তে নিয়ে নিলে পরেরটা (৩বার পর্যন্ত চেষ্টা)।
     *   ⛔ [[take()]]-এর সব নিয়ম: সেটিং চালু, ছুটিতে নয়, নিজের শাখার।
     */
    public function next(Request $request, JobWorkflow $workflow): RedirectResponse
    {
        $tech = Technician::acrossBranches()->where('user_id', $request->user()->id)->first();
        abort_unless($this->mayTake($tech), 403);
        $tried = [];
        for ($i = 0; $i < 3; $i++) {
            $job = $this->freeJobs($tech)->first(fn (JobCard $j) => ! in_array($j->id, $tried, true));
            if ($job === null) {
                break;
            }
            $tried[] = $job->id;
            $got = \Illuminate\Support\Facades\DB::transaction(function () use ($job, $tech, $workflow): bool {
                /** @var JobCard $locked */
                $locked = JobCard::acrossBranches()->lockForUpdate()->findOrFail($job->id);
                if ($locked->technician_id !== null || $locked->status !== JobCard::RECEIVED) {
                    return false;
                }
                $workflow->assign($locked, $tech);
                $locked->auditAction('job_taken_by_technician', $tech->name());

                return true;
            });
            if ($got) {
                return redirect()->route('service.job.show', ['job' => $job->id])->with('saved', __('service::message.job_taken', ['no' => $job->document_no]));
            }
        }

        return redirect()->route('service.my.index')->with('saved', __('service::message.no_free_job'));
    }

    /**
     * ⭐ ফাঁক ৭২ — টেকনিশিয়ান নিজে কাজ নেন (RepairDesk/ServiceM8-এর "claim job")। ⛔ সেটিং বন্ধে নয়; ছুটিতে নয়; কেবল কারো হাতে নেই এমন
     *   জমা-ধাপের কাজ, নিজের শাখার; একসাথে দুজন চাপলে প্রথমজন (দ্বিতীয়জন "অন্য কেউ নিয়েছেন")। ইতিহাসে আর অডিটে লেখা।
     */
    public function take(Request $request, JobCard $job, JobWorkflow $workflow): RedirectResponse
    {
        $tech = Technician::acrossBranches()->where('user_id', $request->user()->id)->first();
        abort_unless($this->mayTake($tech) && ($tech->branch_id === null || (int) $tech->branch_id === (int) $job->branch_id), 403);

        \Illuminate\Support\Facades\DB::transaction(function () use ($job, $tech, $workflow): void {
            /** @var JobCard $locked */
            $locked = JobCard::acrossBranches()->lockForUpdate()->findOrFail($job->id);
            if ($locked->technician_id !== null || $locked->status !== JobCard::RECEIVED) {
                throw \Illuminate\Validation\ValidationException::withMessages(['take' => __('service::validation.job_taken')]);
            }
            $workflow->assign($locked, $tech);
            $locked->auditAction('job_taken_by_technician', $tech->name());
        });

        return redirect()->route('service.my.index')->with('saved', __('service::message.job_taken', ['no' => $job->document_no]));
    }

    /** ⓘ ছবির নামের আগে "before-"/"after-" — কাজের পাতার কাগজের তালিকায় কোনটা আগের, কোনটা পরের বোঝা যায় */
    public function photo(Request $request, JobCard $job, AttachmentEngine $attachments, DrillResolver $drill): RedirectResponse
    {
        $data = $request->validate([
            'photo' => ['required', 'image', 'max:10240'],
            'when' => ['required', 'in:'.implode(',', self::WHEN)],
        ]);

        $stored = $attachments->store(file: $request->file('photo'), module: (string) $drill->moduleFor(JobCard::drillSourceType()), entity: JobCard::drillSourceType(), entityId: (int) $job->id);
        Attachment::query()->whereKey($stored->id)->update(['original_name' => mb_substr($data['when'].'-'.$stored->original_name, 0, 250)]);

        return redirect()->route('service.my.index')->with('saved', __('service::message.photo_kept'));
    }

    /** ⓘ যন্ত্রাংশ চাওয়া — কাজের ইতিহাসে লেখা থাকে (ধাপ বদলায় না), আর কাজ ভাগ করেন যাঁরা তাঁদের কাছে খবর */
    /**
     * ⭐ ফাঁক ১৯৪ — টেকনিশিয়ান কাউন্টারকে বলেন "গ্রাহককে ফোন করুন" (ServiceTitan-এর "call request to the office"): কারণসহ যোগাযোগের
     *   খাতায় "আবার ফোন — এখনই" সারি ([[JobContact]]), তাই কাউন্টারের "আজ" পর্দা আর "আজ যাঁদের ফোন" তালিকায় নিজে ওঠে।
     *   ⓘ কাউন্টার ফোন করে খাতায় লিখলেই তালিকা থেকে নামে (সবচেয়ে নতুন লেখাই গোনা হয়)। খোলা কাজেই।
     */
    public function askCall(Request $request, JobCard $job): RedirectResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'max:200']]);
        abort_unless($job->isOpen(), 404);
        \App\Modules\Service\Models\JobContact::query()->create([
            'job_card_id' => $job->id, 'channel' => 'call', 'outcome' => 'call_back',
            'note' => mb_substr(__('service::message.call_asked_note', ['reason' => trim($data['reason'])]), 0, 300),
            'next_at' => Carbon::now(), 'created_by' => $request->user()->id,
        ]);

        return redirect()->back()->with('saved', __('service::message.call_asked'));
    }

    public function askPart(Request $request, JobCard $job, NotificationService $notify): RedirectResponse
    {
        $data = $request->validate([
            'part' => ['required', 'string', 'max:120'],
            'qty' => ['required', 'integer', 'between:1,99'],
        ]);
        $note = __('service::message.part_asked', ['part' => $data['part'], 'qty' => $data['qty']]);

        JobEvent::query()->create([
            'job_card_id' => $job->id, 'from_state' => $job->status, 'to_state' => $job->status, 'note' => mb_substr($note, 0, 300),
            'technician_id' => $job->technician_id, 'user_id' => $request->user()->id, 'happened_at' => Carbon::now(),
            // ⭐ ফাঁক ১৮ — ডেস্কের চাহিদার পাতায় ওঠে, "দেওয়া হলো" পর্যন্ত
            'part_ask' => mb_substr($data['part'], 0, 120), 'part_qty' => (int) $data['qty'],
        ]);

        $title = $job->document_no.' — '.$note;
        User::query()->where('is_active', true)
            ->whereHas('companies', fn ($q) => $q->whereKey(CompanyContext::id()))
            ->get()->filter(fn (User $u): bool => $u->id !== $request->user()->id && $u->can('service.job.assign'))
            ->each(fn (User $u) => $notify->send($u, 'service.part_asked', $title, null, route('service.job.show', ['job' => $job->id]),
                priority: 'normal', key: 'svc-part:'.$job->id.':'.md5($note).':'.Carbon::now()->format('YmdHi'), about: $job));

        return redirect()->route('service.my.index')->with('saved', __('service::message.part_asked_saved'));
    }
}
