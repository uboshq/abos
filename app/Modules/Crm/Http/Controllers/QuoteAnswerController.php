<?php

declare(strict_types=1);

namespace App\Modules\Crm\Http\Controllers;

use App\Core\Contracts\CustomerQuotations;
use App\Core\Support\CompanyContext;
use App\Core\Support\PhoneInput;
use App\Http\Controllers\Controller;
use App\Models\Company;
use App\Modules\Crm\Models\QuoteLink;
use App\Modules\Crm\Services\DocViews;
use App\Modules\Crm\Services\QuoteLinks;
use App\Modules\Crm\Support\ModulesOn;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use InvalidArgumentException;
use LogicException;

/**
 * CRM C7 — গ্রাহকের পাতা: লিংক খুলে কোটেশন দেখা, নাম লিখে "রাজি" বা কারণসহ "না" ([[QuoteLinks]])।
 *
 * ⛔ লগইন নেই — লিংকের টোকেনই চাবি; না মিললে, মেয়াদ গেলে বা CRM বন্ধ থাকলে ৪০৪ (কোনটা কেন, বলা হয় না)।
 * ⓘ রুট-গোষ্ঠী `picks_its_company` — কোম্পানি লিংক থেকে, তারপর সুইচ এখানেই ([[RefuseSwitchedOffScreens::PICKS_ITS_COMPANY]])।
 * ⓘ দেখানো হয় কেবল কাগজটা: নম্বর, তারিখ, মেয়াদ, পণ্য-পরিমাণ-দর-টাকা, মোট — ভেতরের টীকা, খরচ, লাভ নয়।
 */
final class QuoteAnswerController extends Controller
{
    public function __construct(
        private readonly QuoteLinks $links,
        private readonly ModulesOn $modules,
    ) {}

    public function show(string $token): View
    {
        $link = $this->link($token);
        abort_if($link->revoked_at !== null, 404);
        $this->links->opened($link);
        $quotations = app(CustomerQuotations::class);
        $quotation = $quotations->findForGuest((int) $link->quotation_id, ['lines.product', 'customer']) ?? abort(404);
        // ⭐ দ্বিতীয় ফাঁক ৭ — প্রতিটি খোলা খাতায়, পাঠানো মানুষের ঘণ্টায় খবর ([[DocViews]])
        $view = app(DocViews::class)->viewed($link, request()->ip(), request()->userAgent());

        return view('crm::quote.public', [
            'view' => $view,
            'token' => $token,
            'link' => $link,
            'quotation' => $quotation,
            'company' => Company::query()->find($link->company_id),
            'live' => $link->isLive() && $quotations->isOpen($quotation) && ! $quotations->isExpired($quotation),
        ]);
    }

    /** ⭐ দ্বিতীয় ফাঁক ৭ — পাতা খোলা থাকার সময় */
    public function beat(Request $request, string $token): JsonResponse
    {
        $link = $this->link($token);
        abort_if($link->revoked_at !== null, 404);

        return response()->json(['ok' => app(DocViews::class)->beat($link, PhoneInput::posted($request, 'view'))]);
    }

    public function answer(Request $request, string $token): RedirectResponse
    {
        $link = $this->link($token);
        $data = $request->validate([
            'answer' => ['required', 'in:accept,reject'],
            'name' => ['required', 'string', 'max:120'],
            'note' => ['nullable', 'string', 'max:1000', 'required_if:answer,reject'],
            'agree' => ['accepted_if:answer,accept'],
        ]);

        try {
            $this->links->answer($link, $data['answer'], $data['name'], $data['note'] ?? null, (string) $request->ip());
        } catch (InvalidArgumentException|LogicException $e) {
            throw ValidationException::withMessages(['answer' => __('crm::quote.cannot_answer')]);
        } catch (ValidationException) {
            /* ⓘ বিক্রির নিজের পাহারা (মেয়াদ গেছে, কোটেশন আর খোলা নেই) — গ্রাহককে একটাই সহজ কথা */
            throw ValidationException::withMessages(['answer' => __('crm::quote.cannot_answer')]);
        }

        return redirect()->route('crm.quote.public', $token)
            ->with('saved', $data['answer'] === 'accept' ? __('crm::quote.thanks_yes') : __('crm::quote.thanks_no'));
    }

    /** লিংক আর তার কোম্পানির প্রসঙ্গ — CRM বন্ধ থাকলে ৪০৪ */
    private function link(string $token): QuoteLink
    {
        $link = $this->links->find($token);
        abort_if($link === null, 404);
        CompanyContext::set((int) $link->company_id, $link->branch_id === null ? null : (int) $link->branch_id);
        abort_unless($this->modules->guestDoorOpen(), 404);

        return $link;
    }
}
