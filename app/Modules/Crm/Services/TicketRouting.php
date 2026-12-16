<?php

declare(strict_types=1);

namespace App\Modules\Crm\Services;

use App\Models\User;
use App\Modules\Crm\Models\DeskMember;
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
 */
final class TicketRouting
{
    /** @return int কয়টা টিকিট কারো হাতে গেল */
    public function route(int $companyId, ?CarbonImmutable $now = null): int
    {
        $now ??= CarbonImmutable::now();
        $given = 0;

        $waiting = Ticket::acrossDealers()->where('company_id', $companyId)
            ->whereIn('status', ['open', 'in_progress'])->whereNull('assignee_user_id')
            ->orderBy('created_at')->orderBy('id')->limit(500)->get();

        foreach ($waiting as $ticket) {
            DB::transaction(function () use ($ticket, $companyId, $now, &$given) {
                $pick = $this->leastLoaded($companyId);
                if ($pick === null) {
                    $alreadyWaiting = TicketRoute::query()->where('ticket_id', $ticket->id)
                        ->orderByDesc('id')->value('kind') === 'waiting';
                    if (! $alreadyWaiting) {
                        $this->log($ticket, 'waiting', null, null, null, 'nobody has room', null, $now);
                    }

                    return;
                }
                [$member, $load] = $pick;
                $ticket->assignee_user_id = $member->user_id;
                $ticket->save();
                $this->log($ticket, 'auto', (int) $member->user_id, $load, (int) $member->capacity, 'fewest open tickets', null, $now);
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
            $ticket->assignee_user_id = $userId;
            $ticket->save();
            $this->log($ticket, 'manual', $userId, $userId === null ? null : $this->openCount((int) $ticket->company_id, $userId) - 1,
                null, $userId === null ? 'taken back' : 'given by hand', $byUserId, $now);
        });
        if ($userId === null) {
            $this->route((int) $ticket->company_id, $now);
        }
    }

    /** @return array{0: DeskMember, 1: int}|null */
    private function leastLoaded(int $companyId): ?array
    {
        $best = null;
        $members = DeskMember::query()->where('company_id', $companyId)->where('is_active', true)->orderBy('id')->get();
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

    private function openCount(int $companyId, int $userId): int
    {
        return Ticket::acrossDealers()->where('company_id', $companyId)->where('assignee_user_id', $userId)
            ->whereIn('status', ['open', 'in_progress'])->count();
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
