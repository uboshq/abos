<?php

declare(strict_types=1);

namespace App\Modules\Crm\Http\Controllers;

use App\Core\Services\MenuBuilder;
use App\Core\Support\CompanyContext;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Crm\Models\DeskMember;
use App\Modules\Crm\Models\DeskSetting;
use App\Modules\Crm\Models\Ticket;
use App\Modules\Crm\Services\TicketDesk;
use App\Modules\Crm\Services\TicketRouting;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * অভিযোগ-ডেস্কের নিয়ম: কে টিকিট ধরেন, একসাথে কয়টা, কোন ধরনের (দক্ষতা), দলনেতা; দেরির ঘণ্টা; সতর্ক আর তত্ত্বাবধায়ক
 * ([[TicketRouting]], [[TicketDesk::saveHours()]], [[SlaWatch]])।
 *
 * ⛔ crm.desk.manage — পাতা দেখা আর বদলানো দুইটাই; ডেস্কের সাজ মানেই কার হাতে কাজ যাবে, তাই এক চাবি।
 * ⓘ সদস্য কেবল এই কোম্পানির সচল মানুষ, যাঁদের অভিযোগ দেখার চাবি আছে। সদস্য মোছা নয়, বন্ধ (ইতিহাস থাকে)।
 */
final class DeskSetupController extends Controller implements HasMiddleware
{
    public function __construct(
        private readonly TicketDesk $desk,
        private readonly TicketRouting $routing,
        private readonly MenuBuilder $menu,
    ) {}

    public static function middleware(): array
    {
        return [new Middleware('can:crm.desk.manage')];
    }

    public function index(Request $request): View
    {
        $companyId = (int) CompanyContext::id();
        $members = DeskMember::query()->where('company_id', $companyId)->orderByDesc('is_active')->orderBy('id')->get();
        $workers = $this->workers();
        $ids = $members->pluck('user_id')->merge($members->pluck('lead_user_id'))->filter()->map(fn ($id) => (int) $id)->unique()->all();

        return view('crm::desk.setup', [
            'menu' => $this->menu->forUser($request->user()),
            'settings' => DeskSetting::query()->where('company_id', $companyId)->first(),
            'hours' => $this->desk->hours($companyId),
            'priorities' => TicketDesk::PRIORITIES,
            'members' => $members,
            'load' => Ticket::acrossDealers()->where('company_id', $companyId)->whereIn('status', ['open', 'in_progress'])
                ->whereNotNull('assignee_user_id')->groupBy('assignee_user_id')
                ->selectRaw('assignee_user_id, count(*) as n')->pluck('n', 'assignee_user_id')->map(fn ($n) => (int) $n)->all(),
            'names' => $ids === [] ? [] : User::query()->whereKey($ids)->pluck('name', 'id')->all(),
            'workers' => $workers->all(),
            'categories' => Ticket::acrossDealers()->where('company_id', $companyId)->whereNotNull('category')
                ->distinct()->orderBy('category')->limit(50)->pluck('category')
                ->map(fn ($c) => TicketRouting::skill((string) $c))->filter()->unique()->values()->all(),
        ]);
    }

    public function saveSettings(Request $request): RedirectResponse
    {
        $workers = $this->workers()->keys()->all();
        $data = $request->validate([
            'warn_percent' => ['required', 'integer', 'between:0,99'],
            'supervisor_user_id' => ['nullable', 'integer', Rule::in($workers)],
            'skill_wait_minutes' => ['required', 'integer', 'between:0,1440'],
            'anger_repeat_count' => ['nullable', 'integer', 'between:0,50', 'not_in:1'],
            'anger_repeat_days' => ['nullable', 'integer', 'between:1,30'],
            'anger_words' => ['nullable', 'string', 'max:2000'],
        ]);
        DeskSetting::query()->updateOrCreate(['company_id' => (int) CompanyContext::id()], [
            'warn_percent' => (int) $data['warn_percent'],
            'supervisor_user_id' => $data['supervisor_user_id'] ?? null,
            'skill_wait_minutes' => (int) $data['skill_wait_minutes'],
            'anger_repeat_count' => (int) ($data['anger_repeat_count'] ?? 0),
            'anger_repeat_days' => (int) ($data['anger_repeat_days'] ?? 2),
            'anger_words' => trim((string) ($data['anger_words'] ?? '')) ?: null,
        ]);

        return back()->with('saved', __('crm::deskset.saved'));
    }

    public function saveHours(Request $request): RedirectResponse
    {
        $rules = [];
        foreach (TicketDesk::PRIORITIES as $p) {
            $rules["first.$p"] = ['required', 'integer', 'between:1,8760'];
            $rules["resolve.$p"] = ['required', 'integer', 'between:1,8760'];
        }
        $data = $request->validate($rules);
        $rows = [];
        foreach (TicketDesk::PRIORITIES as $p) {
            $rows[$p] = [(int) $data['first'][$p], (int) $data['resolve'][$p]];
        }
        try {
            $this->desk->saveHours((int) CompanyContext::id(), $rows);
        } catch (\InvalidArgumentException $e) {
            throw ValidationException::withMessages(['first' => __('crm::deskset.hours_wrong')]);
        }

        return back()->with('saved', __('crm::deskset.saved'));
    }

    /** নতুন সদস্য, বা আগের সদস্যের ভার-দক্ষতা-দলনেতা-চালু বদল — মানুষ ধরে এক সারি */
    public function saveMember(Request $request): RedirectResponse
    {
        $workers = $this->workers()->keys()->all();
        $data = $request->validate([
            'user_id' => ['required', 'integer', Rule::in($workers)],
            'lead_user_id' => ['nullable', 'integer', Rule::in($workers), 'different:user_id'],
            'capacity' => ['required', 'integer', 'between:1,500'],
            'skills' => ['nullable', 'string', 'max:600'],
            'is_active' => ['nullable', 'boolean'],
        ]);
        $companyId = (int) CompanyContext::id();
        DeskMember::query()->updateOrCreate(['company_id' => $companyId, 'user_id' => (int) $data['user_id']], [
            'lead_user_id' => $data['lead_user_id'] ?? null,
            'capacity' => (int) $data['capacity'],
            'skills' => TicketRouting::cleanSkills($data['skills'] ?? null) ?: null,
            'is_active' => (bool) ($data['is_active'] ?? true),
        ]);
        /* ⓘ জায়গা বাড়লে বা নতুন দক্ষ এলে অপেক্ষার টিকিট এখনই যায় — ঘড়ির পাঁচ মিনিট নয় */
        $this->routing->route($companyId);

        return back()->with('saved', __('crm::deskset.saved'));
    }

    /** @return Collection<int, string> কোম্পানির সচল মানুষ যাঁদের অভিযোগ দেখার চাবি আছে */
    private function workers(): Collection
    {
        return User::query()
            ->whereHas('companies', fn ($q) => $q->whereKey(CompanyContext::id()))
            ->where('is_active', true)
            ->orderBy('name')
            ->get()
            ->filter(fn (User $u) => $u->can('crm.ticket.view'))
            ->mapWithKeys(fn (User $u) => [(int) $u->id => $u->name]);
    }
}
