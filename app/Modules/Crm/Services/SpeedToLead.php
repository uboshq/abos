<?php

declare(strict_types=1);

namespace App\Modules\Crm\Services;

use App\Core\Contracts\LeadFacts;
use App\Models\User;
use App\Modules\Crm\Models\Activity;
use App\Modules\Crm\Models\TrackedEmail;
use Carbon\CarbonImmutable;

/**
 * ⭐ CRM চতুর্থ ফাঁক ২২ — স্পিড-টু-লিড (HubSpot lead response time, SF Lead speed, Dynamics first response)।
 *
 * - প্রতিটা নতুন লিডে প্রথম ছোঁয়া কখন: হয়ে যাওয়া কল, মিটিং বা ভিজিট, অথবা পাঠানো ইমেইল — যেটা আগে।
 * - বিক্রয়কর্মী ধরে: কতগুলো লিড, কতগুলো ছোঁয়া হয়েছে, মাঝের সময় (মিনিট), এক ঘণ্টায় আর এক দিনে ছোঁয়ার হার।
 * - এখনো ছোঁয়া হয়নি এমন লিড, পুরনোটা আগে — যাঁকে আগে ধরতে হবে।
 *
 * ⓘ সময় ঘড়ির, অফিস-সময় নয় (রাতের লিডও রাতে গোনে) — সহজ আর সবার কাছে একই মানে।
 * ⓘ লিড বিক্রয় থেকে, Core contract দিয়ে ([[LeadFacts]]); ছোঁয়া CRM-এর নিজের ([[Activity]], [[TrackedEmail]])।
 */
final class SpeedToLead
{
    public const TOUCH_KINDS = ['call', 'meeting', 'visit'];

    public function __construct(private readonly LeadFacts $leads) {}

    /**
     * @return array{rows: list<array<string, mixed>>, people: list<array<string, mixed>>, all: array<string, int|null>}
     */
    public function report(User $user, CarbonImmutable $from, CarbonImmutable $to, ?int $ownerId = null): array
    {
        $leads = $this->leads->newLeads($user, $from->toDateString(), $to->toDateString(), $ownerId);
        $touch = $this->firstTouches(array_column($leads, 'id'));

        $rows = [];
        foreach ($leads as $lead) {
            $at = $touch[$lead['id']] ?? null;
            $born = CarbonImmutable::parse($lead['created_at']);
            $minutes = $at !== null ? max(0, (int) $born->diffInMinutes(CarbonImmutable::parse($at), false)) : null;
            $rows[] = [...$lead, 'touched_at' => $at, 'minutes' => $minutes];
        }

        $groups = [];
        foreach ($rows as $r) {
            $groups[$r['owner_id'] ?? 0][] = $r;
        }
        $people = [];
        foreach ($groups as $id => $list) {
            $people[] = ['owner_id' => $id ?: null, 'owner' => $list[0]['owner'], ...$this->sum($list)];
        }
        usort($people, fn ($a, $b) => [$a['median'] ?? PHP_INT_MAX, $a['owner']] <=> [$b['median'] ?? PHP_INT_MAX, $b['owner']]);

        $waiting = array_values(array_filter($rows, fn ($r) => $r['minutes'] === null));

        return ['rows' => $waiting, 'people' => $people, 'all' => $this->sum($rows)];
    }

    /**
     * লিড => প্রথম ছোঁয়ার সময় (Y-m-d H:i:s)
     *
     * @param  list<int>  $ids
     * @return array<int, string>
     */
    private function firstTouches(array $ids): array
    {
        $out = [];
        foreach (array_chunk($ids, 500) as $chunk) {
            /* ⓘ লিডের দেখার দেয়াল আগেই মানা হয়েছে ([[LeadFacts]]) — এখানে কর্মীর শাখার পাহারা লিডের ছোঁয়া লুকাত */
            $acts = Activity::query()->withoutGlobalScope('user-branch')->whereIn('lead_id', $chunk)
                ->whereIn('kind', self::TOUCH_KINDS)->where('status', 'done')->whereNotNull('done_at')
                ->groupBy('lead_id')->selectRaw('lead_id, MIN(done_at) as first_at')->pluck('first_at', 'lead_id');
            $mails = TrackedEmail::query()->withoutGlobalScope('user-branch')->whereIn('lead_id', $chunk)->whereNotNull('sent_at')
                ->groupBy('lead_id')->selectRaw('lead_id, MIN(sent_at) as first_at')->pluck('first_at', 'lead_id');
            foreach ([$acts, $mails] as $found) {
                foreach ($found as $leadId => $at) {
                    $at = (string) $at;
                    $out[(int) $leadId] = isset($out[(int) $leadId]) ? min($out[(int) $leadId], $at) : $at;
                }
            }
        }

        return $out;
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     * @return array{leads: int, touched: int, waiting: int, median: ?int, hour: ?int, day: ?int}
     */
    private function sum(array $rows): array
    {
        $minutes = array_values(array_filter(array_column($rows, 'minutes'), fn ($m) => $m !== null));
        sort($minutes);
        $n = count($minutes);
        $median = $n === 0 ? null : ($n % 2 === 1 ? $minutes[intdiv($n, 2)] : intdiv($minutes[$n / 2 - 1] + $minutes[$n / 2], 2));
        $share = fn (int $limit): ?int => count($rows) === 0 ? null
            : intdiv(100 * count(array_filter($minutes, fn ($m) => $m <= $limit)) + intdiv(count($rows), 2), count($rows));

        return [
            'leads' => count($rows),
            'touched' => $n,
            'waiting' => count($rows) - $n,
            'median' => $median,
            'hour' => $share(60),
            'day' => $share(1440),
        ];
    }
}
