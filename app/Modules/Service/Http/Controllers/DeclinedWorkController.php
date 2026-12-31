<?php

declare(strict_types=1);

namespace App\Modules\Service\Http\Controllers;

use App\Core\Concerns\GrandTotals;
use App\Core\ListFilter\ListDates;
use App\Core\ListFilter\Standard;
use App\Core\Services\MenuBuilder;
use App\Core\Support\PerPage;
use App\Core\Support\PhoneInput;
use App\Http\Controllers\Controller;
use App\Modules\Service\Models\JobCard;
use App\Modules\Service\Services\DeclinedWork;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\View\View;

/**
 * ⭐ সার্ভিসের ফাঁক ১২১ — গ্রাহক "না" বলা কাজের তালিকা আর এক ক্লিকে নতুন এস্টিমেট ([[DeclinedWork]])।
 */
final class DeclinedWorkController extends Controller implements HasMiddleware
{
    use GrandTotals;

    public function __construct(private readonly MenuBuilder $menu) {}

    public static function middleware(): array
    {
        return [
            new Middleware('can:viewAny,'.JobCard::class, only: ['index']),
            new Middleware('can:create,'.JobCard::class, only: ['estimate']),
        ];
    }

    public function index(Request $request, DeclinedWork $declined): View
    {
        $q = trim(PhoneInput::text($request, 'q', ''));
        $jobs = $declined->query()
            ->when($q !== '', fn ($w) => $w->where(fn ($x) => $x->where('document_no', 'like', '%'.$q.'%')
                ->orWhere('customer_name', 'like', '%'.$q.'%')->orWhere('customer_phone', 'like', '%'.$q.'%')));
        // ⓘ sv24a — টাকার তালিকার নিচে সব পাতার মোট ([[GrandTotals]])
        $grand = $this->grandTotals($jobs, ['quote_total' => 't.quote_total']);
        $jobs = ListDates::narrow($jobs->tap(Standard::on(picks: ['status' => [__('core.list_filter.status'), 'status', 'service::field.state_is.']], branch: 'branch_id', of: ['customer_id', 'technician_id'], by: 'created_by')), $request)
            ->paginate(PerPage::of())->withQueryString();

        return view('service::declined.index', ['menu' => $this->menu->forUser($request->user()), 'q' => $q, 'jobs' => $jobs, 'grand' => $grand]);
    }

    public function estimate(JobCard $job, DeclinedWork $declined): RedirectResponse
    {
        $estimate = $declined->toEstimate($job);

        return redirect()->route('service.estimate.show', ['estimate' => $estimate->id])->with('saved', __('service::message.declined_estimate'));
    }
}
