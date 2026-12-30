<?php

declare(strict_types=1);

namespace App\Modules\Production\Http\Controllers;

use App\Core\Contracts\PurchaseProposals;
use App\Core\Services\MenuBuilder;
use App\Core\Support\CompanyContext;
use App\Http\Controllers\Controller;
use App\Models\Company;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\Production\Services\MaterialPlan;
use App\Modules\Production\Services\ProductionOrders;
use App\Modules\Production\Support\WarehouseInReach;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * ⭐ MRP — "কী কিনতে/বানাতে হবে" ([[MaterialPlan]]; প্রোডাকশন স্যুট ধাপ ৩, ২২ ডিসেম্বর ২০২৬)।
 *
 * ⓘ এক চাপে: "সব বানানো" = প্রতিটা ঘাটতির তৈরি মালে একটা পরিকল্পিত উৎপাদন আদেশ; "সব কেনা" = একটা খসড়া ক্রয়ের চাহিদাপত্র
 *   ([[PurchaseProposals]] — ক্রয় চালু না থাকলে বোতামই নেই)। ⛔ সংখ্যা সবসময় সার্ভারে নতুন করে হিসাব — পর্দার পুরনো সংখ্যা নয়।
 */
class MaterialPlanController extends Controller
{
    public function __construct(
        private readonly MenuBuilder $menu,
        private readonly MaterialPlan $plan,
    ) {}

    public function index(Request $request, PurchaseProposals $proposals): View
    {
        return view('production::mrp.index', [
            'menu' => $this->menu->forUser($request->user()),
            'plan' => $this->plan->run(),
            'warehouses' => Warehouse::query()->active()->defaultFirst()->get(),
            'canBuy' => $proposals->available(),
        ]);
    }

    public function make(Request $request, ProductionOrders $orders): RedirectResponse
    {
        $data = $request->validate([
            'warehouse_id' => ['required', 'integer', new WarehouseInReach],
        ]);

        // ⛔ দুই পাতা থেকে একসাথে চাপ — কোম্পানির সারিতে তালা, তারপর হিসাব; দ্বিতীয়টা প্রথমটার আদেশ "আসছে" দেখে কিছু বানায় না
        $made = DB::transaction(function () use ($orders, $data): array {
            $this->lockTheCompany();
            $rows = array_filter($this->plan->run()['make'], fn (array $r) => bccomp($r['net'], '0', 4) > 0);
            if ($rows === []) {
                throw ValidationException::withMessages(['make' => __('production::message.mrp_nothing_to_make')]);
            }

            return array_map(fn (array $r) => $orders->plan([
                'bom_id' => $r['bom']->id,
                'warehouse_id' => (int) $data['warehouse_id'],
                'planned_qty' => self::up($r['net']),
                'note' => __('production::message.mrp_note'),
            ])->document_no, array_values($rows));
        });

        return redirect()->route('production.order.index', ['stage' => ['planned']])
            ->with('saved', __('production::message.mrp_made', ['count' => count($made), 'nos' => implode(', ', $made)]));
    }

    public function buy(PurchaseProposals $proposals): RedirectResponse
    {
        abort_unless($proposals->available(), 403);

        // ⛔ একই তালা — দ্বিতীয় চাপ প্রথমটার খোলা প্রস্তাব "আসছে" দেখে ([[PurchaseProposals::proposedByProduct()]]), নতুন প্রস্তাব নয়
        $pr = DB::transaction(function () use ($proposals): array {
            $this->lockTheCompany();
            $lines = [];
            $neededBy = null;
            foreach ($this->plan->run()['buy'] as $r) {
                if (bccomp($r['net'], '0', 4) > 0) {
                    $lines[] = ['product_id' => (int) $r['product']->id, 'qty' => self::up($r['net'])];
                    // ⭐ চাহিদাপত্রে সবচেয়ে আগের দরকারের দিন — ক্রয় জানে কোনটা আগে
                    $neededBy = $r['need_by'] !== null && ($neededBy === null || $r['need_by'] < $neededBy) ? $r['need_by'] : $neededBy;
                }
            }
            if ($lines === []) {
                throw ValidationException::withMessages(['buy' => __('production::message.mrp_nothing_to_buy')]);
            }

            return $proposals->propose($lines, __('production::message.mrp_purpose'), $neededBy);
        });
        $back = redirect()->route('production.mrp.index')->with('saved', __('production::message.mrp_proposed', ['no' => $pr['no']]));

        return $pr['url'] !== null ? $back->with('saved_link', $pr['url']) : $back;
    }

    private function lockTheCompany(): void
    {
        Company::query()->whereKey(CompanyContext::id())->lockForUpdate()->value('id');
    }

    /** চার দশমিকে, উপরের দিকে — ঘাটতির ভগ্নাংশ ফেলে দিলে একটু কম পড়ত */
    private static function up(string $qty): string
    {
        $cut = bcadd($qty, '0', 4);

        return bccomp($qty, $cut, 8) > 0 ? bcadd($cut, '0.0001', 4) : $cut;
    }
}
