<?php

declare(strict_types=1);

namespace App\Core\Engines\Quote\Contracts;

/**
 * ⭐ কোটেশন ইঞ্জিনের ডাটা-দরজা — ইঞ্জিন Core-এ, টেবিল মডিউলে (বিউটি: bw_quotes, bw_quote_installments)।
 * মডিউল `module.php`-র `bindings`-এ নিজের বাস্তবায়ন দেয়। টাকা নেওয়া মডিউলের নিজের পে-লিংক দিয়ে — ইঞ্জিন গেটওয়ে চেনে না।
 */
interface QuoteStore
{
    /**
     * বুকিংয়ের যা ইঞ্জিনের জানা দরকার — না থাকলে null।
     *
     * @return array{total: string, event_on: string, open: bool, has_party: bool, paid_before: string}|null
     */
    public function booking(int $bookingId): ?array;

    /** এই বুকিংয়ের চালু কোটেশনের কোনো কিস্তি কি টাকা পেয়েছে (পেলে নতুন কোটেশন বসে না) */
    public function hasPaidInstallment(int $bookingId): bool;

    /**
     * নতুন কোটেশন লেখা; আগের চালু (টাকা-না-পাওয়া) কোটেশন বাতিল-চিহ্নিত হয় আর তার খোলা লিংক বন্ধ। নতুনের id ফেরে।
     *
     * @param  list<array{due_on: string, amount: string}>  $installments
     */
    public function write(int $bookingId, string $total, string $validUntil, ?string $terms, array $installments, ?int $by): int;

    /**
     * কোটেশনের অবস্থা আর কিস্তি — কিস্তির `paid` লিংক টাকা পেলে সত্য, `link_open` খোলা লিংক থাকলে সত্য।
     *
     * @return array{booking_id: int, state: string, valid_until: string, total: string,
     *     installments: list<array{seq: int, due_on: string, amount: string, paid: bool, link_open: bool}>}|null
     */
    public function quote(int $quoteId): ?array;

    public function markAccepted(int $quoteId, ?int $by): void;

    /** কিস্তির টাকার লিংক খুলে গ্রাহককে পাঠানো (মডিউলের পে-লিংক); লিংকের ঠিকানা ফেরে */
    public function sendLink(int $quoteId, int $seq, string $amount, string $dueOn, ?int $by): string;

    /**
     * কিস্তির টাকা ডেস্কে (নগদ/কার্ড/MFS): রসিদ (খাতা চালু থাকলে), কিস্তি "জমা", বুকিংয়ের জমা বাড়ে, খোলা লিংক বন্ধ।
     * টাকার খাত ঠিক না হলে মডিউল নিজের ভাষায় থামায়।
     */
    public function takeAtDesk(int $quoteId, int $seq, string $amount, int $moneyAccountId, ?int $by): void;

    /** এক সারির তালায় — একই কোটেশন দুজনে একসাথে বদলাতে না পারেন */
    public function lock(int $quoteId): void;
}
