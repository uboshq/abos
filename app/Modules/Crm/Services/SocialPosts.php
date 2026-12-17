<?php

declare(strict_types=1);

namespace App\Modules\Crm\Services;

use App\Core\Engines\Approval\ApprovalEngine;
use App\Core\Support\CompanyContext;
use App\Models\Approval;
use App\Models\NotificationChannel;
use App\Modules\Crm\Models\SocialPost;
use Carbon\CarbonImmutable;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use InvalidArgumentException;
use Throwable;

/**
 * ⭐ কোম্পানির ফেসবুক পেজে পোস্ট (CRM ফাঁক-তালিকা, ১৮ ডিসেম্বর ২০২৬) — লেখা → সই (চালু থাকলে) → সময় এলে ঘড়ি পোস্ট করে।
 *
 * ⓘ এক ইঞ্জিন: Meta Graph-এ ডাকার ধাঁচ [[WhatsAppCloud]]-এর মতোই — একই ঠিকানা আর সংস্করণ, টোকেন কেবল
 *   Authorization হেডারে; পেজের আইডি আর টোকেন notification_channels-এর সারিতে এনক্রিপ্ট করা (চ্যানেল 'fb_page')।
 * ⛔ টোকেন কখনো ঠিকানায়, লগে, ভুলের লেখায় বা পর্দায় নয়। সেটিং বন্ধ থাকলে কিছুই যায় না — পোস্ট অনুমোদিত হয়ে অপেক্ষা করে।
 * ⛔ পোস্ট একবারই যায়: ঘড়ি আগে সারিটা 'publishing'-এ তালা দেয়, তারপর ডাকে।
 */
final class SocialPosts
{
    public const MODULE = 'crm';

    public const ACTION = 'social_post';

    public const CHANNEL = 'fb_page';

    private const BASE = 'https://graph.facebook.com';

    private const VERSION = 'v21.0';

    /** ⓘ Meta-র ভুলে তিনবার চেষ্টা, তারপর "ব্যর্থ" — মানুষ দেখে আবার পাঠাবে */
    public const MAX_TRIES = 3;

    public function __construct(private readonly ApprovalEngine $approvals) {}

    public function settings(int $companyId): ?NotificationChannel
    {
        return NotificationChannel::query()->withoutGlobalScopes()
            ->where('company_id', $companyId)->where('channel', self::CHANNEL)->first();
    }

    /** চালু + পেজ আইডি + টোকেন + শেষ যাচাই ঠিক ছিল */
    public function ready(int $companyId): bool
    {
        $c = $this->settings($companyId);

        return $c !== null && (bool) $c->enabled && $c->secret('page_id') !== null
            && $c->secret('token') !== null && $c->last_check_ok === true;
    }

    /** ⓘ টোকেন ফাঁকা রাখলে আগেরটাই থাকে; পেজ বা টোকেন বদলালে আবার যাচাই লাগবে */
    public function saveSettings(int $companyId, bool $enabled, string $pageId, ?string $token): NotificationChannel
    {
        $pageId = trim($pageId);
        $this->mustBe($pageId === '' || preg_match('/^\d{5,30}$/', $pageId) === 1, 'The page id is digits only.');
        $c = $this->settings($companyId) ?? new NotificationChannel(['company_id' => $companyId, 'channel' => self::CHANNEL, 'provider' => 'meta_graph']);
        $old = $c->credentials ?? [];
        $new = ['page_id' => $pageId, 'token' => ($token !== null && trim($token) !== '') ? trim($token) : ($old['token'] ?? null)];
        $changed = ($old['page_id'] ?? null) !== $new['page_id'] || ($old['token'] ?? null) !== $new['token'];
        $c->forceFill(['company_id' => $companyId, 'channel' => self::CHANNEL, 'provider' => 'meta_graph',
            'enabled' => $enabled, 'credentials' => $new]);

        if ($changed) {
            $c->last_check_ok = null;
            $c->last_checked_at = null;
            $c->last_error = null;
        }
        $c->save();

        return $c;
    }

    /** পেজটা টোকেনে খোলে কি না — GET /{page-id}?fields=id,name */
    public function check(int $companyId, ?CarbonImmutable $now = null): bool
    {
        $c = $this->settings($companyId);
        $this->mustBe($c !== null && $c->secret('page_id') !== null && $c->secret('token') !== null, 'Give the page id and its token first.');
        [$ok, $body, $error] = $this->call($c, 'get', '/'.$c->secret('page_id'), ['fields' => 'id,name']);
        $ok = $ok && (string) ($body['id'] ?? '') === (string) $c->secret('page_id');
        $c->forceFill(['last_checked_at' => $now ?? CarbonImmutable::now(), 'last_check_ok' => $ok,
            'last_error' => $ok ? null : ($error ?? 'The page did not answer with its own id.'),
            'sender_id' => $ok ? mb_substr((string) ($body['name'] ?? ''), 0, 60) : $c->sender_id])->save();

        return $ok;
    }

    /** @param array{message?: string, link?: string|null, publish_at?: string|null} $data */
    public function create(int $companyId, int $branchId, array $data, int $by): SocialPost
    {
        $message = trim((string) ($data['message'] ?? ''));
        $link = trim((string) ($data['link'] ?? ''));
        $this->mustBe($message !== '' && mb_strlen($message) <= 5000, 'A post needs words (at most 5000).');
        $this->mustBe($link === '' || (filter_var($link, FILTER_VALIDATE_URL) !== false && preg_match('#^https?://#i', $link) === 1), 'The link must start with http:// or https://.');

        return SocialPost::query()->create(['company_id' => $companyId, 'branch_id' => $branchId, 'network' => 'facebook',
            'message' => $message, 'link' => $link !== '' ? $link : null,
            'publish_at' => ! empty($data['publish_at']) ? CarbonImmutable::parse((string) $data['publish_at']) : null,
            'status' => 'draft', 'created_by' => $by > 0 ? $by : null]);
    }

    public function submit(SocialPost $post, ?int $by = null, ?CarbonImmutable $now = null): SocialPost
    {
        $this->mustBe($post->status === 'draft', 'Only a draft is sent for approval.');
        $post->status = 'waiting';
        $post->save();

        $approval = $this->approvals->request(
            document: $post,
            module: self::MODULE,
            action: self::ACTION,
            amount: null,
            reason: $post->drillDocumentNo().' · '.mb_substr((string) $post->message, 0, 80),
            userId: $by,
        );

        /* ⓘ সইয়ের ছক বন্ধ — জমা দেওয়াই অনুমোদন */
        if ($approval === null) {
            return $this->approve($post, (int) ($by ?? $post->created_by ?? 0), $now);
        }

        return $post;
    }

    /** ⭐ শেষ সই পড়লে অনুমোদিত, "না" হলে খসড়ায় ([[PostTheSignedSocialPost]]) */
    public function applySigned(Approval $approval, ?int $signer = null): void
    {
        DB::transaction(function () use ($approval, $signer): void {
            $post = SocialPost::query()->withoutGlobalScopes()->where('company_id', $approval->company_id)
                ->whereKey($approval->approvable_id)->lockForUpdate()->first();

            if ($post === null || $post->status !== 'waiting') {
                return;
            }

            if ($approval->status === Approval::APPROVED) {
                $this->approve($post, (int) ($signer ?? $approval->requested_by ?? 0));
            } elseif ($approval->status === Approval::REJECTED) {
                $post->status = 'draft';
                $post->save();
            }
        });
    }

    public function approve(SocialPost $post, int $by, ?CarbonImmutable $now = null): SocialPost
    {
        $this->mustBe($post->status === 'waiting', 'Only a post waiting for approval is approved.');
        $post->forceFill(['status' => 'approved', 'approved_by' => $by > 0 ? $by : null, 'approved_at' => $now ?? CarbonImmutable::now()])->save();

        return $post;
    }

    /** খসড়া, অনুমোদিত বা ব্যর্থ পোস্ট বাতিল — পেজে চলে যাওয়া পোস্ট এখান থেকে মোছে না */
    public function cancel(SocialPost $post): SocialPost
    {
        $this->mustBe(in_array($post->status, ['draft', 'approved', 'failed'], true), 'This post can no longer be cancelled here.');
        $post->forceFill(['status' => 'cancelled'])->save();

        return $post;
    }

    /** ব্যর্থ পোস্ট আবার পাঠানোর সারিতে — অনুমোদন একবারই যথেষ্ট, লেখা বদলায়নি */
    public function retry(SocialPost $post): SocialPost
    {
        $this->mustBe($post->status === 'failed', 'Only a failed post is tried again.');
        $post->forceFill(['status' => 'approved', 'tries' => 0, 'error' => null])->save();

        return $post;
    }

    /** ⭐ ঘড়ি (পাঁচ মিনিট): সময় এসেছে এমন অনুমোদিত পোস্ট পেজে — POST /{page-id}/feed */
    public function publishDue(int $companyId, ?CarbonImmutable $now = null): int
    {
        $now ??= CarbonImmutable::now();

        if (! $this->ready($companyId)) {
            return 0;
        }

        $c = $this->settings($companyId);
        $done = 0;
        $due = SocialPost::query()->withoutGlobalScopes()->where('company_id', $companyId)->where('status', 'approved')
            ->where(fn ($q) => $q->whereNull('publish_at')->orWhere('publish_at', '<=', $now))
            ->orderBy('id')->limit(20)->pluck('id');

        foreach ($due as $id) {
            /* ⛔ একবারই — অন্য ঘড়ি একই সারি ধরলে এখানে ০ সারি বদলায় */
            $took = SocialPost::query()->withoutGlobalScopes()->whereKey($id)->where('status', 'approved')
                ->update(['status' => 'publishing', 'updated_at' => $now]);

            if ($took !== 1) {
                continue;
            }

            $post = SocialPost::query()->withoutGlobalScopes()->findOrFail($id);
            $data = ['message' => (string) $post->message] + ($post->link ? ['link' => (string) $post->link] : []);
            [$ok, $body, $error] = $this->call($c, 'post', '/'.$c->secret('page_id').'/feed', $data);
            $tries = (int) $post->tries + 1;

            if ($ok && ! empty($body['id'])) {
                $post->forceFill(['status' => 'published', 'external_id' => mb_substr((string) $body['id'], 0, 120),
                    'published_at' => $now, 'error' => null, 'tries' => $tries])->save();
                $done++;
            } else {
                $post->forceFill(['status' => $tries >= self::MAX_TRIES ? 'failed' : 'approved', 'tries' => $tries,
                    'error' => mb_substr($error ?? 'No post id came back.', 0, 500)])->save();
            }
        }

        return $done;
    }

    /** পেজে পোস্টের ঠিকানা — ফেসবুকের id "page_post" */
    public static function url(SocialPost $post): ?string
    {
        return $post->external_id ? 'https://www.facebook.com/'.rawurlencode((string) $post->external_id) : null;
    }

    /**
     * @param  array<string, string>  $data
     * @return array{0: bool, 1: array<string, mixed>, 2: ?string}
     */
    private function call(NotificationChannel $c, string $method, string $path, array $data): array
    {
        $url = self::BASE.'/'.(string) config('services.whatsapp_cloud.version', self::VERSION).$path;

        try {
            $request = Http::withToken((string) $c->secret('token'))->acceptJson()->timeout(15)->connectTimeout(5);
            /** @var Response $response */
            $response = $method === 'get' ? $request->get($url, $data) : $request->asForm()->post($url, $data);
        } catch (Throwable) {
            /* ⛔ ব্যতিক্রমের লেখায় ঠিকানা/হেডার থাকতে পারে — নিজের লেখা */
            return [false, [], 'Facebook could not be reached.'];
        }

        $body = (array) ($response->json() ?? []);

        if ($response->successful()) {
            return [true, $body, null];
        }

        $error = trim((string) data_get($body, 'error.message', ''));
        $token = (string) $c->secret('token');

        if ($token !== '') {
            $error = str_replace($token, '***', $error);
        }

        return [false, $body, 'Facebook: '.($error !== '' ? mb_substr($error, 0, 300) : 'HTTP '.$response->status())];
    }

    private function mustBe(bool $ok, string $message): void
    {
        if (! $ok) {
            throw new InvalidArgumentException($message);
        }
    }
}
