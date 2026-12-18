<?php

declare(strict_types=1);

namespace App\Modules\Service\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Service\Models\JobCard;
use App\Modules\Service\Models\PartReturn;
use App\Modules\Service\Services\PartReturns;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Validation\Rule;

/**
 * ⭐ সার্ভিসের ফাঁক ৭১ — কাজের পাতা থেকে নষ্ট/DOA যন্ত্রাংশ সরবরাহকারীর কাছে ফেরতের খসড়া ([[PartReturns]])।
 * ⓘ পাঠানো (পাকা) হয় ক্রয়-ফেরতের পর্দায়, ক্রয়ের চাবি আর সই দিয়ে — এখানে কেবল খসড়া আর নষ্ট মাল আলাদা করে রাখা।
 */
class PartReturnController extends Controller implements HasMiddleware
{
    public static function middleware(): array
    {
        return [
            new Middleware('can:update,job'),
            new Middleware('can:service.part_return'),
        ];
    }

    public function store(Request $request, JobCard $job, PartReturns $returns): RedirectResponse
    {
        $data = $request->validate([
            'quote_line_id' => ['required', 'integer'],
            'qty' => ['required', 'numeric', 'gt:0', 'max:9999'],
            'reason' => ['required', Rule::in(PartReturn::REASONS)],
            'outcome' => ['required', Rule::in(PartReturn::OUTCOMES)],
            'note' => ['nullable', 'string', 'max:300'],
        ]);
        $row = $returns->open($job, $data, (int) $request->user()->id);

        return redirect()->route('service.job.show', ['job' => $job->id])
            ->with('saved', __('service::message.part_return_opened', ['no' => (string) $row->purchaseReturn?->document_no]));
    }
}
