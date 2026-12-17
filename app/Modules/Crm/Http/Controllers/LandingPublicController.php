<?php

declare(strict_types=1);

namespace App\Modules\Crm\Http\Controllers;

use App\Core\Support\CompanyContext;
use App\Http\Controllers\Controller;
use App\Models\Company;
use App\Modules\Crm\Models\LandingPage;
use App\Modules\Crm\Models\WebForm;
use App\Modules\Crm\Services\LandingPages;
use App\Modules\Crm\Services\WebForms;
use App\Modules\Crm\Support\ModulesOn;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use LogicException;

/**
 * ল্যান্ডিং পেজ — বাইরের মানুষের দিক: পাতা আর ফর্ম; জমা ওয়েব-ফর্মের একই দরজায় ([[WebForms::submit()]])।
 *
 * ⛔ লগইন নেই — ঠিকানার slug-ই চাবি (নামের পরে ছয় এলোমেলো অক্ষর); বন্ধ পাতা, বন্ধ ফর্ম বা CRM বন্ধে ৪০৪।
 * ⓘ বাইরে কখনো বলা হয় না জমাটা স্প্যাম ধরা পড়ল কি না — সবাই একই ধন্যবাদ পায় (কেবল নাম/যোগাযোগ না দিলে ফেরত)।
 * ⓘ utm_* ঠিকানা থেকে ফর্মের লুকানো ঘরে, জমায় খাতায় — কোন বিজ্ঞাপন বা লিংক থেকে লিড এল।
 */
final class LandingPublicController extends Controller
{
    private const UTM = ['utm_source', 'utm_medium', 'utm_campaign', 'utm_term', 'utm_content'];

    public function __construct(
        private readonly LandingPages $pages,
        private readonly WebForms $forms,
        private readonly ModulesOn $modules,
    ) {}

    public function show(Request $request, string $slug): View
    {
        [$page, $form] = $this->page($slug);
        if (! $request->session()->has('saved')) {
            $this->pages->seen($page);
        }

        return view('crm::landing.public', [
            'page' => $page,
            'form' => $form,
            'company' => Company::query()->find($page->company_id),
            'utm' => array_filter(array_map(fn ($v) => is_string($v) ? mb_substr($v, 0, 100) : null, $request->only(self::UTM))),
        ]);
    }

    public function submit(Request $request, string $slug): RedirectResponse
    {
        [$page, $form] = $this->page($slug);
        $request->validate([
            'name' => ['nullable', 'string', 'max:150'],
            'phone' => ['nullable', 'string', 'max:20'],
            'email' => ['nullable', 'string', 'max:190'],
            'company' => ['nullable', 'string', 'max:150'],
            'message' => ['nullable', 'string', 'max:1000'],
        ]);
        try {
            $entry = $this->forms->submit((string) $form->token, $request->only(['name', 'phone', 'email', 'company', 'message', 'consent', 'website']),
                $request->ip(), null, (int) $page->id, $request->only(self::UTM));
        } catch (LogicException) {
            abort(404);
        }
        if ($entry->status === 'invalid') {
            throw ValidationException::withMessages(['name' => __('crm::landing.need_contact')]);
        }

        return redirect()->route('crm.landing.public', $slug)->with('saved', $form->thank_you ?: __('crm::landing.thanks'));
    }

    /** @return array{0: LandingPage, 1: WebForm} */
    private function page(string $slug): array
    {
        $page = LandingPage::query()->withoutGlobalScopes()->where('slug', $slug)->first();
        abort_if($page === null || ! $page->is_active, 404);
        CompanyContext::set((int) $page->company_id, (int) $page->branch_id);
        abort_unless($this->modules->guestDoorOpen(), 404);
        $form = WebForm::query()->withoutGlobalScopes()->whereKey($page->web_form_id)->first();
        abort_if($form === null || ! $form->is_active, 404);

        return [$page, $form];
    }
}
