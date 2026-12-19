<?php

declare(strict_types=1);

namespace App\Modules\Beauty\Demo;

use App\Core\Engines\Booking\BookingFlow;
use App\Core\Engines\Booking\BookingRequest;
use App\Core\Engines\Booking\SlotTaken;
use App\Core\Engines\Consent\ConsentEngine;
use App\Core\Engines\Enrolment\EnrolmentEngine;
use App\Core\Engines\Queue\QueueEngine;
use App\Core\Engines\Rota\RotaRefused;
use App\Core\Engines\Settlement\SettlementEngine;
use App\Modules\Beauty\Support\BranchClock;
use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Modules\Accounts\Services\CashTillService;
use App\Modules\Beauty\Booking\ClassSeats;
use App\Modules\Beauty\Models\Academy\Batch;
use App\Modules\Beauty\Models\Academy\Course;
use App\Modules\Beauty\Models\Academy\Enrolment;
use App\Modules\Beauty\Models\Academy\Student;
use App\Modules\Beauty\Models\Appointment;
use App\Modules\Beauty\Models\BranchProfile;
use App\Modules\Beauty\Models\ClassSession;
use App\Modules\Beauty\Models\Consent;
use App\Modules\Beauty\Models\ConsentForm;
use App\Modules\Beauty\Models\Franchise\CrossRedemption;
use App\Modules\Beauty\Models\Franchise\FranchiseAgreement;
use App\Modules\Beauty\Models\Franchise\Inspection;
use App\Modules\Beauty\Models\Franchise\InspectionChecklist;
use App\Modules\Beauty\Models\Linen\LinenItem;
use App\Modules\Beauty\Models\Linen\LinenMove;
use App\Modules\Beauty\Models\QueueTicket;
use App\Modules\Beauty\Models\Review;
use App\Modules\Beauty\Models\ShopFloor\Incident;
use App\Modules\Beauty\Models\ShopFloor\ShopCheck;
use App\Modules\Beauty\Models\ShopFloor\ShopChecklist;
use App\Modules\Beauty\Linen\LinenBook;
use App\Modules\Beauty\Retention\Reviews;
use App\Modules\Beauty\Services\Franchise\FranchiseService;
use App\Modules\Beauty\Services\Franchise\InspectionService;
use App\Modules\Inventory\Services\WarehouseService;
use Carbon\CarbonImmutable;
use Illuminate\Support\Carbon;

/**
 * ⭐ নমুনা সালনের বাকি তালিকা — ডেমোতে খালি পড়ে থাকা ~২০টা পর্দায় ২–৫টা করে সারি (CO, ২০ ডিসেম্বর ২০২৬; মালিক: "দেখানো যায় না")।
 *
 * ⓘ প্রতিটা ভাগ পর্দার নিজের পথ দিয়ে লেখে — সেই ইঞ্জিন/সেবা যা পর্দার "সংরক্ষণ" ডাকে (ভর্তি, কিস্তি, হাজিরা, সারি, সম্মতি, ক্লাস,
 *   লিনেন, পরিদর্শন, ক্রস-রিডেম্পশন…); যে পর্দা নিজেই মডেলে লেখে (চেকলিস্ট, ঘটনা), সেখানে একই ঘরগুলো।
 * ⓘ প্রতিটা ভাগ নিজের চিহ্ন দেখে আগে — আবার চালালে নতুন কিছু বসে না (সারি আর সারির টোকেন কেবল দিনের, তাই নতুন দিনে আবার আসে)।
 * ⛔ এসএমএস যায় এমন কিছু নয় — অফার (রিটেনশনের এসএমএস) আর টু-ওয়ে উত্তর নমুনার ফোন নম্বরে আসল বার্তা পাঠাত; তাই ওগুলো বাদ, সারাংশে বলা।
 * ⛔ ফ্র্যাঞ্চাইজ আর ক্রস-রিডেম্পশন কেবল আরেকটা DEMO কোম্পানির সাথে — অন্য কোম্পানির খাতায় কিছু যায় না।
 */
trait DemoExtras
{

    /**
     * ⛔ শাখার প্রসঙ্গে চালানো — যে কর্মী "সব শাখা" দেখেন না, তাঁর দেখার দেয়াল খোলা শাখা ধরে ([[DataScope::viewBranchIds()]]);
     *   অন্য শাখার সারি (লিনেনের মজুদ, চেক, সারি, সম্মতি…) তখন অদৃশ্য — মজুদ বানিয়েও খুঁজে পেত না (ডেমো, ২০ ডিসেম্বর ২০২৬:
     *   LinenStock firstOrFail), আর "আগেই আছে" দেখাও ফাঁকি দিত। বিলের একই নিয়ম ([[BeautyDemoSeeder::billedDays()]])।
     */
    /**
     * সইয়ের ছবি — আসল PNG, ২০০ বাইটের বেশি ([[ConsentEngine::isSignature()]]: ছোট ছবি সই বলে ধরে না); ক্যানভাসের মতো একটা আঁকাবাঁকা দাগ,
     *   zlib দিয়ে নিজে বানানো (GD লাগে না)।
     */
    private static function signature(): string
    {
        [$w, $h] = [160, 48];
        $raw = '';
        for ($y = 0; $y < $h; $y++) {
            $raw .= "\0";
            for ($x = 0; $x < $w; $x++) {
                $line = (int) round(24 + 14 * sin($x / 9) * cos($x / 23));
                $raw .= abs($y - $line) <= 1 ? "\x10\x20\x60" : "\xff\xff\xff";
            }
        }
        $chunk = fn (string $type, string $data): string => pack('N', strlen($data)).$type.$data.pack('N', crc32($type.$data));
        $png = "\x89PNG\r\n\x1a\n".$chunk('IHDR', pack('NNCCCCC', $w, $h, 8, 2, 0, 0, 0)).$chunk('IDAT', (string) gzcompress($raw, 9)).$chunk('IEND', '');

        return 'data:image/png;base64,'.base64_encode($png);
    }

    private function asBranch(int $branch, callable $work): mixed
    {
        return CompanyContext::inBranch($branch, $work);
    }

    /**
     * @return array<string, int|string> ভাগ => কয়টা সারি বসল (০ = আগেই ছিল), বা কেন বাদ
     */
    private function extras(Company $company, ?int $by): array
    {
        $this->bengali();

        return [
            'shop_checklists' => $this->checklists(),
            'shop_checks' => $this->shopChecks($by),
            'incidents' => $this->incidents($by),
            'linen' => $this->linen($by),
            'academy' => $this->academy($by),
            'inspections' => $this->inspections($by),
            'backbar' => $this->backbar($company),
            'batch_trace' => $this->batchTrace($by),
            'queue' => $this->queue($by),
            'consent' => $this->consents($by),
            'classes' => $this->classes($by),
            'journey' => $this->journeys($by),
            'reviews' => $this->reviews(),
            'lapsed' => $this->lapsed($by),
            'franchise' => $this->franchise($company, $by),
            'offers' => 'skipped: sending an offer is a real SMS to the demo phone numbers',
            'renewals' => 'skipped: a membership sold today ends in a month; the renewal list needs older ones, and asking sends a real SMS',
            'replies' => 'skipped: guest replies come in by SMS; nothing to fake without a gateway',
        ];
    }

    /**
     * ⭐ আগের চালানোর ইংরেজি নমুনা বাংলায় (CO, ২০ ডিসেম্বর ২০২৬: মালিকের ভাষা বাংলা, অডিটে বিউটির পাতায় ইংরেজি) — পুরনো লেখা হুবহু মিলিয়ে,
     *   জায়গায় বদল; নইলে পরের চালানো বাংলা নামে নতুন সারি বসাত, ইংরেজিগুলো পাশে থেকে যেত।
     * ⛔ সই করা সম্মতির প্রশ্ন বদলায় না — ওটা সই-করা কাগজের ছবি; কেবল ফর্মের নাম।
     */
    /** ⓘ লিনেনের নমুনা চলাচলের নোট — পর্দায় দেখায়, তাই বাংলায় (আগে "demo:back") */
    private const LINEN_NOTE = ['add' => 'নমুনা — নতুন যোগ', 'use' => 'নমুনা — ব্যবহার', 'send' => 'নমুনা — লন্ড্রিতে পাঠানো', 'back' => 'নমুনা — লন্ড্রি থেকে ফেরত'];

    private function bengali(): void
    {
        $rename = function (string $model, string $column, array $map): void {
            foreach ($map as $old => $new) {
                $model::query()->withoutGlobalScope('user-branch')->where($column, $old)->update([$column => $new]);
            }
        };
        $lists = [
            'Demo — opening the salon' => ['নমুনা — দোকান খোলা', ['বাতি আর এসি চালু', 'মেঝে ঝাড়ু আর মোছা', 'প্রতিটা চেয়ারে তোয়ালে রাখা', 'ক্যাশ গোনা']],
            'Demo — hygiene round' => ['নমুনা — পরিচ্ছন্নতার চক্কর', ['যন্ত্র জীবাণুমুক্ত (অটোক্লেভ খাতা)', 'চিরুনি আর ব্রাশ জীবাণুনাশকে', 'চুল ধোয়ার বেসিন পরিষ্কার', 'ময়লার ঝুড়ি খালি']],
            'Demo — closing the salon' => ['নমুনা — দোকান বন্ধ', ['ময়লা লিনেন লন্ড্রির ব্যাগে', 'রঙের বাটি ধোয়া', 'ক্যাশ বন্ধ আর গোনা', 'দরজা তালা, অ্যালার্ম চালু']],
        ];
        foreach ($lists as $old => [$name, $items]) {
            $list = ShopChecklist::query()->where('name', $old)->first();
            if ($list === null) {
                continue;
            }
            foreach (ShopCheck::query()->withoutGlobalScope('user-branch')->where('checklist_id', $list->id)->get() as $check) {
                $answers = array_values((array) $check->answers);
                foreach ($answers as $i => $a) {
                    $answers[$i]['item'] = $items[$i] ?? $a['item'];
                    $answers[$i]['note'] = ($a['note'] ?? '') === 'Basin 2 tap leaking — called the plumber' ? 'বেসিন 2-এর কল চুইয়ে পড়ছে — মিস্ত্রি ডাকা হয়েছে' : ($a['note'] ?? '');
                }
                $check->forceFill(['answers' => $answers])->save();
            }
            $list->forceFill(['name' => $name, 'items' => $items])->save();
        }
        $rename(Incident::class, 'summary', [
            'Hot towel too hot during facial — slight redness on the cheek' => 'ফেসিয়ালে তোয়ালে বেশি গরম — গালে হালকা লাল',
            'Guest waited 25 minutes past her booking time' => 'বুকিংয়ের সময়ের পরে গ্রাহক 25 মিনিট অপেক্ষা করেছেন',
            'Hair dryer at chair 2 stopped working' => 'চেয়ার 2-এর হেয়ার ড্রায়ার বন্ধ হয়ে গেছে',
            'Colour came out darker than the swatch the guest chose' => 'গ্রাহকের বাছা নমুনার চেয়ে রং গাঢ় হয়েছে',
        ]);
        $rename(Incident::class, 'action_taken', [
            'Cold compress, aloe gel; customer fine, waived the facial fee' => 'ঠান্ডা সেঁক, অ্যালোভেরা জেল; গ্রাহক ভালো আছেন, ফেসিয়ালের দাম নেওয়া হয়নি',
            'Apologised, gave a free blow-dry voucher' => 'দুঃখপ্রকাশ, বিনা মূল্যে ব্লো-ড্রাইয়ের ভাউচার',
        ]);
        $rename(LinenMove::class, 'note', array_combine(array_map(fn (string $k): string => 'demo:'.$k, array_keys(self::LINEN_NOTE)), array_values(self::LINEN_NOTE)));
        $rename(LinenItem::class, 'name', ['Hand towel' => 'হাতের তোয়ালে', 'Client gown' => 'গ্রাহকের গাউন', 'Headband' => 'হেডব্যান্ড']);
        $rename(Course::class, 'name', ['Professional nail technician (8 weeks)' => 'পেশাদার নেইল টেকনিশিয়ান (8 সপ্তাহ)', 'Bridal make-up basics (4 weeks)' => 'ব্রাইডাল মেকআপের প্রাথমিক (4 সপ্তাহ)']);
        $rename(Batch::class, 'name', ['Nails — December evening' => 'নেইল — ডিসেম্বরের সন্ধ্যা']);
        $old = InspectionChecklist::query()->where('name', 'Demo — brand standard visit')->first();
        $old?->forceFill(['name' => 'নমুনা — ব্র্যান্ডের মান পরিদর্শন', 'items' => [
            ['text' => 'অভ্যর্থনা পরিষ্কার, ব্র্যান্ডের সাজে', 'weight' => '1'], ['text' => 'দামের তালিকা প্রধান অফিসের সাথে মেলে', 'weight' => '2'],
            ['text' => 'জীবাণুমুক্তির খাতা হালনাগাদ', 'weight' => '3'], ['text' => 'কর্মীরা পোশাকে, নামের ব্যাজসহ', 'weight' => '1'], ['text' => 'মাল মেয়াদের ভেতরে', 'weight' => '2'],
        ]])->save();
        $rename(Inspection::class, 'note', [
            'Demo visit — one badge missing' => 'নমুনা পরিদর্শন — একটা নামের ব্যাজ নেই',
            'Demo visit — old price list at the desk, two expired tubes' => 'নমুনা পরিদর্শন — ডেস্কে পুরনো দামের তালিকা, দুটো মেয়াদোত্তীর্ণ টিউব',
        ]);
        $rename(QueueTicket::class, 'name', ['Demo walk-in Lipi' => 'নমুনা ওয়াক-ইন লিপি', 'Demo walk-in Joya' => 'নমুনা ওয়াক-ইন জয়া', 'Demo walk-in Mou' => 'নমুনা ওয়াক-ইন মৌ', 'Demo walk-in Keya' => 'নমুনা ওয়াক-ইন কেয়া']);
        $rename(QueueTicket::class, 'left_reason', ['Waited too long' => 'অনেকক্ষণ অপেক্ষা', 'Price' => 'দাম', 'Wanted a particular stylist' => 'নির্দিষ্ট স্টাইলিস্ট চেয়েছিলেন']);
        $rename(ConsentForm::class, 'name', ['Demo — colour patch test' => 'নমুনা — রঙের প্যাচ টেস্ট']);
        $rename(Review::class, 'comment', ['Lovely service, will come again' => 'চমৎকার সেবা, আবার আসব', 'Good, but a little wait' => 'ভালো, তবে একটু অপেক্ষা করতে হলো', 'Colour not what I asked for' => 'যে রং চেয়েছিলাম তা হয়নি']);
        foreach (['Lapsed — Sharmin Akhter' => 'Sharmin Akhter', 'Lapsed — Dilruba Yasmin' => 'Dilruba Yasmin', 'Lapsed — Moushumi Rahman' => 'Moushumi Rahman'] as $was => $name) {
            \App\Modules\Customer\Models\Customer::query()->where('name_en', $was)->update(['name_en' => $name]);
        }
        // ⓘ হারিয়ে-যাওয়া গ্রাহকের বাংলা নাম (আগে "Lapsed — …" ইংরেজিটাই বাংলার ঘরেও বসত) — কেবল নমুনার ফোন, কেবল ইংরেজি থাকলে
        foreach ([$this->phone('5550501') => 'শারমিন আক্তার', $this->phone('5550502') => 'দিলরুবা ইয়াসমিন', $this->phone('5550503') => 'মৌসুমী রহমান'] as $phone => $bn) {
            \App\Modules\Customer\Models\Customer::query()->withoutGlobalScopes()->where('company_id', CompanyContext::id())->where('phone', $phone)->where(fn ($q) => $q->whereNull('name_bn')->orWhere('name_bn', 'like', '%Lapsed%')
                ->orWhereColumn('name_bn', 'name_en'))->update(['name_bn' => $bn]);
        }
        $rename(Student::class, 'name', ['Riya Saha' => 'রিয়া সাহা', 'Mitu Akter' => 'মিতু আক্তার', 'Sonia Khan' => 'সোনিয়া খান', 'Fatema Noor' => 'ফাতেমা নূর']);
        FranchiseAgreement::query()->where('renewal_terms', 'demo')->get()->each(function (FranchiseAgreement $a): void {
            if ((array) ($a->territory['areas'] ?? []) === ['Dhanmondi', 'Mohammadpur']) {
                $a->forceFill(['territory' => ['areas' => ['ধানমন্ডি', 'মোহাম্মদপুর']]])->save();
            }
        });
        \App\Modules\Inventory\Models\Product::query()->where('code', 'BWD-PEEL')->whereNull('name_bn')->update(['name_bn' => 'পিল সলিউশন 30 মিলি']);
    }

    private function checklists(): int
    {
        $made = 0;
        foreach ([
            ['open', 'নমুনা — দোকান খোলা', ['বাতি আর এসি চালু', 'মেঝে ঝাড়ু আর মোছা', 'প্রতিটা চেয়ারে তোয়ালে রাখা', 'ক্যাশ গোনা']],
            ['hygiene', 'নমুনা — পরিচ্ছন্নতার চক্কর', ['যন্ত্র জীবাণুমুক্ত (অটোক্লেভ খাতা)', 'চিরুনি আর ব্রাশ জীবাণুনাশকে', 'চুল ধোয়ার বেসিন পরিষ্কার', 'ময়লার ঝুড়ি খালি']],
            ['close', 'নমুনা — দোকান বন্ধ', ['ময়লা লিনেন লন্ড্রির ব্যাগে', 'রঙের বাটি ধোয়া', 'ক্যাশ বন্ধ আর গোনা', 'দরজা তালা, অ্যালার্ম চালু']],
        ] as [$kind, $name, $items]) {
            if (! ShopChecklist::query()->where('name', $name)->exists()) {
                ShopChecklist::query()->create(['kind' => $kind, 'name' => $name, 'items' => $items, 'active' => true]);
                $made++;
            }
        }

        return $made;
    }

    /** আজ আর গতকাল, দুই শাখায় খোলা আর পরিচ্ছন্নতার চেক — একদিনে এক চেকলিস্ট একবারই (পর্দার নিয়ম) */
    private function shopChecks(?int $by): int
    {
        $made = 0;
        $lists = ShopChecklist::query()->where('name', 'like', 'নমুনা —%')->whereIn('kind', ['open', 'hygiene'])->get();
        foreach ($this->branches as $branch) {
            $made += (int) $this->asBranch($branch, function () use ($branch, $lists, $by): int {
            $made = 0;
            foreach ([1, 0] as $back) {
                $day = BranchClock::today($branch)->subDays($back)->toDateString();
                foreach ($lists as $k => $list) {
                    if (ShopCheck::query()->where('branch_id', $branch)->where('checklist_id', $list->id)->whereDate('day', $day)->exists()) {
                        continue;
                    }
                    $answers = [];
                    foreach (array_values((array) $list->items) as $i => $item) {
                        // ⓘ একটা ঘর বাকি — "৩/৪" দেখাতে
                        $done = ! ($back === 0 && $k === 1 && $i === 2);
                        $answers[] = ['item' => (string) $item, 'done' => $done, 'note' => $done ? '' : 'বেসিন 2-এর কল চুইয়ে পড়ছে — মিস্ত্রি ডাকা হয়েছে'];
                    }
                    ShopCheck::query()->create(['branch_id' => $branch, 'checklist_id' => $list->id, 'day' => $day, 'answers' => $answers,
                        'item_count' => count($answers), 'done_count' => count(array_filter($answers, fn ($a) => $a['done'])), 'done_by' => $by]);
                    $made++;
                }
            }

            return $made;
            });
        }

        return $made;
    }

    private function incidents(?int $by): int
    {
        $made = 0;
        $pros = array_values($this->people);
        foreach ([
            [0, 'accident', 'medium', 3, 'ফেসিয়ালে তোয়ালে বেশি গরম — গালে হালকা লাল', 'ঠান্ডা সেঁক, অ্যালোভেরা জেল; গ্রাহক ভালো আছেন, ফেসিয়ালের দাম নেওয়া হয়নি', 0],
            [0, 'complaint', 'low', 2, 'বুকিংয়ের সময়ের পরে গ্রাহক 25 মিনিট অপেক্ষা করেছেন', 'দুঃখপ্রকাশ, বিনা মূল্যে ব্লো-ড্রাইয়ের ভাউচার', 1],
            [1, 'damage', 'low', 1, 'চেয়ার 2-এর হেয়ার ড্রায়ার বন্ধ হয়ে গেছে', null, null],
            [1, 'complaint', 'high', 0, 'গ্রাহকের বাছা নমুনার চেয়ে রং গাঢ় হয়েছে', null, 2],
        ] as $n => [$b, $kind, $severity, $back, $summary, $action, $customer]) {
            $branch = $this->branches[$b];
            $made += (int) $this->asBranch($branch, function () use ($branch, $kind, $severity, $back, $summary, $action, $customer, $n, $pros, $by): int {
                if (Incident::query()->where('summary', $summary)->exists()) {
                    return 0;
                }
                $at = CarbonImmutable::now(BranchClock::zone($branch))->subDays($back)->setTime(11 + $n, 15);
                Incident::query()->create([
                    'branch_id' => $branch, 'kind' => $kind, 'severity' => $severity, 'occurred_at' => $at->utc(),
                    'customer_id' => $customer === null ? null : $this->customers[$customer], 'professional_id' => $pros[$n % max(1, count($pros))] ?? null,
                    'summary' => $summary, 'action_taken' => $action, 'state' => 'open', 'reported_by' => $by,
                ]);

                return 1;
            });
        }

        return $made;
    }

    /** তোয়ালে, গাউন, হেডব্যান্ড — আনা, ব্যবহার, লন্ড্রিতে পাঠানো, ফেরত ([[LinenBook::move()]]) */
    private function linen(?int $by): int
    {
        $book = app(LinenBook::class);
        $items = [];
        foreach ([['হাতের তোয়ালে', 40], ['গ্রাহকের গাউন', 15], ['হেডব্যান্ড', 20]] as [$name, $min]) {
            $items[] = LinenItem::query()->firstOrCreate(['name' => $name], ['min_clean' => $min, 'active' => true]);
        }
        $made = 0;
        foreach ($this->branches as $branch) {
            $made += (int) $this->asBranch($branch, function () use ($branch, $items, $book, $by): int {
                if (LinenMove::query()->where('branch_id', $branch)->where(fn ($q) => $q->where('note', 'like', 'demo:%')->orWhere('note', 'like', 'নমুনা — %'))->exists()) {
                    return 0;
                }
                $made = 0;
                // ⓘ "যোগ" আগে — পরিষ্কারের ঘরে মাল না থাকলে ব্যবহার/লন্ড্রি থামে ([[LinenBook::EFFECT]])
                foreach ($items as $i => $item) {
                    foreach ([['add', 60 - $i * 20], ['use', 30 - $i * 8], ['send', 25 - $i * 8], ['back', 12 - $i * 4]] as [$kind, $qty]) {
                        $book->move($branch, $item, $kind, max(1, $qty), $by, self::LINEN_NOTE[$kind]);
                        $made++;
                    }
                }

                return $made;
            });
        }

        return $made;
    }

    /** নখের কোর্স, একটা চলতি ব্যাচ, চারজন ছাত্র, দুজনের প্রথম কিস্তি, দুদিনের হাজিরা ([[EnrolmentEngine]]) */
    private function academy(?int $by): int
    {
        $engine = app(EnrolmentEngine::class);
        $course = Course::query()->firstOrCreate(['code' => 'DEMO-NAIL'],
            ['name' => 'পেশাদার নেইল টেকনিশিয়ান (8 সপ্তাহ)', 'hours' => 64, 'fee' => '24000', 'installments' => 3, 'min_attendance' => 80, 'active' => true]);
        Course::query()->firstOrCreate(['code' => 'DEMO-MAKEUP'],
            ['name' => 'ব্রাইডাল মেকআপের প্রাথমিক (4 সপ্তাহ)', 'hours' => 32, 'fee' => '15000', 'installments' => 2, 'min_attendance' => 80, 'active' => true]);
        $branch = $this->branches[0];
        $start = BranchClock::today($branch)->subDays(10);
        $batch = Batch::query()->firstOrCreate(['name' => 'নেইল — ডিসেম্বরের সন্ধ্যা'], ['course_id' => $course->id, 'branch_id' => $branch,
            'starts_on' => $start->toDateString(), 'ends_on' => $start->addWeeks(8)->toDateString(), 'capacity' => 12, 'state' => 'open',
            'trainer_id' => array_values($this->people)[0] ?? null]);
        $made = 0;
        $enrolled = [];
        foreach ([['রিয়া সাহা', $this->phone('5550401')], ['মিতু আক্তার', $this->phone('5550402')], ['সোনিয়া খান', $this->phone('5550403')], ['ফাতেমা নূর', $this->phone('5550404')]] as $i => [$name, $phone]) {
            $student = Student::query()->firstOrCreate(['phone' => $phone], ['name' => $name]);
            $row = Enrolment::query()->where('batch_id', $batch->id)->where('student_id', $student->id)->first();
            if ($row === null) {
                $id = $engine->enrol((int) $batch->id, (int) $student->id, $i === 3 ? '2000' : '0', $by);
                $made++;
                $row = Enrolment::query()->findOrFail($id);
            }
            $enrolled[] = (int) $row->id;
        }
        if ($batch->state === 'open') {
            $engine->start((int) $batch->id);
        }
        $account = (int) CompanyContext::inBranch($branch, fn () => app(CashTillService::class)->ensurePrimaryTill()->account_id);
        foreach (array_slice($enrolled, 0, 2) as $i => $id) {
            CompanyContext::inBranch($branch, fn () => $engine->pay($id, '8000', $account, $by, 'bwdemo:academy:pay:'.$id));
        }
        foreach ([7, 3] as $back) {
            $engine->mark((int) $batch->id, $start->addDays(10 - $back)->toDateString(), array_slice($enrolled, 0, $back === 7 ? 4 : 3));
        }

        return $made;
    }

    /** মান-পরিদর্শনের চেকলিস্ট আর দুই শাখায় একটা করে পরিদর্শন ([[InspectionService::record()]]) */
    private function inspections(?int $by): int
    {
        $list = InspectionChecklist::query()->firstOrCreate(['name' => 'নমুনা — ব্র্যান্ডের মান পরিদর্শন'], ['active' => true, 'items' => [
            ['text' => 'অভ্যর্থনা পরিষ্কার, ব্র্যান্ডের সাজে', 'weight' => '1'], ['text' => 'দামের তালিকা প্রধান অফিসের সাথে মেলে', 'weight' => '2'],
            ['text' => 'জীবাণুমুক্তির খাতা হালনাগাদ', 'weight' => '3'], ['text' => 'কর্মীরা পোশাকে, নামের ব্যাজসহ', 'weight' => '1'],
            ['text' => 'মাল মেয়াদের ভেতরে', 'weight' => '2'],
        ]]);
        $made = 0;
        foreach ($this->branches as $i => $branch) {
            if (Inspection::query()->where('branch_id', $branch)->where('note', 'like', 'নমুনা পরিদর্শন%')->exists()) {
                continue;
            }
            $answers = $i === 0 ? ['1', '1', '1', '0', '1'] : ['1', '0', '1', '1', '0'];
            app(InspectionService::class)->record($list, $branch, null, $answers, 'নমুনা পরিদর্শন — '.($i === 0 ? 'একটা নামের ব্যাজ নেই' : 'ডেস্কে পুরনো দামের তালিকা, দুটো মেয়াদোত্তীর্ণ টিউব'), $by);
            $made++;
        }

        return $made;
    }

    /** প্রতি শাখায় পেছনের তাকের গুদাম — নইলে "ব্যাকবার ভরা" তালিকা খালি থাকে (শাখার প্রোফাইলে `backbar_warehouse_id`) */
    private function backbar(Company $company): int
    {
        $made = 0;
        foreach ($this->branches as $i => $branch) {
            $profile = BranchProfile::query()->where('branch_id', $branch)->first();
            if ($profile === null || $profile->backbar_warehouse_id !== null) {
                continue;
            }
            $wh = app(WarehouseService::class)->create(['company_id' => $company->id, 'branch_id' => $branch, 'code' => 'WH-BACKBAR-'.($i + 1),
                'name_en' => 'Backbar shelf '.($i + 1), 'name_bn' => 'পেছনের তাক '.($i + 1)]);
            $profile->forceFill(['backbar_warehouse_id' => $wh->id])->save();
            $made++;
        }
        // ⓘ তাক থাকলে রেসিপির মাল সেখান থেকেই কাটে ([[BeautyBackbarStore::warehouse()]]) — খালি তাক মানে পরের প্রতিটা বিলে "কম" সারি;
        //   তাই তাকে মাল, মূল গুদামের একই পথে ([[BeautyDemoSeeder::stockIn()]])
        $reason = \App\Modules\MasterData\Models\ReasonCode::query()->where('context', \App\Modules\MasterData\Models\ReasonCode::STOCK_ADJUSTMENT)->first();
        foreach ($this->branches as $branch) {
            $shelf = $this->shelf($branch);
            if ($reason === null || $shelf === null) {
                continue;
            }
            foreach (['TUBE' => '350', 'DEV' => '120', 'KER' => '1500', 'MASK' => '200', 'GEL' => '300'] as $code => $cost) {
                $product = \App\Modules\Inventory\Models\Product::query()->findOrFail($this->products[$code]);
                if (bccomp(app(\App\Modules\Inventory\Services\StockService::class)->floorQty($product, $shelf), '0', 4) <= 0) {
                    app(\App\Modules\Inventory\Services\StockAdjustmentService::class)->settle($product, $shelf, '40', $reason, null, null, $cost);
                }
            }
        }

        return $made;
    }

    /** শাখার পেছনের তাকের গুদাম — না থাকলে null */
    private function shelf(int $branch): ?\App\Modules\Inventory\Models\Warehouse
    {
        $id = \App\Modules\Beauty\Backbar\BeautyBackbarStore::backbarWarehouseId($branch);

        return $id === null ? null : \App\Modules\Inventory\Models\Warehouse::query()->withoutGlobalScopes()->where('company_id', CompanyContext::id())->find($id);
    }

    /**
     * ⭐ কোন ব্যাচ কার গায়ে লাগল (সারি ৯৭, "batch-trace" রিপোর্ট) — ব্যাচ-ধরা পিল সলিউশন, তাকে দুই লটে আসে, ফেসিয়ালের রেসিপিতে;
     *   আগের দুই দিনের দুটো ফেসিয়াল বাকিদের একই পথে বিল হয় — মজুদ বের হওয়ার সময়েই ব্যাচের সারি ([[BeautyBackbarStore::recordBatches()]])।
     */
    private function batchTrace(?int $by): int
    {
        $peel = \App\Modules\Inventory\Models\Product::query()->firstOrCreate(['code' => 'BWD-PEEL'],
            ['name_en' => 'Peel solution 30 ml', 'name_bn' => 'পিল সলিউশন 30 মিলি', 'is_service' => false, 'sale_price' => '0', 'status' => \App\Core\Support\DocumentStatus::CONFIRMED,
                'is_active' => true, 'track_batch' => true]);
        \App\Modules\Beauty\Models\ServiceRecipe::query()->firstOrCreate(['service_id' => $this->services['FACIAL'], 'product_id' => $peel->id], ['qty' => '1', 'unit' => 'pc']);
        $reason = \App\Modules\MasterData\Models\ReasonCode::query()->where('context', \App\Modules\MasterData\Models\ReasonCode::STOCK_ADJUSTMENT)->first();
        $batches = app(\App\Modules\Inventory\Services\BatchService::class);
        foreach ($this->branches as $branch) {
            $shelf = $this->shelf($branch);
            if ($reason === null || $shelf === null || bccomp(app(\App\Modules\Inventory\Services\StockService::class)->floorQty($peel, $shelf), '0', 4) > 0) {
                continue;
            }
            foreach ([['PEEL-2611', 6, '4'], ['PEEL-2612', 9, '20']] as [$no, $months, $qty]) {
                $lot = $batches->receive($peel, $no, now()->addMonths($months)->toDateString());
                app(\App\Modules\Inventory\Services\StockAdjustmentService::class)->settle($peel, $shelf, $qty, $reason, null, null, '180', $lot);
            }
        }
        $made = 0;
        foreach ([2, 1] as $k => $back) {
            // ⓘ জোড় ক্রমের অতিথি প্রথম শাখার ([[BeautyDemoSeeder::customers()]]: i % 2) — বিল সেই শাখায়, অতিথিও সেই শাখার (POS-এর নিয়ম)
            $id = $this->book(0, 'FACIAL', CarbonImmutable::today()->subDays($back), 600 + 2 * $k, 'bwdemo:batch:'.$k, $by);
            if ($id === null) {
                continue;
            }
            $branch = (int) Appointment::query()->whereKey($id)->value('branch_id');
            // ⓘ আগের চালানোয় বিল হয়ে থাকলে আর গোনা নয় (billOne নতুন বিল বসায় না, কেবল পথ মিলিয়ে true দেয় — CO: "প্রতিবার 2")
            $had = Appointment::query()->whereKey($id)->whereNotNull('sales_invoice_id')->exists();
            $billed = CompanyContext::inBranch($branch, fn (): bool => $this->billOne($id, $branch, 1, 600 + $k, $by));
            $made += (int) ($billed && ! $had);
        }

        return $made;
    }

    /** আজকের ওয়াক-ইন সারি — চারটা টোকেন, দুজন অপেক্ষা না করে চলে গেলেন (কারণসহ; "হারানো ওয়াক-ইন" রিপোর্ট) */
    private function queue(?int $by): int
    {
        $engine = app(QueueEngine::class);
        $made = 0;
        foreach ($this->branches as $b => $branch) {
            $made += (int) $this->asBranch($branch, function () use ($engine, $b, $branch, $by): int {
                $day = CarbonImmutable::today()->toDateString();
                if (QueueTicket::query()->where('branch_id', $branch)->whereDate('day', $day)->where('name', 'like', 'নমুনা %')->exists()) {
                    return 0;
                }
                $ids = [];
                foreach ([['নমুনা ওয়াক-ইন লিপি', 'CUT'], ['নমুনা ওয়াক-ইন জয়া', 'THREAD'], ['নমুনা ওয়াক-ইন মৌ', 'MANI'], ['নমুনা ওয়াক-ইন কেয়া', 'BLOW']] as [$name, $code]) {
                    $ids[] = $engine->issue($branch, ['name' => $name, 'phone' => null, 'services' => [], 'service_ids' => [$this->services[$code]],
                        'priority' => 'normal', 'created_by' => $by]);
                }
                $engine->leave($ids[1], $b === 0 ? 'অনেকক্ষণ অপেক্ষা' : 'দাম');
                $engine->leave($ids[3], 'নির্দিষ্ট স্টাইলিস্ট চেয়েছিলেন');

                return count($ids);
            });
        }

        return $made;
    }

    /** সম্মতির ফর্ম আর আজকের বুকিংয়ের তিনটা সম্মতি — দুটো সই করা ([[ConsentEngine]]) */
    private function consents(?int $by): int
    {
        $engine = app(ConsentEngine::class);
        $formId = ConsentForm::query()->where('name', 'নমুনা — রঙের প্যাচ টেস্ট')->value('id')
            ?? $engine->saveForm(null, 'নমুনা — রঙের প্যাচ টেস্ট', "48 ঘণ্টা আগে প্যাচ টেস্ট করেছেন? *\nচুলের রঙে কোনো অ্যালার্জি? *\nগর্ভবতী, বা বুকের দুধ খাওয়াচ্ছেন?", true, true, $by);
        $made = 0;
        $branch = $this->branches[0];
        // ⓘ একবারই — "আজ থেকে" জানালা রোজ সরে, তাই প্রতি চালানোয় নতুন একটা বুকিং ধরত (CO: "প্রতিবার 1"); নমুনার ফর্মে কিছু থাকলে আর নয়
        if (Consent::query()->withoutGlobalScope('user-branch')->where('form_id', $formId)->exists()) {
            return 0;
        }
        $today = Appointment::query()->where('branch_id', $branch)->where('notes', 'demo')
            ->where('starts_at', '>=', CarbonImmutable::today()->subDay()->toDateTimeString())->orderBy('starts_at')->limit(3)->get();
        foreach ($today as $i => $a) {
            $made += (int) $this->asBranch($branch, function () use ($engine, $formId, $branch, $a, $i, $by): int {
                if (Consent::query()->where('appointment_id', $a->id)->exists()) {
                    return 0;
                }
                $id = $engine->open((int) $formId, ['branch_id' => $branch, 'signer_name' => null, 'phone' => null, 'ticket_id' => null, 'booking_id' => (int) $a->id, 'created_by' => $by]);
                if ($i < 2) {
                    $engine->sign($id, ['q1' => 'yes', 'q2' => 'no', 'q3' => 'no'], (string) (\App\Modules\Customer\Models\Customer::query()->find($a->customer_id)?->name() ?? 'Guest'), self::signature(), $i === 0);
                }

                return 1;
            });
        }

        return $made;
    }

    /** দুটো যোগব্যায়াম ক্লাস, সামনের দুই দিনে, প্রতিটায় দু–তিনজন ([[ClassSeats]]) */
    private function classes(?int $by): int
    {
        $seats = app(ClassSeats::class);
        $made = 0;
        $branch = $this->branches[0];
        // ⓘ দুই সন্ধ্যায় ৬টায় — সালন ১০টা থেকে ৮টা খোলা ([[BeautyDemoSeeder::OPENS]])
        foreach ([1, 2] as $n) {
            $starts = CarbonImmutable::parse(BranchClock::today($branch)->addDays($n)->toDateString().' 18:00', BranchClock::zone($branch))->utc();
            try {
                $class = $seats->schedule((int) CompanyContext::id(), $branch, $this->services['YOGA'], null, $starts, 12, $by, 'bwdemo:class:'.$n);
            } catch (SlotTaken) {
                continue;
            }
            foreach (array_slice($this->customers, $n * 3, $n + 1) as $k => $customer) {
                if ($seats->taken($class) > $k) {
                    continue;
                }
                $seats->seat($class, $customer, $by, 'bwdemo:class:'.$n.':'.$k);
                $made++;
            }
        }

        return $made;
    }

    /** আজকের দুটো স্পা-দিন (বহু সেবার বুকিং) — একজন এসেছেন, একজন সেবায় ("যাত্রাপথ" দেখায় কেবল বহু সেবার বুকিং) */
    private function journeys(?int $by): int
    {
        $made = 0;
        foreach ([['FACIAL', 'MANI', 'BLOW'], ['MASSAGE', 'PEDI']] as $n => $codes) {
            $key = 'bwdemo:journey:'.CarbonImmutable::today()->toDateString().':'.$n;
            if (Appointment::query()->where('idempotency_key', $key)->exists()) {
                continue;
            }
            $branch = $this->branches[0];
            $lines = array_map(fn (string $c): array => ['service_id' => $this->services[$c]], $codes);
            $free = $this->booking->freeStarts($branch, $lines, CarbonImmutable::today(), false, 15, 60);
            if ($free === []) {
                continue;
            }
            $pick = $free[min(count($free) - 1, $n * 2)];
            // ⓘ খালি শুরুর সারিগুলো চাওয়া সেবার একই ক্রমে ([[BookingEngine::freeStarts()]]) — প্রতিটার কর্মী সেখান থেকেই
            $placed = array_map(fn ($l, string $c): array => ['service_id' => $this->services[$c], 'professional_id' => $l->professionalId], $pick['lines'], $codes);
            try {
                $id = $this->booking->book(new BookingRequest((int) CompanyContext::id(), $branch, $this->customers[10 + 2 * $n], 'desk', $pick['starts_at'], $placed, false, $by, 'demo'), $key);
            } catch (SlotTaken) {
                continue;
            }
            $this->flow->move($id, BookingFlow::ARRIVED, $by);
            if ($n === 0) {
                $this->flow->move($id, BookingFlow::IN_SERVICE, $by);
            }
            $made++;
        }

        return $made;
    }

    /** শেষ হওয়া নমুনার বুকিংয়ে মতামতের অনুরোধ (রসিদের একই সারি) আর তিনটার উত্তর ([[Reviews::answer()]]) */
    private function reviews(): int
    {
        $made = 0;
        // ⓘ একবারই — "সবচেয়ে আগের ৫টা" পরের চালানোয় বদলায় (হারানো গ্রাহকের পুরনো বিল এর পরে বসে, তাই পরের বার আগে আসে; Mac রান bq3: 5 → 8)
        $demo = Appointment::query()->where('notes', 'demo')->select('id');
        if (Review::query()->withoutGlobalScope('user-branch')->whereIn('appointment_id', $demo)->exists()) {
            return 0;
        }
        $done = Appointment::query()->where('notes', 'demo')->where('state', BookingFlow::COMPLETED)->whereNotNull('customer_id')->orderBy('starts_at')->limit(5)->get();
        foreach ($done as $i => $a) {
            $made += (int) $this->asBranch((int) $a->branch_id, function () use ($a, $i): int {
                $made = 0;
                $review = Review::query()->where('appointment_id', $a->id)->first();
                if ($review === null) {
                    $review = Review::query()->create(['branch_id' => (int) $a->branch_id, 'customer_id' => (int) $a->customer_id, 'appointment_id' => (int) $a->id,
                        'token_hash' => hash('sha256', 'bwdemo-review-'.$a->public_id), 'asked_at' => now()]);
                    $made = 1;
                }
                if ($review->answered_at === null && $i < 3) {
                    app(Reviews::class)->answer($review, [5, 4, 2][$i], ['চমৎকার সেবা, আবার আসব', 'ভালো, তবে একটু অপেক্ষা করতে হলো', 'যে রং চেয়েছিলাম তা হয়নি'][$i]);
                }

                return $made;
            });
        }

        return $made;
    }

    /**
     * হারানো গ্রাহক — তিনজন, শেষ এসেছিলেন ৭০, ১০০ আর ১৩০ দিন আগে (৬০/৯০/১২০ দিনের তিন দাগ), তারপর আর না।
     * ⓘ সেই দিনে কর্মীর শিফট বসিয়ে ([[RotaEngine::put()]]), বুকিং আর বিল বাকিদের একই পথে
     */
    private function lapsed(?int $by): int
    {
        $made = 0;
        foreach ([[70, 'Sharmin Akhter', $this->phone('5550501')], [100, 'Dilruba Yasmin', $this->phone('5550502')], [130, 'Moushumi Rahman', $this->phone('5550503')]] as $n => [$back, $name, $phone]) {
            $key = 'bwdemo:lapsed:'.$n;
            if (Appointment::query()->where('idempotency_key', $key)->exists()) {
                continue;
            }
            $branch = $this->branches[$n % 2];
            $customer = app(\App\Core\Contracts\CustomerByPhone::class)->forPhone((int) CompanyContext::id(), $phone, $name, $branch);
            $day = CarbonImmutable::today()->subDays($back);
            foreach ($this->people as $pro) {
                try {
                    $this->rota->put((int) $pro, $branch, $day->toDateString(), '10:00', '19:00', [], $by);
                } catch (RotaRefused|\Illuminate\Validation\ValidationException) {
                    // ⓘ অন্য শাখায় বা আগেই বসানো
                }
            }
            $free = $this->booking->freeStarts($branch, [['service_id' => $this->services['CUT']]], $day, false, 15, 60);
            if ($free === []) {
                continue;
            }
            $pick = $free[0];
            $placed = array_map(fn ($l): array => ['service_id' => $this->services['CUT'], 'professional_id' => $l->professionalId], $pick['lines']);
            try {
                $id = $this->booking->book(new BookingRequest((int) CompanyContext::id(), $branch, (int) $customer, 'desk', $pick['starts_at'], $placed, false, $by, 'demo'), $key);
            } catch (SlotTaken) {
                continue;
            }
            $made += (int) CompanyContext::inBranch($branch, fn (): bool => $this->billOne($id, $branch, 1, 500 + $n, $by));
        }

        return $made;
    }

    /**
     * ফ্র্যাঞ্চাইজ চুক্তি (তথ্যপত্র ২০ দিন আগে, সই আজ) আর তিনটা ক্রস-রিডেম্পশন — কেবল আরেকটা DEMO কোম্পানির সাথে।
     *
     * @return int|string
     */
    private function franchise(Company $company, ?int $by): int|string
    {
        // ⓘ ফ্র্যাঞ্চাইজি আরেকটা সালন — বিউটি চালু এমন নমুনা কোম্পানি; Managio ডেমোয় অন্য ধরনের ডেমো বিজনেস (মোবাইল, ফার্মেসি…)
        //   DEMO দিয়েই শুরু, ওদের কাউকে ফ্র্যাঞ্চাইজি বানানো নয় (CO, ২০ ডিসেম্বর ২০২৬)
        $partner = Company::query()->withoutGlobalScopes()->where('id', '!=', $company->id)->where('is_active', true)
            ->whereRaw("UPPER(code) LIKE 'DEMO%'")->orderBy('id')->get()
            ->first(fn (Company $c): bool => (bool) CompanyContext::forCompany((int) $c->id, fn () => app(\App\Core\Services\SettingsService::class)->get('beauty.enabled', false)));
        if ($partner === null) {
            return 'skipped: no second DEMO salon (Beauty on) to be the franchisee (franchise and redemptions touch both books)';
        }
        $made = 0;
        $agreement = FranchiseAgreement::query()->where('franchisee_company_id', $partner->id)->where('renewal_terms', 'demo')->first();
        if ($agreement === null) {
            $agreement = FranchiseAgreement::query()->create([
                'franchisee_company_id' => $partner->id, 'type' => 'unit', 'parent_agreement_id' => null,
                'document_no' => 'FRA-'.now()->format('Y').'-'.str_pad((string) (FranchiseAgreement::query()->count() + 1), 4, '0', STR_PAD_LEFT),
                'territory' => ['areas' => ['ধানমন্ডি', 'মোহাম্মদপুর']], 'exclusive' => true, 'opening_schedule' => [['by' => now()->addMonths(3)->toDateString(), 'count' => 1]],
                'initial_fee' => '500000', 'royalty' => ['mode' => 'percent', 'percent' => '6', 'redemption_percent' => '80'], 'marketing_percent' => '2',
                'price_mode' => 'suggested', 'data_sharing' => 'none', 'exit_data' => 'franchisee', 'starts_on' => now()->toDateString(),
                'ends_on' => now()->addYears(5)->toDateString(), 'renewal_terms' => 'demo', 'state' => 'draft', 'created_by' => $by,
            ]);
            $made++;
        }
        $service = app(FranchiseService::class);
        // ⓘ তথ্যপত্র ৩০ দিন আগে, প্রাপ্তি স্বীকার পরদিন, তারপর ভাবার দিন পেরিয়ে সই — সইয়ের নিজের শর্তগুলো ([[FranchiseService::sign()]])
        if ($agreement->state === 'draft') {
            $disclosure = $service->disclose($agreement, 'v1', Carbon::now()->subDays(30), null, $by);
            $service->acknowledge($disclosure, Carbon::now()->subDays(29));
            $agreement->refresh();
        }
        if ($agreement->state === 'disclosed') {
            $service->sign($agreement, Carbon::now());
        }
        if (! CrossRedemption::query()->where('reference', 'like', 'DEMO-XR-%')->exists()) {
            $settlement = app(SettlementEngine::class);
            foreach ([['3000', 4], ['1500', 2], ['2500', 1]] as $n => [$value, $back]) {
                $settlement->redeemElsewhere((int) $partner->id, null, CrossRedemption::KINDS[0], null, 'DEMO-XR-'.($n + 1), $value, CarbonImmutable::now()->subDays($back), $by);
                $made++;
            }
        }

        return $made;
    }
}
