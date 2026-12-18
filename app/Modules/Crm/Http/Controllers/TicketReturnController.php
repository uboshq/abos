<?php

declare(strict_types=1);

namespace App\Modules\Crm\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Crm\Models\Ticket;
use App\Modules\Crm\Services\TicketReturns;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

/**
 * অভিযোগে বিল বাঁধা আর বিক্রয়-ফেরত জোড়া ([[TicketReturns]])।
 *
 * ⛔ crm.ticket.manage; ফেরত জোড়ায় sales.return.view-ও (ফেরতের নম্বর দেখার চাবি)। অভিযোগ খোঁজা মডেলের শাখার দেয়াল দিয়ে।
 */
final class TicketReturnController extends Controller implements HasMiddleware
{
    public function __construct(private readonly TicketReturns $returns) {}

    public static function middleware(): array
    {
        return [
            new Middleware('can:crm.ticket.manage'),
            new Middleware('can:sales.return.view', only: ['attach']),
        ];
    }

    public function bill(Request $request, int $ticket): RedirectResponse
    {
        $record = Ticket::query()->findOrFail($ticket);
        $data = $request->validate(['invoice_id' => ['nullable', 'integer']]);
        $this->guard('invoice_id', fn () => $this->returns->setBill($record, isset($data['invoice_id']) ? (int) $data['invoice_id'] : null));

        return back()->with('saved', __('crm::rma.saved'));
    }

    public function attach(Request $request, int $ticket): RedirectResponse
    {
        $record = Ticket::query()->findOrFail($ticket);
        $data = $request->validate(['sales_return_id' => ['required', 'integer']]);
        $this->guard('sales_return_id', fn () => $this->returns->attach($record, (int) $data['sales_return_id'], (int) $request->user()->id));

        return back()->with('saved', __('crm::rma.attached'));
    }

    private function guard(string $field, callable $work): void
    {
        try {
            $work();
        } catch (InvalidArgumentException) {
            throw ValidationException::withMessages([$field => __('crm::rma.not_this_customer')]);
        }
    }
}
