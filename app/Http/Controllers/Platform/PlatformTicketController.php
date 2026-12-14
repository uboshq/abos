<?php

declare(strict_types=1);

namespace App\Http\Controllers\Platform;

use App\Core\Platform\Models\PlatformEvent;
use App\Core\Platform\Models\PlatformTicket;
use App\Core\Support\PerPage;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** ⭐ সাপোর্ট টিকিট — প্ল্যাটফর্মের দিক: তালিকা, উত্তর, কর্মীর নিজের নোট, দায়িত্ব, অবস্থা (পরিকল্পনা ধাপ D) */
final class PlatformTicketController extends PlatformController
{
    public function index(Request $request): View
    {
        $this->authorizePlatform('view');
        $q = PlatformTicket::query()->with(['company', 'assignee'])->orderByRaw("status = 'closed'")->orderByRaw("CASE priority WHEN 'urgent' THEN 0 WHEN 'high' THEN 1 WHEN 'normal' THEN 2 ELSE 3 END")->latest('updated_at');
        if ($s = (string) $request->query('status', '')) {
            $q->where('status', $s);
        }

        return $this->page('tickets', [
            'tickets' => $q->paginate(PerPage::of())->withQueryString(),
            'openCount' => PlatformTicket::query()->whereIn('status', ['open', 'waiting'])->count(),
            // ⭐ SLA — চালু চুক্তির "কত ঘণ্টায় প্রথম উত্তর"; না থাকলে ২৪ ঘণ্টা
            'slaHours' => \Illuminate\Support\Facades\DB::table('platform_contracts')->where('starts_on', '<=', today())
                ->where(fn ($q) => $q->whereNull('ends_on')->orWhere('ends_on', '>=', today()))->orderBy('starts_on')->pluck('response_hours', 'company_id'),
        ]);
    }

    public function show(PlatformTicket $ticket): View
    {
        $this->authorizePlatform('view');

        return $this->page('ticket', [
            'ticket' => $ticket->load(['company', 'opener', 'assignee', 'messages.user']),
            'staff' => User::query()->whereNotNull('platform_role')->orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function reply(Request $request, PlatformTicket $ticket): RedirectResponse
    {
        $this->authorizePlatform('open');
        $data = $request->validate([
            'body' => ['required', 'string', 'max:10000'],
            'internal' => ['nullable', 'boolean'],
            'status' => ['nullable', Rule::in(PlatformTicket::STATUSES)],
            'assigned_to' => ['nullable', 'integer', 'exists:users,id'],
        ]);
        $internal = (bool) ($data['internal'] ?? false);
        $ticket->messages()->create(['user_id' => $request->user()->id, 'from_platform' => true, 'internal' => $internal, 'body' => $data['body']]);
        $ticket->forceFill([
            'status' => $data['status'] ?? ($internal ? $ticket->status : 'answered'),
            'assigned_to' => $data['assigned_to'] ?? $ticket->assigned_to ?? $request->user()->id,
            'first_reply_at' => $ticket->first_reply_at ?? ($internal ? null : now()),
            'closed_at' => ($data['status'] ?? null) === 'closed' ? now() : null,
        ])->save();
        PlatformEvent::write($request->user(), $ticket->company_id, 'ticket', $ticket->number, null, $internal ? 'note' : ($data['status'] ?? 'answered'));

        return back()->with('saved', __('platform.ticket.replied'));
    }
}
