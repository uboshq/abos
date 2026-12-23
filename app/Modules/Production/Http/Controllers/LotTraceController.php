<?php

declare(strict_types=1);

namespace App\Modules\Production\Http\Controllers;

use App\Core\Services\MenuBuilder;
use App\Http\Controllers\Controller;
use App\Modules\Inventory\Models\Batch;
use App\Modules\Production\Models\ProductionOrderLot;
use App\Modules\Production\Services\LotGenealogy;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * ⭐ লটের বংশলতিকা — একটা লট বাছুন, পেছনের আর সামনের গাছ এক পাতায় (প্রোডাকশন স্যুট দ্বিতীয় ভাগ, কাজ ২, ২৩ ডিসেম্বর ২০২৬)।
 *
 * ⓘ GET, কারণ এটা প্রশ্ন — লিংকটা কপি করে মান-নিয়ন্ত্রণের লোককে পাঠানো যায়। চাবি রিপোর্টের (`production.report`) —
 *   পাতাটা রিপোর্ট সেন্টারে বসে (`center_only`)।
 * ⓘ বাছার তালিকায় কেবল সেই লট, যা কোনো আদেশে ঢুকেছে বা বেরিয়েছে — বাকি লটের গাছ খালি হত।
 */
class LotTraceController extends Controller
{
    public function __construct(
        private readonly MenuBuilder $menu,
        private readonly LotGenealogy $genealogy,
    ) {}

    public function show(Request $request): View
    {
        $ids = ProductionOrderLot::query()->whereHas('order')->distinct()->pluck('batch_id')->all();
        $batches = Batch::query()->with('product')->whereIn('id', $ids === [] ? [0] : $ids)->get()
            ->sortBy(fn (Batch $b) => ($b->product?->name() ?? '').' '.$b->batch_no)->values();

        $batch = null;
        if ($request->filled('batch')) {
            $batch = Batch::query()->with('product')->find($request->integer('batch'));
            abort_if($batch === null, 404);
        }

        return view('production::lot.trace', [
            'menu' => $this->menu->forUser($request->user()),
            'batches' => $batches,
            'batch' => $batch,
            'back' => $batch === null ? null : $this->genealogy->backward($batch),
            'ahead' => $batch === null ? null : $this->genealogy->forward($batch),
        ]);
    }
}
