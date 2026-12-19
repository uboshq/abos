<?php

declare(strict_types=1);

namespace App\Modules\Crm\Services;

use App\Core\Concerns\ReadsTheRowUnderLock;
use App\Core\Support\CompanyContext;
use App\Models\Branch;
use App\Modules\Crm\Models\ChatWidget;
use App\Modules\Crm\Models\Conversation;
use App\Modules\Crm\Models\ConversationMessage;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;
use LogicException;

/**
 * ⭐ CRM দ্বিতীয় ফাঁক ৩ (২০ ডিসেম্বর ২০২৬) — ওয়েবসাইটের লাইভ চ্যাট, ইনবক্সে আসে (HubSpot chat, Zoho SalesIQ, SF Messaging)।
 *
 * - উইজেট: এক সাইটের জন্য একটা, এক শাখায় নামে (⛔ শাখাভিত্তিক আলাদা গ্রাহক); কোন সাইটে বসানো যায় তা লেখা থাকে —
 *   চ্যাটের পাতা কেবল সেই সাইটগুলোর ভিতরে খোলে (frame-ancestors)।
 * - দর্শক: লগইন নেই; তাঁর ব্রাউজারে একটা এলোমেলো চাবি (৩২–৬৪ অক্ষর), কথোপকথনের ঠিকানা `web:{উইজেট}:{চাবি}`।
 * - বার্তা ইনবক্সের একই দরজায় ([[Inbox::receive()]]) — ইঞ্জিন একটাই; কর্মীর উত্তর [[Inbox::reply()]] দিয়ে, দর্শক পরের বার
 *   জিজ্ঞেস করলে পান। ভেতরের নোট দর্শক কখনো দেখেন না।
 * - সীমা: উইজেটের ঘণ্টার সীমা (সব দর্শক মিলে), আর দরজায় IP ধরে মিনিটের সীমা।
 */
final class LiveChat
{
    use ReadsTheRowUnderLock;

    public const ADDRESS_PREFIX = 'web:';

    public const MAX_BODY = 2000;

    private const KEY = '/^[A-Za-z0-9]{32,64}$/';

    public function __construct(private readonly Inbox $inbox) {}

    /**
     * @param  array{name: string, branch_id: int, origins: string, greeting?: ?string, hourly_cap?: ?int}  $data
     */
    public function create(array $data, int $userId): ChatWidget
    {
        $companyId = (int) CompanyContext::id();
        $branch = Branch::query()->where('company_id', $companyId)->whereKey((int) $data['branch_id'])->first();
        $this->mustBe($branch !== null, __('crm::chat.branch_bad'));

        return ChatWidget::create([
            'company_id' => $companyId,
            'branch_id' => $branch->id,
            'name' => Str::limit(trim($data['name']), 120, ''),
            'token' => Str::random(40),
            'origins' => implode("\n", $this->origins($data['origins'])),
            'greeting' => filled($data['greeting'] ?? null) ? Str::limit(trim((string) $data['greeting']), 500, '') : null,
            'hourly_cap' => max(10, min(5000, (int) ($data['hourly_cap'] ?? 300))),
            'is_active' => true,
            'created_by' => $userId,
        ]);
    }

    public function close(ChatWidget $widget): void
    {
        DB::transaction(function () use ($widget): void {
            $this->lockFresh($widget);
            $widget->update(['is_active' => false]);
        });
    }

    /**
     * সাইটের ঠিকানাগুলো — প্রতি লাইনে একটা, কেবল origin (scheme://host[:port]); অন্তত একটা।
     *
     * @return list<string>
     */
    public function origins(string $raw): array
    {
        $out = [];

        foreach (preg_split('/[\s,]+/', $raw) ?: [] as $line) {
            $line = trim($line);
            if ($line === '') {
                continue;
            }
            $parts = parse_url($line);
            $this->mustBe(is_array($parts) && in_array($parts['scheme'] ?? '', ['https', 'http'], true) && ! empty($parts['host'])
                && preg_match('/^[a-z0-9.-]+$/i', (string) $parts['host']) === 1, __('crm::chat.origin_bad', ['origin' => Str::limit($line, 80)]));
            $out[] = strtolower($parts['scheme'].'://'.$parts['host']).(isset($parts['port']) ? ':'.$parts['port'] : '');
        }

        $out = array_values(array_unique($out));
        $this->mustBe($out !== [] && count($out) <= 20, __('crm::chat.origins_needed'));

        return $out;
    }

    /** চালু উইজেট টোকেন ধরে — না থাকলে বা বন্ধ হলে LogicException (দরজা ৪০৪ দেয়) */
    public function widget(string $token): ChatWidget
    {
        $widget = ChatWidget::query()->withoutGlobalScopes()->where('token', $token)->first();

        // ⛔ কোম্পানি স্থগিত বা বন্ধ, শাখা বন্ধ, বা CRM বন্ধ থাকলেও দরজা বন্ধ ([[ModulesOn::guestDoorOpen()]])
        if ($widget === null || ! $widget->is_active
            || ! CompanyContext::forCompany((int) $widget->company_id, function () use ($widget): bool {
                CompanyContext::set((int) $widget->company_id, (int) $widget->branch_id);

                return app(\App\Modules\Crm\Support\ModulesOn::class)->guestDoorOpen();
            })) {
            throw new LogicException('This chat is closed.');
        }

        return $widget;
    }

    public function validKey(string $key): bool
    {
        return preg_match(self::KEY, $key) === 1;
    }

    /** দর্শকের বার্তা — ইনবক্সের দরজায় */
    public function send(ChatWidget $widget, string $key, string $body, ?string $name = null, ?CarbonImmutable $now = null): ConversationMessage
    {
        $now ??= CarbonImmutable::now();
        $this->mustBe($this->validKey($key), 'Bad visitor key.');
        $body = trim($body);
        $this->mustBe($body !== '' && mb_strlen($body) <= self::MAX_BODY, __('crm::chat.body_bad', ['max' => self::MAX_BODY]));

        return CompanyContext::forCompany((int) $widget->company_id, function () use ($widget, $key, $body, $name, $now) {
            return DB::transaction(function () use ($widget, $key, $body, $name, $now) {
                // ⛔ ঘণ্টার সীমা — উইজেটের সারি তালা দিয়ে গোনা, দুই অনুরোধ একসাথে সীমা পেরোতে না পারে
                ChatWidget::query()->withoutGlobalScopes()->whereKey($widget->id)->lockForUpdate()->first();
                $lastHour = ConversationMessage::query()->withoutGlobalScopes()
                    ->where('company_id', $widget->company_id)->where('direction', 'in')->where('at', '>=', $now->subHour())
                    ->whereIn('conversation_id', $this->conversations($widget)->select('id'))->count();
                if ($lastHour >= (int) $widget->hourly_cap) {
                    throw new LogicException(__('crm::chat.busy'));
                }

                $message = $this->inbox->receive((int) $widget->company_id, [
                    'channel' => 'chat',
                    'address' => $this->address($widget, $key),
                    'body' => $body,
                    'branch_id' => (int) $widget->branch_id,
                    'name' => filled($name) ? Str::limit(trim((string) $name), 120, '') : null,
                ], $now);
                /* ⭐ তৃতীয় ফাঁক ১৪ — নিয়মের বট, চালু থাকলে আর মানুষ এখনো না বললে ([[ChatBot]]) */
                app(ChatBot::class)->answer($widget, $message, $now);

                return $message;
            });
        });
    }

    /**
     * দর্শকের কথোপকথনের বার্তা — $afterId-এর পরেরগুলো; নোট কখনো নয়।
     *
     * @return list<array{id: int, from: string, body: string, at: string}>
     */
    public function messages(ChatWidget $widget, string $key, int $afterId = 0): array
    {
        $this->mustBe($this->validKey($key), 'Bad visitor key.');

        $conversation = $this->conversations($widget)->where('address', $this->address($widget, $key))->orderByDesc('id')->first();

        if ($conversation === null) {
            return [];
        }

        return ConversationMessage::query()->withoutGlobalScopes()
            ->where('conversation_id', $conversation->id)
            ->whereIn('direction', ['in', 'out'])
            ->where('id', '>', max(0, $afterId))
            ->orderBy('id')->limit(100)
            ->get(['id', 'direction', 'body', 'at'])
            ->map(fn (ConversationMessage $m) => [
                'id' => (int) $m->id,
                'from' => $m->direction === 'in' ? 'me' : 'us',
                'body' => (string) $m->body,
                'at' => $m->at?->format('H:i') ?? '',
            ])->all();
    }

    /** এই উইজেটের সব কথোপকথন — শাখা আর ডিলারের দেয়াল ছাড়া (অতিথির দরজা) */
    private function conversations(ChatWidget $widget): \Illuminate\Database\Eloquent\Builder
    {
        return Conversation::acrossDealers()->withoutGlobalScopes()
            ->where('company_id', $widget->company_id)->where('branch_id', $widget->branch_id)
            ->where('channel', 'chat')->where('address', 'like', self::ADDRESS_PREFIX.$widget->id.':%');
    }

    private function address(ChatWidget $widget, string $key): string
    {
        return self::addressOf((int) $widget->id, $key);
    }

    /**
     * কথোপকথনের ঠিকানা — দর্শকের চাবির কেবল sha256, কাঁচা চাবি নয় (Service Mgt-এর রিভিউ, CO ২১ ডিসেম্বর ২০২৬):
     * ডাটাবেজ পড়ে কেউ দর্শকের ব্রাউজারের চাবি পান না। পাতা-দেখার সারিও একই ছাপে জোড়ে ([[SiteTracker]])।
     */
    public static function addressOf(int $widgetId, string $key): string
    {
        return self::ADDRESS_PREFIX.$widgetId.':'.hash('sha256', $key);
    }

    private function mustBe(bool $ok, string $message): void
    {
        if (! $ok) {
            throw new InvalidArgumentException($message);
        }
    }
}
