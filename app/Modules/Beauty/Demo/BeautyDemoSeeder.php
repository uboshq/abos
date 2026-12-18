<?php

declare(strict_types=1);

namespace App\Modules\Beauty\Demo;

use App\Core\Contracts\CustomerByPhone;
use App\Core\Engines\Booking\BookingEngine;
use App\Core\Engines\Booking\BookingFlow;
use App\Core\Engines\Booking\BookingRequest;
use App\Core\Engines\Booking\SlotTaken;
use App\Core\Engines\Rota\RotaEngine;
use App\Core\Engines\Rota\RotaRefused;
use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Core\Support\DocumentStatus;
use App\Models\Branch;
use App\Models\Company;
use App\Modules\Accounts\Services\CashTillService;
use App\Modules\Beauty\Models\Appointment;
use App\Modules\Beauty\Models\BranchProfile;
use App\Modules\Beauty\Models\Commission\CommissionPlan;
use App\Modules\Beauty\Models\Commission\PayTerm;
use App\Modules\Beauty\Models\MembershipPlan;
use App\Modules\Beauty\Models\PackagePlan;
use App\Modules\Beauty\Models\Professional;
use App\Modules\Beauty\Models\ProfessionalBranch;
use App\Modules\Beauty\Models\ProfessionalSkill;
use App\Modules\Beauty\Models\Resource;
use App\Modules\Beauty\Models\ResourceType;
use App\Modules\Beauty\Models\Service;
use App\Modules\Beauty\Models\ServiceCategory;
use App\Modules\Beauty\Models\ServiceNeed;
use App\Modules\Beauty\Models\ServiceRecipe;
use App\Modules\Beauty\Models\ServiceSkill;
use App\Modules\Beauty\Models\Skill;
use App\Modules\Beauty\Services\BeautyCheckout;
use App\Modules\Inventory\Models\Product;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\Inventory\Services\StockAdjustmentService;
use App\Modules\MasterData\Models\ReasonCode;
use App\Modules\Sales\Models\SalesInvoice;
use App\Modules\Sales\Services\PosService;
use Carbon\CarbonImmutable;

/**
 * ⭐ বিউটির নমুনা সালন (মালিক ডেমোতে দেখবেন, CO ১৯ ডিসেম্বর ২০২৬) — `php artisan beauty:demo {company} --demo`:
 *   ২ শাখা (খোলার সময়সহ), ৫ ভাগে ১২ সেবা (সময়, রং বসার অপেক্ষা, রেসিপি), ৬ কর্মী (স্টাফ/ফ্রিল্যান্স/চেয়ার-ভাড়াটে, দক্ষতা), ২ সপ্তাহের রোস্টার,
 *   চেয়ার আর রুম, ৩ প্যাকেজ + ১ সদস্যপদ, ২০ গ্রাহক, আজ থেকে ৮ দিনে ৩০ বুকিং, আর আগের ৩ দিনের কয়েকটা বিল করা বুকিং — কমিশন আর রিপোর্টে অঙ্ক।
 *
 * ⛔ প্রতিটা বুকিং [[BookingEngine::book()]] দিয়ে (কাঁচা insert নয়), প্রতিটা বিল আসল পথে: [[BookingFlow::move()]] → [[BeautyCheckout::billBooking()]]
 *   (কাউন্টারে ধরে রাখা) → [[PosService::checkout()]] (ক্যাশিয়ার তুলে টাকা নেন) — তাই কমিশন, রিপোর্ট আর রসিদ আসল ক্রমে চলে।
 * ⓘ একবারই: কোম্পানির সেটিং `beauty.demo_seeded_at` থাকলে কিছুই করে না; প্রতিটা সারিও কোড/নাম ধরে খুঁজে তারপর বানায়, বুকিং idempotency চাবিতে।
 * ⛔ কোম্পানি বাছাইয়ের পাহারা ডাকার জায়গায় ([[\App\Console\Commands\BeautyDemo]]) — এই ক্লাস ধরে নেয় কোম্পানিটা নমুনার।
 */
final class BeautyDemoSeeder
{
    public const MARK = 'beauty.demo_seeded_at';

    private const OPENS = ['10:00', '20:00'];

    /** কোড, ভাগ, নাম, বাংলা নাম, মিনিট, দাম, দক্ষতা, জায়গা (chair/room), টুকরো [কাজ, অপেক্ষা, কাজ]|null, রেসিপি [কোড => পরিমাণ] */
    private const SERVICES = [
        ['CUT', 'hair', 'Haircut & style', 'চুল কাটা ও স্টাইল', 45, '800', 'hair', 'chair', null, []],
        ['BLOW', 'hair', 'Blow-dry', 'ব্লো-ড্রাই', 30, '500', 'hair', 'chair', null, []],
        ['KERATIN', 'hair', 'Keratin treatment', 'কেরাটিন ট্রিটমেন্ট', 120, '6000', 'hair', 'chair', [60, 30, 30], ['KER' => '1']],
        ['ROOT', 'colour', 'Root colour', 'গোড়ায় রং', 90, '3500', 'colour', 'chair', [30, 40, 20], ['TUBE' => '1', 'DEV' => '1']],
        ['HIGHLIGHT', 'colour', 'Highlights', 'হাইলাইট', 120, '5500', 'colour', 'chair', [45, 45, 30], ['TUBE' => '2', 'DEV' => '2']],
        ['FACIAL', 'skin', 'Classic facial', 'ক্লাসিক ফেসিয়াল', 60, '2500', 'skin', 'room', null, ['MASK' => '1']],
        ['THREAD', 'skin', 'Eyebrow threading', 'ভ্রু থ্রেডিং', 15, '150', 'skin', 'chair', null, []],
        ['MANI', 'nails', 'Manicure', 'ম্যানিকিউর', 45, '1200', 'nails', 'chair', null, []],
        ['PEDI', 'nails', 'Pedicure', 'পেডিকিউর', 60, '1500', 'nails', 'chair', null, []],
        ['GEL', 'nails', 'Gel nails', 'জেল নেইল', 75, '2500', 'nails', 'chair', [30, 15, 30], ['GEL' => '1']],
        ['MASSAGE', 'spa', 'Swedish massage', 'সুইডিশ ম্যাসাজ', 60, '3500', 'spa', 'room', null, []],
        ['SCRUB', 'spa', 'Body scrub', 'বডি স্ক্রাব', 45, '3000', 'spa', 'room', null, []],
    ];

    private const CATEGORIES = ['hair' => ['Hair', 'চুল'], 'colour' => ['Colour', 'রং'], 'skin' => ['Skin', 'ত্বক'], 'nails' => ['Nails', 'নখ'], 'spa' => ['Spa', 'স্পা']];

    /** পেছনের তাকের মাল (রেসিপি) আর চেয়ারে বেচার শ্যাম্পু: কোড => [নাম, কেনা, বেচা] */
    private const GOODS = ['TUBE' => ['Colour tube 60 ml', '350', '0'], 'DEV' => ['Developer 90 ml', '120', '0'], 'KER' => ['Keratin kit', '1500', '0'],
        'MASK' => ['Facial mask', '200', '0'], 'GEL' => ['Gel polish set', '300', '0'], 'SHAMPOO' => ['Salon shampoo 250 ml', '450', '900']];

    /** নাম, ধরন, বাড়ির শাখা (০/১), দক্ষতা => মাত্রা, ছুটির দিন (০ = রবি), আরেক শাখা */
    private const PEOPLE = [
        ['Rumana', 'staff', 0, ['hair' => 3, 'colour' => 3], 5, null],
        ['Mitu', 'staff', 0, ['skin' => 2, 'spa' => 2], 2, 1],
        ['Shila', 'freelance', 0, ['nails' => 2, 'hair' => 1], 3, null],
        ['Dipa', 'chair_rental', 0, ['hair' => 2, 'skin' => 1], 1, null],
        ['Tania', 'staff', 1, ['nails' => 2, 'skin' => 2], 4, null],
        ['Nusrat', 'freelance', 1, ['spa' => 2, 'colour' => 2, 'hair' => 1], 6, null],
    ];

    private const CUSTOMERS = ['Ayesha Rahman', 'Farhana Akter', 'Nadia Islam', 'Sadia Hossain', 'Tahmina Begum', 'Rubina Khatun', 'Shirin Sultana', 'Lamia Chowdhury',
        'Mehjabin Karim', 'Sumaiya Ahmed', 'Jannatul Ferdous', 'Nusrat Jahan', 'Sharmin Nahar', 'Afsana Mim', 'Rokeya Parvin', 'Tasnim Haque', 'Maliha Sarker',
        'Israt Jahan', 'Puja Das', 'Anika Tabassum'];

    /** @var array<string, int> সেবার কোড => id */
    private array $services = [];

    /** @var array<string, int> */
    private array $products = [];

    /** @var list<int> */
    private array $branches = [];

    /** @var array<string, int> নাম => id */
    private array $people = [];

    /** @var list<int> */
    private array $customers = [];

    public function __construct(
        private readonly SettingsService $settings,
        private readonly BookingEngine $booking,
        private readonly BookingFlow $flow,
        private readonly RotaEngine $rota,
    ) {}

    /**
     * @return array{done: bool, bookings: int, billed: int, note: string}
     */
    public function run(Company $company, ?int $userId): array
    {
        if (filled($this->settings->get(self::MARK))) {
            return ['done' => false, 'bookings' => 0, 'billed' => 0, 'note' => 'already'];
        }
        $prefix = 'BWD-';
        $this->branches = $this->branches($company);
        $this->catalogue($prefix);
        $this->resources();
        $this->staff($userId);
        $this->plans();
        $this->customers();
        $billed = $this->billedDays($userId);
        $booked = $this->bookings($userId);
        $this->settings->set(self::MARK, now()->toIso8601String());

        return ['done' => true, 'bookings' => $booked, 'billed' => $billed, 'note' => 'ok'];
    }

    /** @return list<int> দুটো শাখা — না থাকলে বানানো, প্রতিটার খোলার সময় (প্রোফাইল আগে থাকলে বদলায় না) */
    private function branches(Company $company): array
    {
        $ids = Branch::query()->where('is_active', true)->orderByDesc('is_default')->orderBy('id')->limit(2)->pluck('id')->map(fn ($id): int => (int) $id)->all();
        foreach ([['BW-DHN', 'Dhanmondi salon'], ['BW-GUL', 'Gulshan salon']] as $i => [$code, $name]) {
            if (! isset($ids[$i])) {
                $ids[$i] = (int) Branch::query()->firstOrCreate(['company_id' => $company->id, 'code' => $code], ['name_en' => $name, 'is_active' => true])->id;
            }
        }
        $opens = array_fill_keys(['0', '1', '2', '3', '4', '5', '6'], [self::OPENS]);
        foreach ($ids as $id) {
            BranchProfile::query()->firstOrCreate(['branch_id' => $id], ['timezone' => 'Asia/Dhaka', 'currency' => 'BDT', 'opens' => json_encode($opens)]);
        }

        return $ids;
    }

    private function catalogue(string $prefix): void
    {
        foreach (self::GOODS as $code => [$name, $cost, $sale]) {
            $this->products[$code] = (int) Product::query()->firstOrCreate(['code' => $prefix.$code],
                ['name_en' => $name, 'is_service' => false, 'sale_price' => $sale, 'status' => DocumentStatus::CONFIRMED, 'is_active' => true])->id;
        }
        $this->stockIn($prefix);

        $categories = [];
        foreach (self::CATEGORIES as $key => [$en, $bn]) {
            $categories[$key] = (int) ServiceCategory::query()->firstOrCreate(['name_en' => $en], ['name_bn' => $bn, 'sort' => count($categories)])->id;
        }
        $skills = [];
        foreach (array_keys(self::CATEGORIES) as $key) {
            $skills[$key] = (int) Skill::query()->firstOrCreate(['name' => ucfirst($key)])->id;
        }
        foreach (self::SERVICES as [$code, $cat, $en, $bn, $min, $price, $skill, , $pieces, $recipe]) {
            $product = Product::query()->firstOrCreate(['code' => $prefix.$code],
                ['name_en' => $en, 'is_service' => true, 'sale_price' => $price, 'status' => DocumentStatus::CONFIRMED, 'is_active' => true]);
            $service = Service::query()->firstOrCreate(['code' => $prefix.$code], ['category_id' => $categories[$cat], 'name_en' => $en, 'name_bn' => $bn,
                'duration_min' => $min, 'price' => $price, 'product_id' => $product->id, 'online_bookable' => true, 'active' => true,
                'processing' => $pieces === null ? null : json_encode([['kind' => 'work', 'min' => $pieces[0]], ['kind' => 'wait', 'min' => $pieces[1]], ['kind' => 'work', 'min' => $pieces[2]]])]);
            $this->services[$code] = (int) $service->id;
            ServiceSkill::query()->firstOrCreate(['service_id' => $service->id, 'skill_id' => $skills[$skill]], ['min_level' => 1]);
            foreach ($recipe as $good => $qty) {
                ServiceRecipe::query()->firstOrCreate(['service_id' => $service->id, 'product_id' => $this->products[$good]], ['qty' => $qty, 'unit' => 'pc']);
            }
        }
    }

    /** পেছনের তাকে মাল — নইলে রেসিপি "কম" সারি লিখত; একবারই (নমুনার কোম্পানিতে মজুদ সমন্বয়) */
    private function stockIn(string $prefix): void
    {
        $warehouse = Warehouse::query()->where('is_default', true)->first();
        $reason = ReasonCode::query()->where('context', ReasonCode::STOCK_ADJUSTMENT)->first();
        if ($warehouse === null || $reason === null) {
            return;
        }
        foreach (self::GOODS as $code => [, $cost]) {
            app(StockAdjustmentService::class)->settle(Product::query()->findOrFail($this->products[$code]), $warehouse, '200', $reason, null, null, $cost);
        }
    }

    private function resources(): void
    {
        $chair = ResourceType::query()->firstOrCreate(['name' => 'Styling chair'], ['kind' => 'chair']);
        $room = ResourceType::query()->firstOrCreate(['name' => 'Treatment room'], ['kind' => 'room']);
        foreach ($this->branches as $i => $branch) {
            foreach (range(1, 4) as $n) {
                Resource::query()->firstOrCreate(['branch_id' => $branch, 'type_id' => $chair->id, 'name' => 'Chair '.$n], ['capacity' => 1, 'active' => true]);
            }
            foreach (range(1, $i === 0 ? 2 : 1) as $n) {
                Resource::query()->firstOrCreate(['branch_id' => $branch, 'type_id' => $room->id, 'name' => 'Room '.$n], ['capacity' => 1, 'active' => true]);
            }
        }
        foreach (self::SERVICES as [$code, , , , , , , $place]) {
            ServiceNeed::query()->firstOrCreate(['service_id' => $this->services[$code], 'resource_type_id' => $place === 'room' ? $room->id : $chair->id], ['qty' => 1]);
        }
    }

    /** ৬ কর্মী, দক্ষতা, কমিশনের পরিকল্পনা/ভাড়া, আর আজের ৩ দিন আগে থেকে ১৪ দিনের রোস্টার ([[RotaEngine::put()]]) */
    private function staff(?int $by): void
    {
        $plan = CommissionPlan::query()->firstOrCreate(['name' => 'Demo — standard'], ['active' => true,
            'rules' => ['service' => ['type' => 'percent', 'value' => '10'], 'product' => ['type' => 'percent', 'value' => '5']]]);
        $skills = Skill::query()->pluck('id', 'name')->all();
        $from = CarbonImmutable::today()->subDays(3);
        foreach (self::PEOPLE as [$name, $engagement, $home, $levels, $off, $also]) {
            $pro = Professional::query()->firstOrCreate(['display_name' => $name], ['home_branch_id' => $this->branches[$home], 'engagement' => $engagement,
                'gender' => 'female', 'tier' => 'senior', 'online_visible' => true, 'active' => true]);
            $this->people[$name] = (int) $pro->id;
            foreach ($levels as $skill => $level) {
                ProfessionalSkill::query()->firstOrCreate(['professional_id' => $pro->id, 'skill_id' => (int) $skills[ucfirst($skill)]], ['level' => $level]);
            }
            if ($also !== null) {
                ProfessionalBranch::query()->firstOrCreate(['professional_id' => $pro->id, 'branch_id' => $this->branches[$also]]);
            }
            PayTerm::query()->firstOrCreate(['professional_id' => $pro->id], match ($engagement) {
                'chair_rental' => ['rent_amount' => '8000'],
                'freelance' => ['freelance_percent' => '40'],
                default => ['plan_id' => $plan->id],
            });
            for ($d = 0; $d < 14; $d++) {
                $day = $from->addDays($d);
                if ($day->dayOfWeek === $off) {
                    continue;
                }
                try {
                    $this->rota->put((int) $pro->id, $this->branches[$home], $day->toDateString(), '10:00', '19:00', [['14:00', '14:30']], $by);
                } catch (RotaRefused) {
                    // ⓘ সেদিন আগেই কিছু বসানো (ছুটি বা আরেক শিফট) — নমুনা সেটা ভাঙে না
                }
            }
        }
    }

    private function plans(): void
    {
        $s = $this->services;
        foreach ([['Haircut x5', 'চুল কাটা ×৫', '3500', [$s['CUT'] => 5]], ['Facial x4', 'ফেসিয়াল ×৪', '8500', [$s['FACIAL'] => 4]],
            ['Bridal glow', 'ব্রাইডাল গ্লো', '12000', [$s['FACIAL'] => 2, $s['MANI'] => 2, $s['PEDI'] => 2, $s['BLOW'] => 2]]] as [$en, $bn, $price, $lines]) {
            PackagePlan::query()->firstOrCreate(['name_en' => $en], ['name_bn' => $bn, 'price' => $price, 'validity_days' => 180,
                'lines' => array_map('intval', array_combine(array_map('strval', array_keys($lines)), $lines)), 'is_active' => true]);
        }
        MembershipPlan::query()->firstOrCreate(['name_en' => 'Glow club'], ['name_bn' => 'গ্লো ক্লাব', 'period' => 'month', 'price' => '1500',
            'benefits' => ['discount_percent' => '10', 'free' => [(string) $s['BLOW'] => 1]], 'priority_booking' => true, 'freeze_max_days' => 15, 'is_active' => true]);
    }

    private function customers(): void
    {
        foreach (self::CUSTOMERS as $i => $name) {
            $this->customers[] = app(CustomerByPhone::class)->forPhone((int) CompanyContext::id(), sprintf('0171%07d', 5550100 + $i), $name, $this->branches[$i % 2]);
        }
    }

    /** আজ থেকে ৮ দিনে ৩০টা বুকিং — শাখা পালা করে, দিনের খালি সময় ছড়িয়ে; কেবল [[BookingEngine::book()]] */
    private function bookings(?int $by): int
    {
        $codes = array_keys($this->services);
        $made = 0;
        for ($n = 0; $n < 30; $n++) {
            $day = CarbonImmutable::today()->addDays(intdiv($n, 4) % 8);
            $id = $this->book($n % 2, $codes[($n * 5) % count($codes)], $day, $n, 'bwdemo:'.$n, $by);
            $made += $id === null ? 0 : 1;
        }

        return $made;
    }

    /** আগের ৩ দিনে প্রতিদিন ২টা — আসা, শুরু, বিল (কাউন্টারে ধরে রাখা), তারপর ক্যাশিয়ার টাকা নেন; একটায় চেয়ারে বেচা শ্যাম্পু */
    private function billedDays(?int $by): int
    {
        $warehouse = (int) Warehouse::query()->where('is_default', true)->value('id');
        $till = app(CashTillService::class)->ensurePrimaryTill();
        $billed = 0;
        foreach ([3, 2, 1] as $back) {
            foreach ([0, 1] as $k) {
                $n = 100 + $back * 2 + $k;
                $id = $this->book($k, ['CUT', 'ROOT', 'MANI', 'FACIAL', 'BLOW', 'GEL'][($back * 2 + $k) % 6], CarbonImmutable::today()->subDays($back), $n, 'bwdemo:past:'.$n, $by);
                if ($id === null) {
                    continue;
                }
                $this->flow->move($id, BookingFlow::ARRIVED, $by);
                $this->flow->move($id, BookingFlow::IN_SERVICE, $by);
                $pro = (int) \App\Modules\Beauty\Models\AppointmentLine::query()->where('appointment_id', $id)->value('professional_id');
                $products = $k === 0 ? [['product_id' => $this->products['SHAMPOO'], 'qty' => '1', 'rate' => null, 'by' => null, 'professional_id' => $pro]] : [];
                $made = app(BeautyCheckout::class)->billBooking($id, $warehouse, $products);
                $this->takePayment($made['invoice'], $warehouse, (int) $till->account_id, 'bwdemo:pay:'.$n);
                $billed++;
            }
        }

        return $billed;
    }

    /** ক্যাশিয়ার ধরে রাখা বিলটা তোলেন আর পুরো টাকা নেন — কাউন্টারের আসল পথ ([[PosService::resume()]], [[PosService::checkout()]]) */
    private function takePayment(SalesInvoice $invoice, int $warehouse, int $account, string $key): void
    {
        $pos = app(PosService::class);
        $invoice = $pos->resume($invoice->fresh());
        $lines = $invoice->lines->map(fn ($l): array => ['product_id' => (int) $l->product_id, 'qty' => (string) $l->qty, 'rate' => (string) $l->rate])->values()->all();
        $pos->checkout(['customer_id' => $invoice->customer_id, 'warehouse_id' => $warehouse, 'account_id' => $account, 'paid' => (string) $invoice->total,
            'idempotency_key' => $key, 'resumed_invoice_id' => $invoice->id, 'resume_invoice_id' => $invoice->id], $lines);
    }

    /** দিনের খালি শুরুগুলোর একটা (n ধরে ছড়ানো) — না পেলে null; একই চাবিতে আবার ডাকলে আগের বুকিং */
    private function book(int $branchIndex, string $code, CarbonImmutable $day, int $n, string $key, ?int $by): ?int
    {
        $branch = $this->branches[$branchIndex];
        $lines = [['service_id' => $this->services[$code]]];
        $free = $this->booking->freeStarts($branch, $lines, $day, false, 15, 60);
        if ($free === []) {
            return null;
        }
        $pick = $free[($n * 7) % count($free)];
        $placed = array_map(fn ($l): array => ['service_id' => $this->services[$code], 'professional_id' => $l->professionalId], $pick['lines']);
        try {
            return $this->booking->book(new BookingRequest((int) CompanyContext::id(), $branch, $this->customers[$n % count($this->customers)], 'desk',
                $pick['starts_at'], $placed, false, $by, 'demo'), $key);
        } catch (SlotTaken) {
            return null;
        }
    }

    /** নমুনার বুকিং গোনা (টেস্ট আর কমান্ডের সারাংশ) */
    public static function bookingCount(): int
    {
        return Appointment::query()->where('notes', 'demo')->count();
    }
}
