<?php

declare(strict_types=1);

namespace App\Http\Controllers\Platform;

use App\Core\Platform\Models\PlatformEvent;
use App\Core\Services\Ownership;
use App\Models\Company;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Password;

/**
 * ⭐ কোম্পানির সুপার অ্যাডমিন সামলানো — প্ল্যাটফর্ম থেকে (পরিকল্পনা ১৫ ডিসেম্বর ২০২৬, ধাপ A):
 * পাসওয়ার্ড বসানোর লিংক (আবার আমন্ত্রণ), দুই ধাপ মুছে নতুন করে বসাতে বলা, সুপার অ্যাডমিন বদল।
 * ⛔ প্রতিটা কাজে কারণ লাগে, আর প্রতিটা কাজের খাতায় "বড় কাজ" (লাল)।
 */
final class PlatformSuperAdminController extends PlatformController
{
    public function __construct(private readonly Ownership $ownership) {}

    public function invite(Request $request, Company $company, User $user): RedirectResponse
    {
        $this->authorizePlatform('lifecycle');
        $this->mustBelong($company, $user);
        $data = $request->validate(['reason' => ['required', 'string', 'min:5', 'max:500']]);

        $link = route('password.reset', ['token' => Password::broker()->createToken($user), 'email' => $user->email]);
        Password::broker()->sendResetLink(['email' => $user->email]);
        PlatformEvent::write($request->user(), $company->id, 'super_admin', 'invite', null, $user->email, $data['reason']);

        return back()->with('invite', $link)->with('saved', __('platform.sa.invite_sent', ['email' => $user->email]));
    }

    public function resetTwoStep(Request $request, Company $company, User $user): RedirectResponse
    {
        $this->authorizePlatform('lifecycle');
        $this->mustBelong($company, $user);
        $data = $request->validate(['reason' => ['required', 'string', 'min:5', 'max:500']]);

        $user->forceFill(['mfa_secret' => null, 'mfa_confirmed_at' => null, 'mfa_recovery_codes' => null])->save();
        PlatformEvent::write($request->user(), $company->id, 'super_admin', 'two_step_reset', $user->email, null, $data['reason']);

        return back()->with('saved', __('platform.sa.two_step_cleared', ['name' => $user->name]));
    }

    public function change(Request $request, Company $company): RedirectResponse
    {
        $this->authorizePlatform('lifecycle');
        $data = $request->validate([
            'user_id' => ['required', 'integer'],
            'reason' => ['required', 'string', 'min:5', 'max:500'],
        ]);

        $to = User::query()->whereHas('companies', fn ($q) => $q->whereKey($company->id))->findOrFail((int) $data['user_id']);
        if (\App\Core\Platform\TwoPerson::on()) {
            \App\Core\Platform\TwoPerson::ask('super_admin', $company, ['user_id' => $to->id], $data['reason'], $request->user());

            return back()->with('saved', __('platform.two.waiting'));
        }
        $from = $this->ownership->activeOwnersIn($company->id)->first();
        abort_if($from === null, 422, __('platform.sa.no_owner'));

        $this->ownership->transfer($from, $to, $company->id);
        PlatformEvent::write($request->user(), $company->id, 'super_admin', 'changed', $from->email, $to->email, $data['reason']);

        return back()->with('saved', __('platform.sa.changed', ['name' => $to->name]));
    }

    private function mustBelong(Company $company, User $user): void
    {
        abort_unless($user->companies()->whereKey($company->id)->exists(), 404);
    }
}
