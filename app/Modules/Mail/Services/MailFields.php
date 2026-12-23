<?php

declare(strict_types=1);

namespace App\Modules\Mail\Services;

use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\User;
use App\Modules\Customer\Models\Customer;
use App\Modules\Promotion\Services\LoyaltyLedger;
use App\Modules\Sales\Models\SalesInvoice;
use App\Modules\Supplier\Models\Supplier;
use Illuminate\Support\Facades\DB;

/**
 * ⭐ টেমপ্লেটের ঘর — {গ্রাহকের নাম}, {বাকি টাকা} … পাঠানোর সময় আসল তথ্যে বসে (নমুনা v4, পর্দা ৫)।
 *
 * ⓘ যে ঘরের তথ্য নেই সেটা খালি থাকে না — ঘরের নামটাই থাকে, যাতে পাঠানোর আগে চোখে পড়ে আর হাতে লেখা যায়।
 * ⛔ সংখ্যা ইংরেজি অঙ্কে (মালিক, ১৬ নভেম্বর); টাকা ৳ চিহ্ন আর ভারতীয় কমায়।
 */
final class MailFields
{
    /** ⓘ পর্দায় দেখানো ঘরের তালিকা — চাপলে লেখায় বসে */
    public const FIELDS = [
        '{গ্রাহকের নাম}', '{বাকি টাকা}', '{সবচেয়ে পুরনো বিলের তারিখ}', '{শেষ বিল}', '{পয়েন্ট}', '{উপহার পয়েন্ট}',
        '{বিল নম্বর}', '{বিলের টাকা}', '{টাকা}', '{সরবরাহকারী}', '{তারিখ}', '{কোম্পানি}', '{আমার নাম}',
    ];

    /**
     * @param  array<string, string>  $extra  কাগজ থেকে পাঠালে — বিল নম্বর, টাকা ইত্যাদি
     * @return array<string, string>
     */
    public function values(User $user, ?string $email, array $extra = []): array
    {
        $out = [
            '{তারিখ}' => now()->format('d-m-Y'),
            '{আমার নাম}' => (string) $user->name,
            '{কোম্পানি}' => (string) (Company::query()->whereKey(CompanyContext::id())->value('name_en') ?? ''),
        ];

        $email = mb_strtolower(trim((string) $email));

        if ($email !== '' && $user->can('customer.view')) {
            $c = Customer::query()->whereRaw('LOWER(email) = ?', [$email])->first();

            if ($c) {
                $out += $this->forCustomer($c);
            }
        }

        if ($email !== '' && ! isset($out['{গ্রাহকের নাম}']) && $user->can('supplier.view')) {
            $s = Supplier::query()->whereRaw('LOWER(email) = ?', [$email])->first();

            if ($s) {
                $out['{সরবরাহকারী}'] = $s->name();
                $out['{গ্রাহকের নাম}'] = $s->name();
            }
        }

        return array_merge($out, $extra);
    }

    /** @return array<string, string> */
    public function forCustomer(Customer $c): array
    {
        $due = (string) (DB::table('ledger_entries')->where('company_id', CompanyContext::id() ?? $c->company_id)
            ->where('party_type', Customer::drillSourceType())->where('party_id', $c->id)
            ->selectRaw('COALESCE(SUM(debit - credit), 0) b')->value('b') ?? '0');

        $oldest = SalesInvoice::acrossBranches()->where('customer_id', $c->id)->posted()->withCollected()->orderBy('trx_date')->limit(200)->get()
            ->first(fn ($b) => bccomp((string) $b->dueAmount(), '0', 2) > 0);
        $last = SalesInvoice::acrossBranches()->where('customer_id', $c->id)->posted()->latest('trx_date')->first();

        $out = [
            '{গ্রাহকের নাম}' => $c->name(),
            '{বাকি টাকা}' => self::money($due),
        ];

        if ($oldest) {
            $out['{সবচেয়ে পুরনো বিলের তারিখ}'] = $oldest->trx_date->format('d-m-Y');
        }

        if ($last) {
            $out['{শেষ বিল}'] = (string) $last->document_no.' · '.$last->trx_date->format('d-m-Y');
        }

        if (class_exists(LoyaltyLedger::class)) {
            try {
                $out['{পয়েন্ট}'] = bcadd((string) app(LoyaltyLedger::class)->balance($c->id), '0', 0);
            } catch (\Throwable) {
                // ⓘ পয়েন্ট চালু না থাকলে ঘরটা যেমন ছিল তেমন থাকে
            }
        }

        return $out;
    }

    /**
     * ⓘ লেখায় ঘর বসানো — HTML-এ বসার আগে মানগুলো নিরাপদ করা হয়।
     * ⭐ বিকল্প লেখা (NEXUS-এর পর্যালোচনা R1, Mailchimp/HubSpot-এর নিয়ম): `{গ্রাহকের নাম|গ্রাহক}` — তথ্য না থাকলে "গ্রাহক" বসে।
     * ⓘ বিকল্প ছাড়া ঘরের তথ্য না থাকলে (বা ফাঁকা হলে) ঘরের নামটাই থাকে — পর্দায় চোখে পড়ে, আর পাঠানো আটকায় ([[missing]])।
     */
    public function fill(string $text, array $values, bool $html = true): string
    {
        $values = array_filter($values, fn ($v) => trim((string) $v) !== '');
        $safe = $html ? array_map(fn ($v) => e((string) $v), $values) : $values;

        $text = (string) preg_replace_callback('/\{([^{}|\n]{1,60})\|([^{}\n]{0,60})\}/u', function ($m) use ($safe) {
            return $safe['{'.$m[1].'}'] ?? $m[2];
        }, $text);

        return strtr($text, $safe);
    }

    /**
     * ⛔ যে ঘর ভরেনি — পাঠানোর আগে এগুলো থাকলে মেইল যায় না (গ্রাহক "প্রিয় {গ্রাহকের নাম}" পান না)।
     * ⓘ জানা ঘরগুলোই ধরা হয় — লেখায় সাধারণ { } (যেমন কোড) আটকায় না।
     *
     * @return list<string>
     */
    public static function missing(string ...$texts): array
    {
        $all = implode("\n", $texts);
        $known = array_map(fn ($f) => preg_quote(trim($f, '{}'), '/'), self::FIELDS);
        preg_match_all('/\{(?:'.implode('|', $known).')(?:\|[^{}\n]{0,60})?\}/u', $all, $m);

        return array_values(array_unique($m[0]));
    }

    public static function money(string|int $v): string
    {
        // ⓘ টাকা কখনো float নয় — bcmath-এ দুই ঘর, তারপর ভারতীয় কমা (শেষ তিন অঙ্ক, তারপর দুই-দুই)
        $n = bcadd(is_numeric((string) $v) ? (string) $v : '0', '0', 2);
        $neg = str_starts_with($n, '-');
        [$int, $dec] = explode('.', ltrim($n, '-')) + [1 => '00'];
        $last3 = substr($int, -3);
        $rest = substr($int, 0, -3);
        $rest = $rest !== '' ? preg_replace('/\B(?=(\d{2})+(?!\d))/', ',', $rest).',' : '';

        return ($neg ? '-' : '').'৳'.$rest.$last3.($dec !== '00' ? '.'.$dec : '');
    }
}
