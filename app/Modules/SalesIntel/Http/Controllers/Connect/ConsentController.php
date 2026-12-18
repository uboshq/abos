<?php

declare(strict_types=1);

namespace App\Modules\SalesIntel\Http\Controllers\Connect;

use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Modules\MasterData\Models\Brand;
use App\Modules\SalesIntel\Models\Connect\ApiKey;
use App\Modules\SalesIntel\Services\Connect\WithdrawalNews;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * ⭐ ডিপোর সম্মতি — নমুনা v6-এর পর্দা ২৪ (মালিক, ৭ ডিসেম্বর ২০২৬; পরিকল্পনার গ-৩)।
 *
 * ⓘ খোলেন ডিপোর মালিক, লগইন ছাড়া। দেখেন: কোন কোম্পানি, কোন ডিস্ট্রিবিউটরের নামে, কী কী পাঠানো/পড়া, কবে থেকে, কোন ব্র্যান্ড,
 *   দিনে কতবার। নাম আর ফোন লিখে, ঘরে টিক দিয়ে "হ্যাঁ" — তবে চাবি চলে। একই লিংকে যেকোনো সময় "বন্ধ করুন"।
 * ⭐ কিছু বাদ দিয়ে হ্যাঁ (পর্দা ২৪, ১০ ডিসেম্বর ২০২৬): চাওয়া প্রতিটা জিনিসের পাশে টিক; টিক তুলে দিলে চাবির `scopes` কমে,
 *   কোম্পানি যা চেয়েছিল তা `asked_scopes`-এ থাকে। বেশি দেওয়ার কোনো পথ নেই — চাওয়ার বাইরের নাম এলে পুরো উত্তর ফেরে।
 * ⛔ খুললেই কিছু বদলায় না — কেবল বোতামে (মেইল/চ্যাট প্রোগ্রাম আগে থেকে লিংক খুলে দেখে)।
 * ⛔ বন্ধ = শেষ: আবার চালু করতে কোম্পানিকে নতুন চাবি বানাতে হয়, ডিপো আবার নতুন লিংকে "হ্যাঁ" দেয় — প্রমাণ মুছে যায় না।
 * ⓘ মরা বা অজানা টোকেনে ৪০৪ — "মেয়াদ শেষ" বলা হয় না, কারণ ওটাও একটা খবর।
 */
final class ConsentController
{
    public function show(string $token): View
    {
        $key = $this->key($token);

        return view('sales_intel::connect.consent', $this->facts($key) + ['token' => $token]);
    }

    public function answer(Request $request, string $token): RedirectResponse
    {
        $key = $this->key($token);
        $answer = $request->validate(['answer' => ['required', 'in:yes,stop']])['answer'];

        if ($answer === 'yes') {
            abort_unless($key->consent === 'pending' && $key->revoked_at === null, 409);
            // ⛔ প্ল্যাটফর্মে স্থগিত বা বন্ধ কোম্পানি নতুন "হ্যাঁ" পায় না; "বন্ধ করুন" (তুলে নেওয়া) সবসময় খোলা — আন্তর্জাতিক নিয়ম (CO, ১৯ ডিসেম্বর)
            if (! \App\Http\Middleware\RefuseSwitchedOffScreens::companyIsOpen((int) $key->company_id)) {
                throw \Illuminate\Validation\ValidationException::withMessages(['answer' => __('sales_intel::connect.consent.company_closed')]);
            }
            $asked = (array) $key->scopes;
            $data = $request->validate([
                'name' => ['required', 'string', 'min:3', 'max:120'],
                'phone' => ['required', 'string', 'regex:/^[0-9+\-\s]{7,20}$/'],
                'agree' => ['accepted'],
                // ⭐ কিছু বাদ দিয়ে হ্যাঁ — যা চাওয়া হয়েছে তার ভিতর থেকেই, অন্তত একটা; চাওয়ার বাইরের কিছু এলে পুরো উত্তর ফেরে
                // ⓘ পাতার ফর্ম সবসময় `pick` পাঠায় — তখন সব টিক তুলে দিলে ফেরে (কিছুই না দিয়ে "হ্যাঁ" হয় না); `pick` ছাড়া = সবটায় হ্যাঁ
                'pick' => ['sometimes', 'accepted'],
                'scopes' => ['required_with:pick', 'array', 'min:1'],
                'scopes.*' => ['string', 'distinct', Rule::in($asked)],
            ]);
            $given = array_key_exists('scopes', $data) ? self::given($asked, (array) $data['scopes']) : $asked;
            $key->forceFill(['consent' => 'granted', 'consent_name' => $data['name'], 'consent_phone' => trim($data['phone']), 'consented_at' => now()]
                + ($given === $asked ? [] : ['scopes' => $given, 'asked_scopes' => $asked]))->save();
        } else {
            abort_unless(in_array($key->consent, ['pending', 'granted'], true), 409);
            $before = (string) $key->consent;
            $key->forceFill(['consent' => 'withdrawn', 'withdrawn_at' => now()])->save();
            // ⭐ বন্ধ করলে NSM খবর পান (পর্দা ২৪) — মেইলের ভুলে ডিপোর "বন্ধ" আটকায় না ([[WithdrawalNews]])
            app(WithdrawalNews::class)->send($key, $before);
        }

        return redirect()->route('sales_intel.consent.show', ['token' => $token])
            ->with('saved', __('sales_intel::connect.consent.done_'.$answer));
    }

    /**
     * ⭐ ডিপো যা দিল — চাওয়ার ক্রমে, চাওয়ার ভিতরের কেবল (কম হতে পারে, বেশি কখনো নয়)।
     *
     * @param  list<string>  $asked
     * @param  array<int, mixed>  $ticked
     * @return list<string>
     */
    public static function given(array $asked, array $ticked): array
    {
        $ticked = array_map('strval', array_filter($ticked, 'is_scalar'));

        return array_values(array_filter($asked, fn (string $s) => in_array($s, $ticked, true)));
    }

    private function key(string $token): ApiKey
    {
        $key = ApiKey::findByConsent($token);
        abort_if($key === null, 404);
        // ⓘ চাবিই কোম্পানি বলে — ব্র্যান্ড, ডিস্ট্রিবিউটর আর খাতার লেখা সেই কোম্পানির ঘরে
        CompanyContext::set((int) $key->company_id);

        return $key;
    }

    /** @return array<string, mixed> */
    private function facts(ApiKey $key): array
    {
        $brands = empty($key->brand_ids) ? [] : Brand::query()->whereIn('id', (array) $key->brand_ids)->orderBy('code')->get()
            ->map(fn (Brand $b) => $b->code.' · '.(app()->getLocale() === 'bn' && $b->name_bn ? $b->name_bn : $b->name_en))->all();

        $company = Company::query()->whereKey($key->company_id)->first(['id', 'name_en', 'name_bn']);

        return [
            'key' => $key,
            'company' => (string) (app()->getLocale() === 'bn' && $company?->name_bn ? $company->name_bn : $company?->name_en),
            'distributor' => $key->distributor()->first(['id', 'code', 'name']),
            'scopes' => ApiKeyController::scopeLine($key),
            'brands' => $brands,
        ];
    }
}
