<?php

declare(strict_types=1);

namespace App\Modules\Crm\Services;

use App\Modules\Crm\Models\Attribution;
use App\Modules\Crm\Models\CampaignSend;
use App\Modules\Crm\Models\Conversation;
use App\Modules\Crm\Models\WebFormEntry;
use App\Modules\Crm\Models\WonDeal;
use App\Modules\Sales\Models\Lead;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * CRM বাড়তি অংশ — কোন বিক্রি কিসে এল (HubSpot / Dynamics-এর attribution-এর মতো):
 *
 * - ছোঁয়া (জেতার আগের LOOKBACK_DAYS দিনে, ওই গ্রাহকের): প্রচারণার বার্তা যা সত্যিই সারিতে গেছে (campaign:<id>),
 *   ওয়েবসাইটের ফর্ম যার লিড পরে এই গ্রাহক হলো (form:<id>), নতুন কথোপকথন (channel:<মাধ্যম>), আর লিডের উৎস (lead:<উৎস>)।
 * - ধরন: first (প্রথম ছোঁয়া ১০০%), last (শেষ ছোঁয়া ১০০%), linear (সবাই সমান)। কোনো ছোঁয়া না থাকলে "direct"।
 * - একটা চুক্তি, এক ধরন — একবারই লেখা; আবার ডাকলে আগেরটাই থাকে (ইতিহাস বদলায় না)।
 * ⛔ শাখা: গ্রাহক-ID শাখার — অন্য শাখার একই দোকানের ছোঁয়া এখানে গোনা হয় না।
 */
final class Attributions
{
    public const MODELS = ['first', 'last', 'linear'];

    public const LOOKBACK_DAYS = 90;

    public function credit(WonDeal $deal, string $model = 'linear'): int
    {
        $this->mustBe(in_array($model, self::MODELS, true), "Unknown attribution model: {$model}");
        if (Attribution::query()->where('won_deal_id', $deal->id)->where('model', $model)->exists()) {
            return 0;
        }

        $touches = $this->touches($deal);
        $total = (float) $deal->total;
        if ($touches === []) {
            $chosen = [['type' => 'none', 'id' => 0, 'source' => 'direct', 'at' => CarbonImmutable::parse((string) $deal->won_on)]];
        } else {
            $chosen = match ($model) {
                'first' => [$touches[0]],
                'last' => [$touches[count($touches) - 1]],
                'linear' => $touches,
            };
        }

        $n = count($chosen);
        $share = round(1 / $n, 4);
        DB::transaction(function () use ($deal, $model, $chosen, $n, $share, $total) {
            $given = 0.0;
            foreach (array_values($chosen) as $i => $touch) {
                // ⓘ শেষজন বাকিটুকু পান — ভাগের যোগ ঠিক চুক্তির টাকায় মেলে, পয়সা হারায় না
                $amount = $i === $n - 1 ? round($total - $given, 2) : round($total * $share, 2);
                $given += $amount;
                Attribution::query()->create([
                    'company_id' => $deal->company_id, 'won_deal_id' => $deal->id, 'model' => $model,
                    'touch_type' => $touch['type'], 'touch_id' => $touch['id'], 'source_key' => $touch['source'],
                    'touched_at' => $touch['at'], 'share' => $i === $n - 1 ? round(1 - $share * ($n - 1), 4) : $share, 'amount' => $amount,
                ]);
            }
        });

        return $n;
    }

    /** @return array<string, float> উৎস => টাকা, বেশি থেকে কম */
    public function report(int $companyId, string $model, CarbonImmutable $from, CarbonImmutable $to): array
    {
        $this->mustBe(in_array($model, self::MODELS, true), "Unknown attribution model: {$model}");
        $rows = Attribution::query()->withoutGlobalScopes()->where('crm_attributions.company_id', $companyId)->where('model', $model)
            ->join('crm_won_deals', 'crm_won_deals.id', '=', 'crm_attributions.won_deal_id')
            ->whereBetween('crm_won_deals.won_on', [$from->toDateString(), $to->toDateString()])
            ->groupBy('source_key')->selectRaw('source_key, SUM(amount) as total')->pluck('total', 'source_key')
            ->map(fn ($v) => round((float) $v, 2))->sortDesc()->all();

        return $rows;
    }

    /** @return list<array{type:string, id:int, source:string, at:CarbonImmutable}> পুরনো থেকে নতুন */
    private function touches(WonDeal $deal): array
    {
        if ($deal->customer_id === null) {
            return [];
        }
        $until = CarbonImmutable::parse((string) $deal->won_on)->endOfDay();
        $since = $until->subDays(self::LOOKBACK_DAYS)->startOfDay();
        $out = [];

        foreach (CampaignSend::query()->where('company_id', $deal->company_id)->where('customer_id', $deal->customer_id)
            ->where('status', 'queued')->whereBetween('at', [$since, $until])->get() as $send) {
            $out[] = ['type' => 'campaign', 'id' => (int) $send->id, 'source' => 'campaign:'.$send->campaign_id, 'at' => CarbonImmutable::parse($send->at)];
        }

        $leads = Lead::query()->withoutGlobalScopes()->where('company_id', $deal->company_id)->where('customer_id', $deal->customer_id)->get(['id', 'source', 'created_at']);
        foreach ($leads as $lead) {
            if ($lead->created_at !== null && $lead->created_at->between($since, $until)) {
                $out[] = ['type' => 'lead', 'id' => (int) $lead->id, 'source' => 'lead:'.$lead->source, 'at' => CarbonImmutable::parse($lead->created_at)];
            }
        }
        if ($leads->isNotEmpty()) {
            foreach (WebFormEntry::query()->withoutGlobalScopes()->whereIn('lead_id', $leads->pluck('id'))->whereIn('status', ['lead', 'duplicate'])
                ->whereBetween('at', [$since, $until])->get() as $entry) {
                $out[] = ['type' => 'form', 'id' => (int) $entry->id, 'source' => 'form:'.$entry->form_id, 'at' => CarbonImmutable::parse($entry->at)];
            }
        }

        foreach (Conversation::acrossDealers()->where('company_id', $deal->company_id)->where('customer_id', $deal->customer_id)
            ->whereBetween('created_at', [$since, $until])->get() as $conversation) {
            $out[] = ['type' => 'conversation', 'id' => (int) $conversation->id, 'source' => 'channel:'.$conversation->channel, 'at' => CarbonImmutable::parse($conversation->created_at)];
        }

        usort($out, fn ($a, $b) => [$a['at']->getTimestamp(), $a['type'], $a['id']] <=> [$b['at']->getTimestamp(), $b['type'], $b['id']]);

        return $out;
    }

    private function mustBe(bool $ok, string $message): void
    {
        if (! $ok) {
            throw new InvalidArgumentException($message);
        }
    }
}
