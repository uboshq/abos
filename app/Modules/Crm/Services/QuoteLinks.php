<?php

declare(strict_types=1);

namespace App\Modules\Crm\Services;

use App\Modules\Crm\Models\QuoteLink;
use App\Core\Contracts\CustomerQuotations;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;
use LogicException;

/**
 * CRM C7 — কোটেশনে অনলাইনে "রাজি" বা "না" (e-accept; ১৮ ডিসেম্বর ২০২৬)।
 *
 * ⭐ ইঞ্জিন একটাই: উত্তর লেখা হয় বিক্রির নিজের [[SalesQuotationService::accept()]] / reject()-এ — মেয়াদের পাহারা, অবস্থার
 *    নিয়ম সব সেখানেই। রাজি হলে [[WonDeals::win()]] — বিক্রি চালু থাকলে সাথে সাথে আদেশ, বন্ধ থাকলে অপেক্ষায়।
 * ⛔ টোকেন কেবল হ্যাশে; একটা কোটেশনে একটাই চালু লিংক (নতুনটা বানালে আগেরটা ফেরানো); উত্তর একবারই — দুই ট্যাবে দুইবার
 *    চাপলেও লিংকের সারি তালায় পড়া হয়, দ্বিতীয়টা ফেরে।
 * ⓘ লিংকের মেয়াদ কোটেশনের মেয়াদের দিন শেষ পর্যন্ত, তবে ৩০ দিনের বেশি নয়।
 */
final class QuoteLinks
{
    public const MAX_DAYS = 30;

    public function __construct(
        private readonly CustomerQuotations $quotations,
        private readonly WonDeals $wonDeals,
    ) {}

    /** নতুন লিংক — ফেরত: খোলা টোকেন (একবারই দেখা যায়) */
    /** @param  Model  $quotation  বিক্রির কোটেশন ([[CustomerQuotations]], রিভিউ ৫) */
    public function make(Model $quotation, ?int $by = null, ?string $road = null, ?string $sentTo = null, ?CarbonImmutable $now = null): string
    {
        $now ??= CarbonImmutable::now();
        if (! $this->quotations->isOpen($quotation)) {
            throw new LogicException("Quotation {$quotation->document_no} is not open for an answer — approve or send it first.");
        }
        if ($this->quotations->isExpired($quotation)) {
            throw new LogicException("Quotation {$quotation->document_no} has expired.");
        }

        $token = Str::random(48);
        $until = CarbonImmutable::parse($quotation->valid_until)->endOfDay();
        $cap = $now->addDays(self::MAX_DAYS);

        DB::transaction(function () use ($quotation, $by, $road, $sentTo, $token, $until, $cap, $now) {
            QuoteLink::query()->withoutGlobalScope('user-branch')->where('quotation_id', $quotation->id)
                ->whereNull('revoked_at')->whereNull('answered_at')->update(['revoked_at' => $now]);
            QuoteLink::query()->create([
                'company_id' => $quotation->company_id, 'branch_id' => $quotation->branch_id, 'quotation_id' => $quotation->id,
                'token_hash' => self::hash($token), 'sent_by_road' => $road, 'sent_to' => $sentTo,
                'expires_at' => $until->lessThan($cap) ? $until : $cap, 'created_by' => $by,
            ]);
        });

        return $token;
    }

    /** টোকেন থেকে লিংক — কোম্পানি-প্রসঙ্গ ছাড়াই (অতিথি); না মিললে null */
    public function find(string $token): ?QuoteLink
    {
        if (preg_match('/^[A-Za-z0-9]{48}$/', $token) !== 1) {
            return null;
        }

        return QuoteLink::query()->withoutGlobalScopes()->where('token_hash', self::hash($token))->first();
    }

    public function opened(QuoteLink $link, ?CarbonImmutable $now = null): void
    {
        if ($link->opened_at === null) {
            $link->forceFill(['opened_at' => $now ?? CarbonImmutable::now()])->save();
        }
    }

    /**
     * গ্রাহকের উত্তর। ⓘ কোম্পানি-প্রসঙ্গ আগে বসানো থাকতে হবে (নিয়ন্ত্রক বসায়)।
     *
     * @param  'accept'|'reject'  $answer
     */
    public function answer(QuoteLink $link, string $answer, string $name, ?string $note, string $ip, ?CarbonImmutable $now = null): void
    {
        $now ??= CarbonImmutable::now();
        $name = trim($name);
        if (! in_array($answer, ['accept', 'reject'], true)) {
            throw new InvalidArgumentException('The answer is accept or reject.');
        }
        if ($name === '') {
            throw new InvalidArgumentException('Type your name to answer.');
        }
        if ($answer === 'reject' && trim((string) $note) === '') {
            throw new InvalidArgumentException('Say why — the next price comes from the reason.');
        }

        $quotation = DB::transaction(function () use ($link, $answer, $name, $note, $ip, $now) {
            $locked = QuoteLink::query()->withoutGlobalScopes()->whereKey($link->id)->lockForUpdate()->firstOrFail();
            if ($locked->answered_at !== null || $locked->revoked_at !== null) {
                throw new LogicException('This link has already been used.');
            }
            if (! $locked->expires_at->greaterThan($now)) {
                throw new LogicException('This link has expired.');
            }
            $quotation = $this->quotations->findForGuest((int) $locked->quotation_id)
                ?? throw (new ModelNotFoundException)->setModel(QuoteLink::class, [$locked->getKey()]);
            $said = trim('Answered online by '.$name.'. '.trim((string) $note));

            $answer === 'accept'
                ? $this->quotations->accept($quotation, $said)
                : $this->quotations->reject($quotation, $said);

            $locked->forceFill([
                'answered_at' => $now, 'answer' => $answer === 'accept' ? 'accepted' : 'rejected',
                'signer_name' => Str::limit($name, 120, ''), 'signer_ip_hash' => hash('sha256', $ip),
                'answer_note' => $note === null ? null : Str::limit(trim($note), 1000, ''),
            ])->save();

            return $answer === 'accept' ? $quotation->fresh() : null;
        });

        /* ⓘ রাজি হলে জেতা চুক্তি — লেনদেনের বাইরে, যাতে আদেশ না হলেও (যেমন ছাড়ের সই বাকি) "রাজি" থাকে; চুক্তি অপেক্ষায় কারণসহ */
        if ($quotation !== null) {
            $this->wonDeals->win($quotation);
        }
    }

    private static function hash(string $token): string
    {
        return hash('sha256', $token);
    }
}
