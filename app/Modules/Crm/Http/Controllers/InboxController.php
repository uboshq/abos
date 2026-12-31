<?php

declare(strict_types=1);

namespace App\Modules\Crm\Http\Controllers;

use App\Core\ListFilter\ListSort;
use App\Core\ListFilter\Standard;
use App\Core\Services\MenuBuilder;
use App\Core\Support\CompanyContext;
use App\Core\Support\PerPage;
use App\Core\Support\PhoneInput;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Crm\Models\CannedReply;
use App\Modules\Crm\Models\Conversation;
use App\Modules\Crm\Models\ConversationMessage;
use App\Modules\Crm\Models\Ticket;
use App\Modules\Crm\Services\Inbox;
use App\Modules\Crm\Services\TicketDesk;
use App\Modules\Customer\Models\Customer;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use InvalidArgumentException;
use LogicException;

/**
 * CRM C4 — এক ইনবক্সের পর্দা: তালিকা, কথোপকথন (উত্তর, নোট, দায়িত্ব, অবস্থা, টিকিট)। নিয়ম সব [[Inbox]]-এ;
 * এখানে কেবল ফর্ম পড়া আর ভুলকে ফর্মের ভুল করে ফেরানো।
 *
 * ── চাবি দুইটা ──────────────────────────────────────────────────────────
 *   crm.inbox.view    তালিকা আর কথোপকথন দেখা
 *   crm.inbox.manage  উত্তর, নোট, কারো হাতে দেওয়া, অবস্থা বদল, টিকিট খোলা; তৈরি উত্তরের তালিকা
 *
 * ⛔ শাখার দেয়াল মডেলে ([[Conversation]]-এর ScopedToUserBranch) — অন্য শাখার কথোপকথন সব পথেই ৪০৪।
 * ⛔ উত্তর কেবল যে মাধ্যমে পাঠানোর পথ আছে ([[Inbox::canReply()]]); বাকিগুলোয় ঘরটাই আঁকা হয় না, সার্ভিসও ফেরায়।
 * ⓘ কথোপকথন থেকে টিকিট — অভিযোগ দেখার চাবিও লাগে, কারণ খোলার পরে পাতাটা অভিযোগের।
 */
class InboxController extends Controller implements HasMiddleware
{
    public function __construct(
        private readonly Inbox $inbox,
        private readonly MenuBuilder $menu,
    ) {}

    public static function middleware(): array
    {
        return [
            new Middleware('can:crm.inbox.view'),
            new Middleware('can:crm.inbox.manage', only: ['reply', 'note', 'assign', 'status', 'ticket']),
        ];
    }

    public function index(Request $request): View
    {
        $status = $request->query('status');
        $channel = $request->query('channel');
        $who = $request->query('who');
        $me = (int) $request->user()->id;

        $query = Conversation::query()
            ->when(CompanyContext::branchId() !== null, fn ($q) => $q->where('branch_id', CompanyContext::branchId()))
            ->when($request->filled('q'), function ($q) use ($request) {
                $like = '%'.str_replace(['%', '_'], ['\%', '\_'], trim(PhoneInput::text($request, 'q'))).'%';
                $q->where(fn ($w) => $w->where('address', 'like', $like)
                    ->orWhere('contact_name', 'like', $like)
                    ->orWhere('last_text', 'like', $like));
            })
            /* ⓘ গ্রাহকের পাতা থেকে আসা */
            ->when($request->filled('customer'), fn ($q) => $q->where('customer_id', (int) $request->query('customer')))
            ->when(in_array($status, Inbox::STATUSES, true), fn ($q) => $q->where('status', $status))
            ->when($status === null || $status === '', fn ($q) => $q->whereIn('status', ['open', 'pending']))
            ->when(in_array($channel, Inbox::CHANNELS, true), fn ($q) => $q->where('channel', $channel))
            ->when($who === 'mine', fn ($q) => $q->where('owner_user_id', $me))
            ->when($who === 'nobody', fn ($q) => $q->whereNull('owner_user_id'))
            ->when($who === 'unread', fn ($q) => $q->where('unread', '>', 0))
            ->tap(fn ($q) => ListSort::apply($q, $request, [
                'newest' => ['last_message_at', 'desc'], /* ⓘ অপেক্ষায় নেই (null) এমনগুলো শেষে — MySQL-এ null আগে বসে */
                'waiting_long' => [[DB::raw('waiting_since IS NULL'), 'asc'], ['waiting_since', 'asc']], 'oldest' => ['id', 'asc'],
            ]))
            ->tap(Standard::on(dates: 'created_at', branch: 'branch_id'));

        $conversations = $query->paginate(PerPage::of())->withQueryString();

        return view('crm::inbox.index', [
            'menu' => $this->menu->forUser($request->user()),
            'conversations' => $conversations,
            'customers' => $this->customerNames($conversations->getCollection()->pluck('customer_id')->filter()->all()),
            'people' => $this->peopleNames($conversations->getCollection()->pluck('owner_user_id')->filter()->all()),
            'q' => $request->query('q'),
        ]);
    }

    public function show(Request $request, int $conversation): View
    {
        $record = Conversation::query()->findOrFail($conversation);
        $user = $request->user();
        $canManage = $user->can('crm.inbox.manage');

        /* ⓘ যিনি উত্তর দিতে পারেন তিনি খুললে "পড়া" — কেবল দেখার মানুষ খুললে না-পড়া থেকে যায় */
        if ($canManage && (int) $record->unread > 0) {
            $this->inbox->read($record);
        }

        $messages = ConversationMessage::query()->where('conversation_id', $record->id)->orderBy('at')->orderBy('id')->get();
        $ticket = $record->ticket_id !== null && $user->can('crm.ticket.view') ? Ticket::query()->find($record->ticket_id) : null;

        return view('crm::inbox.show', [
            'menu' => $this->menu->forUser($user),
            'conversation' => $record,
            'messages' => $messages,
            'customer' => $record->customer_id !== null ? $this->customerNames([(int) $record->customer_id])[(int) $record->customer_id] ?? null : null,
            'customerUrl' => $record->customer_id !== null && $user->can('customer.view') && Route::has('customer.show')
                ? route('customer.show', $record->customer_id) : null,
            'ticket' => $ticket,
            'people' => $this->workers()->union($this->peopleNames($messages->pluck('sent_by_user_id')->filter()->all())),
            'canManage' => $canManage,
            'canReply' => $canManage && $record->status !== 'closed' && $this->inbox->canReply($record, $user),
            'canTicket' => $canManage && $user->can('crm.ticket.view'),
            'canned' => $canManage ? $this->cannedFor((int) $user->id) : collect(),
        ]);
    }

    public function reply(Request $request, int $conversation): RedirectResponse
    {
        $record = Conversation::query()->findOrFail($conversation);
        $data = $request->validate([
            'body' => ['nullable', 'string', 'max:5000', 'required_without:canned_reply_id'],
            'canned_reply_id' => ['nullable', 'integer'],
        ]);

        $this->guard('body', fn () => $this->inbox->reply($record, (string) ($data['body'] ?? ''), (int) $request->user()->id,
            isset($data['canned_reply_id']) ? (int) $data['canned_reply_id'] : null));

        return back()->with('saved', __('crm::inbox.replied'));
    }

    public function note(Request $request, int $conversation): RedirectResponse
    {
        $record = Conversation::query()->findOrFail($conversation);
        $data = $request->validate(['note' => ['required', 'string', 'max:5000']]);

        $this->guard('note', fn () => $this->inbox->note($record, $data['note'], (int) $request->user()->id));

        return back()->with('saved', __('crm::inbox.noted'));
    }

    public function assign(Request $request, int $conversation): RedirectResponse
    {
        $record = Conversation::query()->findOrFail($conversation);
        $data = $request->validate(['owner_user_id' => ['nullable', 'integer']]);
        $userId = isset($data['owner_user_id']) ? (int) $data['owner_user_id'] : null;

        /* ⛔ অন্য কোম্পানির মানুষ নয় — বাছাইয়ের তালিকায় যারা আছে কেবল তারাই */
        if ($userId !== null && ! $this->workers()->has($userId)) {
            throw ValidationException::withMessages(['owner_user_id' => __('crm::inbox.cannot_take')]);
        }
        $this->guard('owner_user_id', fn () => $this->inbox->assign($record, $userId));

        return back()->with('saved', __('crm::inbox.saved'));
    }

    public function status(Request $request, int $conversation): RedirectResponse
    {
        $record = Conversation::query()->findOrFail($conversation);
        $data = $request->validate(['status' => ['required', Rule::in(Inbox::STATUSES)]]);

        $this->guard('status', fn () => $this->inbox->setStatus($record, $data['status']));

        return back()->with('saved', __('crm::inbox.saved'));
    }

    public function ticket(Request $request, int $conversation): RedirectResponse
    {
        abort_unless($request->user()->can('crm.ticket.view'), 403);
        $record = Conversation::query()->findOrFail($conversation);
        $data = $request->validate([
            'subject' => ['nullable', 'string', 'max:180'],
            'priority' => ['nullable', Rule::in(TicketDesk::PRIORITIES)],
        ]);

        $ticket = $this->guard('subject', fn () => $this->inbox->toTicket($record, (int) $request->user()->id,
            $data['subject'] ?? null, $data['priority'] ?? 'normal'));

        return redirect()->route('crm.ticket.show', $ticket->id)->with('saved', __('crm::inbox.ticket_opened'));
    }

    private function guard(string $field, callable $work): mixed
    {
        try {
            return $work();
        } catch (InvalidArgumentException|LogicException $e) {
            throw ValidationException::withMessages([$field => $e->getMessage()]);
        }
    }

    /** এই মানুষ যে তৈরি উত্তরগুলো ডাকতে পারেন — সবার, আর নিজের */
    private function cannedFor(int $userId): Collection
    {
        return CannedReply::query()->where('is_active', true)
            ->where(fn ($q) => $q->whereNull('owner_user_id')->orWhere('owner_user_id', $userId))
            ->orderBy('shortcut')->get()
            ->mapWithKeys(fn (CannedReply $r) => [(int) $r->id => '/'.$r->shortcut.' · '.$r->title]);
    }

    /**
     * @param  array<int, int>  $ids
     * @return array<int, string>
     */
    private function customerNames(array $ids): array
    {
        if ($ids === []) {
            return [];
        }

        return Customer::acrossDealers()->whereKey(array_unique($ids))->get()
            ->mapWithKeys(fn ($c) => [(int) $c->id => $c->name().' · '.$c->code])->all();
    }

    /**
     * @param  array<int, int>  $ids
     * @return array<int, string>
     */
    private function peopleNames(array $ids): array
    {
        return $ids === [] ? [] : User::query()->whereKey(array_unique($ids))->pluck('name', 'id')->all();
    }

    /** কোম্পানির সচল মানুষ যাঁদের ইনবক্স দেখার চাবি আছে */
    private function workers(): Collection
    {
        return User::query()
            ->whereHas('companies', fn ($q) => $q->whereKey(CompanyContext::id()))
            ->where('is_active', true)
            ->orderBy('name')
            ->get()
            ->filter(fn (User $u) => $u->can('crm.inbox.view'))
            ->mapWithKeys(fn (User $u) => [(int) $u->id => $u->name]);
    }
}
