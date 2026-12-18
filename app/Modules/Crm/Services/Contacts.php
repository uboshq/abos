<?php

declare(strict_types=1);

namespace App\Modules\Crm\Services;

use App\Core\Support\CompanyContext;
use App\Models\User;
use App\Modules\Crm\Models\Contact;
use App\Modules\Crm\Models\DealContact;
use App\Modules\Customer\Models\Customer;
use App\Modules\Sales\Models\Lead;
use App\Modules\Sales\Models\Opportunity;
use App\Modules\Sales\Services\LeadService;
use App\Modules\Sales\Services\OpportunityService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * ⭐ CRM তৃতীয় ফাঁক ১১ — গ্রাহক বা লিডের মানুষেরা, আর সুযোগে তাঁদের ভূমিকা।
 *
 * - দেখার দেয়াল: গ্রাহকের মানুষ — গ্রাহক যিনি দেখেন (customer.view, দেখার শাখা, ডিলারের দেয়াল); লিডের মানুষ — লিড যিনি দেখেন।
 * - লিড গ্রাহক হলে লিডের মানুষেরা গ্রাহকের পাতাতেও ([[ofCustomer()]]) — সারি একই থাকে।
 * - একই রেকর্ডে একই ফোন (শেষ ১০ অঙ্ক) বা একই মেইল দুবার নয়; "প্রধান" একজনই।
 * - সুযোগে ভূমিকা দেন যিনি সুযোগ বদলাতে পারেন ([[OpportunityService::mayEdit()]]); মানুষ হতে হয় সেই সুযোগের গ্রাহক বা লিডের।
 */
final class Contacts
{
    public function __construct(
        private readonly LeadService $leads,
        private readonly OpportunityService $deals,
    ) {}

    /** যাঁদের এই মানুষ দেখতে পান */
    public function visibleTo(User $user): Builder
    {
        $customers = $user->can('customer.view') ? Customer::query()->inViewedBranch()->select('customers.id') : null;
        $leads = $this->leads->visibleTo($user)->select('sal_leads.id');

        return Contact::query()->where('crm_contacts.company_id', CompanyContext::id())
            ->where(function (Builder $q) use ($customers, $leads) {
                $q->whereIn('lead_id', $leads);
                if ($customers !== null) {
                    $q->orWhereIn('customer_id', $customers);
                }
            });
    }

    /** @return array{0: ?Customer, 1: ?Lead} — দেখার দেয়ালের ভিতরে, নইলে ৪০৪ */
    public function record(User $user, string $type, int $id): array
    {
        if ($type === 'customer') {
            abort_unless($user->can('customer.view'), 404);

            return [Customer::query()->inViewedBranch()->findOrFail($id), null];
        }

        return [null, $this->leads->find($id, $user)];
    }

    /** @return Collection<int, Contact> গ্রাহকের নিজের মানুষ আর যে লিড থেকে গ্রাহক হল তার মানুষ */
    public function ofCustomer(Customer $customer): Collection
    {
        return Contact::query()->where('company_id', $customer->company_id)
            ->where(fn ($q) => $q->where('customer_id', $customer->id)
                ->orWhereIn('lead_id', Lead::query()->withoutGlobalScopes()->where('customer_id', $customer->id)->select('id')))
            ->orderByDesc('is_primary')->orderBy('name')->get();
    }

    /** @return Collection<int, Contact> একজন মানুষের দল — যার অধীনে বাছার তালিকা */
    public function groupOf(Contact $contact): Collection
    {
        if ($contact->customer_id !== null) {
            $customer = Customer::query()->withoutGlobalScopes()->where('company_id', $contact->company_id)->find($contact->customer_id);

            return $customer !== null ? $this->ofCustomer($customer) : collect();
        }
        $lead = Lead::query()->withoutGlobalScopes()->where('company_id', $contact->company_id)->find($contact->lead_id);
        if ($lead !== null && $lead->customer_id !== null) {
            $customer = Customer::query()->withoutGlobalScopes()->where('company_id', $contact->company_id)->find($lead->customer_id);
            if ($customer !== null) {
                return $this->ofCustomer($customer);
            }
        }

        return $lead !== null ? $this->ofLead($lead) : collect();
    }

    /**
     * ⭐ চতুর্থ ফাঁক ২৮ — গাছ: [মানুষ, গভীরতা] ক্রমে, বস আগে, তারপর তাঁর অধীনেরা। দলের বাইরের বস = শিকড়।
     *
     * @param  Collection<int, Contact>  $contacts
     * @return list<array{0: Contact, 1: int}>
     */
    public function tree(Collection $contacts): array
    {
        $ids = $contacts->pluck('id')->map(fn ($v) => (int) $v)->flip();
        $under = $contacts->groupBy(fn (Contact $c) => $c->reports_to_id !== null && $ids->has((int) $c->reports_to_id) ? (int) $c->reports_to_id : 0);
        $out = [];
        $seen = [];
        $walk = function (int $parent, int $depth) use (&$walk, &$out, &$seen, $under): void {
            foreach ($under->get($parent, collect()) as $c) {
                if (isset($seen[$c->id]) || $depth > 10) {
                    continue;
                }
                $seen[$c->id] = true;
                $out[] = [$c, $depth];
                $walk((int) $c->id, $depth + 1);
            }
        };
        $walk(0, 0);
        /* ⓘ পুরনো চক্র থাকলে (হাতে লেখা ডেটা) বাদ না পড়ে — শিকড়ে */
        foreach ($contacts as $c) {
            if (! isset($seen[$c->id])) {
                $out[] = [$c, 0];
            }
        }

        return $out;
    }

    /**
     * ⭐ চতুর্থ ফাঁক ২৮ — কেনায় কে কোন ভূমিকায় (খোলা-বন্ধ সব সুযোগ মিলিয়ে, ভূমিকা একবার করে)।
     *
     * @param  Collection<int, Contact>  $contacts
     * @return array<int, list<string>>
     */
    public function rolesByContact(Collection $contacts): array
    {
        if ($contacts->isEmpty()) {
            return [];
        }

        return DealContact::query()->whereIn('contact_id', $contacts->pluck('id'))->get(['contact_id', 'role'])
            ->groupBy('contact_id')->map(fn ($g) => $g->pluck('role')->unique()->values()->all())->all();
    }

    /** @return Collection<int, Contact> */
    public function ofLead(Lead $lead): Collection
    {
        return Contact::query()->where('company_id', $lead->company_id)->where('lead_id', $lead->id)
            ->orderByDesc('is_primary')->orderBy('name')->get();
    }

    /** @return Collection<int, Contact> সুযোগের গ্রাহক আর লিডের মানুষ — ভূমিকা দেওয়ার তালিকা */
    public function forDeal(Opportunity $deal): Collection
    {
        $customer = $deal->customer_id !== null ? Customer::query()->withoutGlobalScopes()->find($deal->customer_id) : null;
        $fromCustomer = $customer !== null ? $this->ofCustomer($customer) : collect();
        $fromLead = $deal->lead_id !== null ? Contact::query()->where('company_id', $deal->company_id)->where('lead_id', $deal->lead_id)->get() : collect();

        return $fromCustomer->merge($fromLead)->unique('id')->values();
    }

    /** @param  array{name: string, job_title?: ?string, phone?: ?string, email?: ?string, is_primary?: bool, notes?: ?string}  $data */
    public function save(User $actor, ?Customer $customer, ?Lead $lead, array $data, ?Contact $contact = null): Contact
    {
        $this->mustBe(($customer === null) !== ($lead === null), 'A person belongs to a customer or a lead.');
        $phone = ConsentRegister::phone($data['phone'] ?? null);
        $email = ConsentRegister::email($data['email'] ?? null);
        $this->mustBe(trim((string) $data['name']) !== '', 'A name is needed.');

        return DB::transaction(function () use ($actor, $customer, $lead, $data, $contact, $phone, $email): Contact {
            $key = $customer !== null ? ['customer_id' => $customer->id] : ['lead_id' => $lead->id];
            /*
             * ⛔ abos-64-এর রিভিউ (১৯ ডিসেম্বর ২০২৬): প্রথম মানুষের বেলায় ভাইবোনের তালা ফাঁকা সেটে পড়ত — দুজন একসাথে যোগ
             *   করলে দুজনেই "প্রধান"। ⇒ আগে মালিক-সারিতে (গ্রাহক, নইলে লিড) তালা। আর গ্রাহক-হওয়া লিডের মানুষ গ্রাহকের
             *   পাতায় দেখায় ([[ofCustomer()]]), তাই দ্বিগুণ আর "প্রধান"-এর হিসাব সেই পুরো দলে।
             */
            $customerId = $customer?->id ?? ($lead?->customer_id !== null ? (int) $lead->customer_id : null);
            if ($customerId !== null) {
                Customer::query()->withoutGlobalScopes()->whereKey($customerId)->lockForUpdate()->first();
            } else {
                $lead->newQuery()->withoutGlobalScopes()->whereKey($lead->id)->lockForUpdate()->first();
            }
            $siblings = Contact::query()->where('company_id', CompanyContext::id())
                ->where(fn ($q) => $customerId !== null
                    ? $q->where('customer_id', $customerId)->orWhereIn('lead_id', Lead::query()->withoutGlobalScopes()->where('customer_id', $customerId)->select('id'))
                    : $q->where('lead_id', $lead->id))
                ->when($contact !== null, fn ($q) => $q->whereKeyNot($contact->id))->lockForUpdate()->get();
            foreach ($siblings as $other) {
                $otherPhone = ConsentRegister::phone($other->phone);
                $this->mustBe(! ($phone !== null && $otherPhone !== null && substr($phone, -10) === substr($otherPhone, -10)), __('crm::contact.same_phone', ['name' => $other->name]));
                $this->mustBe(! ($email !== null && ConsentRegister::email($other->email) === $email), __('crm::contact.same_email', ['name' => $other->name]));
            }
            /*
             * ⭐ চতুর্থ ফাঁক ২৮ — যার অধীনে: একই দলের (একই গ্রাহক বা লিড) অন্য কেউ; নিজে নয়, আর ঘুরে নিজের কাছে ফেরা নয়।
             * ⓘ দল আগেই তালা দেওয়া, তাই দুজন একসাথে বদলালেও চক্র তৈরি হয় না।
             */
            $bossId = filled($data['reports_to_id'] ?? null) ? (int) $data['reports_to_id'] : null;
            if ($bossId !== null) {
                $this->mustBe($siblings->contains('id', $bossId), __('crm::contact.boss_not_here'));
                $up = $siblings->pluck('reports_to_id', 'id');
                for ($at = $bossId, $steps = 0; $at !== null && $steps <= $siblings->count(); $steps++) {
                    $this->mustBe($contact === null || $at !== (int) $contact->id, __('crm::contact.boss_loop'));
                    $at = $up[$at] ?? null;
                    $at = $at !== null ? (int) $at : null;
                }
            }
            $influence = in_array($data['influence'] ?? null, Contact::INFLUENCE, true) ? (string) $data['influence'] : null;
            $attitude = in_array($data['attitude'] ?? null, Contact::ATTITUDE, true) ? (string) $data['attitude'] : null;

            $primary = (bool) ($data['is_primary'] ?? false) || $siblings->isEmpty();
            if ($primary) {
                Contact::query()->whereKey($siblings->pluck('id'))->where('is_primary', true)->get()->each(fn ($c) => $c->forceFill(['is_primary' => false])->save());
            }

            $contact ??= new Contact([...$key, 'company_id' => CompanyContext::id(),
                'branch_id' => $customer?->branch_id ?? $lead?->branch_id, 'created_by' => $actor->id]);
            $contact->fill([
                'name' => trim((string) $data['name']),
                'job_title' => filled($data['job_title'] ?? null) ? trim((string) $data['job_title']) : null,
                'reports_to_id' => $bossId,
                'influence' => $influence,
                'attitude' => $attitude,
                'phone' => filled($data['phone'] ?? null) ? trim((string) $data['phone']) : null,
                'email' => $email,
                'is_primary' => $primary,
                'notes' => filled($data['notes'] ?? null) ? trim((string) $data['notes']) : null,
            ])->save();

            return $contact;
        });
    }

    /** সুযোগে ভূমিকা — আগে থাকলে বদলায় */
    public function setRole(User $actor, Opportunity $deal, Contact $contact, string $role, bool $primary): DealContact
    {
        $this->mustBe(in_array($role, DealContact::ROLES, true), 'Unknown role.');
        $this->mustBe($this->deals->mayEdit($deal, $actor), 'Not allowed to change this deal.');
        $this->mustBe($this->forDeal($deal)->contains('id', $contact->id), 'This person is not of the deal’s customer or lead.');

        return DB::transaction(function () use ($actor, $deal, $contact, $role, $primary) {
            if ($primary) {
                DealContact::query()->where('opportunity_id', $deal->id)->where('is_primary', true)->lockForUpdate()->get()
                    ->each(fn ($r) => $r->forceFill(['is_primary' => false])->save());
            }
            $row = DealContact::query()->firstOrNew(['opportunity_id' => $deal->id, 'contact_id' => $contact->id],
                ['company_id' => $deal->company_id, 'added_by' => $actor->id]);
            $row->fill(['role' => $role, 'is_primary' => $primary])->save();

            return $row;
        });
    }

    public function dropRole(User $actor, Opportunity $deal, DealContact $row): void
    {
        $this->mustBe($this->deals->mayEdit($deal, $actor), 'Not allowed to change this deal.');
        $this->mustBe((int) $row->opportunity_id === (int) $deal->id, 'Not this deal’s.');
        $row->delete();
    }

    /** @return Collection<int, DealContact> */
    public function rolesOf(Opportunity $deal): Collection
    {
        return DealContact::query()->where('opportunity_id', $deal->id)->with('contact')->orderByDesc('is_primary')->orderBy('id')->get();
    }

    private function mustBe(bool $ok, string $message): void
    {
        if (! $ok) {
            throw new InvalidArgumentException($message);
        }
    }
}
