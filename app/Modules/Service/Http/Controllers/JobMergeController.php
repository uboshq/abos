<?php

declare(strict_types=1);

namespace App\Modules\Service\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Service\Models\JobCard;
use App\Modules\Service\Services\JobMerge;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;

/** ⭐ সার্ভিসের ফাঁক ১৩৪ — বাড়তি টিকিট আসলটায় ([[JobMerge]]); দুই জবেই ভার দেওয়ার অনুমতি লাগে। */
final class JobMergeController extends Controller implements HasMiddleware
{
    public static function middleware(): array
    {
        return [new Middleware('can:assign,job')];
    }

    public function store(Request $request, JobCard $job, JobMerge $merge): RedirectResponse
    {
        $data = $request->validate(['into' => ['required', 'string', 'max:40']]);
        $into = JobCard::query()->where('document_no', trim($data['into']))->first();
        if ($into === null) {
            throw \Illuminate\Validation\ValidationException::withMessages(['into' => __('service::validation.merge_not_found')]);
        }
        $this->authorize('assign', $into);
        /* ⛔ abos-64 — দুই শাখার কাজ মেলানো নয় (গ্রাহক, খাতা, জিনিস শাখায় আলাদা) */
        if ((int) $into->branch_id !== (int) $job->branch_id) {
            throw \Illuminate\Validation\ValidationException::withMessages(['into' => __('service::validation.merge_other_branch')]);
        }
        $kept = $merge->merge($job, $into);

        return redirect()->route('service.job.show', ['job' => $kept->id])->with('saved', __('service::message.merged', ['no' => $job->document_no]));
    }
}
