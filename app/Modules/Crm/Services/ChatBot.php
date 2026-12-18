<?php

declare(strict_types=1);

namespace App\Modules\Crm\Services;

use App\Modules\Crm\Models\ChatWidget;
use App\Modules\Crm\Models\Conversation;
use App\Modules\Crm\Models\ConversationMessage;
use Carbon\CarbonImmutable;
use Illuminate\Support\Str;

/**
 * ⭐ CRM তৃতীয় ফাঁক ১৪ — চ্যাটের নিয়মের বট (HubSpot chatflows-এর সাদা রূপ)।
 *
 * ⛔ AI নয়, বানানো উত্তর নয়: কেবল প্রশাসকের লেখা কথা আর জ্ঞানভাণ্ডারের প্রকাশিত, গ্রাহকের জন্য খোলা লেখা ([[Knowledge::search()]])।
 * ⛔ মানুষ একবার উত্তর দিলে বট চুপ (first_human_at) — দুজনে একসাথে কথা বলে না।
 * ⛔ ঘণ্টায় কথোপকথনপ্রতি সর্বোচ্চ ৩টা বটের উত্তর — দর্শক বারবার লিখলেও বট ঘুরপাক খায় না।
 * ⓘ বটের কথা `kind = bot`, দিক `out` — দর্শক দেখেন; কথোপকথন মানুষের অপেক্ষার তালিকা থেকে সরে না।
 * ⓘ দর্শক মোবাইল নম্বর লিখলে এজেন্টের জন্য একটা নোট (দর্শক দেখেন না)।
 *
 * ── ক্রম, একটা বার্তায় ──────────────────────────────────────────────────
 *   ১. "মানুষ/agent" চাইলে → হাতবদলের কথা, আর কিছু নয়
 *   ২. কথোপকথনের প্রথম বার্তা আর অফিস বন্ধ → দূরে-থাকার কথা (দিনে একবার)
 *   ৩. জ্ঞানভাণ্ডারে মিল → সর্বোচ্চ ২টা লেখার নাম আর শুরুর অংশ
 *   ৪. এখনো ফোন জানা নেই আর চাওয়া হয়নি → নাম আর মোবাইল চাওয়া (একবার)
 */
final class ChatBot
{
    public const MOST_PER_HOUR = 3;

    private const HUMAN_WORDS = ['agent', 'human', 'person', 'operator', 'representative', 'মানুষ', 'এজেন্ট', 'কথা বলতে চাই', 'কল দিন'];

    public function __construct(private readonly Knowledge $knowledge) {}

    /** @return list<ConversationMessage> বটের যা বলা হল */
    public function answer(ChatWidget $widget, ConversationMessage $in, ?CarbonImmutable $now = null): array
    {
        $now ??= CarbonImmutable::now();
        if (! $widget->bot_on) {
            return [];
        }
        $conversation = Conversation::query()->withoutGlobalScopes()->find($in->conversation_id);
        if ($conversation === null || $conversation->first_human_at !== null) {
            return [];
        }
        $said = fn () => ConversationMessage::query()->withoutGlobalScopes()->where('conversation_id', $conversation->id)->where('kind', 'bot');
        $body = (string) $in->body;
        $lower = mb_strtolower($body);
        $out = [];

        /* ⓘ বাংলাদেশের মোবাইল — ফাঁকা, ড্যাশ, +880 বাদ দিয়ে ০১৩–০১৯-এর ১১ অঙ্ক; এজেন্টের নোট ঘণ্টার সীমার বাইরে */
        $phone = preg_match('/(?:880|0)(1[3-9]\d{8})/', preg_replace('/[\s\-+().]/', '', $this->latin($body)) ?? '', $m) === 1 ? '0'.$m[1] : null;
        /* ⓘ একই নম্বর একবারই — বারবার লিখলে নোট বারবার নয় (abos-64) */
        $note = $phone === null ? null : __('crm::chat.bot_phone_note', ['phone' => $phone]);
        if ($note !== null && ! ConversationMessage::query()->withoutGlobalScopes()->where('conversation_id', $conversation->id)
            ->where('direction', 'note')->where('kind', 'bot')->where('body', $note)->exists()) {
            $this->note($conversation, $note, $now);
        }

        if ($said()->where('direction', 'out')->where('at', '>=', $now->subHour())->count() >= self::MOST_PER_HOUR) {
            return [];
        }

        if ($this->has($lower, self::HUMAN_WORDS)) {
            return [$this->say($conversation, __('crm::chat.bot_handoff'), $now)];
        }

        $inCount = ConversationMessage::query()->withoutGlobalScopes()->where('conversation_id', $conversation->id)->where('direction', 'in')->count();
        if ($inCount === 1 && ! $this->isOpen($widget, $now) && ! $said()->where('at', '>=', $now->startOfDay())->where('body', $this->awayText($widget))->exists()) {
            $out[] = $this->say($conversation, $this->awayText($widget), $now);
        }

        if ($widget->bot_kb) {
            $words = collect(preg_split('/[^\p{L}\p{N}]+/u', $lower) ?: [])->filter(fn ($w) => mb_strlen($w) >= 4)->unique()->take(4)->implode(' ');
            $found = $words === '' ? collect() : $this->knowledge->search((int) $widget->company_id, $words, true, 2);
            if ($found->isEmpty() && $words !== '') {
                /* ⓘ সব শব্দ একসাথে না মিললে প্রথম শব্দটা দিয়ে */
                $found = $this->knowledge->search((int) $widget->company_id, Str::before($words.' ', ' '), true, 2);
            }
            if ($found->isNotEmpty()) {
                $text = __('crm::chat.bot_kb_intro')."\n".$found->map(fn ($a) => '• '.$a->title.' — '.Str::limit(trim(strip_tags((string) $a->body)), 180))->implode("\n");
                $out[] = $this->say($conversation, $text, $now);
            }
        }

        /* ⓘ নম্বর আগে কোনো বার্তায় এসে থাকলে (বটের নোট আছে) বা একবার চাওয়া হয়ে থাকলে আর নয় */
        if ($widget->bot_asks_phone && $phone === null && ! $said()->where(fn ($q) => $q->where('direction', 'note')->orWhere('body', __('crm::chat.bot_ask_phone')))->exists()) {
            $out[] = $this->say($conversation, __('crm::chat.bot_ask_phone'), $now);
        }

        return $out;
    }

    public function isOpen(ChatWidget $widget, CarbonImmutable $now): bool
    {
        $days = $widget->open_days;
        if (is_array($days) && $days !== [] && ! in_array((int) $now->dayOfWeekIso, array_map('intval', $days), true)) {
            return false;
        }
        if ($widget->open_from === null || $widget->open_to === null) {
            return true;
        }
        $t = $now->format('H:i:s');
        $from = (string) $widget->open_from;
        $to = (string) $widget->open_to;

        /* ⓘ রাত পেরোনো সময় (২০:০০–০২:০০) — শুরু শেষের পরে হলে দুই ভাগ (abos-64) */
        return $from <= $to ? ($t >= $from && $t <= $to) : ($t >= $from || $t <= $to);
    }

    private function awayText(ChatWidget $widget): string
    {
        return filled($widget->away_text) ? (string) $widget->away_text : __('crm::chat.bot_away');
    }

    private function say(Conversation $conversation, string $text, CarbonImmutable $now): ConversationMessage
    {
        return ConversationMessage::query()->create([
            'company_id' => $conversation->company_id, 'conversation_id' => $conversation->id,
            'direction' => 'out', 'kind' => 'bot', 'body' => Str::limit($text, 2000, ''), 'status' => 'sent', 'at' => $now,
        ]);
    }

    private function note(Conversation $conversation, string $text, CarbonImmutable $now): void
    {
        ConversationMessage::query()->create([
            'company_id' => $conversation->company_id, 'conversation_id' => $conversation->id,
            'direction' => 'note', 'kind' => 'bot', 'body' => $text, 'status' => 'sent', 'at' => $now,
        ]);
    }

    /** @param  list<string>  $words */
    private function has(string $lower, array $words): bool
    {
        foreach ($words as $word) {
            /*
             * ⓘ ইংরেজি পুরো শব্দ — "personal" বা "agents"-এ "person"/"agent" মেলে না (abos-64)।
             *   বাংলায় বিভক্তি শব্দের গায়ে লাগে ("মানুষের", "এজেন্টকে"), তাই সেখানে অংশ মিললেই।
             */
            $hit = preg_match('/^[a-z ]+$/', $word) === 1
                ? preg_match('/(?<![a-z])'.preg_quote($word, '/').'(?![a-z])/', $lower) === 1
                : str_contains($lower, $word);
            if ($hit) {
                return true;
            }
        }

        return false;
    }

    private function latin(string $text): string
    {
        return strtr($text, ['০' => '0', '১' => '1', '২' => '2', '৩' => '3', '৪' => '4', '৫' => '5', '৬' => '6', '৭' => '7', '৮' => '8', '৯' => '9']);
    }
}
