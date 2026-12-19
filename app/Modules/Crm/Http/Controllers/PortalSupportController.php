<?php

declare(strict_types=1);

namespace App\Modules\Crm\Http\Controllers;

use App\Core\Support\CompanyContext;
use App\Http\Controllers\Controller;
use App\Modules\Crm\Models\KbArticle;
use App\Modules\Crm\Models\Ticket;
use App\Modules\Crm\Services\Knowledge;
use App\Modules\Crm\Services\TicketDesk;
use App\Modules\Crm\Support\ModulesOn;
use App\Modules\Customer\Models\Customer;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use InvalidArgumentException;
use LogicException;

/**
 * CRM C7 — গ্রাহকের পোর্টালে নিজের অভিযোগ: তালিকা, নতুন, পড়া আর লেখা ([[TicketDesk]])।
 *
 * ⭐ পোর্টাল একটাই — একই লগইন (`auth:portal`), একই খোল; CRM কেবল নিজের পাতা যোগ করে, দ্বিতীয় পোর্টাল নয়।
 * ⛔ গ্রাহক আসে সেশন থেকে, ঠিকানা থেকে নয়: অন্যের অভিযোগ ৪০৪; ভেতরের টীকা (internal) কখনো দেখানো হয় না।
 * ⓘ CRM বন্ধ থাকলে পাতাগুলো ৪০৪ — কোম্পানি চেনার পরে এখানেই দেখা ([[RefuseSwitchedOffScreens::PICKS_ITS_COMPANY]])।
 */
final class PortalSupportController extends Controller
{
    public function __construct(
        private readonly TicketDesk $desk,
        private readonly ModulesOn $modules,
        private readonly Knowledge $knowledge,
    ) {}

    public function index(): View
    {
        $customer = $this->customer();

        return view('crm::portal.index', [
            'customer' => $customer,
            'tickets' => $this->mine($customer)->orderByDesc('id')->paginate(50)->withQueryString(),
        ]);
    }

    public function create(): View
    {
        return view('crm::portal.create', ['customer' => $this->customer()]);
    }

    public function store(Request $request): RedirectResponse
    {
        $customer = $this->customer();
        $data = $request->validate([
            'subject' => ['required', 'string', 'max:200'],
            'description' => ['required', 'string', 'max:5000'],
        ]);

        try {
            $ticket = $this->desk->open((int) $customer->company_id, [
                'branch_id' => $customer->branch_id, 'customer_id' => $customer->id, 'channel' => 'portal',
                'priority' => 'normal', 'subject' => $data['subject'], 'description' => $data['description'],
            ]);
        } catch (InvalidArgumentException|LogicException) {
            throw ValidationException::withMessages(['subject' => __('crm::portal.cannot_open')]);
        }

        return redirect()->route('crm.portal.show', $ticket->public_id)->with('saved', __('crm::portal.opened', ['no' => $ticket->ticket_no]));
    }

    public function show(string $id): View
    {
        $customer = $this->customer();
        $ticket = $this->mine($customer)->where('public_id', $id)->firstOrFail();

        return view('crm::portal.show', [
            'customer' => $customer,
            'ticket' => $ticket,
            /* ⓘ নিজের টিকিটের পথ ধরে — গ্রাহক আসে গার্ড থেকে, টিকিট তাঁর নিজের ([[mine()]]); ভেতরের নোট বাদ */
            'messages' => $ticket->messages()->withoutGlobalScopes()->where('company_id', $ticket->company_id)
                ->where('is_internal', false)->orderBy('id')->get(),
        ]);
    }

    public function reply(Request $request, string $id): RedirectResponse
    {
        $customer = $this->customer();
        $ticket = $this->mine($customer)->where('public_id', $id)->firstOrFail();
        $data = $request->validate(['body' => ['required', 'string', 'max:5000']]);

        try {
            $this->desk->customerSays($ticket, $data['body']);
        } catch (InvalidArgumentException|LogicException) {
            throw ValidationException::withMessages(['body' => __('crm::portal.closed')]);
        }

        return back()->with('saved', __('crm::portal.sent'));
    }

    /** ⭐ সাহায্যের লেখা — কেবল প্রকাশিত আর "গ্রাহকের জন্য" ([[Knowledge::search()]]) */
    public function help(Request $request): View
    {
        $customer = $this->customer();
        $q = trim((string) $request->query('q', ''));

        return view('crm::portal.help', [
            'customer' => $customer,
            'q' => $q,
            'articles' => $this->knowledge->search((int) $customer->company_id, mb_substr($q, 0, 100), true, 30),
        ]);
    }

    public function article(int $id): View
    {
        $customer = $this->customer();
        $article = $this->forCustomers($customer, $id);
        $this->knowledge->read($article);

        return view('crm::portal.article', ['customer' => $customer, 'article' => $article]);
    }

    public function vote(Request $request, int $id): RedirectResponse
    {
        $article = $this->forCustomers($this->customer(), $id);
        $data = $request->validate(['helpful' => ['required', 'boolean']]);
        $this->knowledge->vote($article, (bool) $data['helpful']);

        return back()->with('saved', __('crm::portal.thanks_vote'));
    }

    /** ⛔ খসড়া, অবসরে, ভেতরের লেখা বা অন্য কোম্পানির — ৪০৪ */
    private function forCustomers(Customer $customer, int $id): KbArticle
    {
        return KbArticle::query()->withoutGlobalScopes()->where('company_id', $customer->company_id)
            ->where('status', 'published')->where('for_customers', true)->findOrFail($id);
    }

    /** @return \Illuminate\Database\Eloquent\Builder<Ticket> কেবল এই গ্রাহকের, এই কোম্পানির */
    private function mine(Customer $customer)
    {
        return Ticket::query()->withoutGlobalScopes()
            ->where('company_id', $customer->company_id)->where('customer_id', $customer->id);
    }

    private function customer(): Customer
    {
        /** @var Customer|null $customer */
        $customer = Auth::guard('portal')->user();
        abort_if($customer === null, 403);
        CompanyContext::set((int) $customer->company_id, $customer->branch_id === null ? null : (int) $customer->branch_id);
        abort_unless($this->modules->guestDoorOpen(), 404);

        return $customer;
    }
}
