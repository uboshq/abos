<?php

declare(strict_types=1);

namespace App\Modules\Crm\Services;

use App\Models\User;
use App\Modules\Crm\Models\DeskMember;
use App\Modules\Crm\Models\DeskSetting;
use App\Modules\Crm\Models\Ticket;
use App\Modules\Crm\Models\TicketRoute;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * টিকিট কার হাতে যাবে (CRM ধাপ C3; NEXUS crm_ticket_routes-এর নিয়ম)।
 *
 * ⭐ নাম ছাড়া খোলা টিকিট যায় ডেস্কের সেই সদস্যের কাছে, যাঁর হাতে খোলা টিকিট সবচেয়ে কম আর এখনো জায়গা আছে
 * (capacity)। সমান হলে যিনি সবচেয়ে আগে শেষ টিকিট পেয়েছেন। কারো জায়গা না থাকলে টিকিট অপেক্ষায় থাকে, আর
 * একবারই "waiting" সারি লেখা হয়। পরের বার কারো জায়গা হলে পুরনোটা আগে যায়।
 * ⭐ হাতে দেওয়া (manual) টিকিট রাউটার আর ছোঁয় না। হাত থেকে সরালে আবার রাউটারের।
 * ⓘ যিনি আর লগইন করতে পারেন না (is_active না), তিনি বাদ।
 * ⭐ দক্ষতা (skills routing): টিকিটের "ধরন" (category) কোনো সদস্যের দক্ষতায় থাকলে টিকিট আগে তাঁদের মধ্যেই
 * যায় — সবচেয়ে কম ভার, জায়গা আছে। দক্ষ সবার হাত ভরা থাকলে টিকিট `skill_wait_minutes` মিনিট (ডিফল্ট ৩০) তাঁদের
 * অপেক্ষা করে, তারপর যার জায়গা আছে। ধরনটা কারো দক্ষতায় না থাকলে, বা ধরন না লেখা হলে, আগের মতোই সবার মধ্যে।
 * ⓘ ডেস্কে কোনো সচল সদস্য না থাকলে রাউটার কিছুই লেখে না — যে কোম্পানি ডেস্ক সাজায়নি তার খাতা ভরে না।
 */
final class TicketRouting
{
    /** @return int কয়টা টিকিট কারো হাতে গেল */
    public function route(int $companyId, ?CarbonImmutable $now = null): int
    {
        $now ??= CarbonImmutable::now();
        $given = 0;

        if (! DeskMember::query()->where('company_id', $companyId)->where('is_active', true)->exists()) {
            return 0;
        }
        $waitMinutes = (int) (DeskSetting::query()->where('company_id', $companyId)->value('skill_wait_minutes') ?? 30);

        $waiting = Ticket::acrossDealers()->where('company_id', $companyId)
            ->whereIn('status', ['open', 'in_progress'])->whereNull('assignee_user_id')
            ->orderBy('created_at')->orderBy('id')->limit(500)->get();

        foreach ($waiting as $ticket) {
            DB::transaction(function () use ($ticket, $companyId, $now, $waitMinutes, &$given) {
                $skill = self::skill($ticket->category);
                $skilled = $skill === null ? [] : $this->membersWith($companyId, $skill);
                $reason = 'fewest open tickets';
                if ($skilled !== []) {
                    $pick = $this->leastLoaded($companyId, $skilled);
                    $reason = 'has the skill: '.$skill;
                    $waited = $ticket->created_at === null ? PHP_INT_MAX : (int) floor($ticket->created_at->diffInMinutes($now, true));
                    if ($pick === null && $waited >= $waitMinutes) {
                        $pick = $this->leastLoaded($companyId);
                        $reason = 'no free hand with the skill '.$skill.' after '.$waitMinutes.' min';
                    }
                } else {
                    $pick = $this->leastLoaded($companyId);
                }
                if ($pick === null) {
                    $alreadyWaiting = TicketRoute::query()->where('ticket_id', $ticket->id)
                        ->orderByDesc('id')->value('kind') === 'waiting';
                    if (! $alreadyWaiting) {
                        $this->log($ticket, 'waiting', null, null, null,
                            $skilled !== [] ? 'everyone with the skill '.$skill.' is full' : 'nobody has room', null, $now);
                    }

                    return;
                }
                [$member, $load] = $pick;
                $ticket->assignee_user_id = $member->user_id;
                $ticket->save();
                $this->log($ticket, 'auto', (int) $member->user_id, $load, (int) $member->capacity, $reason, null, $now);
                $given++;
            });
        }

        return $given;
    }

    /** হাতে দেওয়া বা হাত থেকে সরানো (null)। সরালে টিকিট আবার রাউটারের পালায়। */
    public function byHand(Ticket $ticket, ?int $userId, ?int $byUserId = null, ?CarbonImmutable $now = null): void
    {
        $now ??= CarbonImmutable::now();
        if ($userId !== null) {
            $user = User::query()->whereKey($userId)->first();
            if ($user === null || ! $this->canWork($user)) {
                throw new InvalidArgumentException('That person cannot take tickets.');
            }
        }
        DB::transaction(function () use ($ticket, $userId, $byUserId, $now) {
            // ⓘ তালা দিয়ে আবার পড়া — একসাথে দুই হাতে দেওয়ায় খাতার সারি আর টিকিট একই ক্রমে (Service Mgt-এর রিভিউ)
            Ticket::query()->withoutGlobalScopes()->whereKey($ticket->id)->lockForUpdate()->firstOrFail();
            $ticket->assignee_user_id = $userId;
            $ticket->save();
            // ⓘ হাতে দেওয়ার আগের ভার = এই টিকিট বাদে তাঁর চলতি টিকিট; আগে "গোনা − ১" — সমাধান-হওয়া টিকিট গোনায় নেই, তাই −১ আর
            //   unsigned ঘরে ৫০০ (crmr4: TheDeskOpensOnScreenTest)
            $this->log($ticket, 'manual', $userId, $userId === null ? null : $this->openCount((int) $ticket->company_id, $userId, (int) $ticket->id),
                null, $userId === null ? 'taken back' : 'given by hand', $byUserId, $now);
        });
        if ($userId === null) {
            $this->route((int) $ticket->company_id, $now);
        }
    }

    /** টিকিটের ধরন থেকে দক্ষতার নাম: ছাঁটা, ছোট হাতে; খালি = কোনো দক্ষতা লাগে না */
    public static function skill(?string $category): ?string
    {
        $skill = mb_strtolower(trim((string) $category));

        return $skill === '' ? null : mb_substr($skill, 0, 60);
    }

    /** @param  array<int, mixed>|string|null  $skills  @return list<string> ছাঁটা, ছোট হাতে, দুবার নয় */
    public static function cleanSkills(array|string|null $skills): array
    {
        $list = is_array($skills) ? $skills : preg_split('/[,\n]+/u', (string) $skills);
        $clean = [];
        foreach ($list ?: [] as $one) {
            $skill = self::skill(is_scalar($one) ? (string) $one : null);
            if ($skill !== null && ! in_array($skill, $clean, true)) {
                $clean[] = $skill;
            }
        }

        return array_slice($clean, 0, 30);
    }

    /** @return list<int> এই দক্ষতার সচল সদস্যদের id (জায়গা থাক বা না থাক) */
    private function membersWith(int $companyId, string $skill): array
    {
        return DeskMember::query()->where('company_id', $companyId)->where('is_active', true)->orderBy('id')->get()
            ->filter(fn (DeskMember $m) => in_array($skill, self::cleanSkills($m->skills), true))
            ->map(fn (DeskMember $m) => (int) $m->id)->values()->all();
    }

    /**
     * @param  list<int>|null  $onlyMemberIds  null = সব সচল সদস্য
     * @return array{0: DeskMember, 1: int}|null
     */
    private function leastLoaded(int $companyId, ?array $onlyMemberIds = null): ?array
    {
        $best = null;
        $members = DeskMember::query()->where('company_id', $companyId)->where('is_active', true)
            ->when($onlyMemberIds !== null, fn ($q) => $q->whereIn('id', $onlyMemberIds))->orderBy('id')->get();
        foreach ($members as $member) {
            $user = User::query()->whereKey($member->user_id)->first();
            if ($user === null || ! $this->canWork($user)) {
                continue;
            }
            $load = $this->openCount($companyId, (int) $member->user_id);
            if ($load >= (int) $member->capacity) {
                continue;
            }
            $lastAt = TicketRoute::query()->where('user_id', $member->user_id)->whereIn('kind', ['auto', 'manual'])->max('routed_at');
            $key = [$load, $lastAt ?? ''];
            if ($best === null || $key < $best[2]) {
                $best = [$member, $load, $key];
            }
        }

        return $best === null ? null : [$best[0], $best[1]];
    }

    private function openCount(int $companyId, int $userId, ?int $except = null): int
    {
        return Ticket::acrossDealers()->where('company_id', $companyId)->where('assignee_user_id', $userId)
            ->whereIn('status', ['open', 'in_progress'])->when($except !== null, fn ($q) => $q->whereKeyNot($except))->count();
    }

    private function canWork(User $user): bool
    {
        return (bool) $user->is_active;
    }

    private function log(Ticket $ticket, string $kind, ?int $userId, ?int $load, ?int $capacity, string $reason, ?int $by, CarbonImmutable $now): void
    {
        TicketRoute::query()->create([
            'company_id' => $ticket->company_id,
            'ticket_id' => $ticket->id,
            'kind' => $kind,
            'user_id' => $userId,
            'load_before' => $load,
            'capacity' => $capacity,
            'reason' => $reason,
            'routed_by' => $by,
            'routed_at' => $now,
        ]);
    }
}
