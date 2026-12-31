<?php

declare(strict_types=1);

namespace App\Modules\Crm\Http\Controllers;

use App\Core\ListFilter\ListSort;
use App\Core\ListFilter\Standard;
use App\Core\Services\CustomFieldService;
use App\Core\Services\MenuBuilder;
use App\Core\Services\PartyRegistry;
use App\Core\Support\CompanyContext;
use App\Core\Support\PerPage;
use App\Core\Support\PhoneInput;
use App\Http\Controllers\Controller;
use App\Models\Branch;
use App\Models\User;
use App\Modules\Crm\Models\Ticket;
use App\Modules\Crm\Models\TicketMessage;
use App\Modules\Crm\Services\TicketDesk;
use App\Modules\Crm\Services\TicketRouting;
use App\Modules\Customer\Models\Customer;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use InvalidArgumentException;
use LogicException;

/**
 * অভিযোগের পর্দা — তালিকা, নতুন, খোলা পাতা (উত্তর, অবস্থা, দায়িত্ব)। নিয়ম সব [[TicketDesk]] আর [[TicketRouting]]-এ;
 * এখানে কেবল ফর্ম পড়া আর ভুলকে ফর্মের ভুল করে ফেরানো।
 *
 * ── চাবি দুইটা ──────────────────────────────────────────────────────────
 *   crm.ticket.view    তালিকা, পাতা দেখা, নতুন অভিযোগ লেখা
 *   crm.ticket.manage  উত্তর, অবস্থা-অগ্রাধিকার-সন্তুষ্টি বদল, কারো হাতে দেওয়া (CO, ১৭ ডিসেম্বর ২০২৬)
 *
 * ⛔ শাখার দেয়াল মডেলে ([[Ticket]]-এর ScopedToUserBranch) — অন্য শাখার অভিযোগ চার পথেই ৪০৪।
 *
 * ⛔ শাখার গ্রাহক (মালিক, ১২ ডিসেম্বর): গ্রাহক বাছলে শাখা গ্রাহকের; অন্য শাখার গ্রাহক সার্ভিস ফেরায়।
 * ⓘ টিকিট খোঁজা কোয়েরিতে — মডেলের কোম্পানি আর ডিলারের দেয়াল ([[Ticket]]) রুট-বাঁধন ছাড়াই খাটে।
 */
class TicketController extends Controller implements HasMiddleware
{
    public function __construct(
        private readonly TicketDesk $desk,
        private readonly TicketRouting $routing,
        private readonly MenuBuilder $menu,
    ) {}

    public static function middleware(): array
    {
        return [
            new Middleware('can:crm.ticket.view'),
            new Middleware('can:crm.ticket.manage', only: ['reply', 'change', 'assign']),
        ];
    }

    public function index(Request $request): View
    {
        $status = $request->query('status');
        $priority = $request->query('priority');

        $query = Ticket::query()
            ->when(CompanyContext::branchId() !== null, fn ($q) => $q->where('branch_id', CompanyContext::branchId()))
            ->when($request->filled('q'), function ($q) use ($request) {
                $like = '%'.str_replace(['%', '_'], ['\%', '\_'], trim(PhoneInput::text($request, 'q'))).'%';
                $q->where(fn ($w) => $w->where('ticket_no', 'like', $like)
                    ->orWhere('subject', 'like', $like)
                    ->orWhere('contact_mobile', 'like', $like));
            })
            /* ⓘ গ্রাহকের পাতার "খোলা অভিযোগ" থেকে আসা ([[CrmFacts]]) */
            ->when($request->filled('customer'), fn ($q) => $q->where('customer_id', (int) $request->query('customer')))
            ->when(in_array($status, TicketDesk::STATUSES, true), fn ($q) => $q->where('status', $status))
            ->when($status === null || $status === '', fn ($q) => $q->whereIn('status', ['open', 'in_progress']))
            // ⭐ CRM সপ্তম তালিকা ১ — হোমের "সময় পেরোনো টিকিট" ঘরের একই scope
            ->when($request->boolean('late'), fn ($q) => $q->late())
            ->when(in_array($priority, TicketDesk::PRIORITIES, true), fn ($q) => $q->where('priority', $priority))
            ->tap(fn ($q) => ListSort::apply($q, $request, [
                'due_soon' => ['resolve_due', 'asc'], 'newest' => ['id', 'desc'], 'oldest' => ['id', 'asc'],
            ]))
            ->tap(Standard::on(dates: 'created_at', branch: 'branch_id', by: 'created_by'));

        $tickets = $query->paginate(PerPage::of())->withQueryString();

        return view('crm::ticket.index', [
            'menu' => $this->menu->forUser($request->user()),
            'tickets' => $tickets,
            'customers' => $this->customerNames($tickets->getCollection()->pluck('customer_id')->filter()->all()),
            'people' => $this->peopleNames($tickets->getCollection()->pluck('assignee_user_id')->filter()->all()),
            'q' => $request->query('q'),
        ]);
    }

    public function create(Request $request): View
    {
        return view('crm::ticket.create', [
            'menu' => $this->menu->forUser($request->user()),
            'ticket' => new Ticket(['priority' => 'normal', 'channel' => 'phone']),
            'customers' => $this->customerPicker(),
            'branches' => CompanyContext::branchId() === null
                ? Branch::query()->orderBy('name_en')->get()->mapWithKeys(fn ($b) => [$b->id => $b->name()])
                : collect(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $companyId = (int) CompanyContext::id();
        $data = $request->validate([
            'customer_id' => ['nullable', 'integer'],
            'branch_id' => ['nullable', 'integer', Rule::exists('branches', 'id')->where('company_id', $companyId)],
            'contact_name' => ['nullable', 'string', 'max:191'],
            'contact_mobile' => ['nullable', 'string', 'max:32', 'required_without:customer_id'],
            'subject' => ['required', 'string', 'max:191'],
            'description' => ['nullable', 'string', 'max:5000'],
            'category' => ['nullable', 'string', 'max:64'],
            'channel' => ['required', Rule::in(TicketDesk::CHANNELS)],
            'priority' => ['required', Rule::in(TicketDesk::PRIORITIES)],
            'outside_contract_reason' => ['nullable', 'string', 'max:500'],
        ]);
        $data['branch_id'] ??= CompanyContext::branchId();
        $data = array_filter($data, fn ($v) => $v !== null && $v !== '');

        try {
            $ticket = $this->desk->open($companyId, $data, (int) $request->user()->id);
        } catch (InvalidArgumentException|LogicException $e) {
            throw ValidationException::withMessages(['subject' => $e->getMessage()]);
        }
        app(CustomFieldService::class)->save($ticket, (array) $request->input('custom', []));

        return redirect()->route('crm.ticket.show', $ticket->id)->with('saved', __('crm::desk.saved'));
    }

    public function show(Request $request, int $ticket): View
    {
        $record = Ticket::query()->findOrFail($ticket);

        return view('crm::ticket.show', [
            'menu' => $this->menu->forUser($request->user()),
            'ticket' => $record,
            'customer' => $record->customer_id !== null ? $this->customerNames([$record->customer_id])[$record->customer_id] ?? null : null,
            'messages' => TicketMessage::query()->where('ticket_id', $record->id)->orderBy('id')->get(),
            'people' => $this->workers(),
            'canManage' => $request->user()->can('crm.ticket.manage'),
        ]);
    }

    public function reply(Request $request, int $ticket): RedirectResponse
    {
        $record = Ticket::query()->findOrFail($ticket);
        $data = $request->validate([
            'body' => ['required', 'string', 'max:5000'],
            'internal' => ['nullable', 'boolean'],
        ]);

        $this->guard('body', fn () => $this->desk->reply($record, $data['body'], (bool) ($data['internal'] ?? false), (int) $request->user()->id));

        return back()->with('saved', __('crm::desk.replied'));
    }

    public function change(Request $request, int $ticket): RedirectResponse
    {
        $record = Ticket::query()->findOrFail($ticket);
        $data = $request->validate([
            'status' => ['nullable', Rule::in(TicketDesk::STATUSES)],
            'priority' => ['nullable', Rule::in(TicketDesk::PRIORITIES)],
            'csat_score' => ['nullable', 'integer', 'between:1,5'],
        ]);
        /* ⓘ ফর্ম আগের সন্তুষ্টি আবার পাঠায় — বদলায়নি এমন মান সার্ভিসে যায় না */
        if (isset($data['csat_score']) && (int) $data['csat_score'] === $record->csat_score) {
            unset($data['csat_score']);
        }

        $this->guard('status', fn () => $this->desk->change($record, array_filter($data, fn ($v) => $v !== null && $v !== '')));

        return back()->with('saved', __('crm::desk.saved'));
    }

    public function assign(Request $request, int $ticket): RedirectResponse
    {
        $record = Ticket::query()->findOrFail($ticket);
        $data = $request->validate(['assignee_user_id' => ['nullable', 'integer']]);
        $userId = isset($data['assignee_user_id']) ? (int) $data['assignee_user_id'] : null;

        /* ⛔ অন্য কোম্পানির মানুষ নয় — বাছাইয়ের তালিকায় যারা আছে কেবল তারাই */
        if ($userId !== null && ! $this->workers()->has($userId)) {
            throw ValidationException::withMessages(['assignee_user_id' => __('crm::desk.cannot_take')]);
        }
        $this->guard('assignee_user_id', fn () => $this->routing->byHand($record, $userId, (int) $request->user()->id));

        return back()->with('saved', __('crm::desk.saved'));
    }

    private function guard(string $field, callable $work): mixed
    {
        try {
            return $work();
        } catch (InvalidArgumentException|LogicException $e) {
            throw ValidationException::withMessages([$field => $e->getMessage()]);
        }
    }

    /** @return array<int, array{id:int, label:string, hint:?string, find:string}> */
    private function customerPicker(): array
    {
        foreach (app(PartyRegistry::class)->forPicker() as $group) {
            if (($group['type'] ?? null) === 'customer') {
                return $group['options'];
            }
        }

        return [];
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

    /** কোম্পানির সচল মানুষ যাঁদের অভিযোগ দেখার চাবি আছে */
    private function workers(): Collection
    {
        return User::query()
            ->whereHas('companies', fn ($q) => $q->whereKey(CompanyContext::id()))
            ->where('is_active', true)
            ->orderBy('name')
            ->get()
            ->filter(fn (User $u) => $u->can('crm.ticket.view'))
            ->mapWithKeys(fn (User $u) => [(int) $u->id => $u->name]);
    }
}
