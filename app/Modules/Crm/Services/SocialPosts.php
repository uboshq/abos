<?php

declare(strict_types=1);

namespace App\Modules\Crm\Services;

use App\Core\Concerns\ReadsTheRowUnderLock;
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
 *
 * ⭐ ১৯ ডিসেম্বর ২০২৬ (ফাঁক-তালিকা "সোশ্যাল পোস্ট"): একই খাতা, একই সই আর ঘড়িতে আরও তিন মাধ্যম — LinkedIn কোম্পানি পেজ,
 *   X অ্যাকাউন্ট, Google Business-এর দোকান (location)। প্রতিটার আইডি আর টোকেন নিজের notification_channels সারিতে
 *   ([[NETWORKS]]), টোকেন কেবল Authorization হেডারে। পোস্টের `network` সারিতেই লেখা থাকে কোথায় যাবে।
 */
final class SocialPosts
{
    use ReadsTheRowUnderLock;

    public const MODULE = 'crm';

    public const ACTION = 'social_post';

    public const CHANNEL = 'fb_page';

    /**
     * মাধ্যম → চ্যানেল-সারি, লেখার সীমা আর আইডির ধাঁচ।
     * ⓘ X-এ লিংক ২৩ অক্ষর ধরে গোনা হয় (X নিজেই ছোট করে); Google Business-এর আইডি "accounts/…/locations/…"।
     *
     * @var array<string, array{channel: string, provider: string, max: int, id: string, label: string}>
     */
    public const NETWORKS = [
        'facebook' => ['channel' => self::CHANNEL, 'provider' => 'meta_graph', 'max' => 5000, 'id' => '/^\d{5,30}$/', 'label' => 'Facebook'],
        'linkedin' => ['channel' => 'li_page', 'provider' => 'linkedin', 'max' => 3000, 'id' => '/^\d{3,20}$/', 'label' => 'LinkedIn'],
        'x' => ['channel' => 'x_account', 'provider' => 'x_api', 'max' => 280, 'id' => '/^[A-Za-z0-9_]{1,15}$/', 'label' => 'X'],
        'google_business' => ['channel' => 'gbp_location', 'provider' => 'google_business', 'max' => 1500, 'id' => '#^accounts/\d{1,30}/locations/\d{1,30}$#', 'label' => 'Google'],
    ];

    private const LINKEDIN = 'https://api.linkedin.com/rest';

    private const LINKEDIN_VERSION = '202411';

    private const X = 'https://api.x.com/2';

    private const GOOGLE = 'https://mybusiness.googleapis.com/v4';

    private const BASE = 'https://graph.facebook.com';

    private const VERSION = 'v21.0';

    /** ⓘ Meta-র ভুলে তিনবার চেষ্টা, তারপর "ব্যর্থ" — মানুষ দেখে আবার পাঠাবে */
    public const MAX_TRIES = 3;

    public function __construct(private readonly ApprovalEngine $approvals) {}

    public function settings(int $companyId, string $network = 'facebook'): ?NotificationChannel
    {
        return NotificationChannel::query()->withoutGlobalScopes()
            ->where('company_id', $companyId)->where('channel', $this->net($network)['channel'])->first();
    }

    /** চালু + পেজ আইডি + টোকেন + শেষ যাচাই ঠিক ছিল */
    public function ready(int $companyId, string $network = 'facebook'): bool
    {
        $c = $this->settings($companyId, $network);

        return $c !== null && (bool) $c->enabled && $c->secret('page_id') !== null
            && $c->secret('token') !== null && $c->last_check_ok === true;
    }

    /** ⓘ টোকেন ফাঁকা রাখলে আগেরটাই থাকে; পেজ বা টোকেন বদলালে আবার যাচাই লাগবে */
    public function saveSettings(int $companyId, bool $enabled, string $pageId, ?string $token, string $network = 'facebook'): NotificationChannel
    {
        $net = $this->net($network);
        $pageId = trim($pageId);
        $this->mustBe($pageId === '' || preg_match($net['id'], $pageId) === 1, match ($network) {
            'x' => 'The account is its handle without @ (letters, digits, _).',
            'google_business' => 'The location is accounts/<number>/locations/<number>.',
            default => 'The page id is digits only.',
        });
        $c = $this->settings($companyId, $network) ?? new NotificationChannel(['company_id' => $companyId, 'channel' => $net['channel'], 'provider' => $net['provider']]);
        $old = $c->credentials ?? [];
        $new = ['page_id' => $pageId, 'token' => ($token !== null && trim($token) !== '') ? trim($token) : ($old['token'] ?? null)];
        $changed = ($old['page_id'] ?? null) !== $new['page_id'] || ($old['token'] ?? null) !== $new['token'];
        $c->forceFill(['company_id' => $companyId, 'channel' => $net['channel'], 'provider' => $net['provider'],
            'enabled' => $enabled, 'credentials' => $new]);

        if ($changed) {
            $c->last_check_ok = null;
            $c->last_checked_at = null;
            $c->last_error = null;
        }
        $c->save();

        return $c;
    }

    /**
     * জোড়াটা টোকেনে খোলে কি না: ফেসবুক GET /{page-id}; LinkedIn GET /organizations/{id}; X GET /users/me (হ্যান্ডেল মেলে কি না);
     *   Google GET /{location}/localPosts।
     */
    public function check(int $companyId, ?CarbonImmutable $now = null, string $network = 'facebook'): bool
    {
        $this->net($network);
        $c = $this->settings($companyId, $network);
        $this->mustBe($c !== null && $c->secret('page_id') !== null && $c->secret('token') !== null, 'Give the page id and its token first.');
        $id = (string) $c->secret('page_id');
        [$ok, $body, $error, $name] = match ($network) {
            'linkedin' => $this->checked($this->call($c, $network, 'get', self::LINKEDIN.'/organizations/'.$id, []),
                fn (array $b) => (string) ($b['id'] ?? '') === $id, fn (array $b) => (string) ($b['localizedName'] ?? '')),
            'x' => $this->checked($this->call($c, $network, 'get', self::X.'/users/me', []),
                fn (array $b) => strcasecmp((string) data_get($b, 'data.username', ''), $id) === 0, fn (array $b) => '@'.data_get($b, 'data.username', '')),
            'google_business' => $this->checked($this->call($c, $network, 'get', self::GOOGLE.'/'.$id.'/localPosts', ['pageSize' => '1']),
                fn (array $b) => true, fn (array $b) => $id),
            default => $this->checked($this->call($c, $network, 'get', $this->graph('/'.$id), ['fields' => 'id,name']),
                fn (array $b) => (string) ($b['id'] ?? '') === $id, fn (array $b) => (string) ($b['name'] ?? '')),
        };
        $c->forceFill(['last_checked_at' => $now ?? CarbonImmutable::now(), 'last_check_ok' => $ok,
            'last_error' => $ok ? null : ($error ?? 'The account did not answer as itself.'),
            'sender_id' => $ok ? mb_substr($name, 0, 60) : $c->sender_id])->save();

        return $ok;
    }

    /**
     * @param  array{0: bool, 1: array<string, mixed>, 2: ?string, 3: string}  $r
     * @return array{0: bool, 1: array<string, mixed>, 2: ?string, 3: string}
     */
    private function checked(array $r, callable $itself, callable $name): array
    {
        $ok = $r[0] && (bool) $itself($r[1]);

        return [$ok, $r[1], $r[0] && ! $ok ? null : $r[2], $ok ? (string) $name($r[1]) : ''];
    }

    /** @param array{network?: string, message?: string, link?: string|null, publish_at?: string|null} $data */
    public function create(int $companyId, int $branchId, array $data, int $by): SocialPost
    {
        $network = (string) ($data['network'] ?? 'facebook');
        $max = $this->net($network)['max'];
        $message = trim((string) ($data['message'] ?? ''));
        $link = trim((string) ($data['link'] ?? ''));
        // ⓘ X লিংককে ২৩ অক্ষর ধরে (ফাঁকসহ ২৪)
        $length = mb_strlen($message) + ($network === 'x' && $link !== '' ? 24 : 0);
        $this->mustBe($message !== '' && $length <= $max, 'A post needs words (at most '.$max.' here).');
        $this->mustBe($link === '' || (filter_var($link, FILTER_VALIDATE_URL) !== false && preg_match('#^https?://#i', $link) === 1), 'The link must start with http:// or https://.');

        return SocialPost::query()->create(['company_id' => $companyId, 'branch_id' => $branchId, 'network' => $network,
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
        return DB::transaction(function () use ($post, $by, $now): SocialPost {
            $this->lockFresh($post);
            $this->mustBe($post->status === 'waiting', 'Only a post waiting for approval is approved.');
            $post->forceFill(['status' => 'approved', 'approved_by' => $by > 0 ? $by : null, 'approved_at' => $now ?? CarbonImmutable::now()])->save();

            return $post;
        });
    }

    /** খসড়া, অনুমোদিত বা ব্যর্থ পোস্ট বাতিল — পেজে চলে যাওয়া পোস্ট এখান থেকে মোছে না */
    public function cancel(SocialPost $post): SocialPost
    {
        return DB::transaction(function () use ($post): SocialPost {
            $this->lockFresh($post);
            $this->mustBe(in_array($post->status, ['draft', 'approved', 'failed'], true), 'This post can no longer be cancelled here.');
            $post->forceFill(['status' => 'cancelled'])->save();

            return $post;
        });
    }

    /** ব্যর্থ পোস্ট আবার পাঠানোর সারিতে — অনুমোদন একবারই যথেষ্ট, লেখা বদলায়নি */
    public function retry(SocialPost $post): SocialPost
    {
        $this->mustBe($post->status === 'failed', 'Only a failed post is tried again.');
        $post->forceFill(['status' => 'approved', 'tries' => 0, 'error' => null])->save();

        return $post;
    }

    /** ⭐ ঘড়ি (পাঁচ মিনিট): প্রতিটা জোড়া-যাচাই করা মাধ্যমে সময় এসেছে এমন অনুমোদিত পোস্ট; জোড়া নেই এমন মাধ্যমের পোস্ট অপেক্ষা করে */
    public function publishDue(int $companyId, ?CarbonImmutable $now = null): int
    {
        $now ??= CarbonImmutable::now();
        $done = 0;

        foreach (array_keys(self::NETWORKS) as $network) {
            if ($this->ready($companyId, $network)) {
                $done += $this->publishOn($companyId, $network, $now);
            }
        }

        return $done;
    }

    private function publishOn(int $companyId, string $network, CarbonImmutable $now): int
    {
        $c = $this->settings($companyId, $network);
        $done = 0;
        $due = SocialPost::query()->withoutGlobalScopes()->where('company_id', $companyId)->where('network', $network)->where('status', 'approved')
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
            [$ok, $externalId, $error] = $this->send($c, $network, $post);
            $tries = (int) $post->tries + 1;

            if ($ok && $externalId !== '') {
                $post->forceFill(['status' => 'published', 'external_id' => mb_substr($externalId, 0, 120),
                    'published_at' => $now, 'error' => null, 'tries' => $tries])->save();
                $done++;
            } else {
                $post->forceFill(['status' => $tries >= self::MAX_TRIES ? 'failed' : 'approved', 'tries' => $tries,
                    'error' => mb_substr($error ?? 'No post id came back.', 0, 500)])->save();
            }
        }

        return $done;
    }

    /**
     * একটা পোস্ট তার মাধ্যমে — [ঠিক?, বাইরের আইডি, ভুল]।
     *   ফেসবুক POST /{page}/feed (id) · LinkedIn POST /rest/posts (আইডি হেডার x-restli-id) · X POST /2/tweets (data.id)
     *   · Google POST /{location}/localPosts (name)।
     *
     * @return array{0: bool, 1: string, 2: ?string}
     */
    private function send(NotificationChannel $c, string $network, SocialPost $post): array
    {
        $id = (string) $c->secret('page_id');
        $message = (string) $post->message;
        $link = (string) ($post->link ?? '');

        [$ok, $body, $error, $header] = match ($network) {
            'linkedin' => $this->call($c, $network, 'json', self::LINKEDIN.'/posts', [
                'author' => 'urn:li:organization:'.$id,
                'commentary' => $link !== '' ? $message."\n\n".$link : $message,
                'visibility' => 'PUBLIC',
                'distribution' => ['feedDistribution' => 'MAIN_FEED', 'targetEntities' => [], 'thirdPartyDistributionChannels' => []],
                'lifecycleState' => 'PUBLISHED',
                'isReshareDisabledByAuthor' => false,
            ]),
            'x' => $this->call($c, $network, 'json', self::X.'/tweets', ['text' => $link !== '' ? $message.' '.$link : $message]),
            'google_business' => $this->call($c, $network, 'json', self::GOOGLE.'/'.$id.'/localPosts', [
                'languageCode' => app()->getLocale() === 'bn' ? 'bn' : 'en',
                'summary' => $message,
                'topicType' => 'STANDARD',
            ] + ($link !== '' ? ['callToAction' => ['actionType' => 'LEARN_MORE', 'url' => $link]] : [])),
            default => $this->call($c, $network, 'post', $this->graph('/'.$id.'/feed'), ['message' => $message] + ($link !== '' ? ['link' => $link] : [])),
        };

        $externalId = match ($network) {
            'linkedin' => $header,
            'x' => (string) data_get($body, 'data.id', ''),
            'google_business' => (string) ($body['name'] ?? ''),
            default => (string) ($body['id'] ?? ''),
        };

        return [$ok, $externalId, $error];
    }

    /** পোস্টের ঠিকানা — ফেসবুকের id "page_post"; LinkedIn-এর urn; X-এর আইডি; Google-এ সরাসরি ঠিকানা নেই */
    public static function url(SocialPost $post): ?string
    {
        if (! $post->external_id) {
            return null;
        }
        $id = (string) $post->external_id;

        return match ((string) $post->network) {
            'linkedin' => 'https://www.linkedin.com/feed/update/'.rawurlencode($id),
            'x' => 'https://x.com/i/web/status/'.rawurlencode($id),
            'google_business' => null,
            default => 'https://www.facebook.com/'.rawurlencode($id),
        };
    }

    private function graph(string $path): string
    {
        return self::BASE.'/'.(string) config('services.whatsapp_cloud.version', self::VERSION).$path;
    }

    /** @return array{channel: string, provider: string, max: int, id: string, label: string} */
    private function net(string $network): array
    {
        $this->mustBe(isset(self::NETWORKS[$network]), 'Pick Facebook, LinkedIn, X or Google.');

        return self::NETWORKS[$network];
    }

    /**
     * ⛔ টোকেন কেবল Authorization হেডারে; ভুলের লেখা থেকেও মুছে ফেলা হয়।
     *
     * @param  array<string, mixed>  $data
     * @return array{0: bool, 1: array<string, mixed>, 2: ?string, 3: string}
     */
    private function call(NotificationChannel $c, string $network, string $method, string $url, array $data): array
    {
        $label = self::NETWORKS[$network]['label'];

        try {
            $request = Http::withToken((string) $c->secret('token'))->acceptJson()->timeout(15)->connectTimeout(5);
            if ($network === 'linkedin') {
                $request = $request->withHeaders(['LinkedIn-Version' => self::LINKEDIN_VERSION, 'X-Restli-Protocol-Version' => '2.0.0']);
            }
            /** @var Response $response */
            $response = match ($method) {
                'get' => $request->get($url, $data),
                'json' => $request->asJson()->post($url, $data),
                default => $request->asForm()->post($url, $data),
            };
        } catch (Throwable) {
            /* ⛔ ব্যতিক্রমের লেখায় ঠিকানা/হেডার থাকতে পারে — নিজের লেখা */
            return [false, [], $label.' could not be reached.', ''];
        }

        $body = (array) ($response->json() ?? []);

        if ($response->successful()) {
            return [true, $body, null, (string) $response->header('x-restli-id')];
        }

        $error = '';
        foreach (['error.message', 'message', 'detail', 'title', 'errors.0.message'] as $key) {
            $error = trim((string) (is_scalar(data_get($body, $key)) ? data_get($body, $key) : ''));
            if ($error !== '') {
                break;
            }
        }
        $token = (string) $c->secret('token');

        if ($token !== '') {
            $error = str_replace($token, '***', $error);
        }

        return [false, $body, $label.': '.($error !== '' ? mb_substr($error, 0, 300) : 'HTTP '.$response->status()), ''];
    }

    private function mustBe(bool $ok, string $message): void
    {
        if (! $ok) {
            throw new InvalidArgumentException($message);
        }
    }
}
