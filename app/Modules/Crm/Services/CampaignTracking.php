<?php

declare(strict_types=1);

namespace App\Modules\Crm\Services;

use App\Modules\Crm\Models\Campaign;
use App\Modules\Crm\Models\CampaignClick;
use App\Modules\Crm\Models\CampaignSend;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * মেইল-প্রচারণার খোলা আর ক্লিক (CRM ফাঁক-তালিকা; HubSpot/Mailchimp-এর মতো)।
 *
 * ⭐ প্রতিটা মেইলের নিজের চাবি; মেইলে একটা ১×১ ছবি (খোলা) আর প্রতিটা লিংক ঘুরপথে (ক্লিক) — দেখানো লেখা আসল ঠিকানাই।
 * ⭐ ঘুরপথ কেবল প্রচারণার নিজের লেখার লিংকে যায় (লিংকের ক্রমিক নম্বর ধরে) — বাইরের কেউ অন্য ঠিকানায় পাঠাতে পারে না (open redirect নয়)।
 * ⓘ ক্লিক মানে খোলাও (ছবি আটকানো থাকলেও)। গোনা হয় সরাসরি সারিতে (audit-এর সারি নয় — প্রতি খোলায় খাতা ভরত)।
 * ⓘ IP বা ব্রাউজার রাখা হয় না। প্রচারণায় মাপা বন্ধ (`track` = না) থাকলে মেইলে কোনো ছবি বা ঘুরপথ যায় না।
 */
final class CampaignTracking
{
    /** @return list<string> লেখার http(s) লিংক, যে ক্রমে আছে (শেষের দাঁড়ি-কমা বাদ) */
    public static function links(string $text): array
    {
        preg_match_all('#https?://[^\s<>"\']+#u', $text, $m);

        return array_values(array_map(fn (string $u) => rtrim($u, '.,;:!?)]'), $m[0]));
    }

    /** @return array{open: string, links: array<string, string>} মেইলের জন্য: খোলার ছবির ঠিকানা আর আসল লিংক → ঘুরপথ */
    public function forMail(string $token, string $body): array
    {
        $map = [];
        foreach (self::links($body) as $n => $url) {
            $map[$url] ??= route('crm.track.click', [$token, $n]);
        }

        return ['open' => route('crm.track.open', $token), 'links' => $map];
    }

    public function opened(string $token, ?CarbonImmutable $now = null): void
    {
        $now ??= CarbonImmutable::now();
        $row = fn () => CampaignSend::query()->withoutGlobalScopes()->where('track_token', $token);
        $hit = DB::transaction(function () use ($row, $now) {
            $hit = $row()->increment('open_count');
            $row()->whereNull('opened_at')->update(['opened_at' => $now]);

            return $hit;
        });

        // ⭐ প্রচারণার চাবি নয় — রেকর্ড থেকে পাঠানো ১:১ মেইলের হতে পারে (একই দুই ঠিকানা; দ্বিতীয় ফাঁক ৪, [[SalesEmails]])
        if ($hit === 0) {
            app(SalesEmails::class)->opened($token, $now);
        }
    }

    /** @return string|null আসল ঠিকানা; চাবি বা নম্বর না মিললে null */
    public function clicked(string $token, int $linkNo, ?CarbonImmutable $now = null): ?string
    {
        $now ??= CarbonImmutable::now();
        $send = CampaignSend::query()->withoutGlobalScopes()->where('track_token', $token)->first();
        if ($send === null) {
            return app(SalesEmails::class)->clicked($token, $linkNo, $now);
        }
        $campaign = Campaign::query()->withoutGlobalScopes()->find($send->campaign_id);
        if ($campaign === null) {
            return null;
        }
        $url = self::links($send->variant === 'b' ? (string) $campaign->body_b : (string) $campaign->body)[$linkNo] ?? null;
        if ($url === null) {
            return null;
        }
        DB::transaction(function () use ($send, $linkNo, $url, $now) {
            CampaignClick::query()->create(['company_id' => $send->company_id, 'campaign_id' => $send->campaign_id, 'send_id' => $send->id,
                'link_no' => $linkNo, 'url' => mb_substr($url, 0, 2000), 'at' => $now]);
            $row = fn () => CampaignSend::query()->withoutGlobalScopes()->whereKey($send->id);
            $row()->increment('click_count');
            $row()->whereNull('clicked_at')->update(['clicked_at' => $now]);
            $row()->whereNull('opened_at')->update(['opened_at' => $now]);
        });

        return $url;
    }

    /**
     * @return array{sent:int, opened:int, clicked:int, open_pct:?float, click_pct:?float,
     *               by_variant: array<string, array{sent:int, opened:int, clicked:int}>, by_link: list<array{url:string, clicks:int, people:int}>}
     */
    public function stats(Campaign $campaign): array
    {
        $rows = CampaignSend::query()->where('campaign_id', $campaign->id)->where('status', 'sent')->whereNotNull('track_token')
            ->get(['id', 'variant', 'opened_at', 'clicked_at']);
        $pct = fn (int $n, int $of) => $of === 0 ? null : round($n * 100 / $of, 1);
        $variants = [];
        foreach ($rows->groupBy('variant') as $v => $group) {
            $variants[(string) $v] = ['sent' => $group->count(), 'opened' => $group->whereNotNull('opened_at')->count(), 'clicked' => $group->whereNotNull('clicked_at')->count()];
        }
        $byLink = CampaignClick::query()->where('campaign_id', $campaign->id)
            ->selectRaw('url, count(*) as clicks, count(distinct send_id) as people')->groupBy('url')->orderByDesc('clicks')->limit(20)->get()
            ->map(fn ($r) => ['url' => (string) $r->url, 'clicks' => (int) $r->clicks, 'people' => (int) $r->people])->all();
        $opened = $rows->whereNotNull('opened_at')->count();
        $clicked = $rows->whereNotNull('clicked_at')->count();

        return ['sent' => $rows->count(), 'opened' => $opened, 'clicked' => $clicked,
            'open_pct' => $pct($opened, $rows->count()), 'click_pct' => $pct($clicked, $rows->count()),
            'by_variant' => $variants, 'by_link' => $byLink];
    }
}
