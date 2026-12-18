<?php

declare(strict_types=1);

namespace App\Modules\Sales\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Customer\Models\Customer;
use App\Modules\Customer\Services\CustomerService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;

/**
 * ⭐ কাউন্টার থেকেই নতুন গ্রাহক — মোবাইল (বাধ্যতামূলক), নাম আর ঠিকানা ইচ্ছেমতো, বিল না ছেড়ে
 *   (মালিক, ১৫ ডিসেম্বর ২০২৬: "প্রথম মোবাইল নাম্বার … তারপরে নাম … তারপরে ঠিকানা")।
 * ⓘ মোবাইলটা আগেই কোনো গ্রাহকের হলে নতুন নয় — সেই গ্রাহককেই ফেরত (`existing`), কাউন্টার তাঁকে বিলে বসায়।
 * ⓘ নাম না দিলে মোবাইলটাই নাম। দরজা গ্রাহকের পুরনো সেবাটাই ([[CustomerService::create()]])।
 */
final class CounterCustomerController extends Controller implements HasMiddleware
{
    /**
     * ⭐ নতুন গ্রাহকের ফোনের আগে দেশের কোড — বাংলাদেশ আগে থেকে (মালিক, ১৭ ডিসেম্বর ২০২৬)। চাবি = লেখার চাবি `cc_*`।
     * ⓘ প্রবাসী শ্রমিকের দেশগুলো আগে (মধ্যপ্রাচ্য, মালয়েশিয়া), তারপর বাকি।
     */
    public const COUNTRIES = ['bd' => '+88', 'sa' => '+966', 'ae' => '+971', 'qa' => '+974', 'kw' => '+965', 'om' => '+968', 'my' => '+60', 'sg' => '+65', 'in' => '+91', 'gb' => '+44', 'us' => '+1'];

    public static function middleware(): array
    {
        return [new Middleware('can:sales.pos'), new Middleware('can:customer.create')];
    }

    public function store(Request $request, CustomerService $customers): JsonResponse
    {
        $data = $request->validate([
            'phone' => ['required', 'string', 'max:32', 'regex:/^\+?[0-9][0-9\-\s]{5,30}$/'],
            'name' => ['nullable', 'string', 'max:191'],
            'address' => ['nullable', 'string', 'max:500'],
            // ⭐ নমুনা v2 s1c-র নতুন-গ্রাহক ঘর — ধরন · জন্মদিন · ইমেইল (মালিক, ১৮ ডিসেম্বর ২০২৬)
            'party_type_id' => ['nullable', 'integer', \Illuminate\Validation\Rule::exists('mdm_party_types', 'id')
                ->where('company_id', \App\Core\Support\CompanyContext::id())->whereIn('applies_to', ['customer', 'both'])],
            'birth_date' => ['nullable', 'date', 'before:today'],
            'email' => ['nullable', 'email', 'max:191'],
            // ⭐ নমুনা v2 s1c — "SMS-এ রসিদ আর অফার পাঠাতে রাজি" (গ্রাহক মুখে বললে কর্মী টিক দেন)
            'sms_consent' => ['sometimes', 'boolean'],
        ]);

        $phone = trim($data['phone']);
        $digits = preg_replace('/\D/', '', $phone) ?? '';

        $existing = Customer::query()->inViewedBranch()
            ->where('phone', 'like', '%'.substr($digits, -4).'%')
            ->limit(500)
            ->get(['id', 'phone', 'name_en', 'name_bn', 'location_id', 'branch_id'])
            ->first(fn (Customer $c) => preg_replace('/\D/', '', (string) $c->phone) === $digits);

        if ($existing !== null) {
            if ((bool) ($data['sms_consent'] ?? false)) {
                app(\App\Core\Contracts\ConsentRecorder::class)->record((int) $existing->id, 'sms', true, 'counter: known customer', byStaff: true);
            }

            return response()->json(['id' => $existing->id, 'name' => $existing->nameWithPoint(), 'existing' => true]);
        }

        $name = trim((string) ($data['name'] ?? ''));
        $customer = $customers->create(array_filter([
            'name_en' => $name !== '' ? $name : $phone,
            'phone' => $phone,
            'address_en' => filled($data['address'] ?? null) ? trim($data['address']) : null,
            'party_type_id' => $data['party_type_id'] ?? null,
            'birth_date' => $data['birth_date'] ?? null,
            'email' => filled($data['email'] ?? null) ? trim($data['email']) : null,
        ], fn ($v) => $v !== null));

        // ⓘ টিক থাকলে তবেই "হ্যাঁ" লেখা — টিক না থাকা মানে "জানা নেই", "না" নয়; CRM না থাকলে কিছুই লেখা হয় না
        if ((bool) ($data['sms_consent'] ?? false)) {
            app(\App\Core\Contracts\ConsentRecorder::class)->record((int) $customer->id, 'sms', true, 'counter: new customer', byStaff: true);
        }

        return response()->json(['id' => $customer->id, 'name' => $customer->nameWithPoint(), 'existing' => false], 201);
    }
}
