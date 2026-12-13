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
 * ⓘ দেখা — সব কর্মী; যোগ ও ভূমিকা বদল — কেবল প্ল্যাটফর্মের মালিক।
 */
final class PlatformStaffController extends PlatformController
{
    public function index(): View
    {
        $this->authorizePlatform('view');

        return $this->page('staff', [
            // ⓘ প্ল্যাটফর্মের কর্মী মানে প্ল্যাটফর্মের নিজের (vendor) কোম্পানির সদস্য — অন্য কোনো কোম্পানির মানুষ এই তালিকায় আসেন না
            'staff' => User::query()->whereNotNull('platform_role')->whereHas('companies', fn ($q) => $q->where('companies.platform_status', 'vendor'))
                ->orderBy('name')->paginate(PerPage::of())->withQueryString(),
            'roles' => PlatformRole::ROLES,
            'abilities' => PlatformRole::ABILITIES,
        ]);
    }

    public function store(Request $request, PlatformDesk $desk): RedirectResponse
    {
        $this->authorizePlatform('staff');

        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email', 'max:191', Rule::unique('users', 'email')],
            'role' => ['required', Rule::in(PlatformRole::ROLES)],
        ]);

        $added = $desk->addStaff($data['name'], $data['email'], $data['role'], $request->user());

        return back()->with('invite', $added['invite']);
    }

    public function update(Request $request, User $staff, PlatformDesk $desk): RedirectResponse
    {
        $this->authorizePlatform('staff');
        abort_if($staff->platform_role === null, 404);

        $data = $request->validate(['role' => ['nullable', Rule::in(PlatformRole::ROLES)]]);
        $desk->setStaffRole($staff, $data['role'] ?? null, $request->user());

        return back()->with('saved', __('platform.staff_saved'));
    }
}
