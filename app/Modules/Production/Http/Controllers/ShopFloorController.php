<?php

declare(strict_types=1);

namespace App\Modules\Production\Http\Controllers;

use App\Core\Services\MenuBuilder;
use App\Core\Support\PerPage;
use App\Core\Support\PlainNumber;
use App\Http\Controllers\Controller;
use App\Modules\Production\Models\ProductionFloorRun;
use App\Modules\Production\Models\ProductionOrder;
use App\Modules\Production\Models\WorkCenter;
use App\Modules\Production\Services\ProductionOrders;
use App\Modules\Production\Services\ShopFloor;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * ⭐ মেঝের পর্দা — ট্যাবলেট/ফোনে লাইনের কর্মী: কাজের জায়গা বাছা → খোলা আদেশ → শুরু/থামা, স্ক্যান, তৈরি মাল, নষ্ট
 *   (প্রোডাকশন স্যুট দ্বিতীয় ভাগ, কাজ ১, ২৩ ডিসেম্বর ২০২৬)। চাবি `production.floor` — রুটেই যাচাই।
 *
 * ⓘ প্রতিটা চাপের পর একই জায়গার পাতায় ফেরা, যাতে কর্মী পর্দা না হারান। আদেশটা অবশ্যই এই জায়গার তালিকায় থাকতে হবে,
 *   নইলে ৪০৪ — ঠিকানায় অন্য আদেশের নম্বর বসিয়ে অন্য লাইনের ঘড়ি চালানো যায় না।
 */
class ShopFloorController extends Controller
{
    public function __construct(
        private readonly MenuBuilder $menu,
        private readonly ShopFloor $floor,
        private readonly ProductionOrders $orders,
    ) {}

    public function index(Request $request): View
    {
        $centers = WorkCenter::query()->where('is_active', true)->where('kind', '!=', WorkCenter::OUTSIDE)->orderBy('code')
            ->paginate(PerPage::of())->withQueryString();
        $running = ProductionFloorRun::query()->running()->whereIn('work_center_id', $centers->getCollection()->modelKeys())
            ->whereHas('order')->selectRaw('work_center_id, count(*) as n')->groupBy('work_center_id')->pluck('n', 'work_center_id');

        return view('production::floor.index', [
            'menu' => $this->menu->forUser($request->user()),
            'centers' => $centers,
            'running' => $running,
        ]);
    }

    public function show(Request $request, WorkCenter $center): View
    {
        abort_if($center->isOutside() || ! $center->is_active, 404);

        $orders = $this->floor->ordersAt($center);
        $runs = ProductionFloorRun::query()->running()->where('work_center_id', $center->id)
            ->whereIn('order_id', $orders->modelKeys())->with('starter')->get()->keyBy('order_id');

        return view('production::floor.show', [
            'menu' => $this->menu->forUser($request->user()),
            'center' => $center,
            'orders' => $orders,
            'runs' => $runs,
            'materials' => $orders->mapWithKeys(fn (ProductionOrder $o) => [$o->id => $this->orders->materialRows($o)]),
        ]);
    }

    public function start(WorkCenter $center, ProductionOrder $order): RedirectResponse
    {
        $this->here($center, $order);
        $this->floor->start($order, $center);

        return $this->back($center, 'floor_started', $order);
    }

    public function stop(Request $request, WorkCenter $center, ProductionOrder $order): RedirectResponse
    {
        $this->here($center, $order);
        $data = $request->validate(['minutes' => ['nullable', 'numeric', PlainNumber::RULE, 'gt:0', 'max:'.ShopFloor::LONGEST_MINUTES]]);

        $run = ProductionFloorRun::query()->running()->where('order_id', $order->id)->where('work_center_id', $center->id)->first();
        abort_if($run === null, 404);

        $run = $this->floor->stop($run, isset($data['minutes']) ? (string) $data['minutes'] : null);

        return $this->back($center, 'floor_stopped', $order, ['minutes' => rtrim(rtrim((string) $run->minutes, '0'), '.')]);
    }

    public function scan(Request $request, WorkCenter $center, ProductionOrder $order): RedirectResponse
    {
        $this->here($center, $order);
        $data = $request->validate([
            'code' => ['required', 'string', 'max:100'],
            'qty' => ['nullable', 'numeric', PlainNumber::RULE, 'gt:0', 'max:999999999'],
        ]);

        $done = $this->floor->scanIssue($order, (string) $data['code'], isset($data['qty']) ? (string) $data['qty'] : null);

        return $this->back($center, 'floor_scanned', $order, ['product' => $done['product']->name(), 'qty' => rtrim(rtrim($done['qty'], '0'), '.')]);
    }

    public function made(Request $request, WorkCenter $center, ProductionOrder $order): RedirectResponse
    {
        $this->here($center, $order);
        $data = $request->validate(['qty' => ['required', 'numeric', PlainNumber::RULE, 'gt:0', 'max:999999999']]);

        $this->orders->receive($order, (string) $data['qty']);

        return $this->back($center, 'floor_made', $order, ['qty' => rtrim(rtrim((string) $data['qty'], '0'), '.')]);
    }

    public function scrap(Request $request, WorkCenter $center, ProductionOrder $order): RedirectResponse
    {
        $this->here($center, $order);
        $data = $request->validate([
            'qty' => ['required', 'numeric', PlainNumber::RULE, 'gt:0', 'max:999999999'],
            'reason' => ['required', 'string', 'max:200'],
        ]);

        $this->orders->scrap($order, (string) $data['qty'], (string) $data['reason']);

        return $this->back($center, 'floor_scrapped', $order, ['qty' => rtrim(rtrim((string) $data['qty'], '0'), '.')]);
    }

    /** ⛔ আদেশটা এই জায়গার পাতায় আছে কি না — নইলে ৪০৪ */
    private function here(WorkCenter $center, ProductionOrder $order): void
    {
        abort_if($center->isOutside() || ! $center->is_active, 404);
        abort_unless($this->floor->ordersAt($center)->contains('id', $order->id), 404);
    }

    /** @param  array<string, string>  $extra */
    private function back(WorkCenter $center, string $key, ProductionOrder $order, array $extra = []): RedirectResponse
    {
        return redirect()->to(route('production.floor.show', $center).'#order-'.$order->id)
            ->with('saved', __('production::message.'.$key, ['no' => $order->document_no, ...$extra]));
    }
}
