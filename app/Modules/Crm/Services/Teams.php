<?php

declare(strict_types=1);

namespace App\Modules\Crm\Services;

use App\Core\Contracts\DealTeams;
use App\Core\Services\NotificationService;
use App\Core\Support\CompanyContext;
use App\Models\User;
use App\Modules\Crm\Models\TeamMember;
use App\Modules\Customer\Models\Customer;
use App\Modules\Sales\Models\Opportunity;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * ⭐ CRM দ্বিতীয় ফাঁক ১০ — সুযোগ আর গ্রাহকের দল (SF Opportunity/Account Teams)।
 *
 * - সুযোগের দলে থাকলে সেই সুযোগ দেখা যায়; গ্রাহকের দলে থাকলে সেই গ্রাহকের সব সুযোগ।
 * - "read" কেবল দেখা; "edit" বদলানোও — বিক্রয়ের নিজের দেয়াল এটা পড়ে ([[OpportunityService::mayEdit()]])।
 * - দল সাজান: সুযোগের — তার বিক্রয়কর্মী বা ম্যানেজার; গ্রাহকের — ম্যানেজার (sales.opportunity.manage)। সবার সঙ্গে crm.team.manage।
 * ⛔ দলে কেবল এই কোম্পানির সচল মানুষ; যোগ হলে তিনি খবর পান।
 * ⓘ গ্রাহকের নিজের পাতা দেখার দেয়াল (বিক্রয়কর্মী কেবল নিজের ডিলার) বদলায় না — দল খোলে কেবল সুযোগগুলো।
 */
final class Teams implements DealTeams
{
    public function __construct(private readonly NotificationService $notifications) {}

    public function widen(Builder $query, User $user): void
    {
        $companyId = CompanyContext::id();
        $mine = fn (string $column) => DB::table('crm_team_members')->select($column)
            ->where('company_id', $companyId)->where('user_id', $user->id)->whereNotNull($column);

        $table = $query->getModel()->getTable(); // ⛔ জোড়া কোয়েরিতে খালি 'id' দ্ব্যর্থ (rt21v2)
        $query->orWhereIn($table.'.id', $mine('opportunity_id'))->orWhereIn($table.'.customer_id', $mine('customer_id'));
        /* ⭐ পঞ্চম ফাঁক ৩৮ — দলের শেয়ারিং নিয়ম, শাখা আর ডিলারের দেয়ালের ভেতরে ([[SharingRules]]) */
        $this->sharing()->widen($query, $user);
    }

    private ?SharingRules $sharing = null;

    private function sharing(): SharingRules
    {
        return $this->sharing ??= app(SharingRules::class);
    }

    public function mayEdit(User $user, int $opportunityId, ?int $customerId): bool
    {
        return TeamMember::query()->where('company_id', CompanyContext::id())->where('user_id', $user->id)->where('access', 'edit')
            ->where(fn ($q) => $q->where('opportunity_id', $opportunityId)->when($customerId !== null, fn ($w) => $w->orWhere('customer_id', $customerId)))
            ->exists()
            || $this->sharing()->mayEdit($user, $opportunityId, $customerId); // ⭐ পঞ্চম ফাঁক ৩৮
    }

    public function mayArrange(User $actor, ?Opportunity $deal): bool
    {
        if (! $actor->can('crm.team.manage')) {
            return false;
        }

        return $actor->can('sales.opportunity.manage') || ($deal !== null && (int) $deal->salesperson_user_id === (int) $actor->id);
    }

    /** @return Collection<int, TeamMember> */
    public function of(string $column, int $id): Collection
    {
        return TeamMember::query()->where('company_id', CompanyContext::id())->where($column, $id)->with('user:id,name')->orderBy('id')->get();
    }

    /** একজনকে দলে — আগে থাকলে ভূমিকা আর অধিকার বদলায় */
    public function add(User $actor, ?Opportunity $deal, ?Customer $customer, int $userId, string $role, string $access): TeamMember
    {
        $this->mustBe(($deal === null) !== ($customer === null), 'A team is a deal’s or a customer’s.');
        $this->mustBe(in_array($role, TeamMember::ROLES, true), 'Unknown role.');
        $this->mustBe(in_array($access, TeamMember::ACCESS, true), 'Access is read or edit.');
        $this->mustBe($this->mayArrange($actor, $deal), 'Not allowed to arrange this team.');
        $member = User::query()->whereKey($userId)->where('is_active', true)
            ->whereHas('companies', fn ($q) => $q->whereKey(CompanyContext::id()))->first();
        $this->mustBe($member !== null, 'Only an active person of this company joins a team.');
        $this->mustBe($deal === null || (int) $deal->salesperson_user_id !== $userId, 'The deal’s own salesperson is already in charge.');

        $key = $deal !== null ? ['opportunity_id' => $deal->id] : ['customer_id' => $customer->id];
        $row = TeamMember::query()->where('company_id', CompanyContext::id())->where($key)->where('user_id', $userId)->first();
        $isNew = $row === null;
        $row ??= new TeamMember(['company_id' => CompanyContext::id(), ...$key, 'user_id' => $userId, 'added_by' => $actor->id]);
        $row->fill(['role' => $role, 'access' => $access])->save();

        if ($isNew) {
            $this->notifications->send($member, 'crm.team_added',
                __('crm::team.added_title', ['what' => $deal !== null ? $deal->document_no : $customer->name()]),
                __('crm::team.added_body', ['role' => __('crm::team.roles.'.$role), 'access' => __('crm::team.access.'.$access)]),
                $deal !== null ? route('sales.opportunity.show', $deal->id) : route('customer.show', $customer->id));
        }

        return $row;
    }

    public function remove(User $actor, TeamMember $row): void
    {
        $deal = $row->opportunity_id !== null ? Opportunity::query()->withoutGlobalScopes()->find($row->opportunity_id) : null;
        $this->mustBe($this->mayArrange($actor, $deal), 'Not allowed to arrange this team.');
        $row->delete();
    }

    private function mustBe(bool $ok, string $message): void
    {
        if (! $ok) {
            throw new InvalidArgumentException($message);
        }
    }
}
