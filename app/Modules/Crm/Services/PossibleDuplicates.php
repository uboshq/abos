<?php

declare(strict_types=1);

namespace App\Modules\Crm\Services;

use App\Core\Services\DuplicateGuard;
use App\Core\Support\CompanyContext;
use App\Models\User;
use App\Modules\Crm\Models\Contact;
use App\Modules\Crm\Models\NotDuplicate;
use App\Modules\Customer\Models\Customer;
use App\Modules\Sales\Models\Lead;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * ⭐ CRM চতুর্থ ফাঁক ২৯ — সম্ভাব্য দ্বিগুণ গ্রাহক আর কন্টাক্ট (Salesforce duplicate jobs / HubSpot "manage duplicates"-এর মতো)।
 *
 * ⓘ মিলের চাবি: একই ফোন (শেষ ৯ অঙ্ক, [[DuplicateGuard::normalisePhone()]]), একই ইমেইল, একই নাম ([[DuplicateGuard::normaliseName()]])।
 * ⛔ মালিকের নিয়ম: একই গ্রাহক প্রতি শাখায় আলাদা আইডি আর আলাদা খাতা — তাই দল সবসময় একই শাখার ভিতরে, দুই শাখা মিলিয়ে কখনো নয়।
 * ⛔ কিছুই নিজে এক হয় না, কিছু মোছে না — শুধু তালিকা; "আলাদা" বললে জোড়াটা আর আসে না ([[NotDuplicate]])।
 * ⓘ দেখার দেয়াল: গ্রাহক inViewedBranch (আর ডিলারের দেয়াল), কন্টাক্ট [[Contacts::visibleTo()]]।
 */
final class PossibleDuplicates
{
    /** ⭐ ষষ্ঠ তালিকা ৪৬ — খোলা লিডও (ফোন বা মেইলে, শাখার ভেতরে); এক করা লিডের পাতায় ([[LeadDuplicates::merge()]]) */
    public const KINDS = ['customers', 'contacts', 'leads'];

    /** এক পাতায় যতগুলো সারি পড়া হয় — বেশি হলে পাতায় বলা থাকে */
    public const MOST = 5000;

    /**
     * ⛔ রিভিউ (abos-64) — শুধু নামে মেলা দল এর চেয়ে বড় হলে দেখানো হয় না: "মোঃ রহিম"-এর মতো সাধারণ নামে ত্রিশজনের দল কাজের তালিকা নয়।
     *   ফোন বা ইমেইলে মিললে সীমা নেই।
     */
    public const NAME_GROUP_MOST = 5;

    public function __construct(private readonly Contacts $contacts) {}

    /**
     * @return array{groups: list<array{branch_id: ?int, why: string, members: list<array<string, mixed>>}>, read: int, capped: bool}
     */
    public function find(string $kind, User $user): array
    {
        $rows = match ($kind) {
            'contacts' => $this->contactRows($user),
            'leads' => $this->leadRows($user),
            default => $this->customerRows(),
        };
        $capped = $rows->count() > self::MOST;
        $rows = $rows->take(self::MOST);
        $ignored = $kind === 'leads'
            ? \App\Modules\Crm\Models\DuplicateDismissal::query()->get(['first_lead_id', 'second_lead_id'])
                ->map(fn ($p) => $p->first_lead_id.':'.$p->second_lead_id)->flip()
            : NotDuplicate::query()->where('kind', $kind)->get(['first_id', 'second_id'])
                ->map(fn ($p) => $p->first_id.':'.$p->second_id)->flip();

        $groups = [];
        $taken = [];
        foreach (['phone', 'email', 'name'] as $why) {
            $byKey = [];
            foreach ($rows as $r) {
                $key = $r['keys'][$why];
                if ($key === '') {
                    continue;
                }
                $byKey[($r['branch_id'] ?? 0).'|'.$key][] = $r;
            }
            foreach ($byKey as $members) {
                if (count($members) < 2 || ($why === 'name' && count($members) > self::NAME_GROUP_MOST)) {
                    continue;
                }
                $ids = array_map(fn ($m) => (int) $m['id'], $members);
                sort($ids);
                $sig = implode(',', $ids);
                if (isset($taken[$sig]) || $this->allIgnored($ids, $ignored)) {
                    continue;
                }
                $taken[$sig] = true;
                $groups[] = ['branch_id' => $members[0]['branch_id'], 'why' => $why,
                    'members' => array_map(fn ($m) => array_diff_key($m, ['keys' => true]), $members)];
            }
        }

        return ['groups' => $groups, 'read' => $rows->count(), 'capped' => $capped];
    }

    /**
     * "এরা আলাদা" — দলের প্রতিটা জোড়া মনে রাখা; সবাই একই শাখার আর দেখা হতে হবে।
     *
     * @param  list<int>  $ids
     */
    public function dismiss(string $kind, array $ids, User $user): int
    {
        $ids = array_values(array_unique(array_map('intval', $ids)));
        sort($ids);
        $this->mustBe(in_array($kind, self::KINDS, true) && count($ids) >= 2 && count($ids) <= 50, __('crm::duplicates.bad_group'));
        $seen = match ($kind) {
            'contacts' => $this->contacts->visibleTo($user)->whereIn('crm_contacts.id', $ids)->get(['crm_contacts.id', 'crm_contacts.branch_id']),
            'leads' => $this->leadQuery($user)->whereIn('id', $ids)->get(),
            default => Customer::query()->inViewedBranch()->whereIn('customers.id', $ids)->get(['customers.id', 'customers.branch_id']),
        };
        $this->mustBe($seen->count() === count($ids), __('crm::duplicates.bad_group'));
        $branches = $seen->pluck('branch_id')->map(fn ($b) => $b !== null ? (int) $b : null)->unique();
        $this->mustBe($branches->count() === 1, __('crm::duplicates.one_branch'));
        $branch = $branches->first();

        if ($kind === 'leads') {
            /* ⓘ লিডের "এক নয়" লিডের নিজের খাতায় — লিডের পাতাও তখন জোড়াটা আর দেখায় না ([[LeadDuplicates::dismiss()]]) */
            return DB::transaction(function () use ($seen, $user): int {
                $made = 0;
                $byId = $seen->keyBy('id')->sortKeys()->values();
                foreach ($byId as $i => $a) {
                    foreach ($byId->slice($i + 1) as $b) {
                        $before = \App\Modules\Crm\Models\DuplicateDismissal::query()->count();
                        app(LeadDuplicates::class)->dismiss($a, $b, (int) $user->id);
                        $made += \App\Modules\Crm\Models\DuplicateDismissal::query()->count() - $before;
                    }
                }

                return $made;
            });
        }

        return DB::transaction(function () use ($kind, $ids, $user, $branch): int {
            $made = 0;
            foreach ($ids as $i => $a) {
                foreach (array_slice($ids, $i + 1) as $b) {
                    $row = NotDuplicate::query()->withoutGlobalScopes()->firstOrCreate(
                        ['company_id' => CompanyContext::id(), 'kind' => $kind, 'first_id' => $a, 'second_id' => $b],
                        ['branch_id' => $branch, 'dismissed_by' => $user->id]);
                    $made += $row->wasRecentlyCreated ? 1 : 0;
                }
            }

            return $made;
        });
    }

    /** @return Collection<int, array<string, mixed>> */
    private function customerRows(): Collection
    {
        return Customer::query()->inViewedBranch()->where('customers.is_active', true)->orderBy('customers.id')->limit(self::MOST + 1)
            ->get(['customers.id', 'customers.code', 'customers.name_en', 'customers.name_bn', 'customers.phone', 'customers.email', 'customers.branch_id'])
            ->map(fn (Customer $c) => [
                'id' => (int) $c->id, 'label' => (string) $c->code, 'name' => (string) ($c->name_bn ?: $c->name_en), 'phone' => $c->phone,
                'email' => $c->email, 'branch_id' => $c->branch_id !== null ? (int) $c->branch_id : null, 'url' => route('customer.show', $c->id),
                'keys' => $this->keys($c->name_en ?: $c->name_bn, $c->phone, $c->email),
            ]);
    }

    /** ⭐ ৪৬ — দেখার মধ্যের খোলা লিড, দেখা শাখায় */
    private function leadQuery(User $user): \Illuminate\Database\Eloquent\Builder
    {
        return \App\Core\Support\ViewedBranch::narrow(Lead::query()->visibleTo($user)
            ->whereIn('status', [Lead::NEW, Lead::CONTACTED, Lead::QUALIFIED]), 'branch_id', $user);
    }

    /** @return Collection<int, array<string, mixed>> */
    private function leadRows(User $user): Collection
    {
        return $this->leadQuery($user)->orderBy('id')->limit(self::MOST + 1)
            ->get(['id', 'document_no', 'name', 'contact_person', 'phone', 'email', 'branch_id'])
            ->map(fn (Lead $l) => [
                'id' => (int) $l->id, 'label' => (string) $l->document_no, 'name' => (string) ($l->contact_person ?: $l->name), 'phone' => $l->phone,
                'email' => $l->email, 'branch_id' => $l->branch_id !== null ? (int) $l->branch_id : null, 'url' => route('sales.lead.show', $l->id),
                // ⓘ লিডে মিল শুধু ফোন বা মেইলে — নামে নয় (একই নামের আলাদা মানুষ অনেক)
                'keys' => ['name' => ''] + $this->keys(null, $l->phone, $l->email),
            ]);
    }

    /** @return Collection<int, array<string, mixed>> */
    private function contactRows(User $user): Collection
    {
        return $this->contacts->visibleTo($user)->orderBy('crm_contacts.id')->limit(self::MOST + 1)
            ->get(['crm_contacts.id', 'crm_contacts.name', 'crm_contacts.job_title', 'crm_contacts.phone', 'crm_contacts.email',
                'crm_contacts.branch_id', 'crm_contacts.customer_id', 'crm_contacts.lead_id'])
            ->map(fn (Contact $c) => [
                'id' => (int) $c->id, 'label' => (string) ($c->job_title ?? ''), 'name' => (string) $c->name, 'phone' => $c->phone,
                'email' => $c->email, 'branch_id' => $c->branch_id !== null ? (int) $c->branch_id : null,
                'url' => $c->customer_id !== null ? route('customer.show', $c->customer_id) : route('sales.lead.show', $c->lead_id),
                'keys' => $this->keys($c->name, $c->phone, $c->email),
            ]);
    }

    /** @return array{phone: string, email: string, name: string} */
    private function keys(?string $name, ?string $phone, ?string $email): array
    {
        return [
            'phone' => DuplicateGuard::normalisePhone($phone),
            'email' => mb_strtolower(trim((string) $email)),
            'name' => DuplicateGuard::normaliseName($name),
        ];
    }

    /**
     * @param  list<int>  $ids  ছোট থেকে বড়
     * @param  Collection<string, int>  $ignored
     */
    private function allIgnored(array $ids, Collection $ignored): bool
    {
        foreach ($ids as $i => $a) {
            foreach (array_slice($ids, $i + 1) as $b) {
                if (! $ignored->has($a.':'.$b)) {
                    return false;
                }
            }
        }

        return true;
    }

    private function mustBe(bool $ok, string $message): void
    {
        if (! $ok) {
            throw new InvalidArgumentException($message);
        }
    }
}
