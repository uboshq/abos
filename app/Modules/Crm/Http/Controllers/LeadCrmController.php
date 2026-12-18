<?php

declare(strict_types=1);

namespace App\Modules\Crm\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Crm\Services\LeadDuplicates;
use App\Modules\Sales\Services\LeadService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

/**
 * লিডের পাতায় CRM-এর কাজ: একই লিড "আলাদা" বলে রাখা, আর দুই লিড এক করা ([[LeadDuplicates]])।
 *
 * ⛔ দুই লিডই খোঁজা হয় [[LeadService::find()]] দিয়ে — বিক্রয়কর্মীর দেয়াল (নিজের লিড) খাটে; না দেখা লিড ৪০৪।
 * ⛔ এক করা মানে একটা লিড বন্ধ হয় — তাই কেবল sales.lead.manage; "আলাদা" বলা নিজের লিডে sales.lead.view-এ।
 */
class LeadCrmController extends Controller implements HasMiddleware
{
    public function __construct(
        private readonly LeadService $leads,
        private readonly LeadDuplicates $duplicates,
    ) {}

    public static function middleware(): array
    {
        return [
            new Middleware('can:sales.lead.view'),
            new Middleware('can:sales.lead.manage', only: ['merge']),
        ];
    }

    public function dismiss(Request $request, int $lead, int $other): RedirectResponse
    {
        $user = $request->user();
        $this->guard(fn () => $this->duplicates->dismiss($this->leads->find($lead, $user), $this->leads->find($other, $user), (int) $user->id));

        return back()->with('saved', __('crm::lead.dismissed'));
    }

    public function merge(Request $request, int $lead, int $other): RedirectResponse
    {
        $user = $request->user();
        $keep = $this->leads->find($lead, $user);
        $this->guard(fn () => $this->duplicates->merge($keep, $this->leads->find($other, $user), $user));

        return redirect()->route('sales.lead.show', $keep->id)->with('saved', __('crm::lead.merged'));
    }

    private function guard(callable $work): mixed
    {
        try {
            return $work();
        } catch (InvalidArgumentException $e) {
            throw ValidationException::withMessages(['merge' => $e->getMessage()]);
        }
    }
}
