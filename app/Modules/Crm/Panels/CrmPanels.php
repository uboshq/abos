<?php

declare(strict_types=1);

namespace App\Modules\Crm\Panels;

use App\Core\Contracts\ContributesPanels;
use App\Modules\Customer\Models\Customer;
use App\Modules\Sales\Models\Lead;
use App\Modules\Sales\Models\Opportunity;
use App\Modules\Sales\Models\SalesQuotation;
use Illuminate\Database\Eloquent\Model;

/**
 * অন্যের পাতায় CRM-এর অংশ: লিডের পাতায় স্কোর আর একই লিড; কোটেশনের পাতায় অনলাইন উত্তরের লিংক ([[PanelRegistry]] — বিক্রির পাতা CRM-এর নাম জানে না)।
 */
final class CrmPanels implements ContributesPanels
{
    public static function panelsFor(string $entity, Model $record): array
    {
        if ($entity === 'sales_lead' && $record instanceof Lead) {
            return [view('crm::lead.panel', ['lead' => $record])];
        }
        /* ⭐ C7 — পোর্টালের প্রথম পাতায় নিজের অভিযোগের লিংক */
        if ($entity === 'portal_home' && $record instanceof Customer) {
            return [view('crm::portal.home-card')];
        }
        /* ⭐ গ্রাহকের পাতায় ৩৬০° টাইমলাইন — বিল, আদায়, বার্তা, মেইল, অভিযোগ… নতুন আগে ([[CustomerTimeline]]) */
        if ($entity === 'customer' && $record instanceof Customer && (auth()->user()?->can('crm.timeline.view') ?? false)) {
            return [view('crm::timeline.panel', ['entries' => app(\App\Modules\Crm\Services\CustomerTimeline::class)->for($record, null, null, 50)])];
        }
        /* ⭐ দ্বিতীয় ফাঁক ১ — সুযোগের পাতায় ধাপের ইতিহাস: কোথা থেকে কোথায়, কে, আগের ধাপে কত দিন ([[StageGates]]) */
        if ($entity === 'sales_opportunity' && $record instanceof Opportunity) {
            return [view('crm::deal_stage.panel', [
                'moves' => app(\App\Modules\Crm\Services\StageGates::class)->historyOf((int) $record->id),
                'stuck' => app(\App\Modules\Crm\Services\DealAlerts::class)->stateOf($record),
            ])];
        }
        /* ⭐ C7 — কোটেশনের পাতায় গ্রাহকের অনলাইন উত্তরের লিংক */
        if ($entity === 'sales_quotation' && $record instanceof SalesQuotation) {
            return [view('crm::quote.panel', ['quotation' => $record])];
        }

        return [];
    }
}
