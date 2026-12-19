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
use App\Modules\Inventory\Services\StockService;
use App\Modules\Inventory\Services\WarehouseService;
use App\Modules\MasterData\Models\ReasonCode;
use App\Modules\Sales\Demo\WalkInCustomer;
use App\Modules\Sales\Models\SalesInvoice;
use App\Modules\Sales\Services\PosService;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * ⭐ বিউটির নমুনা সালন (মালিক ডেমোতে দেখবেন, CO ১৯ ডিসেম্বর ২০২৬) — `php artisan beauty:demo {company} --demo`:
 *   ২ শাখা (খোলার সময়সহ), ৫ ভাগে ১২ সেবা (সময়, রং বসার অপেক্ষা, রেসিপি), ৬ কর্মী (স্টাফ/ফ্রিল্যান্স/চেয়ার-ভাড়াটে, দক্ষতা), ২ সপ্তাহের রোস্টার,
 *   চেয়ার আর রুম, ৩ প্যাকেজ + ১ সদস্যপদ, ২০ গ্রাহক, আজ থেকে ৮ দিনে ৩০ বুকিং, আর আগের ৩ দিনের কয়েকটা বিল করা বুকিং — কমিশন আর রিপোর্টে অঙ্ক।
 *
 * ⛔ প্রতিটা বুকিং [[BookingEngine::book()]] দিয়ে (কাঁচা insert নয়), প্রতিটা বিল আসল পথে: [[BookingFlow::move()]] → [[BeautyCheckout::billBooking()]]
 *   (কাউন্টারে ধরে রাখা) → [[PosService::checkout()]] (ক্যাশিয়ার তুলে টাকা নেন) — তাই কমিশন, রিপোর্ট আর রসিদ আসল ক্রমে চলে।
 * ⓘ একবারই: কোম্পানির সেটিং `beauty.demo_seeded_at` থাকলে কিছুই করে না; প্রতিটা সারিও কোড/নাম ধরে খুঁজে তারপর বানায়, বুকিং idempotency চাবিতে।
 * ⛔ কোম্পানি বাছাইয়ের পাহারা ডাকার জায়গায় ([[\App\Console\Commands\BeautyDemo]]) — এই ক্লাস ধরে নেয় কোম্পানিটা নমুনার।
 * ⭐ আবার চালানো নিরাপদ (CO, 19 ডিসেম্বর — abos ডেমোর DEMOSALON-এ গুদাম না থাকায় প্রথম বিলে থেমে অর্ধেক ডাটা পড়ে ছিল):
 *   - পুরোটা এক ট্রানজ্যাকশনে; ভুল হলে কিছুই থাকে না, চিহ্ন (`MARK`) বসে কেবল সব শেষ হলে।
 *   - গুদাম না থাকলে Inventory-র নিজের [[WarehouseService::create()]] দিয়ে প্রধান শাখায় একটা (প্রথমটাই প্রধান হয়)।
 *   - প্রতিটা ধাপ যা আছে তা ধরে বাকিটা করে: বুকিং চাবিতে আগে খোঁজা, বুকিং যে অবস্থায় আছে সেখান থেকেই এগোনো
 *     (পেরিয়ে গেলে move নয়), বিল আগে থাকলে সেটাই, টাকা নেওয়া হয়ে গেলে আর নয়, তাকে মাল থাকলে আর ভরা নয়।
 */
final class BeautyDemoSeeder
{
    use DemoExtras;
    use DemoFrontDesk;
    use DemoPrepaidAndOnline;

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
        // ⓘ ক্লাসের সেবা ("ক্লাস" পাতা — অনেকজন এক সময়ে) — নমুনার বাকি তালিকা ([[DemoExtras::classes()]])
        ['YOGA', 'spa', 'Yoga class', 'যোগব্যায়াম ক্লাস', 60, '800', 'spa', 'room', null, []],
    ];

    private const CATEGORIES = ['hair' => ['Hair', 'চুল'], 'colour' => ['Colour', 'রং'], 'skin' => ['Skin', 'ত্বক'], 'nails' => ['Nails', 'নখ'], 'spa' => ['Spa', 'স্পা']];

    /** পেছনের তাকের মাল (রেসিপি) আর চেয়ারে বেচার শ্যাম্পু: কোড => [নাম, কেনা, বেচা] */
    /** মালের বাংলা নাম — অঙ্ক ইংরেজিতে (ঘরের নিয়ম) */
    private const GOODS_BN = ['TUBE' => 'রঙের টিউব 60 মিলি', 'DEV' => 'ডেভেলপার 90 মিলি', 'KER' => 'কেরাটিন কিট', 'MASK' => 'ফেসিয়াল মাস্ক',
        'GEL' => 'জেল পলিশ সেট', 'SHAMPOO' => 'সালন শ্যাম্পু 250 মিলি'];

    private const GOODS = ['TUBE' => ['Colour tube 60 ml', '350', '0'], 'DEV' => ['Developer 90 ml', '120', '0'], 'KER' => ['Keratin kit', '1500', '0'],
        'MASK' => ['Facial mask', '200', '0'], 'GEL' => ['Gel polish set', '300', '0'], 'SHAMPOO' => ['Salon shampoo 250 ml', '450', '900']];

    /** নাম, ধরন, বাড়ির শাখা (০/১), দক্ষতা => মাত্রা, ছুটির দিন (০ = রবি), আরেক শাখা */
    private const PEOPLE = [
        ['রুমানা', 'staff', 0, ['hair' => 3, 'colour' => 3], 5, null],
        ['মিতু', 'staff', 0, ['skin' => 2, 'spa' => 2], 2, 1],
        ['শিলা', 'freelance', 0, ['nails' => 2, 'hair' => 1], 3, null],
        ['দীপা', 'chair_rental', 0, ['hair' => 2, 'skin' => 1], 1, null],
        ['তানিয়া', 'staff', 1, ['nails' => 2, 'skin' => 2], 4, null],
        ['নুসরাত', 'freelance', 1, ['spa' => 2, 'colour' => 2, 'hair' => 1], 6, null],
    ];

    /** ⓘ নমুনার নাম বাংলায় (CO, ২০ ডিসেম্বর ২০২৬: "বাংলা সারি") — আগের চালানোর ইংরেজি সারি [[renameOld()]] জায়গায় বদলায় */
    private const PEOPLE_EN = ['রুমানা' => 'Rumana', 'মিতু' => 'Mitu', 'শিলা' => 'Shila', 'দীপা' => 'Dipa', 'তানিয়া' => 'Tania', 'নুসরাত' => 'Nusrat'];

    private const CUSTOMERS_BN = ['আয়েশা রহমান', 'ফারহানা আক্তার', 'নাদিয়া ইসলাম', 'সাদিয়া হোসেন', 'তাহমিনা বেগম', 'রুবিনা খাতুন', 'শিরিন সুলতানা', 'লামিয়া চৌধুরী',
        'মেহজাবিন করিম', 'সুমাইয়া আহমেদ', 'জান্নাতুল ফেরদৌস', 'নুসরাত জাহান', 'শারমিন নাহার', 'আফসানা মিম', 'রোকেয়া পারভীন', 'তাসনিম হক', 'মালিহা সরকার',
        'ইসরাত জাহান', 'পূজা দাস', 'আনিকা তাবাসসুম'];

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

    /**
     * ⓘ নমুনার ফোনের শুরু — ডেমো সালন (beauty:demo) আগের মতো 0171; Managio-র ধরন-ধরন ডেমো বিজনেসে 010 (CO, ২০ ডিসেম্বর ২০২৬:
     *   "ফোন নম্বর সব 010 দিয়ে শুরু") — [[usePhonePrefix()]]। নম্বর সবসময় ১১ অঙ্ক।
     */
    private string $phonePrefix = '0171';

    public function usePhonePrefix(string $prefix): static
    {
        $this->phonePrefix = $prefix;

        return $this;
    }

    /** শুরু + পেছনের অঙ্ক, মাঝে শূন্য দিয়ে ১১ অঙ্কে ("5550100" → 01715550100 বা 01005550100) */
    private function phone(string $tail): string
    {
        return $this->phonePrefix.str_pad($tail, 11 - strlen($this->phonePrefix), '0', STR_PAD_LEFT);
    }

    /** @var array<int, Warehouse> শাখা => সেই শাখার গুদাম (বিল নেয় গুদামের শাখা — গ্রাহকও সেই শাখার) */
    private array $warehouses = [];

    public function __construct(
        private readonly SettingsService $settings,
        private readonly BookingEngine $booking,
        private readonly BookingFlow $flow,
        private readonly RotaEngine $rota,
        private readonly WalkInCustomer $walkIn,
    ) {}

    /**
     * ⓘ কাঠামো (শাখা, সেবা, কর্মী, গ্রাহক…) প্রতিবার — সবই খুঁজে-নাও-নইলে-বানাও; বুকিং আর বিল একবারই (চিহ্ন); বাকি তালিকা
     *   ([[DemoExtras]]) প্রতিবার, প্রতিটা ভাগ নিজের চিহ্ন দেখে — তাই আগে চালানো ডেমোতেও নতুন তালিকাগুলো ভরে।
     *
     * @return array{done: bool, bookings: int, billed: int, note: string, extras: array<string, int|string>}
     */
    public function run(Company $company, ?int $userId): array
    {
        $already = filled($this->settings->get(self::MARK));

        // ⓘ বিল, টিপ আর কমিশনের afterCommit শ্রোতারা এই ট্রানজ্যাকশন জমা হওয়ার পরে চলে — সেটাই চাওয়া
        return DB::transaction(function () use ($company, $userId, $already): array {
            $prefix = 'BWD-';
            $this->branches = $this->branches($company);
            $this->warehouses = $this->warehouses($company);
            // the desk's cash customer (sales.walkin_customer_id) - Demo Salon had none, so a walk-in bill had no one to go to
            $this->walkIn->ensure();
            $this->catalogue($prefix);
            $this->renameOld();
            $this->resources();
            $this->staff($userId);
            $this->plans();
            $this->customers();
            $billed = $booked = 0;
            if (! $already) {
                $billed = $this->billedDays($userId);
                $booked = $this->bookings($userId);
                $this->settings->set(self::MARK, now()->toIso8601String());
            }

            return ['done' => ! $already, 'bookings' => $booked, 'billed' => $billed, 'note' => $already ? 'already' : 'ok',
                'extras' => ['role_keys' => $this->roleKeys()] + $this->extras($company, $userId) + $this->prepaidAndOnline($userId) + $this->frontDesk($company, $userId)];
        });
    }

    /**
     * ⭐ নমুনা কোম্পানির বিউটি-ভূমিকায় ছাঁচের নতুন চাবি (কেবল যোগ, কিছু কাড়ে না) — ডেমোর সালন ম্যানেজার আগে বানানো ভূমিকায় ছিলেন,
     *   তাই লিনেন/ব্যাকবার/ঘটনা/চেকলিস্ট/কর্পোরেট/নবায়ন/প্যাকেজ-বানানো পাতায় 403 পেতেন (Tab4 পর্দা-হাঁটা, ২০ ডিসেম্বর)।
     * ⛔ এই কোম্পানিটা নমুনার — পাহারা [[\App\Console\Commands\BeautyDemo]]-এ; আসল কোম্পানির ভূমিকা কেবল মালিক বাড়ান
     *   (`abos:apply-role-templates`), এখানে নয়। ⓘ কেবল Beauty-র নিজের ছাঁচ, কেবল ঘোষিত চাবি।
     */
    private function roleKeys(): int
    {
        $templates = app(\App\Core\Module\ModuleRegistry::class)->get('beauty')?->roleTemplates ?? [];
        $added = 0;
        foreach ($templates as $name => $keys) {
            $role = \Spatie\Permission\Models\Role::query()->where('name', $name)->where('company_id', CompanyContext::id())->first();
            if ($role === null) {
                continue;
            }
            $missing = array_values(array_diff($keys, $role->permissions()->pluck('name')->all()));
            $real = $missing === [] ? [] : \Spatie\Permission\Models\Permission::query()->whereIn('name', $missing)->pluck('name')->all();
            if ($real !== []) {
                $role->givePermissionTo($real);
                $added += count($real);
            }
        }
        if ($added > 0) {
            app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();
        }

        return $added;
    }

    /** @return list<int> দুটো শাখা — না থাকলে বানানো, প্রতিটার খোলার সময় (প্রোফাইল আগে থাকলে বদলায় না) */
    private function branches(Company $company): array
    {
        $ids = Branch::query()->where('is_active', true)->orderByDesc('is_default')->orderBy('id')->limit(2)->pluck('id')->map(fn ($id): int => (int) $id)->all();
        foreach ([['BW-DHN', 'Dhanmondi salon', 'ধানমন্ডি সালন'], ['BW-GUL', 'Gulshan salon', 'গুলশান সালন']] as $i => [$code, $name, $bn]) {
            if (! isset($ids[$i])) {
                $ids[$i] = (int) Branch::query()->firstOrCreate(['company_id' => $company->id, 'code' => $code], ['name_en' => $name, 'name_bn' => $bn, 'is_active' => true])->id;
            }
            // ⓘ নমুনার নিজের শাখা আগে বাংলা নাম ছাড়া বসত — কোম্পানির আগের শাখা ছোঁয় না
            Branch::query()->where('company_id', $company->id)->where('code', $code)->whereNull('name_bn')->update(['name_bn' => $bn]);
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
            $product = Product::query()->firstOrCreate(['code' => $prefix.$code],
                ['name_en' => $name, 'name_bn' => self::GOODS_BN[$code], 'is_service' => false, 'sale_price' => $sale, 'status' => DocumentStatus::CONFIRMED, 'is_active' => true]);
            // ⓘ আগের চালানোয় বাংলা নাম ছাড়া বসা মাল — বাংলা পর্দায় ইংরেজি দেখাত (CO, ২০ ডিসেম্বর ২০২৬)
            if (blank($product->name_bn)) {
                $product->forceFill(['name_bn' => self::GOODS_BN[$code]])->save();
            }
            $this->products[$code] = (int) $product->id;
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
                ['name_en' => $en, 'name_bn' => $bn, 'is_service' => true, 'sale_price' => $price, 'status' => DocumentStatus::CONFIRMED, 'is_active' => true]);
            // the bill line and the counter show the product's name - an earlier run left it English only (demo walk, 19 Dec 2026)
            if (blank($product->name_bn)) {
                $product->forceFill(['name_bn' => $bn])->save();
            }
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

    /**
     * প্রতিটা নমুনা শাখার গুদাম — না থাকলে সেই শাখায় একটা, Inventory-র নিজের সেবা দিয়ে (সিস্টেম অ্যাডমিনে খোলা কোম্পানিতে গুদাম
     *   থাকে না; শাখার প্রথম গুদাম নিজেই প্রধান হয়)।
     * ⛔ একটা গুদাম সব শাখার জন্য নয়: বিল বসে গুদামের শাখায়, আর গ্রাহক শাখার — গুলশানের গ্রাহকের বিল প্রধান শাখায় খাতা নেয় না
     *   ("party customer belongs to branch #11, not #10", abos ডেমো 19 ডিসেম্বর)।
     * ⓘ দেখা-শাখার scope বাদ।
     *
     * @return array<int, Warehouse>
     */
    private function warehouses(Company $company): array
    {
        $out = [];
        foreach ($this->branches as $i => $branchId) {
            $here = fn () => Warehouse::query()->withoutGlobalScopes(['user-warehouse', Warehouse::VIEWED_BRANCH])->where('branch_id', $branchId)->where('is_active', true);
            $out[$branchId] = $here()->where('is_default', true)->orderBy('id')->first()
                ?? $here()->orderBy('id')->first()
                ?? app(WarehouseService::class)->create([
                    'company_id' => $company->id, 'branch_id' => $branchId, 'code' => $i === 0 ? 'WH-SALON' : 'WH-SALON-'.($i + 1),
                    'name_en' => 'Salon store'.($i === 0 ? '' : ' '.($i + 1)), 'name_bn' => 'সালনের গুদাম'.($i === 0 ? '' : ' '.($i + 1)),
                ]);
        }

        return $out;
    }

    /** পেছনের তাকে মাল — নইলে রেসিপি "কম" সারি লিখত; একবারই: তাকে মাল থাকলে আর ভরা নয় (আবার চালালেও দ্বিগুণ নয়) */
    private function stockIn(string $prefix): void
    {
        $reason = ReasonCode::query()->where('context', ReasonCode::STOCK_ADJUSTMENT)->first();
        if ($reason === null) {
            return;
        }
        foreach ($this->warehouses as $warehouse) {
            foreach (self::GOODS as $code => [, $cost]) {
                $product = Product::query()->findOrFail($this->products[$code]);
                if (bccomp(app(StockService::class)->floorQty($product, $warehouse), '0', 4) > 0) {
                    continue;
                }
                app(StockAdjustmentService::class)->settle($product, $warehouse, '200', $reason, null, null, $cost);
            }
        }
    }

    private function resources(): void
    {
        $chair = ResourceType::query()->firstOrCreate(['name' => 'স্টাইলিং চেয়ার'], ['kind' => 'chair']);
        $room = ResourceType::query()->firstOrCreate(['name' => 'ট্রিটমেন্ট রুম'], ['kind' => 'room']);
        foreach ($this->branches as $i => $branch) {
            foreach (range(1, 4) as $n) {
                Resource::query()->firstOrCreate(['branch_id' => $branch, 'type_id' => $chair->id, 'name' => 'চেয়ার '.$n], ['capacity' => 1, 'active' => true]);
            }
            foreach (range(1, $i === 0 ? 2 : 1) as $n) {
                Resource::query()->firstOrCreate(['branch_id' => $branch, 'type_id' => $room->id, 'name' => 'রুম '.$n], ['capacity' => 1, 'active' => true]);
            }
        }
        foreach (self::SERVICES as [$code, , , , , , , $place]) {
            ServiceNeed::query()->firstOrCreate(['service_id' => $this->services[$code], 'resource_type_id' => $place === 'room' ? $room->id : $chair->id], ['qty' => 1]);
        }
    }

    /** ৬ কর্মী, দক্ষতা, কমিশনের পরিকল্পনা/ভাড়া, আর আজের ৩ দিন আগে থেকে ১৪ দিনের রোস্টার ([[RotaEngine::put()]]) */
    private function staff(?int $by): void
    {
        $plan = CommissionPlan::query()->firstOrCreate(['name' => 'নমুনা — সাধারণ'], ['active' => true,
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
        foreach ([['Haircut x5', 'চুল কাটা ×5', '3500', [$s['CUT'] => 5]], ['Facial x4', 'ফেসিয়াল ×4', '8500', [$s['FACIAL'] => 4]],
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
            $id = app(CustomerByPhone::class)->forPhone((int) CompanyContext::id(), $this->phone((string) (5550100 + $i)), $name, $this->branches[$i % 2]);
            // ⓘ বাংলা নাম কেবল যেখানে এখনো ইংরেজিটাই বসানো — কেউ হাতে বদলে থাকলে ছোঁয় না
            \App\Modules\Customer\Models\Customer::query()->withoutGlobalScopes()->whereKey($id)->where('name_bn', $name)->update(['name_bn' => self::CUSTOMERS_BN[$i]]);
            $this->customers[] = $id;
        }
    }

    /**
     * ⓘ আগের চালানোর ইংরেজি নামের সারি জায়গায় বাংলা — firstOrCreate-এর আগে, নাহলে বাংলা নামে নতুন সারি দ্বিতীয়বার বসত।
     *   ⛔ কেবল নমুনার নিজের নাম ধরে; অন্য কিছু ছোঁয় না।
     */
    private function renameOld(): void
    {
        ResourceType::query()->where('name', 'Styling chair')->update(['name' => 'স্টাইলিং চেয়ার']);
        ResourceType::query()->where('name', 'Treatment room')->update(['name' => 'ট্রিটমেন্ট রুম']);
        foreach ($this->branches as $branch) {
            foreach (range(1, 4) as $n) {
                Resource::query()->withoutGlobalScope('user-branch')->where('branch_id', $branch)->where('name', 'Chair '.$n)->update(['name' => 'চেয়ার '.$n]);
                Resource::query()->withoutGlobalScope('user-branch')->where('branch_id', $branch)->where('name', 'Room '.$n)->update(['name' => 'রুম '.$n]);
            }
        }
        CommissionPlan::query()->where('name', 'Demo — standard')->update(['name' => 'নমুনা — সাধারণ']);
        foreach (self::PEOPLE_EN as $bn => $en) {
            Professional::query()->withoutGlobalScope('user-branch')->where('display_name', $en)->update(['display_name' => $bn]);
        }
        PackagePlan::query()->where('name_bn', 'চুল কাটা ×৫')->update(['name_bn' => 'চুল কাটা ×5']);
        PackagePlan::query()->where('name_bn', 'ফেসিয়াল ×৪')->update(['name_bn' => 'ফেসিয়াল ×4']);
    }

    /** আজ থেকে ৮ দিনে ৩০টা বুকিং — শাখা পালা করে, দিনের খালি সময় ছড়িয়ে; কেবল [[BookingEngine::book()]] */
    private function bookings(?int $by): int
    {
        $codes = array_keys($this->services);
        $made = 0;
        for ($n = 0; $n < 30; $n++) {
            $day = CarbonImmutable::today()->addDays(intdiv($n, 4) % 8);
            // ⓘ দিনটা ভরা বা আজকের সময় পেরিয়ে গেছে (সন্ধ্যায় চালালে) — পরের দিনে; ৩০টাই বসে, যখনই চালানো হোক (Mac রান ba1: 27)
            $id = null;
            for ($try = 0; $id === null && $try < 8; $try++) {
                $id = $this->book($n % 2, $codes[($n * 5) % count($codes)], $day->addDays($try), $n, 'bwdemo:'.$n, $by);
            }
            $made += $id === null ? 0 : 1;
        }

        return $made;
    }

    /**
     * আগের 3 দিনে প্রতিদিন 2টা — আসা, শুরু, বিল (কাউন্টারে ধরে রাখা), তারপর ক্যাশিয়ার টাকা নেন; একটায় চেয়ারে বেচা শ্যাম্পু।
     * ⭐ বুকিং যে অবস্থায় আছে সেখান থেকে এগোয় — আগের থেমে-যাওয়া চালানোয় "চলছে" অবস্থায় পড়ে থাকা বুকিংও এবার বিল হয়; বিল থাকলে সেটাই।
     */
    private function billedDays(?int $by): int
    {
        $billed = 0;
        foreach ([3, 2, 1] as $back) {
            foreach ([0, 1] as $k) {
                $n = 100 + $back * 2 + $k;
                // ⓘ সেদিন সেই সেবার দক্ষ কর্মী ছুটিতে থাকলে পরের সেবাটা — সপ্তাহের যে দিনেই চালানো হোক ৬টা বিল (Mac রান ba1: 5)
                $id = null;
                for ($c = 0; $id === null && $c < 6; $c++) {
                    $id = $this->book($k, ['CUT', 'ROOT', 'MANI', 'FACIAL', 'BLOW', 'GEL'][($back * 2 + $k + $c) % 6], CarbonImmutable::today()->subDays($back), $n, 'bwdemo:past:'.$n, $by);
                }
                if ($id === null) {
                    continue;
                }
                // ⛔ বুকিংয়ের শাখার প্রসঙ্গে — শাখার দেয়ালে অন্য শাখার বিল "নেই" দেখাত, টাকা না নিয়েই খসড়া পড়ে থাকত (abos ডেমো 19 ডিসেম্বর:
                //   গুলশানের দুটো বিল DRF হয়েই ছিল); বিল সেই শাখার গুদাম থেকে, টাকা সেই শাখার ক্যাশে
                $branch = (int) Appointment::query()->whereKey($id)->value('branch_id');
                $billed += (int) CompanyContext::inBranch($branch, fn (): bool => $this->billOne($id, $branch, $k, $n, $by));
            }
        }

        return $billed;
    }

    /** একটা আগের দিনের বুকিং — যে অবস্থায় আছে সেখান থেকে বিল আর টাকা পর্যন্ত; বিল থাকলে true */
    private function billOne(int $id, int $branch, int $k, int $n, ?int $by): bool
    {
        $warehouse = (int) ($this->warehouses[$branch] ?? reset($this->warehouses))->id;
        $state = (string) Appointment::query()->whereKey($id)->value('state');
        if (in_array($state, [BookingFlow::REQUESTED, BookingFlow::CONFIRMED], true)) {
            if ($state === BookingFlow::REQUESTED) {
                $this->flow->move($id, BookingFlow::CONFIRMED, $by);
            }
            $this->flow->move($id, BookingFlow::ARRIVED, $by);
            $state = BookingFlow::ARRIVED;
        }
        if ($state === BookingFlow::ARRIVED) {
            $this->flow->move($id, BookingFlow::IN_SERVICE, $by);
            $state = BookingFlow::IN_SERVICE;
        }
        if ($state === BookingFlow::IN_SERVICE) {
            $pro = (int) \App\Modules\Beauty\Models\AppointmentLine::query()->where('appointment_id', $id)->value('professional_id');
            $products = $k === 0 ? [['product_id' => $this->products['SHAMPOO'], 'qty' => '1', 'rate' => null, 'by' => null, 'professional_id' => $pro]] : [];
            app(BeautyCheckout::class)->billBooking($id, $warehouse, $products);
        }
        $invoiceId = Appointment::query()->whereKey($id)->value('sales_invoice_id');
        $invoice = $invoiceId === null ? null : SalesInvoice::query()->withoutGlobalScopes()->where('company_id', CompanyContext::id())->whereNull('deleted_at')->find((int) $invoiceId);
        if ($invoice === null) {
            return false; // ⓘ বাতিল বা অন্য পথে শেষ — নমুনা সেটা ছোঁয় না
        }
        if ($invoice->status === DocumentStatus::DRAFT) {
            $till = app(CashTillService::class)->ensurePrimaryTill();
            $this->takePayment($invoice, $warehouse, (int) $till->account_id, 'bwdemo:pay:'.$n);
        }

        return true;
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
    private function book(int $branchIndex, string $code, CarbonImmutable $day, int $n, string $key, ?int $by, string $channel = 'desk'): ?int
    {
        $branch = $this->branches[$branchIndex];
        // ⓘ আগের চালানোয় বসা বুকিং — খালি সময় খোঁজার আগে (নিজের জায়গাটা নিজেই আটকে রাখে, তাই পরে খুঁজলে পাওয়া যেত না)
        $existing = Appointment::query()->where('idempotency_key', $key)->value('id');
        if ($existing !== null) {
            return (int) $existing;
        }
        $lines = [['service_id' => $this->services[$code]]];
        $free = $this->booking->freeStarts($branch, $lines, $day, false, 15, 60);
        if ($free === []) {
            return null;
        }
        $pick = $free[($n * 7) % count($free)];
        $placed = array_map(fn ($l): array => ['service_id' => $this->services[$code], 'professional_id' => $l->professionalId], $pick['lines']);
        try {
            return $this->booking->book(new BookingRequest((int) CompanyContext::id(), $branch, $this->customers[$n % count($this->customers)], $channel,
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
