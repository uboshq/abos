<?php

declare(strict_types=1);

namespace App\Modules\Crm\Services;

use App\Core\Support\CompanyContext;
use App\Modules\Crm\Models\ChatWidget;
use App\Modules\Crm\Models\Conversation;
use App\Modules\Crm\Models\SiteView;
use App\Modules\Crm\Models\SiteVisitor;
use App\Modules\Crm\Support\ModulesOn;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * ⭐ CRM তৃতীয় ফাঁক ১৮ — ওয়েবসাইটের পাতা-দেখা, কেবল দর্শকের সম্মতিতে, উইজেটের শাখা ধরে (`public/crm-track.js`)।
 *
 * ⛔ CO-র নিয়ম: "সম্মতি না থাকলে স্ক্রিপ্ট কিছুই পাঠাবে না, শাখা ধরে।" — স্ক্রিপ্ট সম্মতির আগে কিছু পাঠায় না, আর সার্ভারও
 *   `consent` ছাড়া আসা কিছু রাখে না (দ্বিতীয় দেয়াল)। সম্মতি উইজেটের — মানে সেই শাখার — জন্য, আর কারও নয়।
 * ⛔ উইজেট চালু, পাতা-দেখা চালু (নিজে থেকে বন্ধ), কোম্পানি-শাখা-CRM চালু ([[ModulesOn::guestDoorOpen()]]), আর Origin উইজেটের
 *   সাইটগুলোর একটা — নইলে চুপচাপ কিছু না। দর্শকের চাবি কেবল sha256; পাতার কেবল path, query নয়।
 * ⓘ সীমা: এক দর্শকের ঘণ্টায় MOST_PER_VISITOR পাতা; উইজেট ধরে ঘণ্টার সীমা চ্যাটের সীমার দশগুণ — উইজেটের সারিতে তালা দিয়ে গোনা।
 */
final class SiteTracker
{
    public const MOST_PER_VISITOR = 120;

    public const KEEP_DAYS = 180;

    private const KEY = '/^[A-Za-z0-9]{32,64}$/';

    /**
     * একটা পাতা-দেখা — রাখা হলে true; সম্মতি নেই, সাইট মেলে না বা সীমা পেরোলে false (দর্শককে কিছু বলা হয় না)।
     *
     * @param  array{key?: mixed, consent?: mixed, path?: mixed, title?: mixed, referrer?: mixed}  $in
     */
    public function beat(string $token, ?string $origin, array $in, ?CarbonImmutable $now = null): bool
    {
        $now ??= CarbonImmutable::now();
        $widget = $this->widget($token, $origin);
        $key = is_string($in['key'] ?? null) ? $in['key'] : '';
        if ($widget === null || preg_match(self::KEY, $key) !== 1 || ($in['consent'] ?? null) !== true) {
            return false;
        }
        $path = $this->path($in['path'] ?? null);
        if ($path === null) {
            return false;
        }

        return CompanyContext::forCompany((int) $widget->company_id, fn () => DB::transaction(function () use ($widget, $key, $path, $in, $now): bool {
            ChatWidget::query()->withoutGlobalScopes()->whereKey($widget->id)->lockForUpdate()->first();
            $hour = $now->subHour();
            if (SiteView::query()->withoutGlobalScopes()->join('crm_site_visitors as v', 'v.id', '=', 'crm_site_views.visitor_id')
                ->where('v.widget_id', $widget->id)->where('crm_site_views.at', '>=', $hour)->count() >= 10 * (int) $widget->hourly_cap) {
                return false;
            }

            $hash = hash('sha256', $key);
            $visitor = SiteVisitor::query()->withoutGlobalScopes()->where('widget_id', $widget->id)->where('key_hash', $hash)->first()
                ?? SiteVisitor::query()->create([
                    'company_id' => $widget->company_id, 'branch_id' => $widget->branch_id, 'widget_id' => $widget->id, 'key_hash' => $hash,
                    'consented_at' => $now, 'consent_text' => Str::limit($this->consentText($widget), 300, ''),
                    'first_seen_at' => $now, 'last_seen_at' => $now, 'views' => 0,
                ]);
            if (SiteView::query()->withoutGlobalScopes()->where('visitor_id', $visitor->id)->where('at', '>=', $hour)->count() >= self::MOST_PER_VISITOR) {
                return false;
            }

            SiteView::query()->create([
                'company_id' => $widget->company_id, 'branch_id' => $widget->branch_id, 'visitor_id' => $visitor->id, 'path' => $path,
                'title' => $this->text($in['title'] ?? null, 200), 'referrer' => $this->referrer($in['referrer'] ?? null), 'at' => $now,
            ]);
            $visitor->forceFill([
                'last_seen_at' => $now, 'views' => (int) $visitor->views + 1,
                /* ⓘ একই চাবিতে চ্যাট হলে কথোপকথনটা জোড়া — দর্শক কী দেখছিলেন, এজেন্ট জানেন */
                'conversation_id' => $visitor->conversation_id ?? Conversation::acrossDealers()->withoutGlobalScopes()
                    ->where('company_id', $widget->company_id)->where('channel', 'chat')
                    ->where('address', LiveChat::ADDRESS_PREFIX.$widget->id.':'.$key)->value('id'),
            ])->save();

            return true;
        }));
    }

    /** দর্শক "ভুলে যাও" বললেন — তাঁর সব পাতা-দেখা আর সম্মতির সারি মোছা */
    public function forget(string $token, ?string $origin, mixed $key): bool
    {
        $widget = $this->widget($token, $origin);
        if ($widget === null || ! is_string($key) || preg_match(self::KEY, $key) !== 1) {
            return false;
        }

        return CompanyContext::forCompany((int) $widget->company_id, fn () => DB::transaction(function () use ($widget, $key): bool {
            $visitor = SiteVisitor::query()->withoutGlobalScopes()->where('widget_id', $widget->id)->where('key_hash', hash('sha256', $key))->lockForUpdate()->first();
            if ($visitor === null) {
                return false;
            }
            SiteView::query()->withoutGlobalScopes()->where('visitor_id', $visitor->id)->get()->each->delete();
            $visitor->delete();

            return true;
        }));
    }

    /** রাতের কাজ — KEEP_DAYS-এর পুরনো পাতা-দেখা মোছা; ফেরত: কয়টা */
    public function expire(int $companyId, CarbonImmutable $now): int
    {
        $old = SiteView::query()->withoutGlobalScopes()->where('company_id', $companyId)->where('at', '<', $now->subDays(self::KEEP_DAYS))->limit(5000)->get();
        $old->each->delete();

        return $old->count();
    }

    public function consentText(ChatWidget $widget): string
    {
        return filled($widget->track_consent_text) ? (string) $widget->track_consent_text : __('crm::visits.default_consent');
    }

    /** উইজেট — চালু, পাতা-দেখা চালু, দরজা খোলা আর Origin তার সাইটগুলোর একটা */
    public function widget(string $token, ?string $origin): ?ChatWidget
    {
        $widget = ChatWidget::query()->withoutGlobalScopes()->where('token', $token)->first();
        if ($widget === null || ! $widget->is_active || ! $widget->track_on || $origin === null
            || ! in_array(rtrim($origin, '/'), $widget->originList(), true)) {
            return null;
        }
        $open = CompanyContext::forCompany((int) $widget->company_id, function () use ($widget): bool {
            CompanyContext::set((int) $widget->company_id, (int) $widget->branch_id);

            return app(ModulesOn::class)->guestDoorOpen();
        });

        return $open ? $widget : null;
    }

    /** কেবল path — "/" দিয়ে শুরু, query আর # বাদ */
    private function path(mixed $raw): ?string
    {
        if (! is_string($raw) || ! str_starts_with($raw, '/')) {
            return null;
        }
        $path = (string) strtok($raw, '?#');

        return Str::limit($path, 500, '');
    }

    /** কোন সাইট থেকে এলেন — কেবল origin (path বা query নয়) */
    private function referrer(mixed $raw): ?string
    {
        if (! is_string($raw) || $raw === '') {
            return null;
        }
        $parts = parse_url($raw);
        if (! is_array($parts) || ! isset($parts['scheme'], $parts['host']) || ! in_array($parts['scheme'], ['http', 'https'], true)) {
            return null;
        }

        return Str::limit($parts['scheme'].'://'.$parts['host'], 300, '');
    }

    private function text(mixed $raw, int $max): ?string
    {
        return is_string($raw) && trim($raw) !== '' ? Str::limit(trim(strip_tags($raw)), $max, '') : null;
    }
}
