<?php

declare(strict_types=1);

namespace App\Modules\Service\Http\Controllers;

use App\Core\Services\MenuBuilder;
use App\Http\Controllers\Controller;
use App\Modules\Service\Models\CommissionPayout;
use App\Modules\Service\Models\Technician;
use App\Modules\Service\Services\CommissionPayouts;
use App\Modules\Service\Services\ServiceReports;
use Illuminate\Support\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\View\View;

/**
 * ⭐ সার্ভিসের ফাঁক ১৩৩ — টেকনিশিয়ানের কমিশনের হিসাব-পাতা ([[ServiceReports::commissionJobs()]]), "দেওয়া হয়েছে" চিহ্ন
 *   ([[CommissionPayouts]]) আর আগে দেওয়ার তালিকা।
 */
final class CommissionController extends Controller implements HasMiddleware
{
    use \App\Core\Concerns\GrandTotals;

    public function __construct(private readonly MenuBuilder $menu) {}

    public static function middleware(): array
    {
        return [
            new Middleware('can:service.report.view'),
            new Middleware('can:service.commission.pay', only: ['pay']),
        ];
    }

    public function index(Request $request, ServiceReports $reports): View
    {
        [$from, $to] = $this->period($request);
        $technicians = Technician::query()->with('user')->where('is_active', true)->get()->sortBy(fn (Technician $t) => $t->name())->values();
        $chosen = $technicians->firstWhere('id', (int) $request->query('technician_id'));
        $rows = $chosen === null ? collect() : $reports->commissionJobs((int) $chosen->id, $from, $to);
        $payouts = CommissionPayout::query()->with(['technician.user', 'payer'])->latest('paid_at')->latest('id')
            ->when($chosen !== null, fn ($q) => $q->where('technician_id', $chosen->id));
        $grand = $this->grandTotals($payouts, ['amount' => 't.amount']); // ⓘ sv24a
        $payouts = $payouts->paginate(\App\Core\Support\PerPage::of())->withQueryString();

        return view('service::report.commission', ['menu' => $this->menu->forUser($request->user()), 'technicians' => $technicians, 'chosen' => $chosen,
            'rows' => $rows, 'payouts' => $payouts, 'from' => $from, 'to' => $to, 'grand' => $grand]);
    }

    public function pay(Request $request, CommissionPayouts $payouts): RedirectResponse
    {
        $data = $request->validate(['technician_id' => ['required', 'integer'], 'note' => ['nullable', 'string', 'max:255']]);
        $technician = Technician::query()->findOrFail((int) $data['technician_id']);
        [$from, $to] = $this->period($request);
        $payout = $payouts->pay($technician, $from, $to, $data['note'] ?? null);

        return redirect()->route('service.report.commission', ['technician_id' => $technician->id, 'from' => $from->toDateString(), 'to' => $to->toDateString()])
            ->with('saved', __('service::message.commission_paid', ['jobs' => $payout->jobs]));
    }

    /** @return array{0: Carbon, 1: Carbon} */
    private function period(Request $request): array
    {
        $data = $request->validate(['from' => ['nullable', 'date'], 'to' => ['nullable', 'date', 'after_or_equal:from']]);
        $from = isset($data['from']) ? Carbon::parse($data['from'])->startOfDay() : Carbon::now()->subMonthNoOverflow()->startOfMonth();
        $to = isset($data['to']) ? Carbon::parse($data['to'])->endOfDay() : $from->copy()->endOfMonth();

        return [$from, $to];
    }
}
