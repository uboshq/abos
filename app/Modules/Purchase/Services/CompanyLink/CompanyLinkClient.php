<?php

declare(strict_types=1);

namespace App\Modules\Purchase\Services\CompanyLink;

use App\Modules\Purchase\Models\CompanyLink\CompanyLink;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * ⭐ কোম্পানির দরজায় কথা — `/api/v1/sales-intel/ext/…` (কোম্পানির দিকে [[ExternalApiController]]; নমুনা v5, ৫ ডিসেম্বর ২০২৬)।
 *
 * ⓘ চাবি `Authorization: Bearer`-এ; পাঠানোয় `Idempotency-Key` — একই চাবিতে দ্বিতীয়বার পাঠালে কোম্পানি আগের উত্তরই ফেরত দেয়,
 *   নতুন এন্ট্রি হয় না (কোম্পানির [[RemembersAPhoneWrite]] কেবল সফল উত্তর মনে রাখে, তাই ফেরানোটা ঠিক করে আবার পাঠানো যায়)।
 * ⛔ কেবল https — চাবি খোলা পথে যায় না (ঠিকানা যাচাই [[CompanyLinkController]]-এ)।
 */
class CompanyLinkClient
{
    public const TIMEOUT_SECONDS = 20;

    /**
     * কোম্পানি আমাকে কোন নামে চেনে — চাবিটা একটা ডিস্ট্রিবিউটরের, তাই তালিকায় একটাই।
     *
     * @return array{code: string, name: string}
     *
     * @throws RuntimeException কারণসহ, পর্দায় দেখানোর মতো
     */
    public function whoAmI(CompanyLink $link): array
    {
        $rows = (array) $this->read($link, 'distributors')->json('data', []);
        if (count($rows) !== 1) {
            throw new RuntimeException(__('purchase::company_link.error.not_a_distributor_key'));
        }

        return ['code' => (string) ($rows[0]['code'] ?? ''), 'name' => (string) ($rows[0]['name'] ?? '')];
    }

    /**
     * কোম্পানির পণ্যের তালিকা — কোড আর নাম।
     *
     * @return array<string, string> কোড → নাম
     */
    public function products(CompanyLink $link): array
    {
        $out = [];
        foreach ((array) $this->read($link, 'products')->json('data', []) as $p) {
            $out[(string) $p['code']] = (string) ($p['name_bn'] ?? '') !== '' ? (string) $p['name_bn'] : (string) ($p['name'] ?? '');
        }

        return $out;
    }

    /**
     * একটা এন্ট্রি পাঠানো।
     *
     * @param  array<string, mixed>  $payload
     * @return array{status: int|null, body: array<string, mixed>, error: string|null} `status = null` মানে পৌঁছায়নি
     */
    public function send(CompanyLink $link, string $key, array $payload): array
    {
        try {
            $r = $this->http($link)->withHeaders(['Idempotency-Key' => $key])->post($link->endpoint('entries'), $payload);
        } catch (ConnectionException $e) {
            return ['status' => null, 'body' => [], 'error' => __('purchase::company_link.error.unreachable')];
        }

        return ['status' => $r->status(), 'body' => (array) $r->json(), 'error' => $r->successful() ? null : $this->reason($r)];
    }

    private function read(CompanyLink $link, string $path): Response
    {
        try {
            $r = $this->http($link)->get($link->endpoint($path));
        } catch (ConnectionException) {
            throw new RuntimeException(__('purchase::company_link.error.unreachable'));
        }
        if (! $r->successful()) {
            throw new RuntimeException($this->reason($r));
        }

        return $r;
    }

    private function http(CompanyLink $link): PendingRequest
    {
        return Http::withToken($link->token)->acceptJson()->asJson()->timeout(self::TIMEOUT_SECONDS);
    }

    /** কোম্পানির কারণ — ৪২২-এ প্রথম ভুলের লেখা, বাকিতে অবস্থা ধরে আমাদের নিজের কথা */
    private function reason(Response $r): string
    {
        return match (true) {
            $r->status() === 401 => __('purchase::company_link.error.key_refused'),
            $r->status() === 403 => __('purchase::company_link.error.scope', ['what' => (string) $r->json('message', '')]),
            $r->status() === 422 => (string) (collect((array) $r->json('errors', []))->flatten()->first() ?? $r->json('message', '')),
            default => __('purchase::company_link.error.http', ['status' => $r->status()]),
        };
    }
}
