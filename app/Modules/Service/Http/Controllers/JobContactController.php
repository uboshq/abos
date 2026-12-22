<?php

declare(strict_types=1);

namespace App\Modules\Service\Http\Controllers;

use App\Core\Services\MenuBuilder;
use App\Http\Controllers\Controller;
use App\Modules\Service\Models\JobCard;
use App\Modules\Service\Models\JobContact;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * ⭐ সার্ভিসের ফাঁক ১৩২ — যোগাযোগের খাতা: জব দেখতে পারলেই লেখা যায়; "আজ যাঁদের ফোন করার কথা" তালিকা —
 *   প্রতিটা খোলা জবের শেষ লেখার "আবার কবে" আজ বা আগে।
 */
final class JobContactController extends Controller implements HasMiddleware
{
    public function __construct(private readonly MenuBuilder $menu) {}

    public static function middleware(): array
    {
        return [
            new Middleware('can:view,job', only: ['store']),
            new Middleware('can:service.job.view', only: ['due']),
        ];
    }

    public function store(Request $request, JobCard $job): RedirectResponse
    {
        $data = $request->validate([
            'channel' => ['required', Rule::in(JobContact::CHANNELS)],
            'outcome' => ['required', Rule::in(JobContact::OUTCOMES)],
            'note' => ['nullable', 'string', 'max:300'],
            'next_at' => ['nullable', 'date', 'after:now', 'before:'.now()->addDays(90)->toDateString()],
        ]);
        if ($data['outcome'] === 'call_back' && empty($data['next_at'])) {
            throw \Illuminate\Validation\ValidationException::withMessages(['next_at' => __('service::validation.contact_next_needed')]);
        }
        JobContact::query()->create([...$data, 'job_card_id' => $job->id, 'created_by' => $request->user()?->id]);

        return redirect()->route('service.job.show', ['job' => $job->id])->with('saved', __('service::message.contact_saved'));
    }

    public function due(Request $request): View
    {
        $latest = JobContact::query()->selectRaw('MAX(id)')->groupBy('job_card_id');
        $rows = JobContact::query()->with(['job', 'author'])->whereIn('id', $latest)
            ->whereNotNull('next_at')->where('next_at', '<=', Carbon::today()->endOfDay())
            /* ⓘ abos-64 — হেডারের দেখা শাখা মানে ([[ViewedBranch]]) */
            ->whereHas('job', fn ($q) => \App\Core\Support\ViewedBranch::narrow($q->whereIn('status', JobCard::OPEN_STATES), 'svc_job_cards.branch_id'))
            ->orderBy('next_at')->paginate(\App\Core\Support\PerPage::of())->withQueryString();

        return view('service::contacts.due', ['menu' => $this->menu->forUser($request->user()), 'rows' => $rows]);
    }
}
