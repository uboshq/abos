<?php

declare(strict_types=1);

namespace App\Modules\Service\Http\Controllers;

use App\Core\Support\CompanyContext;
use App\Core\Support\ViewedBranch;
use App\Http\Controllers\Controller;
use App\Modules\Service\Services\ServiceReports;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Validation\ValidationException;

/**
 * ⭐ সার্ভিসের ফাঁক ১২৭ — যন্ত্রাংশের চাহিদা থেকে এক ক্লিকে ক্রয়ের চাহিদাপত্র (RepairShopr/Shopmonkey reorder suggestion)।
 *   ⓘ কত আনা — সার্ভারেই আবার গোনা ([[ServiceReports::partsDemand()]] `suggest`), পর্দার সংখ্যা মানা হয় না; বাছা যন্ত্রাংশই কেবল।
 *   ⛔ এক শাখা দেখা থাকলে তবেই — "সব শাখা"-য় কোন শাখার চাহিদা, বলা যায় না। চাহিদাপত্র সেই শাখায় খসড়া; সই/ক্রয় ক্রয়ের নিজের নিয়মে।
 */
final class ReorderController extends Controller implements HasMiddleware
{
    public static function middleware(): array
    {
        return [new Middleware('can:service.report.view'), new Middleware('can:purchase.requisition.create')];
    }

    public function __invoke(Request $request, ServiceReports $reports): RedirectResponse
    {
        $data = $request->validate(['product_ids' => ['required', 'array', 'max:50'], 'product_ids.*' => ['integer']]);
        $branch = ViewedBranch::one();
        if ($branch === null) {
            throw ValidationException::withMessages(['product_ids' => __('service::validation.reorder_one_branch')]);
        }
        $picked = array_map('intval', $data['product_ids']);
        $lines = $reports->partsDemand(90, 200)
            ->filter(fn (array $d) => in_array($d['product_id'], $picked, true) && bccomp($d['suggest'], '0', 4) > 0)
            ->map(fn (array $d) => ['product_id' => $d['product_id'], 'qty' => $d['suggest'], 'narration' => __('service::field.reorder_narration')])
            ->values()->all();
        if ($lines === []) {
            throw ValidationException::withMessages(['product_ids' => __('service::validation.reorder_nothing')]);
        }
        $pr = CompanyContext::inBranch($branch, fn () => app(\App\Modules\Purchase\Services\PurchaseRequisitionService::class)->create([
            'needed_by' => now()->addDays(7)->toDateString(),
            'purpose' => mb_substr(__('service::field.reorder_purpose'), 0, 250),
            'narration' => null,
        ], $lines));

        return back()->with('saved', __('service::message.reorder_made', ['no' => $pr->document_no]));
    }
}
