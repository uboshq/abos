<?php

declare(strict_types=1);

namespace App\Modules\Service\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Service\Models\JobCard;
use App\Modules\Service\Models\JobWatcher;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * ⭐ সার্ভিসের ফাঁক ১৮৯ — জব নজরে রাখা বা ছেড়ে দেওয়া: জব দেখতে পারলেই, কেবল নিজের নাম; এক জবে [[JobWatcher::MAX]] জন।
 */
final class JobWatchController extends Controller implements HasMiddleware
{
    public static function middleware(): array
    {
        return [new Middleware('can:view,job')];
    }

    public function toggle(Request $request, JobCard $job): RedirectResponse
    {
        $userId = (int) $request->user()->id;
        $watching = DB::transaction(function () use ($job, $userId): bool {
            JobCard::acrossBranches()->lockForUpdate()->findOrFail($job->id);
            $row = JobWatcher::query()->where('job_card_id', $job->id)->where('user_id', $userId)->first();
            if ($row !== null) {
                $row->delete();

                return false;
            }
            if (JobWatcher::query()->where('job_card_id', $job->id)->count() >= JobWatcher::MAX) {
                throw ValidationException::withMessages(['watch' => __('service::validation.watchers_full', ['max' => JobWatcher::MAX])]);
            }
            JobWatcher::query()->create(['job_card_id' => $job->id, 'user_id' => $userId]);

            return true;
        });

        return redirect()->route('service.job.show', ['job' => $job->id])
            ->with('saved', __($watching ? 'service::message.watching' : 'service::message.not_watching'));
    }
}
