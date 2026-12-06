<?php

declare(strict_types=1);

namespace App\Modules\SalesIntel\Services;

use App\Core\Support\CompanyContext;
use App\Modules\SalesIntel\Models\Distributor;
use App\Modules\SalesIntel\Models\GeoUnit;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * ডিস্ট্রিবিউটরের খাতা — নমুনা v4-এর পর্দা ১৫ "ডিস্ট্রিবিউটর সারাংশ" (মালিক "ok", ৫ ডিসেম্বর ২০২৬)।
 *
 * প্রতিটা ডিস্ট্রিবিউটরের এক সময়কাল (মাস বা বছর), কেবল অনুমোদিত এন্ট্রি থেকে; পাঁচ ধরন আলাদা কলামে, কখনো একসাথে যোগ হয় না:
 *  · শুরুর বকেয়া = মাস্টারের শুরুর বকেয়া + সময়কালের আগের সব লিফটিং − সময়কালের আগের সব ব্যাংকে মেলা আদায়
 *  · বকেয়া এখন   = শুরুর বকেয়া + এই সময়ের লিফটিং − এই সময়ের ব্যাংকে মেলা আদায়   (পরিকল্পনা §৪.৪, নমুনার ⓘ)
 *  · আদায় কেবল ব্যাংকে মিললে ([[SalesIntelReports::sumOf()]]-এর একই নিয়ম); না-মেলা দাবি আলাদা — "অপেক্ষায়", বকেয়ায় গোনা নয়।
 *  · লক্ষ্য অর্জন = এই সময়ের লিফটিং ÷ এই সময়ের মাসগুলোর লিফটিং-লক্ষ্য (অনুমোদিত সংস্করণ, [[TargetPlans::approved()]])।
 *
 * ⓘ সব অঙ্ক SQL-এর DECIMAL-এ — যোগ-বিয়োগে গোলের ভুল নেই; সাজানো আর গোটা তালিকার মোট একই প্রশ্ন থেকে।
 */
final class DistributorBook
{
    /** ⓘ ঘরগুলোর নাম — তালিকা, মোট আর পরীক্ষা একই নামে পড়ে */
    public const FIGURES = ['opening', 'primary_total', 'secondary_total', 'delivery_total', 'return_total', 'collected', 'pending', 'due'];

    public function __construct(private readonly TargetPlans $plans) {}

    /**
     * @return Builder<Distributor> প্রতিটা সারিতে FIGURES-এর ঘরগুলো আর `target`
     */
    public function query(Carbon $from, Carbon $to): Builder
    {
        $company = CompanyContext::id();
        $f = $from->toDateString();
        $t = $to->toDateString();

        $in = "e.entry_date BETWEEN '{$f}' AND '{$t}'";
        $before = "e.entry_date < '{$f}'";
        $ok = "e.status = 'approved'";
        $sum = fn (string $when) => "COALESCE(SUM(CASE WHEN {$when} THEN e.net_amount END), 0)";

        $agg = DB::table('si_entries as e')
            ->where('e.company_id', $company)->whereNull('e.deleted_at')->where('e.entry_date', '<=', $t)
            ->groupBy('e.distributor_id')
            ->select('e.distributor_id')
            ->selectRaw($sum("{$ok} AND e.kind = 'primary' AND {$before}").' as primary_before')
            ->selectRaw($sum("{$ok} AND e.kind = 'collection' AND e.match_status = 'matched' AND {$before}").' as collected_before')
            ->selectRaw($sum("{$ok} AND e.kind = 'primary' AND {$in}").' as primary_total')
            ->selectRaw($sum("{$ok} AND e.kind = 'secondary' AND {$in}").' as secondary_total')
            ->selectRaw($sum("{$ok} AND e.kind = 'delivery' AND {$in}").' as delivery_total')
            ->selectRaw($sum("{$ok} AND e.kind = 'return' AND {$in}").' as return_total')
            ->selectRaw($sum("{$ok} AND e.kind = 'collection' AND e.match_status IN ('matched', 'claimed') AND {$in}").' as collected')
            // ⓘ মেলানোর অপেক্ষায় — জমা বা অনুমোদিত, বাতিল নয়; বকেয়ায় নয়, কেবল দেখানো
            ->selectRaw($sum("e.status IN ('submitted', 'approved') AND e.kind = 'collection' AND e.match_status = 'claimed' AND {$in}").' as pending');

        $targets = DB::table('si_target_lines as tl')
            ->where('tl.company_id', $company)->where('tl.kind', 'lifting')->whereNotNull('tl.distributor_id')
            ->where(function ($w) use ($from, $to) {
                foreach ($this->months($from, $to) as $year => $months) {
                    $plan = $this->plans->approved($year);
                    $w->orWhere(fn ($p) => $p->where('tl.plan_id', $plan->id ?? 0)->whereIn('tl.month', $months));
                }
            })
            ->groupBy('tl.distributor_id')
            ->select('tl.distributor_id')->selectRaw('SUM(tl.amount) as target');

        $a = fn (string $col) => "COALESCE(agg.{$col}, 0)";
        $opening = "(si_distributors.opening_due + {$a('primary_before')} - {$a('collected_before')})";

        return Distributor::query()
            ->leftJoinSub($agg, 'agg', 'agg.distributor_id', '=', 'si_distributors.id')
            ->leftJoinSub($targets, 'tg', 'tg.distributor_id', '=', 'si_distributors.id')
            ->select('si_distributors.*')
            ->selectRaw("{$opening} as opening")
            ->selectRaw("{$a('primary_total')} as primary_total")
            ->selectRaw("{$a('secondary_total')} as secondary_total")
            ->selectRaw("{$a('delivery_total')} as delivery_total")
            ->selectRaw("{$a('return_total')} as return_total")
            ->selectRaw("{$a('collected')} as collected")
            ->selectRaw("{$a('pending')} as pending")
            ->selectRaw("({$opening} + {$a('primary_total')} - {$a('collected')}) as due")
            ->selectRaw('tg.target as target');
    }

    /**
     * গোটা ছাঁকা তালিকার মোট — পাতার নয়।
     *
     * @param  Builder<Distributor>  $query
     * @return array<string, string>
     */
    public function totals(Builder $query): array
    {
        $row = DB::query()->fromSub((clone $query)->reorder()->toBase(), 'b')
            ->selectRaw(implode(', ', array_map(fn ($c) => "COALESCE(SUM(b.{$c}), 0) as {$c}", self::FIGURES)))
            ->first();

        $out = [];
        foreach (self::FIGURES as $c) {
            $out[$c] = (string) ($row->{$c} ?? '0');
        }

        return $out;
    }

    /**
     * এলাকার গাছের প্রতিটা ঘরের নিচের সব টেরিটরি (নিজে টেরিটরি হলে নিজেই) — এলাকার ছাঁকনির জন্য।
     *
     * @return array<int, list<int>>
     */
    public static function territoriesUnder(): array
    {
        $units = GeoUnit::query()->get(['id', 'parent_id', 'level']);
        $children = [];
        foreach ($units as $u) {
            $children[(int) $u->parent_id][] = (int) $u->id;
        }

        $out = [];
        foreach ($units as $u) {
            $stack = [(int) $u->id];
            $found = [];
            while ($stack !== []) {
                $id = array_pop($stack);
                $found[] = $id;
                foreach ($children[$id] ?? [] as $c) {
                    $stack[] = $c;
                }
            }
            $out[(int) $u->id] = $found;
        }

        return $out;
    }

    /**
     * সময়কালের বছর → মাসগুলো।
     *
     * @return array<int, list<int>>
     */
    private function months(Carbon $from, Carbon $to): array
    {
        $out = [];
        for ($m = $from->copy()->startOfMonth(); $m->lte($to); $m->addMonth()) {
            $out[$m->year][] = $m->month;
        }

        return $out;
    }
}
