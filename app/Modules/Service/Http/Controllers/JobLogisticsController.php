<?php

declare(strict_types=1);

namespace App\Modules\Service\Http\Controllers;

use App\Core\Services\MenuBuilder;
use App\Core\Support\CompanyContext;
use App\Core\Support\PhoneInput;
use App\Http\Controllers\Controller;
use App\Modules\Accounts\Models\Account;
use App\Modules\Service\Models\JobCard;
use App\Modules\Service\Models\Loaner;
use App\Modules\Service\Models\Trip;
use App\Modules\Service\Services\JobLogistics;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** ⭐ S6 — জবের লোনার আর আনা-নেওয়া, আর দিনের যাত্রার তালিকা ([[JobLogistics]]) */
class JobLogisticsController extends Controller implements HasMiddleware
{
    public function __construct(private readonly MenuBuilder $menu, private readonly JobLogistics $logistics) {}

    public static function middleware(): array
    {
        return [
            new Middleware('can:viewAny,'.JobCard::class, only: ['trips']),
            new Middleware('can:logistics,job', only: ['lend', 'takeBack', 'plan']),
            new Middleware('can:service.logistics.manage', only: ['settle']),
        ];
    }

    public function trips(Request $request): View
    {
        $request->validate(['date' => ['nullable', 'date']]);
        $day = $request->filled('date') ? Carbon::parse(PhoneInput::moment($request->query('date')) ?? 'now') : today();
        $trips = Trip::query()->with('job')
            ->where(fn ($q) => $q->whereDate('scheduled_on', $day)
                ->orWhere(fn ($w) => $w->where('state', Trip::PLANNED)->whereDate('scheduled_on', '<', $day)))
            ->orderBy('scheduled_on')->orderBy('slot')->get();

        return view('service::trip.index', ['menu' => $this->menu->forUser($request->user()), 'trips' => $trips, 'day' => $day]);
    }

    public function lend(Request $request, JobCard $job): RedirectResponse
    {
        $data = $request->validate([
            'loaner_id' => ['required', 'integer', Rule::in(Loaner::query()->pluck('id')->all())],
            'deposit_amount' => ['nullable', 'numeric', 'min:0', 'max:9999999'],
            // ⭐ ফাঁক ৪৯ — জামানত কোন টাকার খাতে এল
            'money_account_id' => ['nullable', 'integer', Rule::exists('accounts', 'id')->where('company_id', CompanyContext::id())
                ->whereIn('money_kind', Account::MONEY_KINDS)->where('is_group', false)->where('is_active', true)
                ->where(JobLogistics::tillWall((int) $job->branch_id))],
        ]);
        $this->logistics->lend($job, Loaner::query()->findOrFail($data['loaner_id']),
            isset($data['deposit_amount']) ? (string) $data['deposit_amount'] : null, isset($data['money_account_id']) ? (int) $data['money_account_id'] : null);

        return $this->back($job, __('service::message.loaner_lent'));
    }

    public function takeBack(Request $request, JobCard $job): RedirectResponse
    {
        $data = $request->validate(['damaged' => ['nullable', 'boolean'], 'return_note' => ['nullable', 'required_if:damaged,1', 'string', 'max:300'],
            'kept_amount' => ['nullable', 'numeric', 'min:0', 'max:9999999']]);
        $this->logistics->takeBack($job, $request->boolean('damaged'), $data['return_note'] ?? null,
            isset($data['kept_amount']) && $data['kept_amount'] !== '' ? (string) $data['kept_amount'] : null);

        return $this->back($job, __('service::message.loaner_back'));
    }

    public function plan(Request $request, JobCard $job): RedirectResponse
    {
        $data = $request->validate([
            'kind' => ['required', Rule::in(Trip::KINDS)],
            'address' => ['required', 'string', 'max:500'],
            'contact_phone' => ['nullable', 'string', 'max:30'],
            'scheduled_on' => ['required', 'date', 'after_or_equal:today'],
            'slot' => ['nullable', 'string', 'max:40'],
            'rider' => ['nullable', 'string', 'max:120'],
            'fee' => ['nullable', 'numeric', 'min:0', 'max:9999999'],
            'note' => ['nullable', 'string', 'max:300'],
        ]);
        $this->logistics->plan($job, [...$data, 'fee' => isset($data['fee']) ? (string) $data['fee'] : '0']);

        return $this->back($job, __('service::message.trip_planned'));
    }

    public function settle(Request $request, Trip $trip): RedirectResponse
    {
        $data = $request->validate(['state' => ['required', Rule::in([Trip::DONE, Trip::FAILED, Trip::CANCELLED])], 'note' => ['nullable', 'string', 'max:300']]);
        $this->logistics->settle($trip, $data['state'], $data['note'] ?? null);

        return back()->with('saved', __('service::message.trip_saved'));
    }

    private function back(JobCard $job, string $message): RedirectResponse
    {
        return redirect()->route('service.job.show', ['job' => $job->id])->with('saved', $message);
    }
}
