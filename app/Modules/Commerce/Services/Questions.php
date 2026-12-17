<?php

declare(strict_types=1);

namespace App\Modules\Commerce\Services;

use App\Core\Contracts\CustomerConsent;
use App\Core\Services\SmsOutboxService;
use App\Core\Support\CompanyContext;
use App\Modules\Commerce\Models\Question;
use App\Modules\Commerce\Models\Storefront;
use App\Modules\Commerce\Models\StorefrontProduct;
use App\Modules\Customer\Models\Customer;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * ⭐ E8 (8 Jan 2028) — পণ্যের প্রশ্নোত্তর।
 *
 * ── ⛔ কে প্রশ্ন করেন ────────────────────────────────────────────
 * - কেবল লগইন করা ক্রেতা (এই দোকানের শাখার), কেবল এই দোকানে প্রকাশিত পণ্যে; একসাথে উত্তরের অপেক্ষায় সর্বোচ্চ [[MAX_OPEN]]টা।
 *
 * ── ⛔ কী দেখা যায় ─────────────────────────────────────────────
 * - কর্মী ([[commerce.question.answer]]) উত্তর দেন বা লুকান; দোকানে কেবল উত্তর পাওয়া প্রশ্ন। নাম প্রথম নাম + আদ্যক্ষর; ফোন কখনো নয়।
 * - উত্তর বদলানো যায় (ভুল শোধরাতে); লুকানো প্রশ্ন আবার উত্তর দিলে ফেরে।
 * - প্রথম উত্তরে প্রশ্নকারীকে একটা SMS (কোম্পানির সারিতে) — সম্মতির খাতা "না" বললে নয়; উত্তর বদলালে আবার নয়।
 */
final class Questions
{
    public function __construct(
        private readonly SmsOutboxService $sms,
        private readonly CustomerConsent $consent,
    ) {}

    public const MAX_BODY = 500;

    public const MAX_ANSWER = 1000;

    public const MAX_OPEN = 5;

    public const SHOWN = 20;

    public function ask(Storefront $shop, Customer $buyer, int $productId, string $body): Question
    {
        $body = trim(mb_substr($body, 0, self::MAX_BODY));

        if (mb_strlen($body) < 5) {
            throw ValidationException::withMessages(['question' => __('commerce::question.refuse.short')]);
        }

        if (! StorefrontProduct::query()->where('storefront_id', $shop->id)->where('product_id', $productId)->where('published', true)->exists()) {
            throw ValidationException::withMessages(['question' => __('commerce::question.refuse.not_listed')]);
        }

        return DB::transaction(function () use ($shop, $buyer, $productId, $body): Question {
            // ⓘ একই ক্রেতার দুই অনুরোধ একসাথে এলেও সীমা পেরোয় না — ক্রেতার সারিতে তালা
            Customer::query()->whereKey($buyer->id)->lockForUpdate()->first();

            $open = Question::query()->where('storefront_id', $shop->id)->where('customer_id', $buyer->id)->where('status', Question::PENDING)->count();

            if ($open >= self::MAX_OPEN) {
                throw ValidationException::withMessages(['question' => __('commerce::question.refuse.too_many', ['max' => self::MAX_OPEN])]);
            }

            return Question::query()->create([
                'company_id' => CompanyContext::id(), 'storefront_id' => $shop->id, 'product_id' => $productId, 'customer_id' => $buyer->id,
                'body' => $body, 'status' => Question::PENDING,
            ]);
        });
    }

    public function answer(Question $question, string $answer, int $userId): Question
    {
        $answer = trim(mb_substr($answer, 0, self::MAX_ANSWER));

        if ($answer === '') {
            throw ValidationException::withMessages(['answer' => __('commerce::question.refuse.no_answer')]);
        }

        $first = $question->answer === null;
        $question->forceFill(['status' => Question::ANSWERED, 'answer' => $answer, 'answered_by' => $userId, 'answered_at' => now()])->save();

        $buyer = $question->customer;
        $shop = $question->storefront;
        $page = $shop !== null ? \App\Modules\Commerce\Models\ProductPage::query()->where('product_id', $question->product_id)->value('slug') : null;

        if ($first && $buyer !== null && $shop !== null && filled($buyer->phone) && $this->consent->allows((int) $buyer->id, 'sms') !== false) {
            $link = $page !== null ? route('commerce.storefront.product', [$shop->public_id, $page]) : route('commerce.storefront.show', $shop->public_id);
            $this->sms->queue((string) $buyer->phone, __('commerce::question.sms', ['shop' => $shop->name(), 'link' => $link]), 'commerce_question', $question->id);
        }

        return $question;
    }

    public function hide(Question $question, int $userId): Question
    {
        $question->forceFill(['status' => Question::HIDDEN, 'answered_by' => $userId, 'answered_at' => now()])->save();

        return $question;
    }

    /** @return Collection<int, Question> দোকানে দেখানোর — উত্তর পাওয়া, নতুন আগে */
    public function shown(Storefront $shop, int $productId): Collection
    {
        return Question::query()->with('customer')->where('storefront_id', $shop->id)->where('product_id', $productId)
            ->where('status', Question::ANSWERED)->latest('answered_at')->limit(self::SHOWN)->get();
    }

    /** @return Collection<int, Question> এই ক্রেতার এই পণ্যের এখনো উত্তর-না-পাওয়া প্রশ্ন (কেবল তাঁকেই দেখানো) */
    public function waiting(Storefront $shop, ?Customer $buyer, int $productId): Collection
    {
        if ($buyer === null) {
            return new Collection();
        }

        return Question::query()->where('storefront_id', $shop->id)->where('product_id', $productId)->where('customer_id', $buyer->id)
            ->where('status', Question::PENDING)->latest('id')->get();
    }
}
