<?php

declare(strict_types=1);

namespace App\Modules\Service\Http\Controllers;

use App\Core\Engines\Attachment\AttachmentEngine;
use App\Core\Services\PartyMessages;
use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Http\Controllers\Controller;
use App\Models\Attachment;
use App\Models\Company;
use App\Modules\Service\Models\JobCard;
use App\Modules\Service\Models\JobUpdate;
use App\Modules\Service\Services\FieldService;
use App\Modules\Service\Services\JobBilling;
use App\Modules\Service\Services\JobWorkflow;
use App\Modules\Service\Services\PickupSlots;
use App\Modules\Service\Services\ReviewAsk;
use App\Modules\Service\Services\UnhappyCustomer;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

/**
 * ⭐ S5 — গ্রাহকের অবস্থা দেখার পাতা, লগইন ছাড়া (পরিকল্পনার অংশ ৯; RepairDesk/RepairShopr-এর "status portal")।
 *
 * ⓘ দুই দরজা: SMS-এর লিংক (public_id — অনুমান করা যায় না), অথবা জব নম্বর + জমার সময়ের ফোন নম্বর।
 * ⓘ দেখায় কেবল যা গ্রাহকের: ধাপ, সম্ভাব্য তারিখ, প্রস্তাবের মোট, বিলের মোট। ⛔ পাসকোড, টেকনিশিয়ানের নাম, ভেতরের টীকা কখনো নয়।
 * ⓘ প্রস্তাবে হ্যাঁ/না এখান থেকেই ([[JobWorkflow::consent()]], via = sms); কাজ শেষে ১–৫ মতামত।
 */
class TrackController extends Controller
{
    /** ⛔ এক ফোনে বা এক জবের নম্বরে ঘণ্টায় এতগুলো ভুল খোঁজের পরে খোঁজ বন্ধ ([[find()]]) */
    public const MISSES_PER_HOUR = 10;

    public function form(): View
    {
        return view('service::track.form', ['notFound' => false]);
    }

    public function find(Request $request): View|RedirectResponse
    {
        $data = $request->validate([
            'job_no' => ['required', 'string', 'max:40'],
            'phone' => ['required', 'string', 'max:20'],
        ]);

        $phone = PartyMessages::phone($data['phone']);

        /*
         * ⛔ অনুমানে খোলে না (নিরাপত্তা নিরীক্ষা, ২৩ ডিসেম্বর ২০২৬; [[TheRepairLookupCannotBeGuessedTest]]): জবের নম্বর ক্রমিক, তাই কারও
         *   ফোন জানা থাকলে অনেক IP থেকে নম্বরের পর নম্বর চেষ্টা করা যেত। এক ফোনে বা এক নম্বরে ঘণ্টায় দশটা ভুলের পরে ঠিক জোড়াও
         *   "পাওয়া যায়নি" — একই উত্তর, কিছু ফাঁস হয় না।
         */
        $misses = [
            'svc-track-miss:phone:'.hash('sha256', (string) ($phone ?? trim($data['phone']))),
            'svc-track-miss:job:'.hash('sha256', mb_strtolower(trim($data['job_no']))),
        ];
        if (collect($misses)->contains(fn (string $key) => RateLimiter::tooManyAttempts($key, self::MISSES_PER_HOUR))) {
            return view('service::track.form', ['notFound' => true]);
        }

        $job = $phone === null ? null : JobCard::query()->withoutGlobalScopes()
            ->where('document_no', trim($data['job_no']))->whereNull('deleted_at')->get()
            ->first(fn (JobCard $j) => PartyMessages::phone($j->customer_phone) === $phone);

        if ($job === null) {
            foreach ($misses as $key) {
                RateLimiter::hit($key, 3600);
            }

            return view('service::track.form', ['notFound' => true]);
        }

        return redirect()->route('service.track.show', ['code' => $job->public_id]);
    }

    public function show(string $code): View
    {
        $job = $this->job($code);

        return view('service::track.show', [
            'job' => $job->load(['lines', 'invoice', 'events', 'updates' => fn ($q) => $q->where('for_customer', true)]),
            'company' => Company::query()->find($job->company_id),
            'billTotal' => app(JobBilling::class)->total($job),
        ]);
    }

    public function consent(Request $request, string $code, JobWorkflow $workflow): RedirectResponse
    {
        $job = $this->job($code);
        $data = $request->validate([
            'answer' => ['required', 'in:yes,no'],
            'option' => ['nullable', 'integer', 'in:1,2,3'], // ⭐ ফাঁক ৬২
            'signer_name' => ['nullable', 'string', 'max:120'],
            'signature' => ['nullable', 'string', 'max:'.FieldService::SIGNATURE_MAX],
        ]);
        $workflow->consent($job, $data['answer'] === 'yes', 'sms', __('service::field.track_answered_online'),
            ['name' => $data['signer_name'] ?? null, 'png' => $data['signature'] ?? null, 'ip' => $request->ip()], isset($data['option']) ? (int) $data['option'] : null);

        return redirect()->route('service.track.show', ['code' => $code])->with('saved', __('service::message.track_thanks'));
    }

    /** ⭐ ফাঁক ১৪৫ — প্রস্তুত যন্ত্র নিতে আসার সময় বাছা ([[\App\Modules\Service\Services\PickupSlots::book()]]) */
    public function pickup(Request $request, string $code): RedirectResponse
    {
        $job = $this->job($code);
        $data = $request->validate(['slot' => ['required', 'string', 'date_format:Y-m-d H:i']]);
        app(PickupSlots::class)->book($job, $data['slot']);

        return redirect()->route('service.track.show', ['code' => $code])->with('saved', __('service::message.pickup_booked'));
    }

    public function rate(Request $request, string $code): RedirectResponse
    {
        $job = $this->job($code);
        $data = $request->validate([
            'score' => ['required', 'integer', 'between:1,5'],
            'note' => ['nullable', 'string', 'max:500'],
        ]);

        // ⛔ একবারই, আর কেবল হাতে পাওয়ার পর
        abort_unless($job->status === JobCard::DELIVERED && $job->csat_at === null, 409);
        $job->forceFill(['csat_score' => (int) $data['score'], 'csat_note' => $data['note'] ?? null, 'csat_at' => Carbon::now()])->save();
        // ⭐ ফাঁক ১৩ — কম নম্বর হলে ম্যানেজারের কাছে তখনই খবর
        app(UnhappyCustomer::class)->heard($job);
        // ⭐ ফাঁক ৪৭ — রিভিউর লিংক (সেটিং থাকলে); পাতাতেও দেখায়
        app(ReviewAsk::class)->heard($job);

        return redirect()->route('service.track.show', ['code' => $code])->with('saved', __('service::message.track_thanks'));
    }

    /**
     * ⭐ ফাঁক ১১৮ — অগ্রগতির ছবি গ্রাহকের লিংকে: কেবল এই কাজের, "গ্রাহককে দেখাও" অগ্রগতির ছবি — অন্য কোনো সংযুক্তি নয়।
     */
    public function photo(string $code, int $photo): Response
    {
        $job = $this->job($code);
        $shown = JobUpdate::query()->where('job_card_id', $job->id)->where('for_customer', true)->get(['photo_ids'])
            ->contains(fn ($u) => in_array($photo, array_map('intval', (array) $u->photo_ids), true));
        abort_unless($shown, 404);
        $file = Attachment::query()->find($photo);
        abort_if($file === null, 404);
        $engine = app(AttachmentEngine::class);
        abort_unless($engine->exists($file), 404);

        return response($engine->contents($file), 200, [
            'Content-Type' => (string) $file->mime_type, 'Cache-Control' => 'private, max-age=3600', 'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    /** ⓘ লিংক থেকে কার্ড; কোম্পানি আর শাখা সেই কার্ডেরই — নাহলে সেটিংস, SMS, সম্পর্ক কিছুই চলত না */
    private function job(string $code): JobCard
    {
        abort_unless(preg_match('/^[0-9a-f-]{36}$/i', $code) === 1, 404);

        $job = JobCard::query()->withoutGlobalScopes()->where('public_id', $code)->whereNull('deleted_at')->first();
        abort_if($job === null, 404);

        CompanyContext::set((int) $job->company_id, $job->branch_id === null ? null : (int) $job->branch_id);
        abort_unless((bool) app(SettingsService::class)->get('service.enabled', false), 404);

        return $job;
    }
}
