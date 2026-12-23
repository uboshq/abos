<?php

declare(strict_types=1);

namespace App\Http\Controllers\Platform;

use App\Core\Platform\Models\PlatformEvent;
use App\Core\Platform\Models\PlatformViewGrant;
use App\Core\Platform\PlatformRole;
use App\Core\Platform\ViewAs;
use App\Core\Services\Ownership;
use App\Core\Support\CompanyContext;
use App\Models\Company;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * ⭐ সাপোর্টের "কোম্পানির চোখে দেখা" — চাওয়া (প্ল্যাটফর্ম), দেওয়া/ফেরানো (কোম্পানির সুপার অ্যাডমিন), শুরু, শেষ।
 * ১৬ ডিসেম্বর ২০২৬। নিয়ম [[ViewAs]]-এ।
 */
final class PlatformViewAsController extends PlatformController
{
    public function ask(Request $request, Company $company): RedirectResponse
    {
        $this->authorizePlatform('open');

        $data = $request->validate([
            'reason' => ['required', 'string', 'max:500'],
            'hours' => ['required', 'integer', 'min:1', 'max:24'],
        ]);

        PlatformViewGrant::query()->create([
            'company_id' => $company->id,
            'asked_by' => $request->user()->id,
            'reason' => $data['reason'],
            'hours' => (int) $data['hours'],
        ]);
        PlatformEvent::write($request->user(), $company->id, 'view_as', 'ask', null, $data['hours'].'h', $data['reason']);

        return back()->with('status', __('platform.va.asked'));
    }

    public function start(Request $request, PlatformViewGrant $grant): RedirectResponse
    {
        $this->authorizePlatform('open');
        abort_if(ViewAs::active($request), 409);
        abort_unless((int) $grant->asked_by === (int) $request->user()->id, 403, __('platform.va.only_asker'));

        if (! ViewAs::start($request, $grant, $request->user())) {
            return back()->withErrors(['view_as' => __('platform.va.not_usable')]);
        }

        return redirect('/');
    }

    /** ⓘ কোম্পানির দিক — প্ল্যাটফর্মের অধিকার লাগে না, লাগে ঐ কোম্পানির সুপার অ্যাডমিন হওয়া */
    public function decide(Request $request, PlatformViewGrant $grant, Ownership $ownership): RedirectResponse
    {
        $user = $request->user();
        $companyId = (int) CompanyContext::id();

        abort_unless((int) $grant->company_id === $companyId && $ownership->isOwnerIn($user, $companyId), 403);
        abort_unless(in_array($grant->status, ['asked', 'granted'], true), 409);

        $data = $request->validate(['decision' => ['required', 'in:grant,refuse,revoke']]);

        if ($data['decision'] === 'grant' && $grant->status === 'asked') {
            $grant->forceFill(['status' => 'granted', 'decided_by' => $user->id, 'decided_at' => now(), 'expires_at' => now()->addHours($grant->hours)])->save();
        } elseif ($data['decision'] === 'refuse' && $grant->status === 'asked') {
            $grant->forceFill(['status' => 'refused', 'decided_by' => $user->id, 'decided_at' => now()])->save();
        } elseif ($data['decision'] === 'revoke' && $grant->status === 'granted') {
            $grant->forceFill(['status' => 'ended', 'expires_at' => now(), 'ended_at' => now()])->save();
        }

        PlatformEvent::write($user, $companyId, 'view_as', $data['decision'], null, $user->name);

        return back()->with('status', __('platform.va.decided_'.$data['decision']));
    }

    public function stop(Request $request): RedirectResponse
    {
        $back = ViewAs::state($request)['company'] ?? null;
        ViewAs::end($request, 'stopped');

        return PlatformRole::of($request->user()) !== null && $back !== null
            ? redirect()->route('platform.company.show', $back)
            : redirect()->route('login');
    }
}
