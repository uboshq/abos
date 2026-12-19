<?php

declare(strict_types=1);

namespace App\Http\Controllers\Platform;

use App\Core\Platform\Models\PlatformPlan;
use App\Core\Platform\Models\PlatformRequest;
use App\Core\Platform\PlatformDesk;
use App\Core\Support\LoginMobile;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Illuminate\View\View;

/**
 * ⭐ গ্রাহকের দুই পথ — নিজে নিবন্ধন (সাথে সাথে ১৪ দিনের ট্রায়াল) আর অনুরোধ পাঠানো (প্ল্যাটফর্মের অনুমোদনে খোলে)।
 *   মালিক, ১৩ ডিসেম্বর ২০২৬: *"গ্রাহক অনুরোধ করবে, নিজে নিবন্ধন করবে গ্রাহক, তিনটাই লাগবে"*।
 * ⛔ লগইন ছাড়া খোলা দরজা: throttle ৫/ঘণ্টা, ফাঁদ-ঘর (`website`) ভরা থাকলে কিছুই হয় না। ⓘ মোবাইলে কোড যাচাই — SMS চালু হলে।
 */
final class PlatformSignupController extends Controller
{
    public function show(): View
    {
        return view('platform.signup', ['plans' => PlatformPlan::query()->where('is_active', true)->orderBy('sort')->get(), 'types' => \App\Core\Platform\BusinessKinds::offered()]);
    }

    public function store(Request $request, PlatformDesk $desk): RedirectResponse
    {
        if (filled($request->input('website'))) {
            return back();
        }

        LoginMobile::prepare($request);

        $data = $request->validate([
            'business_name' => ['required', 'string', 'max:160', 'regex:/[A-Za-z]/'],
            'business_type' => ['required', Rule::in(\App\Core\Platform\BusinessKinds::keys())],
            'plan_id' => ['required', 'integer', Rule::exists('platform_plans', 'id')->where('is_active', true)],
            'contact_name' => ['required', 'string', 'max:120'],
            'mobile' => array_merge(['required'], array_values(array_filter(LoginMobile::rules(null), fn ($r) => $r !== 'nullable'))),
            'email' => ['required', 'email', 'max:191', Rule::unique('users', 'email')],
            'password' => ['required', 'confirmed', Password::min(12)->letters()->numbers()],
            'terms' => ['accepted'],
        ], LoginMobile::messages() + ['business_name.regex' => __('platform.name_needs_latin')]);

        $admin = $desk->signUp([
            'business_name' => $data['business_name'], 'business_type' => $data['business_type'], 'plan_id' => (int) $data['plan_id'],
            'contact_name' => $data['contact_name'], 'mobile' => $data['mobile'], 'email' => $data['email'], 'password' => $data['password'],
        ], $request->ip());

        Auth::login($admin);
        $request->session()->regenerate();

        return redirect('/')->with('saved', __('platform.signup_welcome'));
    }

    public function request(Request $request): RedirectResponse
    {
        if (filled($request->input('website'))) {
            return back();
        }

        LoginMobile::prepare($request);

        $data = $request->validate([
            'business_name' => ['required', 'string', 'max:160'],
            'business_type' => ['required', Rule::in(\App\Core\Platform\BusinessKinds::keys())],
            'plan_id' => ['nullable', 'integer', Rule::exists('platform_plans', 'id')],
            'contact_name' => ['required', 'string', 'max:120'],
            'mobile' => ['required', 'string', 'max:25'],
            'email' => ['required', 'email', 'max:191'],
            'district' => ['nullable', 'string', 'max:60'],
            'note' => ['nullable', 'string', 'max:500'],
        ]);

        $planId = $data['plan_id'] ?? null;
        unset($data['plan_id']);

        PlatformRequest::query()->create($data + ['source' => 'request', 'status' => 'pending', 'ip' => $request->ip(), 'platform_plan_id' => $planId]);

        return back()->with('requested', true);
    }
}
