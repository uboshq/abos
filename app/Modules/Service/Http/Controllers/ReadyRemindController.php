<?php

declare(strict_types=1);

namespace App\Modules\Service\Http\Controllers;

use App\Core\Services\SettingsService;
use App\Core\Support\ViewedBranch;
use App\Http\Controllers\Controller;
use App\Modules\Service\Models\JobCard;
use App\Modules\Service\Services\JobWorkflow;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;

/**
 * ⭐ সার্ভিসের ফাঁক ২৩৮ — "প্রস্তুত" পড়ে থাকা সব কাজের গ্রাহককে এক চাপে আবার SMS (RepairShopr-এর "bulk pickup reminder"):
 *   দেখার শাখায় `service.ready.bulk_remind_days` দিনের বেশি "প্রস্তুত" ধাপে থাকা কাজ, প্রতিটা [[JobWorkflow::resendReady()]] দিয়ে —
 *   তাই ফোন না থাকা বা সদ্য পাঠানো কাজ নিজের নিয়মেই বাদ পড়ে; একবারে ১০০টা পর্যন্ত। ফল: কয়টা গেল, কয়টা বাদ।
 */
final class ReadyRemindController extends Controller implements HasMiddleware
{
    public const MAX = 100;

    public static function middleware(): array
    {
        return [new Middleware('can:service.job.update')];
    }

    public function store(Request $request, JobWorkflow $workflow, SettingsService $settings): RedirectResponse
    {
        $days = max(0, (int) $settings->get('service.ready.bulk_remind_days', 3));
        $jobs = ViewedBranch::narrow(JobCard::query(), 'svc_job_cards.branch_id')->where('status', JobCard::READY)
            ->where('stage_since', '<=', Carbon::now()->subDays($days))->orderBy('stage_since')->limit(self::MAX)->get();
        $sent = 0;
        $skipped = 0;
        foreach ($jobs as $job) {
            if ($request->user()?->cannot('update', $job)) {
                $skipped++;

                continue;
            }
            try {
                $workflow->resendReady($job);
                $sent++;
            } catch (ValidationException) {
                $skipped++;
            }
        }

        return redirect()->route('service.job.index', ['state' => JobCard::READY])
            ->with('saved', __('service::message.ready_reminded', ['sent' => $sent, 'skipped' => $skipped, 'd' => $days]));
    }
}
