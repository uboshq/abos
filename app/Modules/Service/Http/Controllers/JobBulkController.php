<?php

declare(strict_types=1);

namespace App\Modules\Service\Http\Controllers;

use App\Core\Engines\Print\PaperSize;
use App\Core\Engines\Print\PrintEngine;
use App\Core\Services\SettingsService;
use App\Http\Controllers\Controller;
use App\Modules\Service\Models\JobCard;
use App\Modules\Service\Models\Technician;
use App\Modules\Service\Services\JobWorkflow;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * ⭐ সার্ভিসের ফাঁক ৮২ — কাজের তালিকায় অনেক কাজ বেছে একসাথে: টেকনিশিয়ান বসানো, ধাপ বদল, ট্যাগ ছাপা (RepairDesk bulk actions)।
 *
 * ⓘ প্রতিটা কাজ আলাদা করে — নিজের অনুমতি ([[JobCardPolicy]]) আর নিজের নিয়ম ([[JobWorkflow]]) পেরিয়ে; যেটা আটকায় সেটা বাদ,
 *   বাকিগুলো হয়, আর পর্দায় লেখা থাকে কোনগুলো কেন বাদ গেল। ⓘ বাছা সারি তালিকার নিজের প্রশ্নে খোঁজা — শাখার দেয়াল মানে।
 */
class JobBulkController extends Controller
{
    public const MAX = 100;

    public const DO = ['assign', 'move', 'tags'];

    public function __invoke(Request $request, JobWorkflow $workflow, PrintEngine $print, SettingsService $settings): RedirectResponse|Response
    {
        $data = $request->validate([
            'ids' => ['required', 'array', 'min:1', 'max:'.self::MAX], 'ids.*' => ['integer'],
            'do' => ['required', Rule::in(self::DO)],
            'technician_id' => ['required_if:do,assign', 'nullable', 'integer'],
            'to' => ['required_if:do,move', 'nullable', Rule::in(JobCard::STATES)],
            // ⓘ বাতিলে কারণ বাধ্যতামূলক (abos-64)
            'note' => [Rule::requiredIf(fn () => $request->input('do') === 'move' && $request->input('to') === JobCard::CANCELLED), 'nullable', 'string', 'max:300'],
        ]);
        /** @var Collection<int, JobCard> $jobs */
        $jobs = JobCard::query()->whereKey(array_map('intval', $data['ids']))->orderBy('id')->get();
        $jobs = $jobs->filter(fn (JobCard $j) => $request->user()->can('view', $j))->values();
        abort_if($jobs->isEmpty(), 404);

        if ($data['do'] === 'tags') {
            $paper = PaperSize::chosen(PaperSize::fromQuery($request), (string) $settings->get('service.tag.paper', 'label-50x30'));

            return response($print->render(template: 'service::print.tags', data: ['title' => __('service::field.bulk_tags'), 'jobs' => $jobs], paper: $paper),
                200, ['Content-Type' => 'application/pdf', 'Content-Disposition' => 'inline; filename="tags.pdf"']);
        }

        $technician = $data['do'] === 'assign' ? Technician::query()->findOrFail((int) $data['technician_id']) : null;
        $done = 0;
        $skipped = [];
        foreach ($jobs as $job) {
            $ability = $data['do'] === 'assign' ? 'assign' : 'update';
            if (! $request->user()->can($ability, $job)) {
                $skipped[] = $job->document_no.': '.__('service::message.bulk_not_allowed');

                continue;
            }
            // ⛔ শাখার টেকনিশিয়ান কেবল নিজের শাখার কাজে ("সব শাখা" দেখার সময়ও; abos-64)
            if ($technician !== null && $technician->branch_id !== null && $job->branch_id !== null && (int) $technician->branch_id !== (int) $job->branch_id) {
                $skipped[] = $job->document_no.': '.__('service::message.bulk_other_branch');

                continue;
            }
            try {
                $technician !== null ? $workflow->assign($job, $technician) : $workflow->move($job, (string) $data['to'], $data['note'] ?? null);
                $done++;
            } catch (ValidationException $e) {
                $skipped[] = $job->document_no.': '.collect($e->errors())->flatten()->first();
            }
        }

        $back = redirect()->back(fallback: route('service.job.index'))->with('saved', __('service::message.bulk_done', ['done' => $done, 'skipped' => count($skipped)]));

        return $skipped === [] ? $back : $back->with('bulk_skipped', array_slice($skipped, 0, 20));
    }
}
