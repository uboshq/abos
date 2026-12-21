<?php

declare(strict_types=1);

namespace App\Modules\Crm\Services;

use App\Models\User;
use App\Modules\Crm\Models\Activity;
use App\Modules\Crm\Models\DuplicateDismissal;
use App\Modules\Crm\Models\FollowupRun;
use App\Modules\Crm\Models\LeadMerge;
use App\Modules\Crm\Models\WebFormEntry;
use App\Modules\Customer\Models\Customer;
use App\Modules\Sales\Models\Lead;
use App\Modules\Sales\Models\Opportunity;
use App\Modules\Sales\Services\LeadService;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * CRM বাড়তি অংশ — দুই লিড এক মানুষ (NEXUS CrmDuplicates থেকে, nexus-kit/crm):
 *
 * - খোঁজা: একই মোবাইলের শেষ ১০ অঙ্ক বা একই মেইল — অন্য খোলা লিড, আর যে গ্রাহক আগে থেকেই আছেন (শুধু দেখানো)।
 * - "এক নয়" বললে জোড়াটা আর আসে না (crm_duplicate_dismissals)।
 * - এক করা (merge): রাখা লিডে ফাঁকা ঘরগুলো অন্যটা থেকে ভরে; কাজ, সুযোগ, ফর্মের জমা রাখা লিডে সরে; অন্যটার চলমান
 *   ফলো-আপ থামে; অন্যটা মোছে না — "হারানো", কারণ "LD-… তে মিশেছে" (খাতা থাকে, অডিট থাকে)।
 * - লেখা LeadService দিয়েই (ইঞ্জিন একটাই)। ⓘ দুই গ্রাহক এক করা CRM-এর নয় — Customer/MIS-এর নিজের জোড়া।
 */
final class LeadDuplicates
{
    private const MOST = 300;

    public function __construct(private readonly LeadService $leads) {}

    /** @return array{leads: list<int>, customers: list<int>} */
    public function for(Lead $lead): array
    {
        $tail = $lead->phone !== null && $lead->phone !== '' ? substr((string) ConsentRegister::phone($lead->phone), -10) : null;
        $email = ConsentRegister::email($lead->email);
        if ($tail === null && $email === null) {
            return ['leads' => [], 'customers' => []];
        }
        $match = function ($q, string $phoneColumn) use ($tail, $email) {
            $q->where(function ($w) use ($tail, $email, $phoneColumn) {
                if ($tail !== null) {
                    /* ⛔ ফোন যেমন লেখা তেমনই থাকে ("+880 1811-000999") — অঙ্কের মাঝে যা খুশি; পাকা মেলানো same()-এ (rt21v2) */
                    $w->orWhere($phoneColumn, 'like', '%'.implode('%', str_split($tail)));
                }
                if ($email !== null) {
                    $w->orWhere('email', $email);
                }
            });
        };

        $dismissed = DuplicateDismissal::query()->where(fn ($q) => $q->where('first_lead_id', $lead->id)->orWhere('second_lead_id', $lead->id))
            ->get()->flatMap(fn ($d) => [(int) $d->first_lead_id, (int) $d->second_lead_id])->all();

        /* ⛔ মিল খোঁজা একই শাখার ভেতরে — একই মানুষ প্রতি শাখায় আলাদা খাতা */
        $leads = Lead::query()->withoutGlobalScopes()->where('company_id', $lead->company_id)->where('branch_id', $lead->branch_id)->whereKeyNot($lead->id)
            ->whereIn('status', [Lead::NEW, Lead::CONTACTED, Lead::QUALIFIED])
            ->whereNotIn('id', $dismissed)->tap(fn ($q) => $match($q, 'phone'))
            ->orderBy('id')->limit(self::MOST)->get(['id', 'phone', 'email'])
            ->filter(fn ($l) => $this->same($l->phone, $l->email, $tail, $email))->pluck('id')->map(fn ($v) => (int) $v)->values()->all();

        /* ⛔ ৪৬ — গ্রাহকও একই শাখার: একই মানুষ প্রতি শাখায় আলাদা আইডি, অন্য শাখার গ্রাহক এই লিডের "আগে থেকে আছেন" নন */
        $customers = Customer::acrossDealers()->where('company_id', $lead->company_id)->where('branch_id', $lead->branch_id)->tap(fn ($q) => $match($q, 'phone'))
            ->orderBy('id')->limit(self::MOST)->get(['id', 'phone', 'email'])
            ->filter(fn ($c) => $this->same($c->phone, $c->email, $tail, $email))->pluck('id')->map(fn ($v) => (int) $v)->values()->all();

        return ['leads' => $leads, 'customers' => $customers];
    }

    public function dismiss(Lead $a, Lead $b, ?int $by = null, ?CarbonImmutable $now = null): void
    {
        $this->mustBe((int) $a->id !== (int) $b->id && (int) $a->company_id === (int) $b->company_id, 'Two leads of one company.');
        $this->mustBe((int) $a->branch_id === (int) $b->branch_id, 'Two leads of one branch.');
        [$first, $second] = (int) $a->id < (int) $b->id ? [$a, $b] : [$b, $a];
        DuplicateDismissal::query()->firstOrCreate(
            ['first_lead_id' => $first->id, 'second_lead_id' => $second->id],
            ['company_id' => $a->company_id, 'dismissed_by' => $by, 'dismissed_at' => $now ?? CarbonImmutable::now()],
        );
    }

    /** ⭐ $drop মিশে যায় $keep-এ; ফেরত: রাখা লিড */
    public function merge(Lead $keep, Lead $drop, User $actor): Lead
    {
        $this->mustBe((int) $keep->id !== (int) $drop->id, 'A lead is not merged into itself.');
        $this->mustBe((int) $keep->company_id === (int) $drop->company_id, 'Two leads of one company.');
        $this->mustBe((int) $keep->branch_id === (int) $drop->branch_id, 'Two leads of one branch.');
        $open = [Lead::NEW, Lead::CONTACTED, Lead::QUALIFIED];
        $this->mustBe(in_array($keep->status, $open, true) && in_array($drop->status, $open, true), 'Only open leads are merged.');

        return DB::transaction(function () use ($keep, $drop, $actor) {
            $keep = Lead::query()->withoutGlobalScopes()->whereKey($keep->id)->lockForUpdate()->firstOrFail();
            $drop = Lead::query()->withoutGlobalScopes()->whereKey($drop->id)->lockForUpdate()->firstOrFail();

            /* ⭐ দ্বিতীয় ফাঁক ৯ — বাদ পড়া লিড আগে কেমন ছিল, খাতার জন্য */
            $before = $drop->only(['document_no', 'name', 'contact_person', 'phone', 'email', 'address', 'location_id', 'source', 'status', 'owner_user_id', 'notes', 'score']);
            $fill = ['status' => $keep->status, 'owner_user_id' => $keep->owner_user_id];
            foreach (['contact_person', 'phone', 'email', 'address', 'location_id'] as $field) {
                if (blank($keep->{$field}) && filled($drop->{$field})) {
                    $fill[$field] = $drop->{$field};
                }
            }
            if (filled($drop->notes)) {
                $fill['notes'] = trim(($keep->notes ?? '')."\n".$drop->document_no.': '.$drop->notes);
            }
            $this->leads->update($keep, $fill, $actor);

            $moved = ['activities' => 0, 'opportunities' => 0, 'web_form_entries' => 0, 'followups_stopped' => 0];
            foreach (Activity::query()->withoutGlobalScopes()->where('lead_id', $drop->id)->get() as $row) {
                $row->forceFill(['lead_id' => $keep->id])->save();
                $moved['activities']++;
            }
            foreach (Opportunity::query()->withoutGlobalScopes()->where('lead_id', $drop->id)->get() as $row) {
                $row->forceFill(['lead_id' => $keep->id])->save();
                $moved['opportunities']++;
            }
            foreach (WebFormEntry::query()->withoutGlobalScopes()->where('lead_id', $drop->id)->get() as $row) {
                $row->forceFill(['lead_id' => $keep->id])->save();
                $moved['web_form_entries']++;
            }
            foreach (FollowupRun::query()->withoutGlobalScopes()->where('lead_id', $drop->id)->where('status', 'running')->get() as $run) {
                $run->forceFill(['status' => 'stopped', 'stop_reason' => 'merged into '.$keep->document_no, 'next_step_no' => null, 'next_due_on' => null])->save();
                $moved['followups_stopped']++;
            }

            LeadMerge::query()->create([
                'company_id' => $keep->company_id,
                'branch_id' => $keep->branch_id,
                'kept_lead_id' => $keep->id,
                'dropped_lead_id' => $drop->id,
                'dropped_no' => (string) $drop->document_no,
                'dropped_before' => $before,
                'filled' => array_diff_key($fill, ['status' => 0, 'owner_user_id' => 0]),
                'moved' => $moved,
                'merged_by' => $actor->id,
                'merged_at' => CarbonImmutable::now(),
            ]);

            $this->leads->update($drop, ['status' => Lead::LOST, 'lost_reason' => 'Merged into '.$keep->document_no, 'owner_user_id' => $drop->owner_user_id], $actor);

            return $keep->fresh();
        });
    }

    /**
     * ⭐ দ্বিতীয় ফাঁক ৯ — এই লিডের একত্র করার ইতিহাস: এখানে মেশানো লিডগুলো, আর এটা কোথায় মিশেছে।
     *
     * @return \Illuminate\Support\Collection<int, LeadMerge>
     */
    public function historyOf(Lead $lead): \Illuminate\Support\Collection
    {
        return LeadMerge::query()->where('company_id', $lead->company_id)
            ->where(fn ($q) => $q->where('kept_lead_id', $lead->id)->orWhere('dropped_lead_id', $lead->id))
            ->with(['kept:id,document_no', 'mergedBy:id,name'])->latest('merged_at')->limit(50)->get();
    }

    private function same(?string $phone, ?string $email, ?string $tail, ?string $wantEmail): bool
    {
        $p = ConsentRegister::phone($phone);

        return ($tail !== null && $p !== null && substr($p, -10) === $tail)
            || ($wantEmail !== null && ConsentRegister::email($email) === $wantEmail);
    }

    private function mustBe(bool $ok, string $message): void
    {
        if (! $ok) {
            throw new InvalidArgumentException($message);
        }
    }
}
