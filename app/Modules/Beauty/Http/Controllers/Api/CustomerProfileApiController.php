<?php

declare(strict_types=1);

namespace App\Modules\Beauty\Http\Controllers\Api;

use App\Core\Support\CompanyContext;
use App\Http\Controllers\Controller;
use App\Modules\Beauty\Customers\BeautyProfileCard;
use App\Modules\Beauty\Customers\CustomerProfiles;
use App\Modules\Beauty\Models\CustomerProfile;
use App\Modules\Beauty\Models\ProfileConsent;
use App\Modules\Customer\Models\Customer;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * ⭐ বিউটির গ্রাহক-পাতার ফোন-দরজা — `/api/v1/beauty/customers/{public_id}…` (CRM-এর অংশ; পর্দা একই উৎস পড়ে [[BeautyProfileCard]])।
 *
 * ⓘ চাবি দেখে সার্ভিস নিজে (৪০৩); গোপন অংশ চাবি ছাড়া `locked`, দেখা অডিটে। গ্রাহক খোঁজা public_id দিয়ে, কোম্পানির দেয়াল মডেলের।
 */
final class CustomerProfileApiController extends Controller
{
    public function __construct(
        private readonly BeautyProfileCard $card,
        private readonly CustomerProfiles $profiles,
    ) {}

    public function show(Request $request, Customer $customer): JsonResponse
    {
        return response()->json(['data' => $this->card->card((int) $customer->id, $request->user())]);
    }

    public function preferences(Request $request, Customer $customer): JsonResponse
    {
        $data = $request->validate([
            'preferences' => ['nullable', 'string', 'max:500'],
            'favourite_professional_id' => ['nullable', 'integer', Rule::exists('bw_professionals', 'id')->where('company_id', CompanyContext::id())],
        ]);
        $this->card->savePreferences((int) $customer->id, $data['preferences'] ?? null, $data['favourite_professional_id'] ?? null, $request->user());

        return response()->json(['ok' => true]);
    }

    public function sensitive(Request $request, Customer $customer): JsonResponse
    {
        $data = $request->validate([
            'allergies' => ['nullable', 'string', 'max:500'],
            'patch_test_on' => ['nullable', 'date'],
            'patch_test_result' => ['nullable', Rule::in(CustomerProfile::PATCH_RESULTS)],
            'note' => ['nullable', 'string', 'max:1000'],
        ]);
        $this->card->saveSensitive((int) $customer->id, $data['allergies'] ?? null, $data['patch_test_on'] ?? null,
            $data['patch_test_result'] ?? null, $data['note'] ?? null, $request->user());

        return response()->json(['ok' => true]);
    }

    public function formula(Request $request, Customer $customer): JsonResponse
    {
        $data = $request->validate([
            'shades' => ['required', 'string', 'max:120'],
            'done_on' => ['nullable', 'date'],
            'shade_grams' => ['nullable', 'numeric', 'min:0', 'max:9999'],
            'developer_percent' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'developer_grams' => ['nullable', 'numeric', 'min:0', 'max:9999'],
            'processing_minutes' => ['nullable', 'integer', 'min:0', 'max:600'],
            'note' => ['nullable', 'string', 'max:500'],
            'appointment_id' => ['nullable', 'integer', Rule::exists('bw_appointments', 'id')->where('company_id', CompanyContext::id())->where('customer_id', $customer->id)],
            'professional_id' => ['nullable', 'integer', Rule::exists('bw_professionals', 'id')->where('company_id', CompanyContext::id())],
        ]);
        $branchId = (int) (CompanyContext::branchId() ?? $request->user()->branch_id);
        $line = $this->card->addFormula((int) $customer->id, $branchId, $data, $request->user());

        return response()->json(['id' => $line->public_id], 201);
    }

    public function family(Request $request, Customer $customer): JsonResponse
    {
        $data = $request->validate([
            'member' => ['required', 'string', 'max:40'],
            'relation' => ['nullable', 'string', 'max:20'],
            'may_use' => ['required', 'boolean'],
        ]);
        $member = Customer::query()->where('public_id', $data['member'])->firstOrFail();
        $this->profiles->addFamily((int) $customer->id, (int) $member->id, $data['relation'] ?? null, (bool) $data['may_use'], $request->user());

        return response()->json(['ok' => true]);
    }

    public function unfamily(Request $request, Customer $customer, string $member): JsonResponse
    {
        $other = Customer::query()->where('public_id', $member)->firstOrFail();
        $this->profiles->removeFamily((int) $customer->id, (int) $other->id, $request->user());

        return response()->json(['ok' => true]);
    }

    public function consent(Request $request, Customer $customer): JsonResponse
    {
        $data = $request->validate([
            'channel' => ['required', Rule::in(ProfileConsent::CHANNELS)],
            'granted' => ['required', 'boolean'],
            'source' => ['required', Rule::in(array_values(array_diff(ProfileConsent::SOURCES, [ProfileConsent::IMPORT, ProfileConsent::REPLY])))],
        ]);
        abort_unless($request->user()->can('beauty.appointment.update'), 403);
        $this->profiles->consent((int) $customer->id, $data['channel'], (bool) $data['granted'], $data['source'],
            CompanyContext::branchId(), (int) $request->user()->id);

        return response()->json(['ok' => true]);
    }

    public function merge(Request $request, Customer $customer): JsonResponse
    {
        $data = $request->validate([
            'merge' => ['required', 'string', 'max:40'],
            'reason' => ['required', 'string', 'max:255'],
        ]);
        $drop = Customer::query()->where('public_id', $data['merge'])->firstOrFail();

        return response()->json(['moved' => $this->profiles->merge((int) $customer->id, (int) $drop->id, $request->user(), $data['reason'])]);
    }
}
