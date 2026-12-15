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
        // ⭐ এক-লাইনের বার (১৬ ডিসেম্বর ২০২৬)
        $term = self::term($request);
        $named = fn (array $keys, string $group) => collect($keys)->mapWithKeys(fn ($k) => [$k => __('platform.ticket.'.$group.'.'.$k)])->all();
        [$q, $filters] = $this->listBar($request,
            fn () => PlatformTicket::query()->with(['company', 'assignee'])->when($term, fn ($q, $t) => $q->where(fn ($w) => $w->where('number', 'like', "%{$t}%")
                ->orWhere('subject', 'like', "%{$t}%")->orWhereHas('company', fn ($c) => $c->where('name_en', 'like', "%{$t}%")->orWhere('name_bn', 'like', "%{$t}%")))),
            [
                \App\Core\ListFilter\Columns::is('status', __('platform.bill.status'), 'status', $named(PlatformTicket::STATUSES, 'statuses')),
                \App\Core\ListFilter\Columns::is('priority', __('platform.ticket.priority'), 'priority', $named(PlatformTicket::PRIORITIES, 'priorities')),
                \App\Core\ListFilter\Columns::is('category', __('platform.ticket.category'), 'category', $named(PlatformTicket::CATEGORIES, 'categories')),
                \App\Core\ListFilter\Columns::between(__('platform.activity.when'), 'created_at', false),
            ],
            ['newest' => ['updated_at', 'desc'], 'oldest' => ['created_at', 'asc']],
        );

        return $this->page('tickets', [
            'tickets' => $q->paginate(PerPage::of())->withQueryString(),
            'filters' => $filters,
            'openCount' => PlatformTicket::query()->whereIn('status', ['open', 'waiting'])->count(),
            // ⭐ SLA — চালু চুক্তির "কত ঘণ্টায় প্রথম উত্তর"; না থাকলে ২৪ ঘণ্টা
            'slaHours' => \Illuminate\Support\Facades\DB::table('platform_contracts')->where('starts_on', '<=', today())
                ->where(fn ($q) => $q->whereNull('ends_on')->orWhere('ends_on', '>=', today()))->orderBy('starts_on')->pluck('response_hours', 'company_id'),
        ]);
    }

    /** ⭐ প্ল্যাটফর্ম নিজে টিকিট খোলে — ফোনে বা মেইলে আসা সমস্যা কোম্পানির নামে লিখে রাখা (মালিক, ১৬ ডিসেম্বর ২০২৬) */
    public function store(Request $request): \Illuminate\Http\RedirectResponse
    {
        $this->authorizePlatform('view');
        $data = $request->validate([
            'company_id' => ['required', 'integer', 'exists:companies,id'],
            'subject' => ['required', 'string', 'max:191'],
            'category' => ['required', \Illuminate\Validation\Rule::in(PlatformTicket::CATEGORIES)],
            'priority' => ['required', \Illuminate\Validation\Rule::in(PlatformTicket::PRIORITIES)],
            'body' => ['required', 'string', 'max:10000'],
        ]);
        $ticket = \Illuminate\Support\Facades\DB::transaction(function () use ($data, $request): PlatformTicket {
            $t = PlatformTicket::query()->create([
                'number' => PlatformTicket::nextNumber(), 'company_id' => (int) $data['company_id'], 'opened_by' => $request->user()->id,
                'assigned_to' => $request->user()->id,
                'subject' => $data['subject'], 'category' => $data['category'], 'priority' => $data['priority'], 'status' => 'open',
            ]);
            $t->messages()->create(['user_id' => $request->user()->id, 'from_platform' => true, 'body' => $data['body']]);

            return $t;
        });
        \App\Core\Platform\Models\PlatformEvent::write($request->user(), $ticket->company_id, 'ticket', 'opened', null, $ticket->number);

        return redirect()->route('platform.tickets.show', $ticket)->with('saved', __('platform.ticket.sent', ['no' => $ticket->number]));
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
            'assigned_to' => ['nullable', 'integer'],
        ]);
        // ⛔ কেবল প্ল্যাটফর্মের কর্মীকে দেওয়া যায় — কোনো কোম্পানির ইউজার নয়
        if (filled($data['assigned_to'] ?? null) && ! \App\Models\User::query()->whereKey($data['assigned_to'])->whereNotNull('platform_role')->exists()) {
            throw \Illuminate\Validation\ValidationException::withMessages(['assigned_to' => __('validation.exists', ['attribute' => 'assigned_to'])]);
        }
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
