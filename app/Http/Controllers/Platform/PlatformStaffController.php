<?php

declare(strict_types=1);

namespace App\Http\Controllers\Platform;

use App\Core\Platform\PlatformDesk;
use App\Core\Platform\PlatformRole;
use App\Core\Support\PerPage;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * ⭐ প্ল্যাটফর্মের কর্মী — মালিক, ১৩ ডিসেম্বর ২০২৬: *"আমি ছাড়া আরও কয়েকজন থাকবে, সেটা যাতে ক্রিয়েট করে নেওয়া যায়"*।
 * ⓘ দেখা — সব কর্মী; যোগ, ভূমিকা বদল আর নতুন ভূমিকা বানানো — কেবল প্ল্যাটফর্ম অ্যাডমিন (মালিক, ১৪ ডিসেম্বর ২০২৬)।
 */
final class PlatformStaffController extends PlatformController
{
    public function index(Request $request): View
    {
        $this->authorizePlatform('view');
        // ⭐ এক-লাইনের বার (১৬ ডিসেম্বর ২০২৬)
        $term = self::term($request);
        [$query, $filters] = $this->listBar($request,
            // ⓘ প্ল্যাটফর্মের কর্মী মানে প্ল্যাটফর্মের নিজের (vendor) কোম্পানির সদস্য — অন্য কোনো কোম্পানির মানুষ এই তালিকায় আসেন না; প্ল্যাটফর্ম অ্যাডমিন (একজনই) সবসময় থাকেন
            fn () => User::query()->whereNotNull('platform_role')->where(fn ($w) => $w->where('platform_role', PlatformRole::ADMIN)->orWhereHas('companies', fn ($q) => $q->where('companies.platform_status', 'vendor')))
                ->when($term, fn ($q, $t) => $q->where(fn ($w) => $w->where('name', 'like', "%{$t}%")->orWhere('email', 'like', "%{$t}%"))),
            [\App\Core\ListFilter\Columns::is('role', __('platform.col_role'), 'platform_role', array_merge([PlatformRole::ADMIN => PlatformRole::label(PlatformRole::ADMIN)], PlatformRole::assignable()))],
            ['name_az' => ['name', 'asc'], 'name_za' => ['name', 'desc'], 'newest' => ['id', 'desc']],
        );

        $staff = $query->paginate(PerPage::of())->withQueryString();
        $ids = $staff->pluck('id');

        return $this->page('staff', [
            'filters' => $filters,
            'staff' => $staff,
            // ⭐ কর্মীর শেষ লগইন, IP, যন্ত্র, শেষ ৩০ দিনের ব্যর্থ চেষ্টা (পরিকল্পনা ধাপ B) — যন্ত্রের লেখা এখানেই, পর্দা কেবল দেখায়
            'lastOk' => \App\Models\LoginAttempt::query()->whereIn('user_id', $ids)->where('succeeded', true)->latest('id')
                ->get(['id', 'user_id', 'ip_address', 'user_agent', 'created_at'])->unique('user_id')
                ->mapWithKeys(fn ($a) => [$a->user_id => (object) ['ip_address' => $a->ip_address, 'device' => $a->user_agent, 'created_at' => $a->created_at]]),
            'fails' => \App\Models\LoginAttempt::query()->whereIn('user_id', $ids)->where('succeeded', false)->where('created_at', '>=', now()->subDays(30))
                ->selectRaw('user_id, count(*) as n')->groupBy('user_id')->pluck('n', 'user_id'),
            // ⓘ ছকের কলাম: অ্যাডমিন, তৈরি চারটা, তারপর অ্যাডমিনের বানানো — প্রতিটার কাজ এক জায়গা থেকে ([[PlatformRole::abilitiesOf]])
            'columns' => array_merge([PlatformRole::ADMIN => PlatformRole::label(PlatformRole::ADMIN)], PlatformRole::assignable()),
            'assignable' => PlatformRole::assignable(),
            'abilities' => array_keys(PlatformRole::ABILITIES),
            'grantable' => PlatformRole::GRANTABLE,
            'custom' => PlatformRole::custom(),
        ]);
    }

    public function store(Request $request, PlatformDesk $desk): RedirectResponse
    {
        $this->authorizePlatform('staff');

        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email', 'max:191', Rule::unique('users', 'email')],
            'role' => ['required', Rule::in(array_keys(PlatformRole::assignable()))],
        ]);

        $added = $desk->addStaff($data['name'], $data['email'], $data['role'], $request->user());

        return back()->with('invite', $added['invite']);
    }

    public function update(Request $request, User $staff, PlatformDesk $desk): RedirectResponse
    {
        $this->authorizePlatform('staff');
        abort_if($staff->platform_role === null, 404);

        $data = $request->validate(['role' => ['nullable', Rule::in(array_keys(PlatformRole::assignable()))]]);
        $desk->setStaffRole($staff, $data['role'] ?? null, $request->user());

        return back()->with('saved', __('platform.staff_saved'));
    }

    /** ⭐ অ্যাডমিনের নতুন ভূমিকা, বা বানানো ভূমিকার কাজ বদল (`key` থাকলে) */
    public function saveRole(Request $request, PlatformDesk $desk): RedirectResponse
    {
        $this->authorizePlatform('staff');

        $data = $request->validate([
            'key' => ['nullable', 'string', Rule::in(array_keys(PlatformRole::custom()))],
            'name' => ['required', 'string', 'max:80'],
            'abilities' => ['required', 'array', 'min:1'],
            'abilities.*' => ['string', Rule::in(PlatformRole::GRANTABLE)],
        ]);

        $desk->saveRole($data['key'] ?? null, $data['name'], array_values($data['abilities']), $request->user());

        return back()->with('saved', __('platform.role_saved'));
    }
}
