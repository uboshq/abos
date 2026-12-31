<?php

declare(strict_types=1);

namespace App\Modules\Service\Http\Controllers;

use App\Core\ListFilter\Standard;
use App\Core\Services\MenuBuilder;
use App\Http\Controllers\Controller;
use App\Modules\Service\Models\JobCard;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Support\Carbon;
use Illuminate\View\View;

/**
 * ⭐ সার্ভিসের ফাঁক ১৪৫ — কাউন্টারে দিনের নেওয়ার তালিকা: গ্রাহক যে সময় বেছেছেন ([[PickupSlots]]), সময়ের ক্রমে।
 */
final class PickupController extends Controller implements HasMiddleware
{
    public function __construct(private readonly MenuBuilder $menu) {}

    public static function middleware(): array
    {
        return [new Middleware('can:viewAny,'.JobCard::class)];
    }

    public function index(Request $request): View
    {
        $data = $request->validate(['day' => ['nullable', 'date']]);
        $day = isset($data['day']) ? Carbon::parse($data['day'])->startOfDay() : Carbon::today();
        $jobs = \App\Core\Support\ViewedBranch::narrow(JobCard::query(), 'svc_job_cards.branch_id')->where('status', JobCard::READY)->whereBetween('pickup_slot_at', [$day, $day->copy()->endOfDay()])
            ->orderBy('pickup_slot_at')
                ->tap(Standard::on(picks: ['status' => [__('core.list_filter.status'), 'status', 'service::field.state_is.']], branch: 'branch_id', of: ['customer_id', 'technician_id'], by: 'created_by'))->paginate(\App\Core\Support\PerPage::of())->withQueryString();

        return view('service::job.pickups', ['menu' => $this->menu->forUser($request->user()), 'jobs' => $jobs, 'day' => $day]);
    }
}
