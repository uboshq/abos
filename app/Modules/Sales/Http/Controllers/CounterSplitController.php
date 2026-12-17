<?php

declare(strict_types=1);

namespace App\Modules\Sales\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Sales\Services\BillSplit;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * ⭐ কাউন্টারের ডান প্যানেলে বিলের ভাগ — পণ্যের ভাগ ধরে যোগফল, করযোগ্য মূল্য, ভ্যাট ([[BillSplit::preview()]];
 *   মালিকের অ্যাপোলো তালিকার ১১)। ⓘ কেবল জিজ্ঞেস, কিছু লেখে না (GET, কার্টটা query-তে — অফারের জিজ্ঞেসের মতো)।
 * ⓘ সুইচ (`category_split`) বন্ধ → `null`, পর্দা কিছুই আঁকে না।
 */
final class CounterSplitController extends Controller
{
    public function __invoke(Request $request, BillSplit $split): JsonResponse
    {
        $data = $request->validate([
            'lines' => ['nullable', 'array', 'max:500'],
            'lines.*.product_id' => ['required', 'integer'],
            'lines.*.qty' => ['required', 'numeric', 'gt:0'],
            'lines.*.rate' => ['required', 'numeric', 'min:0'],
            'lines.*.discount' => ['nullable', 'numeric', 'min:0'],
        ]);

        $lines = array_values($data['lines'] ?? []);

        // ⓘ সুইচ বন্ধ: ভাগ নয়, কেবল করযোগ্য মূল্য আর ভ্যাট (নমুনা v2 s1-এর ডানের ঘর) — `groups` ফাঁকা
        return response()->json($split->preview($lines) ?? $split->taxes($lines));
    }
}
