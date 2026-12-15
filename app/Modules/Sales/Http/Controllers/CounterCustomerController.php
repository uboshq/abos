<?php

declare(strict_types=1);

namespace App\Modules\Sales\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Customer\Services\CustomerService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;

/**
 * ⭐ কাউন্টার থেকেই নতুন গ্রাহক — নাম আর মোবাইল, বিল না ছেড়ে (মালিক, ১৫ ডিসেম্বর ২০২৬:
 *   "Pos counter e customer ekhn thekei zate create korte pare tar jonno +botam dite hobe")।
 * ⓘ দরজা গ্রাহকের পুরনো সেবাটাই ([[CustomerService::create()]]) — কোড সিরিজ, নকল মোবাইলের পাহারা, শাখা সব একই; উত্তর JSON-এ।
 */
final class CounterCustomerController extends Controller implements HasMiddleware
{
    public static function middleware(): array
    {
        return [new Middleware('can:sales.pos'), new Middleware('can:customer.create')];
    }

    public function store(Request $request, CustomerService $customers): JsonResponse
    {
        $data = $request->validate([
            'name_en' => ['required', 'string', 'max:191'],
            'phone' => ['nullable', 'string', 'max:32', 'regex:/^[0-9+\-\s]{6,32}$/'],
        ]);

        $customer = $customers->create(['name_en' => trim($data['name_en']), 'phone' => filled($data['phone'] ?? null) ? trim($data['phone']) : null]);

        return response()->json(['id' => $customer->id, 'name' => $customer->nameWithPoint()], 201);
    }
}
