<?php

declare(strict_types=1);

namespace App\Modules\Sales\Demo;

use Database\Seeders\DemoBusiness\DemoRun;
use Database\Seeders\DemoBusiness\Steps\DemoStep;
use App\Core\Support\CompanyContext;
use App\Modules\MasterData\Models\DosageForm;
use App\Modules\MasterData\Models\DrugClass;
use App\Modules\MasterData\Models\Generic;
use App\Modules\MasterData\Models\Manufacturer;
use App\Modules\MasterData\Models\Strength;
use App\Modules\MasterData\Services\MasterListService;
use App\Modules\Sales\Models\Doctor;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * ⭐ ফার্মেসির ডেমো বিজনেসের নিজের তালিকা (CO, ২০ ডিসেম্বর ২০২৬: abos-64-এর mgo হাঁটায় ফার্মেসির জেনেরিক, ওষুধের শ্রেণি, ডোজের ধরন,
 *   শক্তি, প্রস্তুতকারক আর ডাক্তারের তালিকা খালি) — `database/demo/pharmacy.php`-এর 'extras'।
 *
 * ⓘ তালিকাগুলো ফাইলের পণ্য থেকেই: পণ্যের জেনেরিক আর শক্তি (generic_name, strength) → জেনেরিক আর শক্তির তালিকা, শ্রেণি জেনেরিক ধরে;
 *   পণ্যের ব্র্যান্ড (ওষুধ কোম্পানি) → প্রস্তুতকারক; পণ্যের শ্রেণি (ট্যাবলেট, ক্যাপসুল…) → ডোজের ধরন। প্রতিটা সারি তালিকার পর্দার
 *   একই পথে ([[MasterListService::create()]] — নকল নামের পাহারা, নিজে বসা কোড)। পণ্যে প্রস্তুতকারক আর ডোজের ধরন বসে কেবল
 *   যেখানে খালি — কেউ হাতে বসালে ছোঁয় না।
 * ⓘ ডাক্তার: গল্পের প্রেসক্রিপশনের তিনজন ডাক্তার, ডাক্তারের পর্দার একই ঘর; BMDC নম্বর বানানো হয় না (আসল কারো নম্বর হয়ে যেত)।
 * ⓘ বারবার চালানো নিরাপদ: নাম মিললে নতুন সারি নয়। একটা ভাগ আটকালে কেবল সেটা ফেরে (savepoint), কারণসহ।
 */
final class PharmacyDemoStep implements DemoStep
{
    /** জেনেরিক => ওষুধের শ্রেণি (ইংরেজি, বাংলা) */
    private const CLASSES = [
        'Paracetamol' => ['Analgesic and antipyretic', 'ব্যথা ও জ্বরের ওষুধ'],
        'Omeprazole' => ['Proton pump inhibitor', 'গ্যাস্ট্রিকের ওষুধ (PPI)'],
        'Azithromycin' => ['Antibiotic', 'অ্যান্টিবায়োটিক'],
        'Amoxicillin' => ['Antibiotic', 'অ্যান্টিবায়োটিক'],
        'Cetirizine' => ['Antihistamine', 'অ্যালার্জির ওষুধ'],
        'Metformin' => ['Antidiabetic', 'ডায়াবেটিসের ওষুধ'],
        'Human insulin' => ['Antidiabetic', 'ডায়াবেটিসের ওষুধ'],
        'Amlodipine' => ['Antihypertensive', 'উচ্চ রক্তচাপের ওষুধ'],
        'Oral rehydration salts' => ['Electrolyte replacement', 'লবণ-পানির ঘাটতি পূরণ'],
        'Sodium chloride 0.9%' => ['Electrolyte replacement', 'লবণ-পানির ঘাটতি পূরণ'],
        'Vitamin C' => ['Vitamin and supplement', 'ভিটামিন'],
    ];

    /** জেনেরিকের বাংলা নাম */
    private const GENERIC_BN = [
        'Paracetamol' => 'প্যারাসিটামল', 'Omeprazole' => 'ওমিপ্রাজল', 'Azithromycin' => 'অ্যাজিথ্রোমাইসিন', 'Amoxicillin' => 'অ্যামোক্সিসিলিন',
        'Cetirizine' => 'সেটিরিজিন', 'Metformin' => 'মেটফরমিন', 'Human insulin' => 'হিউম্যান ইনসুলিন', 'Amlodipine' => 'অ্যামলোডিপিন',
        'Oral rehydration salts' => 'খাবার স্যালাইন', 'Sodium chloride 0.9%' => 'সোডিয়াম ক্লোরাইড 0.9%', 'Vitamin C' => 'ভিটামিন সি',
    ];

    /** পণ্যের শ্রেণির কোড => ডোজের ধরন (ইংরেজি, বাংলা); পণ্য ধরে আলাদা হলে নিচের PRODUCT_FORM */
    private const FORMS = [
        'PH-TAB' => ['Tablet', 'ট্যাবলেট'], 'PH-CAP' => ['Capsule', 'ক্যাপসুল'], 'PH-SYR' => ['Syrup', 'সিরাপ'],
    ];

    private const PRODUCT_FORM = [
        'PH-ORS' => ['Oral powder (sachet)', 'খাওয়ার পাউডার (প্যাকেট)'], 'PH-VITC' => ['Chewable tablet', 'চুষে খাওয়ার ট্যাবলেট'],
        'PH-SALINE' => ['IV infusion', 'শিরায় স্যালাইন'], 'PH-INSUL' => ['Injection (vial)', 'ইনজেকশন (ভায়াল)'],
    ];

    /** গল্পের প্রেসক্রিপশনের ডাক্তার => পদবি, বিশেষত্ব, চেম্বার */
    private const DOCTORS = [
        'Dr. Tanvir Alam' => ['FCPS (Medicine)', 'Medicine', 'Popular Diagnostic Centre, Dhanmondi', '01055509001'],
        'Dr. Mahmuda Khatun' => ['MBBS', 'General practice', 'Nirapod Pharmacy chamber, Mirpur', '01055509002'],
        'Dr. Shahidul Islam' => ['MBBS', 'General practice', 'Uttara Medical Point, Sector 7', '01055509003'],
    ];

    public function run(DemoRun $run): void
    {
        $part = function (string $what, callable $work) use ($run): void {
            try {
                $run->count('pharmacy '.$what, (int) DB::transaction($work));
            } catch (\Illuminate\Validation\ValidationException|\RuntimeException $e) {
                $run->note('pharmacy '.$what.' skipped: '.$e->getMessage());
            }
        };

        $part('drug classes and generics', fn (): int => $this->generics($run));
        $part('strengths', fn (): int => $this->strengths($run));
        $part('dosage forms', fn (): int => $this->dosageForms($run));
        $part('manufacturers', fn (): int => $this->manufacturers($run));
        $part('doctors', fn (): int => $this->doctors($run));
    }

    /**
     * নাম মিললে আগেরটা, নইলে তালিকার পর্দার পথে নতুন।
     *
     * @param  class-string<Model>  $model
     * @param  array<string, mixed>  $extra
     */
    private function row(string $model, string $kind, string $en, ?string $bn, array $extra, int &$made): Model
    {
        $had = $model::query()->where('name_en', $en)->first();
        if ($had !== null) {
            return $had;
        }
        $made++;

        return app(MasterListService::class)->create($model, ['name_en' => $en, 'name_bn' => $bn, 'is_active' => true] + $extra, $kind);
    }

    private function generics(DemoRun $run): int
    {
        $made = 0;
        foreach ($this->fileProducts($run) as $p) {
            $generic = $p['generic_name'] ?? null;
            if ($generic === null || $generic === '') {
                continue;
            }
            [$classEn, $classBn] = self::CLASSES[$generic] ?? [null, null];
            $class = $classEn !== null ? $this->row(DrugClass::class, 'drug-classes', $classEn, $classBn, [], $made) : null;
            $this->row(Generic::class, 'generics', $generic, self::GENERIC_BN[$generic] ?? null, ['drug_class_id' => $class?->getKey()], $made);
        }

        return $made;
    }

    private function strengths(DemoRun $run): int
    {
        $made = 0;
        foreach ($this->fileProducts($run) as $p) {
            if (($p['strength'] ?? '') !== '') {
                $this->row(Strength::class, 'strengths', (string) $p['strength'], null, [], $made);
            }
        }

        return $made;
    }

    private function dosageForms(DemoRun $run): int
    {
        $made = 0;
        foreach ($this->fileProducts($run) as $p) {
            [$en, $bn] = self::PRODUCT_FORM[$p['code']] ?? self::FORMS[$p['category'] ?? ''] ?? [null, null];
            if ($en === null) {
                continue;
            }
            $form = $this->row(DosageForm::class, 'dosage-forms', $en, $bn, [], $made);
            $product = $run->products[$p['code']] ?? null;
            if ($product !== null && $product->dosage_form_id === null) {
                $product->forceFill(['dosage_form_id' => $form->getKey()])->save();
            }
        }

        return $made;
    }

    /** ওষুধ কোম্পানি — ফাইলের ব্র্যান্ড; চিকিৎসা-সামগ্রীর কোম্পানিও (মাস্ক, প্রেশার মাপার যন্ত্র) */
    private function manufacturers(DemoRun $run): int
    {
        $made = 0;
        $brands = collect($run->file->list('brands'))->keyBy('code');
        foreach ($this->fileProducts($run) as $p) {
            $brand = $brands->get($p['brand'] ?? '');
            if ($brand === null) {
                continue;
            }
            $maker = $this->row(Manufacturer::class, 'manufacturers', (string) $brand['name_en'], $brand['name_bn'] ?? null, [], $made);
            $product = $run->products[$p['code']] ?? null;
            if ($product !== null && $product->manufacturer_id === null) {
                $product->forceFill(['manufacturer_id' => $maker->getKey()])->save();
            }
        }

        return $made;
    }

    private function doctors(DemoRun $run): int
    {
        $made = 0;
        foreach (self::DOCTORS as $name => [$designation, $specialty, $chamber, $phone]) {
            if (Doctor::query()->where('name', $name)->exists()) {
                continue;
            }
            Doctor::query()->create(['company_id' => CompanyContext::id(), 'name' => $name, 'designation' => $designation, 'specialty' => $specialty,
                'chamber' => $chamber, 'phone' => $phone, 'is_active' => true, 'created_by' => $run->user->id]);
            $made++;
        }

        return $made;
    }

    /** @return list<array<string, mixed>> */
    private function fileProducts(DemoRun $run): array
    {
        return $run->file->products();
    }
}
