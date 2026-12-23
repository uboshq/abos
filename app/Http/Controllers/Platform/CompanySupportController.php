<?php

declare(strict_types=1);

namespace App\Http\Controllers\Platform;

use App\Core\Platform\Models\PlatformTicket;
use App\Core\Services\MenuBuilder;
use App\Core\Support\CompanyContext;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * ⭐ কোম্পানির দিকের সাপোর্ট — নিজের টিকিট লেখা, উত্তর দেখা, আবার লেখা (পরিকল্পনা ধাপ D)।
 * ⛔ কেবল নিজের কোম্পানির টিকিট; কর্মীর নিজের নোট (internal) কখনো দেখায় না।
 */
final class CompanySupportController extends Controller
{
    public function index(Request $request, MenuBuilder $menu): View
    {
        return view('platform.support', [
            'menu' => $menu->forUser($request->user()),
            'tickets' => PlatformTicket::query()->where('company_id', (int) CompanyContext::id())->latest('updated_at')->limit(50)->get(),
            'ticket' => null,
        ]);
    }

    public function show(Request $request, PlatformTicket $ticket, MenuBuilder $menu): View
    {
        abort_unless((int) $ticket->company_id === (int) CompanyContext::id(), 404);

        return view('platform.support', [
            'menu' => $menu->forUser($request->user()),
            'tickets' => PlatformTicket::query()->where('company_id', $ticket->company_id)->latest('updated_at')->limit(50)->get(),
            'ticket' => $ticket->load(['messages' => fn ($q) => $q->where('internal', false)->with('user')]),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'subject' => ['required', 'string', 'max:191'],
            'category' => ['required', Rule::in(PlatformTicket::CATEGORIES)],
            'priority' => ['required', Rule::in(PlatformTicket::PRIORITIES)],
            'body' => ['required', 'string', 'max:10000'],
        ]);
        $ticket = DB::transaction(function () use ($data, $request): PlatformTicket {
            $t = PlatformTicket::query()->create([
                'number' => PlatformTicket::nextNumber(), 'company_id' => (int) CompanyContext::id(), 'opened_by' => $request->user()->id,
                'subject' => $data['subject'], 'category' => $data['category'], 'priority' => $data['priority'], 'status' => 'open',
            ]);
            $t->messages()->create(['user_id' => $request->user()->id, 'from_platform' => false, 'body' => $data['body']]);

            return $t;
        });

        return redirect()->route('platform.support.show', $ticket)->with('saved', __('platform.ticket.sent', ['no' => $ticket->number]));
    }

    public function reply(Request $request, PlatformTicket $ticket): RedirectResponse
    {
        abort_unless((int) $ticket->company_id === (int) CompanyContext::id(), 404);
        $data = $request->validate(['body' => ['required', 'string', 'max:10000']]);
        $ticket->messages()->create(['user_id' => $request->user()->id, 'from_platform' => false, 'body' => $data['body']]);
        $ticket->forceFill(['status' => 'open', 'closed_at' => null])->save();

        return back()->with('saved', __('platform.ticket.sent', ['no' => $ticket->number]));
    }
}
