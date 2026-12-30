<?php

declare(strict_types=1);

namespace App\Modules\Sales\Services;

use App\Core\ListFilter\FilterSet;
use App\Core\Services\PartyRegistry;
use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Modules\Sales\Models\PrintJob;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * রসিদের সারি — কাগজটা ছাপা হলো কি না, আর কতবার।
 *
 * ── কেন এটা একটা "কিউ" নামে, অথচ কোনো ডেমন নেই ───────────────────────
 * ছাপা হয় ব্রাউজারে: সার্ভার PDF বানায়, ব্রাউজার ছাপে। সার্ভারের পক্ষে
 * কাউন্টারের প্রিন্টারে পৌঁছানোর কোনো পথ নেই, তাই "পরে নিজে থেকে ছেপে
 * দেবে" বলে কিছু হয় না — আর সেটা ভান করলে ক্যাশিয়ার অপেক্ষা করতেন
 * এমন কিছুর জন্য যা কখনো ঘটত না।
 *
 * সারিটা তাই মানুষের জন্য: কোন কাগজগুলো এখনো বেরোয়নি তার তালিকা,
 * প্রিন্টার ঠিক হলে যেখান থেকে আবার চাপা যায়। কাজটা যন্ত্রের নয়,
 * মনে রাখার।
 *
 * ── কেন গোনাটা এখানে ────────────────────────────────────────────────
 * দ্বিতীয়বার ছাপা কাগজে DUPLICATE বসতে হবে, নাহলে একই বিলের দুইটা
 * একরকম কাগজ ঘোরে আর কোনটা আসল তা বলার উপায় থাকে না।
 */
final class PrintQueue
{
    /** ছাপার সীমা যে কাগজে খাটে — বিল আর চালান ([[mayPrint()]]) */
    public const LIMITED = [PrintJob::INVOICE, PrintJob::CHALLAN];

    public function __construct(private readonly SettingsService $settings) {}

    /**
     * কাগজটা সারিতে তোলা — বিক্রয় শেষ হওয়ার মুহূর্তে।
     *
     * একই কাগজ দ্বিতীয়বার তুললে নতুন সারি হয় না; আগেরটাই ফেরে, তার
     * গোনা নিয়ে। নাহলে "কতবার ছাপা হলো" প্রশ্নের উত্তর সারি গুনে
     * বের করতে হত, আর ব্যর্থ চেষ্টাগুলোও গোনা হয়ে যেত।
     */
    public function queue(string $type, int $id, string $paper, ?string $documentNo = null): PrintJob
    {
        /*
         * ⛔ ডিলার-দেয়াল ছাড়া খোঁজা (১১ অক্টোবর ২০২৬, PR #17 রিভিউ ⛔২)। ⓘ দেয়াল ([[PrintJob::applyDealerWall()]]) কেবল বিল
         * আর চালানের সারি চেনে; অর্ডার, DO, গেট পাস আর রসিদও এখন সারিতে ওঠে। দেয়ালের ভিতরের বিক্রয়কর্মী দ্বিতীয়বার ছাপলে
         * `firstOrCreate` আগের সারিটা দেখত না, আবার বসাতে যেত, আর `uq_sal_print_job_document` → ৫০০। ⭐ এই সারিটা
         * হিসাবের খাতা, দেখার তালিকা নয় — কাগজটা খোলার অনুমতি ছাপার দরজাই আগে যাচাই করেছে; কোম্পানির দেয়াল থাকে।
         */
        return DB::transaction(fn () => PrintJob::query()->withoutGlobalScopes([PrintJob::DEALER_WALL, 'user-branch'])->firstOrCreate(
            [
                'document_type' => $type,
                'document_id' => $id,
                'paper' => $paper,
            ],
            [
                'company_id' => CompanyContext::id(),
                'branch_id' => CompanyContext::branchId(),
                'document_no' => $documentNo,
                'status' => PrintJob::WAITING,
                'printed_count' => 0,
                'created_by' => auth()->id(),
            ],
        ));
    }

    /**
     * আর কি ছাপা যাবে — নাকি সীমা পেরিয়ে গেছে।
     *
     * ── কেন সীমাটা লাগে ─────────────────────────────────────────────
     * গোনা ও DUPLICATE ছাপ আগেই ছিল, কিন্তু দুইটাই **নিষ্ক্রিয়**: তারা
     * বলে দেয় কাগজটা দ্বিতীয়বার ছাপা, কেউ আটকায় না। কর্মী চাইলে
     * বিশবার ছাপতে পারতেন, আর প্রতিটাতেই DUPLICATE বসত — যেটা কেউ
     * পড়ে না, কারণ সব কপিতেই লেখা।
     *
     * ── কেন ডিফল্টে সীমা নেই ────────────────────────────────────────
     * শূন্য মানে অসীম, আর সেটাই ডিফল্ট। চালু ব্যবস্থায় হঠাৎ একটা সীমা
     * বসালে যিনি রোজ তিনটা কপি ছাপেন তাঁর কাজ কাল সকালে থেমে যেত, আর
     * তিনি ভাবতেন আপগ্রেডে কিছু ভেঙেছে। সংখ্যাটা মালিকের সিদ্ধান্ত —
     * এক ডিপোর "যথেষ্ট" আরেকটার "কম"।
     *
     * ── কেন অনুমতি দিয়ে ছাড়ানো যায় ─────────────────────────────────
     * প্রিন্টার কাগজ চিবিয়ে ফেলে, কালি ফুরিয়ে যায়, ক্রেতা কপি হারান।
     * সীমাটা যদি কেউই ছাড়াতে না পারে, তবে বাস্তবে ওই কাগজটা আর
     * কোনোদিন ছাপা যেত না — আর তখন কেউ বিলটা বাতিল করে নতুন বিল
     * কাটতেন, যেটা অনেক বেশি ক্ষতিকর।
     */
    public function mayPrint(PrintJob $job): bool
    {
        /*
         * ⛔ সীমা কেবল বিল আর চালানে — আগের মতোই (fe, ১১ অক্টোবর ২০২৬, PR #17 রিভিউ ⚠️১১)। ⓘ অর্ডার, DO, গেট পাস আর রসিদ
         * এখন গোনায় আছে, তাই DUPLICATE বসে; কিন্তু ফ্রিজে নতুন করে আটকানো চলে না — সীমা বসানো কোম্পানিতে গেটের তৃতীয়
         * ছাপাটা হঠাৎ থেমে যেত। সীমা এগুলোয় নেবে কি না, সেটা মালিকের পরের সিদ্ধান্ত।
         */
        if (! in_array($job->document_type, self::LIMITED, true)) {
            return true;
        }

        $limit = (int) $this->settings->get('sales.reprint_limit', 0);

        if ($limit <= 0 || $job->printed_count < $limit) {
            return true;
        }

        return auth()->user()?->can('sales.reprint.override') === true;
    }

    /**
     * সীমা পেরোলে থামাও।
     *
     * বার্তায় সংখ্যাটা থাকে, কারণ "আর ছাপা যাবে না" পড়ে কেউ বোঝে না
     * কতবার হয়েছে বা কার কাছে গেলে হবে।
     */
    public function assertMayPrint(PrintJob $job): void
    {
        if ($this->mayPrint($job)) {
            return;
        }

        throw ValidationException::withMessages([
            'print' => __('sales::validation.reprint_limit_reached', [
                'no' => $job->document_no ?: '',
                'count' => $job->printed_count,
            ]),
        ]);
    }

    /**
     * কাগজটা সত্যিই বেরিয়েছে — গোনা এক বাড়ে।
     *
     * ছাপার অনুরোধ সফল হলেই ডাকা হয়, PDF তৈরি হওয়ার পর। আগে ডাকলে
     * ব্যর্থ চেষ্টাও গোনা হত, আর দ্বিতীয় সত্যিকারের কাগজে DUPLICATE
     * বসত না — অথচ প্রথমটা কখনো বেরোয়ইনি।
     */
    public function printed(PrintJob $job): PrintJob
    {
        return DB::transaction(fn () => $this->count($job, $this->lock($job)));
    }

    /**
     * ⭐ ছাপার জায়গা নেওয়া — সীমা দেখা আর গোনা বাড়ানো একই তালার ভিতরে (১৩ অক্টোবর ২০২৬, Sales লাইন-ধরা নিরীক্ষা;
     * [[TwoPrintsAtOnceAreNotBothOriginalsTest]])।
     *
     * ⛔ আগে সীমা দেখা হত তালা ছাড়া পড়া সারিতে ([[mayPrint()]]), আর গোনা লেখা হত সেই বাসি কপির `printed_count + 1`। একই বিল
     * দুই ট্যাবে একসাথে ছাপলে দুইটাই ০ দেখত: দুইটাই সীমা পেরোত, দুইটাই DUPLICATE ছাড়া "আসল" ছাপা হত, আর গোনা হত ১ — দুইটা
     * আসল কাগজ, খাতায় একটা। ⓘ এখন দ্বিতীয়জন প্রথমজনের কমিট পর্যন্ত অপেক্ষা করেন, তাজা গোনা দেখেন: ২য় ছাপা, বা সীমা পেরোলে থামা।
     *
     * ফেরে তাজা সারি — `printed_count` = এইবারেরটা সহ; ১-এর বেশি মানে এই কাগজ DUPLICATE। ⚠️ লেনদেনের ভিতরে ডাকুন যদি কাগজ
     * আঁকা ব্যর্থ হলে গোনাটাও ফেরাতে চান ([[SalesPrintController::pdf()]])।
     */
    public function claim(PrintJob $job): PrintJob
    {
        return DB::transaction(function () use ($job): PrintJob {
            $fresh = $this->lock($job);
            $this->assertMayPrint($fresh);

            return $this->count($job, $fresh);
        });
    }

    /** ⓘ তালাসহ তাজা সারি — দেয়াল ছাড়া, [[reread()]]-এর একই কারণে */
    private function lock(PrintJob $job): PrintJob
    {
        return PrintJob::query()->withoutGlobalScopes([PrintJob::DEALER_WALL, 'user-branch'])->lockForUpdate()->findOrFail($job->getKey());
    }

    /**
     * গোনা এক বাড়ানো — তাজা (তালাবন্ধ) সারির ওপর, মডেলের `update()` দিয়ে যাতে অডিটে ৩ → ৪ থাকে।
     * ⓘ হাতের কপিটাও তাজা করা হয়, যাতে ডাকা জায়গা বাসি গোনা নিয়ে না থাকে।
     */
    private function count(PrintJob $job, PrintJob $fresh): PrintJob
    {
        $fresh->update([
            'status' => PrintJob::PRINTED,
            'printed_count' => $fresh->printed_count + 1,
            'printed_at' => now(),
            'failure' => null,
        ]);

        $job->setRawAttributes($fresh->getAttributes(), true);

        return $fresh;
    }

    /** চেষ্টা ব্যর্থ — কারণসহ, কারণ কাগজ ফুরানো আর প্রিন্টার বন্ধ এক নয়। */
    public function failed(PrintJob $job, string $reason): PrintJob
    {
        $job->update([
            'status' => PrintJob::FAILED,
            'failure' => mb_substr($reason, 0, 255),
        ]);

        return $this->reread($job);
    }

    /**
     * ⛔ আবার পড়া — দেয়াল ছাড়া, [[queue()]]-এর একই কারণে। ⓘ `$job->fresh()` দেয়ালসহ খোঁজে; দেয়ালের ভিতরের মানুষের
     * অর্ডার/রসিদের সারি তখন `null`, আর ফেরার ধরন `PrintJob` বলে প্রথম ছাপাতেই ৫০০ (১১ অক্টোবর ২০২৬)।
     */
    private function reread(PrintJob $job): PrintJob
    {
        return PrintJob::query()->withoutGlobalScopes([PrintJob::DEALER_WALL, 'user-branch'])->findOrFail($job->getKey());
    }

    /**
     * এখনো যেগুলো বেরোয়নি — কাউন্টারের পর্দায় দেখানোর জন্য।
     *
     * ── কেন পাতা ভাগ (১২ সেপ্টেম্বর ২০২৬) ───────────────────────────
     * খালি থাকাই স্বাভাবিক, তাই সীমাহীন তালিকাটা নিরীহ মনে হত। কিন্তু
     * এই পর্দার **কাজই** সেই দিনটা, যেদিন কিছু বেরোচ্ছে না — প্রিন্টার
     * বিগড়েছে, বা কাগজ শেষ। ঠিক তখনই সারি জমে, আর জমতে থাকে যতক্ষণ
     * না কেউ খেয়াল করেন। অর্থাৎ তালিকাটা লম্বা হয় কেবল সেই মুহূর্তে
     * যখন পর্দাটা খুলতেই হবে — আর তখনই সেটা সবচেয়ে ভারী।
     *
     * ⚠️ ক্রমটা `id` ধরে, অর্থাৎ **পুরনোটা আগে**, আর সেটা বদলায়নি:
     * সারিতে যে আগে দাঁড়িয়েছে সে আগে বেরোবে। পাতা ভাগ ক্রমটা ছোঁয় না।
     *
     * ⭐ `$term` — টুলবারের খোঁজা, কাগজের নম্বর ধরে (১৯ সেপ্টেম্বর ২০২৬)।
     * ⓘ ফাঁকা হলে আগের মতোই গোটা সারি।
     *
     * @return LengthAwarePaginator<int, PrintJob>
     */
    public function pending(?string $term = null, ?FilterSet $filters = null)
    {
        $term = trim((string) $term);

        return $this->waitingFor($term)
            ->tap(fn ($q) => $filters?->apply($q, request()))
            ->orderBy('id')
            ->paginate(\App\Core\Support\PerPage::of())
            ->withQueryString();
    }

    /**
     * ⓘ ছাঁকনির আগের তালিকা — প্যানেলের গোনাও এটা থেকেই ([[PrintQueueController]])।
     *
     * @return \Illuminate\Database\Eloquent\Builder<PrintJob>
     */
    public function waitingFor(string $term): \Illuminate\Database\Eloquent\Builder
    {
        return PrintJob::query()->waiting()->when($term !== '', fn ($q) => $q->where('document_no', 'like', "%{$term}%"));
    }

    /**
     * কাগজ → গ্রাহক কোথায় — ধরন প্রতি টেবিল আর গ্রাহকের ঘর। গেট পাসের গ্রাহক তার চালানে।
     *
     * @var array<string, array{0: string, 1: string}>
     */
    private const CUSTOMER_OF = [
        PrintJob::INVOICE => ['sal_invoices', 'customer_id'],
        PrintJob::CHALLAN => ['sal_challans', 'customer_id'],
        PrintJob::CHALLAN_GATEPASS => ['sal_challans', 'customer_id'],
        PrintJob::ORDER => ['sal_orders', 'customer_id'],
        PrintJob::DELIVERY_ORDER => ['sal_delivery_orders', 'customer_id'],
        PrintJob::RECEIPT => ['sal_collections', 'customer_id'],
        PrintJob::GATE_PASS => ['sal_gate_passes', 'delivery_challan_id'],
    ];

    /**
     * ⭐ সারির কাগজের গ্রাহক, পয়েন্টসহ — "নাম · পয়েন্ট", নম্বরের পাশে (মালিক, ১৯ অক্টোবর ২০২৬: *"অনেক জায়গায় তালিকায়
     * শুধু ভাউচার নম্বর দেওয়া। সেখানে নম্বরের পাশে গ্রাহকের নাম আর পয়েন্টের নাম দিলে সহজে বোঝা যায়।"*)।
     *
     * ⚠️ গোটা পাতার জন্য একবারে: কাগজের ধরন প্রতি একটা প্রশ্ন (বড়জোর সাতটা), তারপর গ্রাহকের নাম আর জায়গা একসাথে
     * ([[PartyRegistry::labelsOf()]]) — সারি ধরে কখনো নয়। ⓘ অচেনা ধরন, মুছে যাওয়া কাগজ বা গ্রাহক না থাকলে সারিটা কেবল নম্বর।
     *
     * @param  iterable<PrintJob>  $jobs
     * @return array<int, string>  সারির id => "নাম · পয়েন্ট"
     */
    public function partiesOf(iterable $jobs): array
    {
        $ids = [];

        foreach ($jobs as $job) {
            if (isset(self::CUSTOMER_OF[$job->document_type]) && (int) $job->document_id > 0) {
                $ids[$job->document_type][] = (int) $job->document_id;
            }
        }

        /** @var array<string, int> "ধরন:কাগজ" => গ্রাহক */
        $customerOf = [];

        foreach ($ids as $type => $documentIds) {
            [$table, $column] = self::CUSTOMER_OF[$type];

            $query = DB::table($table.' as d')
                ->where('d.company_id', CompanyContext::id())
                ->whereIn('d.id', array_values(array_unique($documentIds)));

            // ⓘ গেট পাসের নিজের গ্রাহক নেই — যে চালানের, তার
            $rows = $type === PrintJob::GATE_PASS
                ? $query->join('sal_challans as c', 'c.id', '=', 'd.delivery_challan_id')->pluck('c.customer_id', 'd.id')
                : $query->pluck('d.'.$column, 'd.id');

            foreach ($rows as $documentId => $customerId) {
                if ((int) $customerId > 0) {
                    $customerOf[$type.':'.$documentId] = (int) $customerId;
                }
            }
        }

        if ($customerOf === []) {
            return [];
        }

        $labels = app(PartyRegistry::class)->labelsOf(array_map(
            fn (int $customerId) => ['customer', $customerId],
            array_values(array_unique($customerOf)),
        ));

        $parties = [];

        foreach ($jobs as $job) {
            $customerId = $customerOf[$job->document_type.':'.$job->document_id] ?? null;
            $label = $customerId === null ? null : ($labels['customer:'.$customerId] ?? null);

            if ($label !== null) {
                $parties[(int) $job->id] = $label;
            }
        }

        return $parties;
    }
}
