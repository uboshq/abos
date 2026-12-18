<?php

declare(strict_types=1);

namespace App\Modules\Crm\Http\Middleware;

use App\Core\Support\CompanyContext;
use App\Modules\Crm\Support\ModulesOn;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * ⭐ গ্রাহক-পোর্টালের অভিযোগ-ডেস্কের দরজা (১৯ ডিসেম্বর ২০২৬, CO-র কাজ "খ-৩": crm.portal ৮ সারি → ১ দরজা)।
 *
 * ⓘ `auth:portal` আর [[EnsurePortalStillOpen]]-এর পরে বসে: পোর্টালের গ্রাহক না থাকলে ৪০৩; থাকলে প্রসঙ্গ তাঁর কোম্পানি আর
 *   শাখার, তারপর CRM-এর অতিথির দরজা ([[ModulesOn::guestDoorOpen()]] — কোম্পানি/শাখা চালু, CRM সুইচে চালু) বন্ধ হলে ৪০৪।
 * ⓘ প্রতিটা সারি নিজের গ্রাহক-id ধরে ছাঁকা — সেটা নিয়ন্ত্রকে ([[PortalSupportController]]), অন্যেরটায় ৪০৪ (দুই স্তর)।
 */
final class OpensTheSupportDeskForItsCustomer
{
    public function __construct(private readonly ModulesOn $modules) {}

    public function handle(Request $request, Closure $next): Response
    {
        $customer = Auth::guard('portal')->user();
        abort_if($customer === null, 403);

        CompanyContext::set((int) $customer->company_id, $customer->branch_id === null ? null : (int) $customer->branch_id);
        abort_unless($this->modules->guestDoorOpen(), 404);

        return $next($request);
    }
}
