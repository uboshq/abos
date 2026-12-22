<?php

declare(strict_types=1);

namespace App\Modules\Commerce\Services;

use App\Core\Support\CompanyContext;
use App\Modules\Commerce\Models\Experiment;
use App\Modules\Commerce\Models\OnlineOrder;
use App\Modules\Commerce\Models\OnlineReturn;
use App\Modules\Commerce\Models\Storefront;
use App\Modules\Commerce\Support\OnlineOrderStatus;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * ⭐ D6 A/B (30 Dec 2026) — দোকানের পাতার দুই রূপ।
 *
 * ⓘ রূপ বাছা: সেশনে একটা এলোমেলো চিহ্ন (লগইনে সেশন বদলালেও থাকে) → তার ছাপ → ভাগ অনুযায়ী a বা b; একই ক্রেতা সবসময় একই রূপ।
 * ⓘ গোনা: প্রথম দেখায় একটা সারি; অর্ডার হলে সেই সারিতে অর্ডার আর টাকা (বিক্রয় আদেশের মোট)। যন্ত্র (bot) গোনা নয়।
 * ⓘ জেতা (abos-64-র পড়া, 31 Dec): রায় কেবল আগে ঠিক করা নমুনা (প্রতি দিকে `sample_size`, ডিফল্ট ৪০০) পূর্ণ হলে, বা থামানোর পরে
 *    (তখনও দুই দিকে অন্তত [[MIN_VISITORS]]); দুই-অনুপাতের z-পরীক্ষায় p < [[P_LIMIT]] — বারবার উঁকি দিয়ে মিথ্যা জয় নয়।
 * ⓘ অর্ডার আর টাকা: বাতিল অর্ডার বাদ, ফেরত মাল (হাতে পাওয়া ফেরতের বিক্রয়-ফেরত) টাকা থেকে বাদ।
 * ⛔ এক দোকানে একসাথে একটাই চলা পরীক্ষা; দাম পরীক্ষা নয়।
 */
final class Experiments
{
    public const MIN_VISITORS = 100;

    public const SAMPLE_DEFAULT = 400;

    public const P_LIMIT = 0.01;

    public function running(Storefront $shop): ?Experiment
    {
        return Experiment::query()->where('storefront_id', $shop->id)->where('status', Experiment::RUNNING)->latest('id')->first();
    }

    /**
     * ⓘ এই ক্রেতার রূপ — চলা পরীক্ষা না থাকলে null (দোকান আগের মতো)
     *
     * @return array{experiment: Experiment, variant: string, value: array{text?: string, sort?: string}}|null
     */
    public function variantFor(Request $request, Storefront $shop): ?array
    {
        $experiment = $this->running($shop);

        if ($experiment === null || ShopReports::isBot($request)) {
            return null;
        }

        $visitor = $this->visitor($request, $experiment);
        $variant = hexdec(substr(sha1($visitor.'|v'), 0, 7)) % 100 < $experiment->split_b ? 'b' : 'a';

        try {
            DB::table('commerce_experiment_hits')->insertOrIgnore([
                'company_id' => $experiment->company_id, 'experiment_id' => $experiment->id, 'visitor' => $visitor,
                'variant' => $variant, 'seen_at' => now(),
            ]);
        } catch (Throwable $e) {
            report($e);
        }

        return ['experiment' => $experiment, 'variant' => $variant, 'value' => $experiment->variant($variant)];
    }

    /** ⓘ অর্ডার হলো — এই ক্রেতার দেখা সারিতে (প্রথম অর্ডারটাই গোনা) */
    public function converted(Request $request, Storefront $shop, OnlineOrder $order): void
    {
        $experiment = $this->running($shop);

        if ($experiment === null || ! $request->session()->has($this->key($experiment))) {
            return;
        }

        DB::table('commerce_experiment_hits')->where('company_id', $experiment->company_id)->where('experiment_id', $experiment->id)->where('visitor', $this->visitor($request, $experiment))
            ->whereNull('online_order_id')
            ->update(['online_order_id' => $order->id, 'revenue' => (string) ($order->salesOrder?->total ?? '0')]);
    }

    public function start(Experiment $experiment): Experiment
    {
        return DB::transaction(function () use ($experiment) {
            $fresh = Experiment::query()->lockForUpdate()->findOrFail($experiment->id);

            if ($fresh->status !== Experiment::DRAFT) {
                throw ValidationException::withMessages(['status' => __('commerce::experiment.refuse.not_draft')]);
            }

            $busy = Experiment::query()->where('storefront_id', $fresh->storefront_id)->where('status', Experiment::RUNNING)->lockForUpdate()->exists();

            if ($busy) {
                throw ValidationException::withMessages(['status' => __('commerce::experiment.refuse.one_at_a_time')]);
            }

            $fresh->update(['status' => Experiment::RUNNING, 'started_at' => now()]);

            return $fresh;
        });
    }

    /**
     * ⛔ [[start()]]-এর মতো তালা দিয়ে নতুন পড়া সারিতে — আগে হাতের বস্তুর অবস্থা দেখত: পুরনো বস্তুতে "চলছে না" বলত, আর দুজন একসাথে
     *    থামালে দুবার লিখত (rt22b: AnABTestShowsOneVersion…)।
     */
    public function stop(Experiment $experiment): Experiment
    {
        return DB::transaction(function () use ($experiment): Experiment {
            $fresh = Experiment::query()->lockForUpdate()->findOrFail($experiment->id);

            if ($fresh->status !== Experiment::RUNNING) {
                throw ValidationException::withMessages(['status' => __('commerce::experiment.refuse.not_running')]);
            }

            $fresh->update(['status' => Experiment::STOPPED, 'stopped_at' => now()]);
            $experiment->setRawAttributes($fresh->getAttributes(), true);

            return $fresh;
        });
    }

    /**
     * @return array{a: array{visitors: int, orders: int, revenue: string, rate: float}, b: array{visitors: int, orders: int, revenue: string, rate: float}, p: ?float, winner: ?string, due: bool, sample: int}
     */
    public function results(Experiment $experiment): array
    {
        // ⓘ বাতিল অর্ডার গোনা নয়; হাতে পাওয়া ফেরতের টাকা বাদ
        $returned = DB::table('commerce_returns as r')->join('sal_returns as s', 's.id', '=', 'r.sales_return_id')->where('r.company_id', $experiment->company_id)
            ->where('r.status', OnlineReturn::RECEIVED)->groupBy('r.online_order_id')
            ->selectRaw('r.online_order_id, SUM(s.total) as back');
        $rows = DB::table('commerce_experiment_hits as h')
            ->leftJoin('commerce_orders as o', fn ($j) => $j->on('o.id', '=', 'h.online_order_id')->where('o.status', '!=', OnlineOrderStatus::CANCELLED->value))
            ->leftJoinSub($returned, 'rt', 'rt.online_order_id', '=', 'o.id')
            ->where('h.company_id', $experiment->company_id)->where('h.experiment_id', $experiment->id)
            ->selectRaw('h.variant, COUNT(*) as visitors, COUNT(o.id) as orders, COALESCE(SUM(CASE WHEN o.id IS NULL THEN 0 ELSE h.revenue - COALESCE(rt.back, 0) END), 0) as revenue')
            ->groupBy('h.variant')->get()->keyBy('variant');

        $side = function (string $v) use ($rows): array {
            $r = $rows->get($v);
            $n = (int) ($r->visitors ?? 0);
            $o = (int) ($r->orders ?? 0);

            return ['visitors' => $n, 'orders' => $o, 'revenue' => (string) ($r->revenue ?? '0'), 'rate' => $n > 0 ? round($o * 100 / $n, 2) : 0.0];
        };

        $a = $side('a');
        $b = $side('b');
        $p = $this->pValue($a['orders'], $a['visitors'], $b['orders'], $b['visitors']);
        $least = min($a['visitors'], $b['visitors']);
        $sample = max(self::MIN_VISITORS, (int) ($experiment->sample_size ?: self::SAMPLE_DEFAULT));
        $due = $least >= $sample || ($experiment->status === Experiment::STOPPED && $least >= self::MIN_VISITORS);
        $winner = $due && $p !== null && $p < self::P_LIMIT ? ($b['rate'] > $a['rate'] ? 'b' : 'a') : null;

        return ['a' => $a, 'b' => $b, 'p' => $p, 'winner' => $winner, 'due' => $due, 'sample' => $sample];
    }

    /** ⓘ দুই-অনুপাতের z-পরীক্ষা, দুই দিকে — ভাগ না হলে null */
    public function pValue(int $o1, int $n1, int $o2, int $n2): ?float
    {
        if ($n1 <= 0 || $n2 <= 0) {
            return null;
        }

        $pool = ($o1 + $o2) / ($n1 + $n2);
        $se = sqrt($pool * (1 - $pool) * (1 / $n1 + 1 / $n2));

        if ($se <= 0.0) {
            return null;
        }

        $z = abs(($o2 / $n2 - $o1 / $n1) / $se);

        return round(2 * (1 - $this->phi($z)), 6);
    }

    /** ⓘ মানক স্বাভাবিক বণ্টন — erf-এর Abramowitz–Stegun 7.1.26 */
    private function phi(float $z): float
    {
        $x = $z / M_SQRT2;
        $t = 1 / (1 + 0.3275911 * $x);
        $erf = 1 - ((((1.061405429 * $t - 1.453152027) * $t + 1.421413741) * $t - 0.284496736) * $t + 0.254829592) * $t * exp(-$x * $x);

        return 0.5 * (1 + $erf);
    }

    private function key(Experiment $experiment): string
    {
        return 'commerce.ab.'.$experiment->id;
    }

    private function visitor(Request $request, Experiment $experiment): string
    {
        $key = $this->key($experiment);
        $token = $request->session()->get($key);

        if (! is_string($token) || strlen($token) !== 32) {
            $token = Str::random(32);
            $request->session()->put($key, $token);
        }

        return sha1($token.'|'.$experiment->id.'|'.CompanyContext::id());
    }
}
