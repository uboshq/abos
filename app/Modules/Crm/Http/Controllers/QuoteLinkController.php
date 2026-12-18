<?php

declare(strict_types=1);

namespace App\Modules\Crm\Http\Controllers;

use App\Core\Contracts\CustomerMailbox;
use App\Core\Services\SmsOutboxService;
use App\Core\Support\CompanyContext;
use App\Http\Controllers\Controller;
use App\Models\Company;
use App\Modules\Crm\Models\QuoteLink;
use App\Modules\Crm\Services\QuoteLinks;
use App\Core\Contracts\CustomerQuotations;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use LogicException;

/**
 * CRM C7 — কোটেশনের পাতায় CRM-এর অংশ থেকে: গ্রাহকের জন্য উত্তরের লিংক বানানো (SMS, মেইল বা কেবল কপি) আর ফেরানো।
 *
 * ⛔ চাবি crm.quote.share; কোটেশন খোঁজা মডেলের শাখার দেয়াল দিয়ে — অন্য শাখার কোটেশন ৪০৪।
 * ⓘ পাঠানো ABOS-এর এক পথেই: SMS সারি ([[SmsOutboxService]]), মেইল নিজের মেইলবক্স থেকে ([[CustomerMailbox]])।
 *   পাঠানো না গেলে লিংক তবুও বানানো, আর পর্দায় একবার দেখানো — কপি করে নিজে পাঠানো যায়।
 */
final class QuoteLinkController extends Controller implements HasMiddleware
{
    public const ROADS = ['copy', 'sms', 'email'];

    public function __construct(
        private readonly QuoteLinks $links,
        private readonly SmsOutboxService $sms,
        private readonly CustomerMailbox $mailbox,
    ) {}

    public static function middleware(): array
    {
        return [new Middleware('can:crm.quote.share')];
    }

    public function store(Request $request, int $quotation): RedirectResponse
    {
        $record = app(CustomerQuotations::class)->find($quotation, ['customer']) ?? abort(404);
        $data = $request->validate(['road' => ['required', Rule::in(self::ROADS)]]);
        $road = $data['road'];
        $to = match ($road) {
            'sms' => $record->customer?->phone,
            'email' => $record->customer?->email,
            default => null,
        };
        if ($road !== 'copy' && blank($to)) {
            throw ValidationException::withMessages(['road' => __('crm::quote.no_address_'.$road)]);
        }
        if ($road === 'sms' && ! $this->sms->hasPhone()) {
            throw ValidationException::withMessages(['road' => __('crm::quote.no_sms_phone')]);
        }
        if ($road === 'email' && ! $this->mailbox->canSend($request->user())) {
            throw ValidationException::withMessages(['road' => __('crm::quote.no_mailbox')]);
        }

        try {
            $token = $this->links->make($record, (int) $request->user()->id, $road, $to);
        } catch (LogicException $e) {
            throw ValidationException::withMessages(['road' => __('crm::quote.not_open')]);
        }
        $url = route('crm.quote.public', $token);
        $company = Company::query()->find(CompanyContext::id())?->name() ?? '';
        $text = __('crm::quote.message', ['company' => $company, 'no' => $record->document_no, 'url' => $url]);

        if ($road === 'sms') {
            $this->sms->queue((string) $to, $text, 'crm_quote_link', (int) $record->id);
        } elseif ($road === 'email') {
            $this->mailbox->send($request->user(), (string) $to, __('crm::quote.mail_subject', ['no' => $record->document_no, 'company' => $company]), $text);
        }

        return back()->with('saved', __('crm::quote.made_'.$road))->with('quote_link', $url);
    }

    public function revoke(Request $request, int $quotation): RedirectResponse
    {
        $record = app(CustomerQuotations::class)->find($quotation) ?? abort(404);
        QuoteLink::query()->where('quotation_id', $record->id)->whereNull('revoked_at')->whereNull('answered_at')
            ->update(['revoked_at' => now()]);

        return back()->with('saved', __('crm::quote.revoked'));
    }
}
