<?php

declare(strict_types=1);

namespace App\Modules\Service\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Service\Models\JobCard;
use App\Modules\Service\Models\JobStep;
use App\Modules\Service\Services\JobSteps;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;

/**
 * ⭐ সার্ভিসের ফাঁক ১৭১, ১৭২ — জবের করণীয় ধাপ ([[JobSteps]]): জব বদলাতে পারলেই যোগ, টিক আর ছাঁচ থেকে আনা।
 */
final class JobStepController extends Controller implements HasMiddleware
{
    public function __construct(private readonly JobSteps $steps) {}

    public static function middleware(): array
    {
        return [new Middleware('can:update,job')];
    }

    public function store(Request $request, JobCard $job): RedirectResponse
    {
        $data = $request->validate(['title' => ['required', 'string', 'max:120']]);
        $this->steps->add($job, $data['title'], $request->user()?->id);

        return redirect()->route('service.job.show', ['job' => $job->id])->with('saved', __('service::message.step_saved'));
    }

    public function toggle(Request $request, JobCard $job, JobStep $step): RedirectResponse
    {
        abort_unless((int) $step->job_card_id === (int) $job->id, 404);
        $this->steps->toggle($job, $step, $request->user()?->id);

        return redirect()->route('service.job.show', ['job' => $job->id])->with('saved', __('service::message.step_saved'));
    }

    public function template(Request $request, JobCard $job): RedirectResponse
    {
        $added = $this->steps->fromTemplate($job, $request->user()?->id);

        return redirect()->route('service.job.show', ['job' => $job->id])->with('saved', __('service::message.steps_loaded', ['count' => $added]));
    }
}
