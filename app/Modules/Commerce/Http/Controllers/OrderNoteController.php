<?php

declare(strict_types=1);

namespace App\Modules\Commerce\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Commerce\Models\OnlineOrder;
use App\Modules\Commerce\Services\OrderNotes;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;

/**
 * ⭐ গ্যাপ ২৬ — অর্ডারে কর্মীর ভেতরের নোট যোগ ([[OrderNotes]]); দেখা অর্ডারের পাতায়।
 * ⓘ কেবল হেডারের শাখার অর্ডার; লিখতে [[commerce.order.manage]]।
 */
final class OrderNoteController extends Controller implements HasMiddleware
{
    public function __construct(private readonly OrderNotes $notes) {}

    public static function middleware(): array
    {
        return [
            new Middleware('can:commerce.view'),
            new Middleware('can:commerce.order.manage'),
        ];
    }

    public function store(Request $request, OnlineOrder $order): RedirectResponse
    {
        abort_unless(OnlineOrder::query()->inViewedBranch()->whereKey($order->id)->exists(), 404);
        $data = $request->validate(['body' => ['required', 'string', 'max:1000']]);

        $this->notes->add($order, (string) $data['body'], $request->user()?->id);

        return back()->with('saved', __('commerce::order_note.saved'));
    }
}
