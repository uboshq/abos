<?php

declare(strict_types=1);

namespace App\Modules\SalesIntel\Http\Requests;

use App\Modules\Inventory\Http\Requests\ProductRequest;

/**
 * ⭐ সেলস ইন্টেলিজেন্স থেকে নতুন পণ্য — নমুনা v7 (মালিক, ৮ ডিসেম্বর ২০২৬: "চেক করে ওকে করো")।
 *
 * ⛔ মজুদের পণ্যের ফর্মের নিয়মই ([[ProductRequest]]): একক বাধ্যতামূলক, কোম্পানির নিজের ব্র্যান্ড/শ্রেণি/একক, লটের সুইচ,
 *   ক্রয়মূল্য লুকানো থাকলে ঝরে যায়। এখানে কেবল যোগ: সেলস ইন্টেলিজেন্সের তিন দর আর কবে থেকে।
 */
final class NewProductRequest extends ProductRequest
{
    public const RATES = ['company_rate', 'distributor_rate', 'outlet_rate'];

    public function rules(): array
    {
        return [
            ...parent::rules(),
            'company_rate' => ['nullable', 'string', 'max:24'],
            'distributor_rate' => ['nullable', 'string', 'max:24'],
            'outlet_rate' => ['nullable', 'string', 'max:24'],
            // ⓘ দর দিলে তারিখ লাগবেই — কবে থেকে না জানলে আগের এন্ট্রির দর কোনটা, বলা যায় না
            'effective_from' => ['nullable', 'required_with:'.implode(',', self::RATES), 'date_format:Y-m-d'],
            'another' => ['nullable', 'boolean'],
        ];
    }
}
