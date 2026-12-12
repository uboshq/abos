<?php

declare(strict_types=1);

namespace App\Modules\Purchase\Http\Requests;

use App\Core\Support\CompanyContext;
use App\Modules\Supplier\Services\LabourCost;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * মাল বুঝে নেওয়ার ইনপুট।
 */
class PurchaseReceiptRequest extends FormRequest
{
    public function rules(): array
    {
        $companyId = CompanyContext::id();

        return [
            'supplier_id' => ['required', 'integer',
                Rule::exists('suppliers', 'id')->where('company_id', $companyId)],
            'warehouse_id' => ['required', 'integer',
                Rule::exists('inv_warehouses', 'id')->where('company_id', $companyId)],
            'purchase_order_id' => ['nullable', 'integer',
                Rule::exists('pur_orders', 'id')->where('company_id', $companyId)],
            'trx_date' => ['required', 'date', 'before_or_equal:today'],
            'supplier_challan_no' => ['nullable', 'string', 'max:64'],
            'narration' => ['nullable', 'string', 'max:500'],

            'lines' => ['required', 'array', 'min:1', 'max:500'],
            'lines.*.product_id' => ['required', 'integer',
                Rule::exists('inv_products', 'id')->where('company_id', $companyId)],
            // আদেশের লাইন — কোন আদেশের তা সেবা স্তর মিলিয়ে দেখে, কারণ
            // এখানে আদেশটা কোনটা তা নিয়ম লেখার সময় জানা যায় না
            'lines.*.purchase_order_line_id' => ['nullable', 'integer'],
            'lines.*.received_qty' => ['required', 'numeric', 'gt:0'],

            // মালের সাথে আসা ফ্রি কার্টন — শূন্য চলে, ঋণাত্মক নয়
            'lines.*.free_qty' => ['nullable', 'numeric', 'min:0'],

            // লট ধরা পণ্যে নম্বরটা বাধ্যতামূলক, কিন্তু সেটা সেবা স্তর
            // ঠিক করে — কোন পণ্য লট ধরে চলে তা পণ্যটা না দেখে বলা যায় না
            'lines.*.batch_no' => ['nullable', 'string', 'max:60'],
            // ⭐ প্রতিটা পিসের নম্বর ([[PurchaseSerials]], 12 Dec 2026): তালিকা (নম্বর বা {no, no2}) অথবা লাইনে-ভাগ করা লেখা; গভীর যাচাই সেবায়
            'lines.*.serials' => ['nullable', 'max:5000'],
            'lines.*.serial_kind' => ['nullable', 'in:serial,imei'],
            'lines.*.expiry_date' => ['nullable', 'date'],
            'lines.*.mrp' => ['nullable', 'numeric', 'min:0'],

            // কোন প্যাকে এসেছে — খালি মানে পণ্যের নিজের একক
            'lines.*.unit_id' => ['nullable', 'integer',
                Rule::exists('mdm_units', 'id')->where('company_id', $companyId)],

            /*
             * ⛔ দর শূন্য নয় — মালিকের নির্দেশ, ২৩ সেপ্টেম্বর ২০২৬।
             *
             * ⓘ কারণটা [[PurchaseBillRequest]]-এ বিস্তারিত লেখা: শূন্য দরে
             * মাল ঢুকলে মজুদের মূল্য কম বসে, আর ঐ মাল বিক্রি হলে পুরোটাই
             * মুনাফা বলে গোনা হয়। ⚠️ কোনো পর্দা লাল হয় না।
             *
             * ⛔ চারটা দরজাতেই এক নিয়ম — একটা খোলা রাখলে মাল ওদিক দিয়েই
             * ঢুকত, আর পাহারাটা থাকত নামমাত্র।
             */
            'lines.*.rate' => ['required', 'numeric', 'gt:0'],

            /*
             * বিক্রয়মূল্য — মাল আসার মুহূর্তেই।
             *
             * ঐচ্ছিক: খালি রাখা মানে "দাম বদলাচ্ছি না", আর পণ্যের আগের
             * দামটাই টেকে। বিলে ও Direct Receive-এ নিয়মটা হুবহু একই।
             */
            'lines.*.sales_price' => ['nullable', 'numeric', 'min:0'],
            'lines.*.narration' => ['nullable', 'string', 'max:500'],

            // ⭐ আনলোডিং — মালিক, ১৮ নভেম্বর ২০২৬; সারির হাতের দর খালি = পণ্যের নিজের দর বা সমান ভাগ ([[ChargesUnloading]])
            'lines.*.unload_rate' => ['nullable', 'numeric', 'min:0', 'max:99999'],
            ...LabourCost::rules('unload_', LabourCost::UNLOADING),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function documentData(): array
    {
        return $this->safe()->only([
            'supplier_id', 'warehouse_id', 'purchase_order_id',
            'trx_date', 'supplier_challan_no', 'narration',
            // ⭐ আনলোডিং — পাঠানো হলে তবেই ([[LabourCost::read()]])
            ...LabourCost::fields('unload_'),
        ]);
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function lineData(): array
    {
        return array_values(array_filter(
            $this->validated()['lines'] ?? [],
            fn (array $line) => filled($line['product_id'] ?? null),
        ));
    }
}
