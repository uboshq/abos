<?php

declare(strict_types=1);

namespace App\Core\Platform\Catalog;

/**
 * ⭐ ফার্মেসির ক্যাটালগের শুরুর তালিকা — মালিক, ১৮ ডিসেম্বর ২০২৬ ("ফার্মাসিউটিক্যালসের প্রোডাক্ট … জেনারিক নাম সহ, স্ট্রেংথ সহ … ফর্ম")।
 *
 * ⓘ বাজারের চালু ব্র্যান্ড — কোম্পানি, ব্র্যান্ড, জেনেরিক, শক্তি, ফর্ম। বাজারদর (MRP) ইচ্ছা করে ফাঁকা: আন্দাজের দাম বসানো নিষেধ,
 *   প্ল্যাটফর্ম দল প্যাকের গায়ের দাম দেখে বসায়। বাংলাদেশের পুরো তালিকা (৩০ হাজারের বেশি ব্র্যান্ড) আসে ঔষধ প্রশাসনের
 *   (DGDA) তালিকার ফাইল থেকে — `platform:catalog-import-medicines` ([[PlatformCatalogImportMedicines]])।
 * ⓘ সারি বসায় `platform:catalog-seed --pharmacy`; আবার চালালে যা আছে তা ছোঁয় না। মডেলের নাম = "ব্র্যান্ড শক্তি ফর্ম"।
 */
final class StartingPharmacyList
{
    /** @var list<array{0: string, 1: string}> থেরাপিউটিক শ্রেণি — [ইংরেজি, বাংলা]; ফার্মেসি দলে বসে */
    public const CATEGORIES = [
        ['Pain & Fever', 'ব্যথা ও জ্বর'],
        ['Gastric & Acidity', 'গ্যাস্ট্রিক ও এসিডিটি'],
        ['Antibiotic', 'অ্যান্টিবায়োটিক'],
        ['Allergy', 'এলার্জি'],
        ['Cough, Cold & Asthma', 'সর্দি-কাশি ও হাঁপানি'],
        ['Diabetes', 'ডায়াবেটিস'],
        ['Blood Pressure & Heart', 'প্রেশার ও হার্ট'],
        ['Cholesterol', 'কোলেস্টেরল'],
        ['Vitamins & Minerals', 'ভিটামিন ও মিনারেল'],
        ['Nerve & Sleep', 'স্নায়ু ও ঘুম'],
        ['Antifungal & Deworming', 'ছত্রাক ও কৃমি'],
        ['Skin (Derma)', 'চর্মরোগ'],
        ['Rehydration (Saline)', 'স্যালাইন'],
        ['Women\'s Health', 'নারী স্বাস্থ্য'],
        ['Herbal', 'ভেষজ'],
    ];

    /** @var list<array{0: string, 1: string, 2: string}> কোম্পানি — [নাম, bd|import, দেশ] */
    public const COMPANIES = [
        ['Square Pharmaceuticals', 'bd', 'Bangladesh'],
        ['Beximco Pharmaceuticals', 'bd', 'Bangladesh'],
        ['Incepta Pharmaceuticals', 'bd', 'Bangladesh'],
        ['Renata', 'bd', 'Bangladesh'],
        ['Eskayef Pharmaceuticals', 'bd', 'Bangladesh'],
        ['ACI', 'bd', 'Bangladesh'],
        ['Opsonin Pharma', 'bd', 'Bangladesh'],
        ['Healthcare Pharmaceuticals', 'bd', 'Bangladesh'],
        ['ACME Laboratories', 'bd', 'Bangladesh'],
        ['Radiant Pharmaceuticals', 'bd', 'Bangladesh'],
        ['SMC Enterprise', 'bd', 'Bangladesh'],
        ['Roche', 'import', 'Switzerland'],
        ['Novo Nordisk', 'import', 'Denmark'],
        ['Boehringer Ingelheim', 'import', 'Germany'],
    ];

    /**
     * [কোম্পানি, শ্রেণি, ব্র্যান্ড, জেনেরিক, শক্তি, ফর্ম, পাতায় কয়টা, প্রেসক্রিপশন লাগে]
     *
     * @var list<array{0: string, 1: string, 2: string, 3: string, 4: string|null, 5: string, 6: int|null, 7: bool}>
     */
    public const MEDICINES = [
        // ── ব্যথা ও জ্বর
        ['Beximco Pharmaceuticals', 'Pain & Fever', 'Napa', 'Paracetamol', '500 mg', 'Tablet', 10, false],
        ['Beximco Pharmaceuticals', 'Pain & Fever', 'Napa Extra', 'Paracetamol + Caffeine', '500 mg + 65 mg', 'Tablet', 10, false],
        ['Beximco Pharmaceuticals', 'Pain & Fever', 'Napa Extend', 'Paracetamol', '665 mg', 'Tablet', 10, false],
        ['Beximco Pharmaceuticals', 'Pain & Fever', 'Napa', 'Paracetamol', '120 mg/5 ml', 'Suspension', null, false],
        ['Square Pharmaceuticals', 'Pain & Fever', 'Ace', 'Paracetamol', '500 mg', 'Tablet', 10, false],
        ['Square Pharmaceuticals', 'Pain & Fever', 'Ace Plus', 'Paracetamol + Caffeine', '500 mg + 65 mg', 'Tablet', 10, false],
        ['Square Pharmaceuticals', 'Pain & Fever', 'Ace', 'Paracetamol', '120 mg/5 ml', 'Suspension', null, false],
        ['ACME Laboratories', 'Pain & Fever', 'Fast', 'Paracetamol', '500 mg', 'Tablet', 10, false],
        ['Square Pharmaceuticals', 'Pain & Fever', 'Clofenac', 'Diclofenac Sodium', '50 mg', 'Tablet', 10, true],
        ['Square Pharmaceuticals', 'Pain & Fever', 'Flexi', 'Aceclofenac', '100 mg', 'Tablet', 10, true],
        ['Renata', 'Pain & Fever', 'Rolac', 'Ketorolac Tromethamine', '10 mg', 'Tablet', 10, true],
        ['Radiant Pharmaceuticals', 'Pain & Fever', 'Naprosyn', 'Naproxen', '500 mg', 'Tablet', 10, true],
        ['Eskayef Pharmaceuticals', 'Pain & Fever', 'Tufnil', 'Tolfenamic Acid', '200 mg', 'Tablet', 10, true],
        ['ACME Laboratories', 'Blood Pressure & Heart', 'Ecosprin', 'Aspirin', '75 mg', 'Tablet', 10, false],
        // ── গ্যাস্ট্রিক
        ['Square Pharmaceuticals', 'Gastric & Acidity', 'Seclo', 'Omeprazole', '20 mg', 'Capsule', 10, false],
        ['Square Pharmaceuticals', 'Gastric & Acidity', 'Seclo', 'Omeprazole', '40 mg', 'Capsule', 10, false],
        ['Eskayef Pharmaceuticals', 'Gastric & Acidity', 'Losectil', 'Omeprazole', '20 mg', 'Capsule', 10, false],
        ['Healthcare Pharmaceuticals', 'Gastric & Acidity', 'Sergel', 'Esomeprazole', '20 mg', 'Capsule', 10, false],
        ['Healthcare Pharmaceuticals', 'Gastric & Acidity', 'Sergel', 'Esomeprazole', '40 mg', 'Capsule', 10, false],
        ['Renata', 'Gastric & Acidity', 'Maxpro', 'Esomeprazole', '20 mg', 'Tablet', 10, false],
        ['Square Pharmaceuticals', 'Gastric & Acidity', 'Nexum', 'Esomeprazole', '20 mg', 'Tablet', 10, false],
        ['Incepta Pharmaceuticals', 'Gastric & Acidity', 'Pantonix', 'Pantoprazole', '20 mg', 'Tablet', 10, false],
        ['Opsonin Pharma', 'Gastric & Acidity', 'Finix', 'Rabeprazole', '20 mg', 'Tablet', 10, false],
        ['Square Pharmaceuticals', 'Gastric & Acidity', 'Famotack', 'Famotidine', '20 mg', 'Tablet', 10, false],
        ['Square Pharmaceuticals', 'Gastric & Acidity', 'Motigut', 'Domperidone', '10 mg', 'Tablet', 10, false],
        ['Incepta Pharmaceuticals', 'Gastric & Acidity', 'Omidon', 'Domperidone', '10 mg', 'Tablet', 10, false],
        // ── অ্যান্টিবায়োটিক (প্রেসক্রিপশন লাগে)
        ['Square Pharmaceuticals', 'Antibiotic', 'Zimax', 'Azithromycin', '500 mg', 'Tablet', 6, true],
        ['Beximco Pharmaceuticals', 'Antibiotic', 'Azithrocin', 'Azithromycin', '500 mg', 'Tablet', 6, true],
        ['Square Pharmaceuticals', 'Antibiotic', 'Ciprocin', 'Ciprofloxacin', '500 mg', 'Tablet', 10, true],
        ['Beximco Pharmaceuticals', 'Antibiotic', 'Neofloxin', 'Ciprofloxacin', '500 mg', 'Tablet', 10, true],
        ['Square Pharmaceuticals', 'Antibiotic', 'Cef-3', 'Cefixime', '200 mg', 'Capsule', 6, true],
        ['Eskayef Pharmaceuticals', 'Antibiotic', 'Triocim', 'Cefixime', '200 mg', 'Capsule', 6, true],
        ['Square Pharmaceuticals', 'Antibiotic', 'Moxacil', 'Amoxicillin', '500 mg', 'Capsule', 10, true],
        ['Opsonin Pharma', 'Antibiotic', 'Fimoxyl', 'Amoxicillin', '500 mg', 'Capsule', 10, true],
        ['Beximco Pharmaceuticals', 'Antibiotic', 'Tycil', 'Amoxicillin', '500 mg', 'Capsule', 10, true],
        ['Square Pharmaceuticals', 'Antibiotic', 'Amodis', 'Metronidazole', '400 mg', 'Tablet', 10, true],
        ['Beximco Pharmaceuticals', 'Antibiotic', 'Filmet', 'Metronidazole', '400 mg', 'Tablet', 10, true],
        // ── এলার্জি, সর্দি-কাশি, হাঁপানি
        ['Square Pharmaceuticals', 'Allergy', 'Fexo', 'Fexofenadine Hydrochloride', '120 mg', 'Tablet', 10, false],
        ['Square Pharmaceuticals', 'Allergy', 'Fexo', 'Fexofenadine Hydrochloride', '180 mg', 'Tablet', 10, false],
        ['Renata', 'Allergy', 'Fenadin', 'Fexofenadine Hydrochloride', '120 mg', 'Tablet', 10, false],
        ['Square Pharmaceuticals', 'Allergy', 'Alatrol', 'Cetirizine Hydrochloride', '10 mg', 'Tablet', 10, false],
        ['ACME Laboratories', 'Cough, Cold & Asthma', 'Monas', 'Montelukast', '10 mg', 'Tablet', 10, true],
        ['Incepta Pharmaceuticals', 'Cough, Cold & Asthma', 'Montair', 'Montelukast', '10 mg', 'Tablet', 10, true],
        ['Square Pharmaceuticals', 'Cough, Cold & Asthma', 'Sultolin', 'Salbutamol', '4 mg', 'Tablet', 10, true],
        ['Beximco Pharmaceuticals', 'Cough, Cold & Asthma', 'Azmasol', 'Salbutamol', '100 mcg/puff', 'Inhaler', null, true],
        // ── ডায়াবেটিস
        ['Square Pharmaceuticals', 'Diabetes', 'Comet', 'Metformin Hydrochloride', '500 mg', 'Tablet', 10, true],
        ['Square Pharmaceuticals', 'Diabetes', 'Comet', 'Metformin Hydrochloride', '850 mg', 'Tablet', 10, true],
        ['Boehringer Ingelheim', 'Diabetes', 'Trajenta', 'Linagliptin', '5 mg', 'Tablet', 10, true],
        ['Novo Nordisk', 'Diabetes', 'Insulatard', 'Insulin Human (Isophane)', '100 IU/ml', 'Injection', null, true],
        ['Novo Nordisk', 'Diabetes', 'Mixtard 30', 'Insulin Human (30/70)', '100 IU/ml', 'Injection', null, true],
        ['Novo Nordisk', 'Diabetes', 'Actrapid', 'Insulin Human (Soluble)', '100 IU/ml', 'Injection', null, true],
        ['Novo Nordisk', 'Diabetes', 'NovoRapid', 'Insulin Aspart', '100 IU/ml', 'Injection', null, true],
        // ── প্রেশার, হার্ট, কোলেস্টেরল
        ['Beximco Pharmaceuticals', 'Blood Pressure & Heart', 'Amdocal', 'Amlodipine', '5 mg', 'Tablet', 10, true],
        ['Square Pharmaceuticals', 'Blood Pressure & Heart', 'Camlodin', 'Amlodipine', '5 mg', 'Tablet', 10, true],
        ['Incepta Pharmaceuticals', 'Blood Pressure & Heart', 'Osartil', 'Losartan Potassium', '50 mg', 'Tablet', 10, true],
        ['Square Pharmaceuticals', 'Blood Pressure & Heart', 'Angilock', 'Losartan Potassium', '50 mg', 'Tablet', 10, true],
        ['Square Pharmaceuticals', 'Blood Pressure & Heart', 'Anclog', 'Clopidogrel', '75 mg', 'Tablet', 10, true],
        ['Beximco Pharmaceuticals', 'Cholesterol', 'Atova', 'Atorvastatin', '10 mg', 'Tablet', 10, true],
        // ── ভিটামিন ও মিনারেল
        ['Square Pharmaceuticals', 'Vitamins & Minerals', 'Ceevit', 'Ascorbic Acid (Vitamin C)', '250 mg', 'Chewable Tablet', 10, false],
        ['Square Pharmaceuticals', 'Vitamins & Minerals', 'Calbo D', 'Calcium Carbonate + Vitamin D3', '500 mg + 200 IU', 'Tablet', 15, false],
        ['Beximco Pharmaceuticals', 'Vitamins & Minerals', 'Bextram Gold', 'Multivitamin & Multimineral', null, 'Tablet', 15, false],
        // ── স্নায়ু ও ঘুম (নিয়ন্ত্রিত — প্রেসক্রিপশন লাগে)
        ['Roche', 'Nerve & Sleep', 'Rivotril', 'Clonazepam', '0.5 mg', 'Tablet', 10, true],
        ['Square Pharmaceuticals', 'Nerve & Sleep', 'Disopan', 'Clonazepam', '0.5 mg', 'Tablet', 10, true],
        ['Square Pharmaceuticals', 'Nerve & Sleep', 'Sedil', 'Diazepam', '5 mg', 'Tablet', 10, true],
        // ── ছত্রাক ও কৃমি
        ['Square Pharmaceuticals', 'Antifungal & Deworming', 'Flugal', 'Fluconazole', '150 mg', 'Capsule', 1, true],
        ['Square Pharmaceuticals', 'Antifungal & Deworming', 'Alben', 'Albendazole', '400 mg', 'Tablet', 1, false],
        ['Eskayef Pharmaceuticals', 'Antifungal & Deworming', 'Almex', 'Albendazole', '400 mg', 'Tablet', 1, false],
        ['Square Pharmaceuticals', 'Antifungal & Deworming', 'Ermox', 'Mebendazole', '100 mg', 'Tablet', 6, false],
        // ── চর্মরোগ, স্যালাইন, নারী স্বাস্থ্য, ভেষজ
        ['Square Pharmaceuticals', 'Skin (Derma)', 'Dermasol', 'Clobetasol Propionate', '0.05%', 'Cream', null, true],
        ['SMC Enterprise', 'Rehydration (Saline)', 'Orsaline-N', 'Oral Rehydration Salts', null, 'Sachet', null, false],
        ['SMC Enterprise', 'Women\'s Health', 'Femicon', 'Levonorgestrel + Ethinylestradiol', '0.15 mg + 0.03 mg', 'Tablet', 28, false],
        ['Square Pharmaceuticals', 'Herbal', 'Adovas', 'Adhatoda vasica (Basak)', null, 'Syrup', null, false],
    ];

    /** @var list<array{0: string, 1: string}> ফর্ম — [ইংরেজি, বাংলা]; দোকানের মাস্টার ডাটার "ওষুধের ফর্ম"-এ যায় */
    public const FORMS = [
        ['Tablet', 'ট্যাবলেট'], ['Chewable Tablet', 'চুষে খাওয়ার ট্যাবলেট'], ['Capsule', 'ক্যাপসুল'], ['Syrup', 'সিরাপ'],
        ['Suspension', 'সাসপেনশন'], ['Injection', 'ইনজেকশন'], ['Inhaler', 'ইনহেলার'], ['Cream', 'ক্রিম'], ['Ointment', 'মলম'],
        ['Gel', 'জেল'], ['Eye Drop', 'চোখের ড্রপ'], ['Ear Drop', 'কানের ড্রপ'], ['Nasal Spray', 'নাকের স্প্রে'], ['Suppository', 'সাপোজিটরি'],
        ['Sachet', 'স্যাশে'], ['Powder', 'পাউডার'], ['Lotion', 'লোশন'], ['Pediatric Drop', 'শিশুদের ড্রপ'],
    ];

    public static function modelName(string $brand, ?string $strength, string $form): string
    {
        return trim(preg_replace('/\s+/', ' ', $brand.' '.($strength ?? '').' '.$form) ?? $brand);
    }

    /** ফর্মের বাংলা নাম — না থাকলে ইংরেজিটাই */
    public static function formBn(string $form): ?string
    {
        foreach (self::FORMS as [$en, $bn]) {
            if (strcasecmp($en, $form) === 0) {
                return $bn;
            }
        }

        return null;
    }
}
