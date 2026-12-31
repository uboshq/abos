<?php

declare(strict_types=1);

namespace App\Modules\Beauty\Http\Controllers;

use App\Core\Engines\Consent\ConsentEngine;
use App\Core\ListFilter\ListSort;
use App\Core\ListFilter\Panel;
use App\Core\ListFilter\Standard;
use App\Core\Services\MenuBuilder;
use App\Core\Support\CompanyContext;
use App\Core\Support\OneBranchPage;
use App\Core\Support\PerPage;
use App\Core\Support\PhoneInput;
use App\Core\Support\ViewedBranch;
use App\Http\Controllers\Controller;
use App\Modules\Beauty\Consent\ConsentErrors;
use App\Modules\Beauty\Models\Consent;
use App\Modules\Beauty\Models\ConsentForm;
use App\Modules\Beauty\Support\Lists\ConsentListFilters;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * ⭐ সম্মতি ফর্ম — ছাঁচ, পাঠানো, আর সই-করা সম্মতি দেখা (বিউটি B0, নমুনা ট্যাব ৮; নিয়ম সব [[ConsentEngine]]-এ)।
 * ⛔ উত্তর ও সই দেখা কেবল `beauty.consent.view_sensitive`-এ, আর প্রতিটা দেখা অডিটে ("viewed")।
 */
final class ConsentController extends Controller
{
    public function __construct(private readonly ConsentEngine $desk, private readonly MenuBuilder $menu) {}

    public function index(Request $request): View
    {
        $editing = $request->filled('edit') ? ConsentForm::query()->find((int) $request->query('edit')) : null;
        // ⭐ পুরো মান-বার (মালিকের আদেশ, 19 ডিসেম্বর 2026) — আগে শেষ 50টা <ul>-এ; এখন ছাঁকনি, খোঁজা, পাতা ([[ConsentListFilters]]).
        //   ⓘ ফর্ম সম্পাদনার চাবি এখন `?edit=` — `form` নামটা ছাঁকনির (কোন ফর্মের সম্মতি)
        $q = trim(PhoneInput::text($request, 'q', ''));
        $list = Consent::query()->with('form')
            ->when($q !== '', fn ($w) => $w->where(fn ($x) => $x->where('signer_name', 'like', '%'.str_replace(['%', '_'], ['\\%', '\\_'], $q).'%')->orWhere('phone', 'like', '%'.str_replace(['%', '_'], ['\\%', '\\_'], $q).'%')))
            ->tap(fn ($w) => ListSort::apply($w, $request, ConsentListFilters::SORTS));
        $filters = ConsentListFilters::set();
        $whole = clone $list;
        $filters = $filters->plus(Standard::facets(clone $whole, by: 'created_by'));
        $filters->apply($list, $request);

        return view('beauty::foh.consent.index', [
            'menu' => $this->menu->forUser($request->user()),
            'forms' => ConsentForm::query()->orderByDesc('is_active')->orderBy('name')->get(),
            'editing' => $editing,
            'consents' => $list->paginate(PerPage::of())->withQueryString(),
            'filters' => Panel::of($filters, fn () => clone $whole, $request),
            'q' => $q,
            'canManage' => (bool) $request->user()?->can('beauty.service.manage'),
            'canSee' => (bool) $request->user()?->can('beauty.consent.view_sensitive'),
        ]);
    }

    public function saveForm(Request $request): RedirectResponse
    {
        abort_unless($request->user()?->can('beauty.service.manage') ?? false, 403);
        $data = $request->validate([
            'form_id' => ['nullable', 'integer'],
            'name' => ['required', 'string', 'max:120'],
            'questions' => ['required', 'string', 'max:4000'],
            'photo_question' => ['nullable', 'boolean'],
            'is_active' => ['nullable', 'boolean'],
        ]);
        $form = isset($data['form_id']) ? (int) ConsentForm::query()->findOrFail((int) $data['form_id'])->id : null;
        ConsentErrors::wrap(fn () => $this->desk->saveForm($form, $data['name'], $data['questions'], (bool) ($data['photo_question'] ?? false),
            (bool) ($data['is_active'] ?? true), $request->user()?->id));

        return redirect()->route('beauty.consent.index')->with('status', __('beauty::foh.consent.saved'));
    }

    public function send(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'form_id' => ['required', 'integer', Rule::exists('bw_consent_forms', 'id')->where('company_id', CompanyContext::id())],
            'signer_name' => ['nullable', 'string', 'max:80'],
            'phone' => ['nullable', 'string', 'max:20'],
            'queue_ticket_id' => ['nullable', 'integer', Rule::exists('bw_queue_tickets', 'id')->where('company_id', CompanyContext::id())],
            'appointment_id' => ['nullable', 'integer', Rule::exists('bw_appointments', 'id')->where('company_id', CompanyContext::id())],
        ]);
        $branch = ViewedBranch::one() ?? CompanyContext::branchId();
        // ⓘ "সব শাখা"-তে কারণসহ পাতা, শুধু ৪০৪ নয় ([[\App\Core\Support\OneBranchPage]]; ডেমো হাঁটা, ২৩ ডিসেম্বর ২০২৬)
        if ($branch === null) {
            OneBranchPage::branch();
        }
        $id = ConsentErrors::wrap(fn () => $this->desk->open((int) $data['form_id'], [
            'branch_id' => (int) $branch, 'signer_name' => $data['signer_name'] ?? null, 'phone' => $data['phone'] ?? null,
            'ticket_id' => $data['queue_ticket_id'] ?? null, 'booking_id' => $data['appointment_id'] ?? null, 'created_by' => $request->user()?->id,
        ]));

        // ⓘ দোকানের ট্যাবে খুলতে লিংকটা পাতায় দেখায় — গ্রাহকের ফোন না থাকলেও চলে; খোলা চাবি কেবল এই একবারের flash-এ
        return back()->with('status', __('beauty::foh.consent.opened'))->with('consent_link', $this->desk->link($id));
    }

    public function show(Request $request, Consent $consent): View
    {
        abort_unless($request->user()?->can('beauty.consent.view_sensitive') ?? false, 403);
        $this->desk->viewSensitive((int) $consent->id, $request->user()?->id);

        return view('beauty::foh.consent.show', ['menu' => $this->menu->forUser($request->user()), 'consent' => $consent->load('form')]);
    }
}
