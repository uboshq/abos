<?php

declare(strict_types=1);

namespace App\Modules\Crm\Http\Controllers;

use App\Core\Support\CompanyContext;
use App\Http\Controllers\Controller;
use App\Modules\Crm\Models\TeamMember;
use App\Modules\Crm\Services\Teams;
use App\Modules\Customer\Models\Customer;
use App\Modules\Sales\Models\Opportunity;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

/**
 * ⭐ CRM দ্বিতীয় ফাঁক ১০ — সুযোগ আর গ্রাহকের দল সাজানো (crm.team.manage; নিয়ম [[Teams]]-এ)।
 * ⓘ সুযোগ খোঁজা হয় দেখার দেয়ালের ভিতরে, গ্রাহক শাখার দেয়ালের ভিতরে — অদেখা রেকর্ডে ৪০৪।
 */
class TeamController extends Controller implements HasMiddleware
{
    public function __construct(private readonly Teams $teams) {}

    public static function middleware(): array
    {
        return [new Middleware('can:crm.team.manage')];
    }

    public function add(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'type' => ['required', Rule::in(['opportunity', 'customer'])],
            'id' => ['required', 'integer'],
            'user_id' => ['required', 'integer'],
            'role' => ['required', Rule::in(TeamMember::ROLES)],
            'access' => ['required', Rule::in(TeamMember::ACCESS)],
        ]);
        $deal = $data['type'] === 'opportunity' ? Opportunity::query()->visibleTo($request->user())->findOrFail((int) $data['id']) : null;
        // ⓘ গ্রাহকের পাতা যে নিয়মে খোলে সেটাই ([[Customer::openInReach()]] — নাগাল, হেডারের শাখা নয়); আগে হেডারের শাখা ধরত, তাই খোলা
        //   পাতা থেকে দল যোগ করলে ৪০৪ (ডেমোর ফর্ম-হাঁটা, ২৩ ডিসেম্বর ২০২৬)
        $customer = $data['type'] === 'customer' ? Customer::openInReach((int) $data['id'], $request->user()) : null;

        try {
            $this->teams->add($request->user(), $deal, $customer, (int) $data['user_id'], $data['role'], $data['access']);
        } catch (InvalidArgumentException $e) {
            throw ValidationException::withMessages(['user_id' => $e->getMessage()]);
        }

        return back()->with('saved', __('crm::team.saved'));
    }

    public function remove(Request $request, int $member): RedirectResponse
    {
        $row = TeamMember::query()->where('company_id', CompanyContext::id())->findOrFail($member);
        try {
            $this->teams->remove($request->user(), $row);
        } catch (InvalidArgumentException $e) {
            abort(403);
        }

        return back()->with('saved', __('crm::team.removed'));
    }
}
