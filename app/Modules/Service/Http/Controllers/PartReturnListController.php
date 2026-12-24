<?php

declare(strict_types=1);

namespace App\Modules\Service\Http\Controllers;

use App\Core\Services\MenuBuilder;
use App\Core\Support\PerPage;
use App\Core\Support\PhoneInput;
use App\Core\Support\ViewedBranch;
use App\Http\Controllers\Controller;
use App\Modules\Service\Models\PartReturn;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Pagination\Paginator;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * ⭐ সার্ভিসের ফাঁক ২০৪ — যন্ত্রাংশ ফেরতের মিল: সব কাজের ফেরত এক তালিকায়, সরবরাহকারীর দিক থেকে কোথায় ([[PartReturn::settlement()]]):
 *   টাকা ফেরতের কাগজ পাকা হলে দায় কমেছে (ক্রয়-ফেরতের কাগজের মোট), বদলির হলে "এসেছে" লেখা। ⓘ টাকা খাতায় যায় ক্রয়-ফেরতের নিজের পথে;
 *   এখানে কেবল দেখা আর বদলি আসার চিহ্ন। হেডারের শাখা মানে।
 */
final class PartReturnListController extends Controller implements HasMiddleware
{
    public function __construct(private readonly MenuBuilder $menu) {}

    public static function middleware(): array
    {
        return [new Middleware('can:service.part_return')];
    }

    public function __invoke(Request $request): View
    {
        $show = PhoneInput::text($request, 'show', 'open');
        $rows = ViewedBranch::narrow(PartReturn::query(), 'svc_part_returns.branch_id')->with(['job', 'product', 'purchaseReturn'])->orderByDesc('id')->get();
        if ($show === 'open') {
            $rows = $rows->filter(fn (PartReturn $r) => in_array($r->settlement(), ['not_sent', 'awaiting_replacement'], true))->values();
        }
        $page = new LengthAwarePaginator($rows->forPage(Paginator::resolveCurrentPage(), PerPage::of())->values(),
            $rows->count(), PerPage::of(), null, ['path' => $request->url(), 'query' => $request->query()]);
        $credited = (string) $rows->filter(fn (PartReturn $r) => $r->settlement() === 'credited')
            ->reduce(fn (string $s, PartReturn $r) => bcadd($s, (string) ($r->purchaseReturn?->total ?? '0'), 4), '0');

        return view('service::part-returns', ['menu' => $this->menu->forUser($request->user()), 'rows' => $page, 'show' => $show, 'credited' => $credited]);
    }

    /** ⭐ ফাঁক ২০৪ — বদলি এসেছে (কেবল বদলির ফেরত, কাগজ পাকা হলে; একবার) */
    public function replaced(Request $request, PartReturn $partReturn): RedirectResponse
    {
        abort_unless(ViewedBranch::narrow(PartReturn::query(), 'svc_part_returns.branch_id')->whereKey($partReturn->id)->exists(), 404);
        if ($partReturn->settlement() !== 'awaiting_replacement') {
            throw ValidationException::withMessages(['replaced' => __('service::validation.part_replacement_not_waiting')]);
        }
        $partReturn->forceFill(['replacement_in_at' => Carbon::now(), 'replacement_in_by' => $request->user()->id])->save();

        return redirect()->route('service.part_returns')->with('saved', __('service::message.part_replacement_in'));
    }
}
