<?php

declare(strict_types=1);

namespace App\Modules\Crm\Http\Controllers;

use App\Core\Services\MenuBuilder;
use App\Core\Support\PhoneInput;
use App\Http\Controllers\Controller;
use App\Modules\Crm\Models\Contact;
use App\Modules\Crm\Models\DealContact;
use App\Modules\Crm\Services\Contacts;
use App\Modules\Sales\Models\Opportunity;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use InvalidArgumentException;

/**
 * ⭐ CRM তৃতীয় ফাঁক ১১ — গ্রাহক আর লিডের মানুষেরা, সুযোগে তাঁদের ভূমিকা। নিয়ম [[Contacts]]-এ।
 *   crm.contact.view   তালিকা আর রেকর্ডের পাতায় দেখা
 *   crm.contact.manage যোগ, বদল, মোছা, সুযোগে ভূমিকা
 */
class ContactController extends Controller implements HasMiddleware
{
    public function __construct(
        private readonly Contacts $contacts,
        private readonly MenuBuilder $menu,
    ) {}

    public static function middleware(): array
    {
        return [
            new Middleware('can:crm.contact.view'),
            new Middleware('can:crm.contact.manage', except: ['index']),
        ];
    }

    public function index(Request $request): View
    {
        $user = $request->user();
        $base = $this->contacts->visibleTo($user)
            ->when($request->filled('q'), function ($q) use ($request) {
                $like = '%'.str_replace(['%', '_'], ['\%', '\_'], trim(PhoneInput::text($request, 'q'))).'%';
                $q->where(fn ($w) => $w->where('name', 'like', $like)->orWhere('phone', 'like', $like)
                    ->orWhere('email', 'like', $like)->orWhere('job_title', 'like', $like));
            });

        // ⭐ ABOS-এর তালিকার ছাঁচ (CO ২০ ডিসেম্বর ২০২৬) — মুখ্য/অন্য প্যানেলে (গোনাসহ), সাজানো
        $filters = \App\Core\ListFilter\Columns::set([
            \App\Core\ListFilter\Columns::is('primary', __('crm::contact.primary'), 'is_primary', ['1' => __('crm::contact.primary'), '0' => __('crm::contact.roles.other')]),
        ]);
        // ⓘ গ্রাহকের নামের পাশে পয়েন্ট আর শাখা — গোটা পাতার জন্য একবারে ([[Customer::placeVia()]])
        $query = (clone $base)->with(['customer', ...\App\Modules\Customer\Models\Customer::placeVia('customer'), 'lead']);
        $filters->apply($query, $request);

        return view('crm::contact.index', [
            'menu' => $this->menu->forUser($user),
            'filters' => \App\Core\ListFilter\Panel::of($filters, fn () => clone $base, $request),
            'contacts' => \App\Core\ListFilter\ListSort::apply($query, $request, ['name_az' => ['name', 'asc'], 'name_za' => ['name', 'desc'], 'newest' => ['id', 'desc']])
                ->paginate(\App\Core\Support\PerPage::of())->withQueryString(),
            'totals' => ['all' => (clone $base)->count(), 'primary' => (clone $base)->where('is_primary', true)->count(),
                'with_email' => (clone $base)->whereNotNull('email')->count()],
            'q' => $request->query('q'),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validated($request, true);
        [$customer, $lead] = $this->contacts->record($request->user(), $data['type'], (int) $data['id']);
        $this->guard(fn () => $this->contacts->save($request->user(), $customer, $lead, $data));

        return back()->with('saved', __('crm::contact.saved'));
    }

    public function edit(Request $request, int $contact): View
    {
        return view('crm::contact.edit', [
            'menu' => $this->menu->forUser($request->user()),
            'contact' => $row = $this->contacts->visibleTo($request->user())->findOrFail($contact),
            /* ⭐ চতুর্থ ফাঁক ২৮ — যার অধীনে বাছার তালিকা: একই দলের বাকিরা */
            'bosses' => $this->contacts->groupOf($row)->reject(fn ($c) => (int) $c->id === (int) $row->id)->values(),
        ]);
    }

    public function update(Request $request, int $contact): RedirectResponse
    {
        $row = $this->contacts->visibleTo($request->user())->findOrFail($contact);
        $data = $this->validated($request, false);
        [$customer, $lead] = $row->customer_id !== null
            ? $this->contacts->record($request->user(), 'customer', (int) $row->customer_id)
            : $this->contacts->record($request->user(), 'lead', (int) $row->lead_id);
        $this->guard(fn () => $this->contacts->save($request->user(), $customer, $lead, $data, $row));

        return redirect()->to($this->backTo($row))->with('saved', __('crm::contact.saved'));
    }

    public function destroy(Request $request, int $contact): RedirectResponse
    {
        $row = $this->contacts->visibleTo($request->user())->findOrFail($contact);
        /* ⭐ চতুর্থ ফাঁক ২৮ — মানুষটা সরলে তাঁর অধীনেরা শিকড়ে (সারি নরম-মোছা, তাই FK-র nullOnDelete এখানে খাটে না) */
        \Illuminate\Support\Facades\DB::transaction(function () use ($row): void {
            \App\Modules\Crm\Models\Contact::query()->where('reports_to_id', $row->id)->lockForUpdate()->get()
                ->each(fn ($c) => $c->forceFill(['reports_to_id' => null])->save());
            $row->delete();
        });

        return back()->with('saved', __('crm::contact.removed'));
    }

    public function role(Request $request, int $deal): RedirectResponse
    {
        $data = $request->validate([
            'contact_id' => ['required', 'integer'],
            'role' => ['required', Rule::in(DealContact::ROLES)],
            'is_primary' => ['nullable', 'boolean'],
        ]);
        $record = Opportunity::query()->visibleTo($request->user())->findOrFail($deal);
        $contact = $this->contacts->visibleTo($request->user())->findOrFail((int) $data['contact_id']);
        $this->guard(fn () => $this->contacts->setRole($request->user(), $record, $contact, $data['role'], $request->boolean('is_primary')));

        return back()->with('saved', __('crm::contact.role_saved'));
    }

    public function dropRole(Request $request, int $deal, int $row): RedirectResponse
    {
        $record = Opportunity::query()->visibleTo($request->user())->findOrFail($deal);
        $line = DealContact::query()->where('opportunity_id', $record->id)->findOrFail($row);
        $this->guard(fn () => $this->contacts->dropRole($request->user(), $record, $line));

        return back()->with('saved', __('crm::contact.role_removed'));
    }

    /** @return array<string, mixed> */
    private function validated(Request $request, bool $new): array
    {
        return $request->validate([
            ...($new ? ['type' => ['required', Rule::in(['customer', 'lead'])], 'id' => ['required', 'integer']] : []),
            'name' => ['required', 'string', 'max:120'],
            'job_title' => ['nullable', 'string', 'max:120'],
            'phone' => ['nullable', 'string', 'max:32'],
            'email' => ['nullable', 'email', 'max:191'],
            'is_primary' => ['nullable', 'boolean'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'reports_to_id' => ['nullable', 'integer'],
            'influence' => ['nullable', Rule::in(\App\Modules\Crm\Models\Contact::INFLUENCE)],
            'attitude' => ['nullable', Rule::in(\App\Modules\Crm\Models\Contact::ATTITUDE)],
        ]);
    }

    private function backTo(Contact $row): string
    {
        return $row->customer_id !== null ? route('customer.show', $row->customer_id) : route('sales.lead.show', $row->lead_id);
    }

    private function guard(callable $work): mixed
    {
        try {
            return $work();
        } catch (InvalidArgumentException $e) {
            throw ValidationException::withMessages(['name' => $e->getMessage()]);
        }
    }
}
