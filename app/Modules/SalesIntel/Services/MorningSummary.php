<?php

declare(strict_types=1);

namespace App\Modules\SalesIntel\Services;

use App\Core\Support\Money;
use App\Modules\SalesIntel\Models\Entry;
use App\Modules\SalesIntel\Models\TeamMember;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;

/**
 * ⭐ রোজ সকালের সারাংশ — পরিকল্পনার গ-১০ (নমুনা v6: "রোজ সকালে ইমেইলে সারাংশ", NSM-এর প্যাকেজ; মালিক, ৭ ডিসেম্বর ২০২৬)।
 *
 * ⓘ যাঁর জন্য, তাঁর চোখে: রিপোর্টের শিকলে তাঁর নিচের SR-দের ([[TodayBoard::srsUnder()]]); শিকলের মাথায় NSM বা উপরে হলে সব।
 * ⓘ "গতকাল পাঠানো" = খসড়া আর বাতিল ছাড়া সব (অপেক্ষায়ও) — সকালে মানুষ জানতে চান কী এসেছে; "এ মাসে" = কেবল অনুমোদিত
 *   (ড্যাশবোর্ডের একই নিয়ম, [[SalesIntelBoard::monthTotals()]]); আদায় মাসে গোনা হয় কেবল ব্যাংকে মিললে।
 * ⛔ ধরনগুলো কখনো একসাথে যোগ হয় না।
 */
final class MorningSummary
{
    public function __construct(private readonly TodayBoard $board) {}

    /**
     * @return array{day: string, sent: array<string, string>, month_secondary: string, waiting: int, waiting_amount: string,
     *               srs: int, reported: int, missing: list<string>}
     */
    public function for(TeamMember $member, Carbon $day): array
    {
        // ⛔ সবটা কেবল শিকলের মাথায় আর NSM বা উপরে — উপরে কাউকে বসানো হয়নি এমন AM সারা দেশ দেখেন না, নিজের SR-দেরই
        $top = $member->reports_to_id === null && (TeamMember::RANKS[$member->position] ?? 0) >= TeamMember::RANKS['nsm'];
        $srIds = $top ? null : $this->board->srsUnder($member);
        $mine = fn (Builder $q): Builder => $srIds === null ? $q : $q->whereIn('sr_member_id', $srIds === [] ? [0] : $srIds);

        $sent = $mine(Entry::query())->whereDate('entry_date', $day->toDateString())->whereNotIn('status', ['draft', 'rejected'])
            ->selectRaw('kind, COALESCE(SUM(net_amount), 0) as total')->groupBy('kind')->pluck('total', 'kind');
        $out = [];
        foreach (Entry::KINDS as $kind) {
            $out[$kind] = Money::round(bcadd((string) ($sent[$kind] ?? '0'), '0', Money::SCALE));
        }

        $month = (string) $mine(Entry::query())->where('status', 'approved')->where('kind', 'secondary')
            ->whereBetween('entry_date', [$day->copy()->startOfMonth()->toDateString(), $day->toDateString()])->sum('net_amount');
        $waiting = $mine(Entry::query())->where('status', 'submitted');

        $srs = TeamMember::query()->where('position', 'sr')->where('is_active', true)
            ->when($srIds !== null, fn ($q) => $q->whereIn('id', $srIds === [] ? [0] : $srIds))->orderBy('name')->get(['id', 'name']);
        $reported = Entry::query()->where('kind', 'secondary')->whereDate('entry_date', $day->toDateString())
            ->whereNotIn('status', ['draft', 'rejected'])->whereIn('sr_member_id', $srs->pluck('id'))->distinct()->pluck('sr_member_id')->all();

        return [
            'day' => $day->toDateString(),
            'sent' => $out,
            'month_secondary' => Money::round(bcadd($month, '0', Money::SCALE)),
            'waiting' => (clone $waiting)->count(),
            'waiting_amount' => Money::round(bcadd((string) (clone $waiting)->sum('net_amount'), '0', Money::SCALE)),
            'srs' => $srs->count(),
            'reported' => count($reported),
            'missing' => $srs->whereNotIn('id', $reported)->pluck('name')->values()->all(),
        ];
    }
}
