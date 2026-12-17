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
        /* ⭐ দ্বিতীয় ফাঁক ৪ — লিড, গ্রাহক আর সুযোগের পাতায় "মেইল লিখুন" আর পাঠানো মেইলের খোলা/ক্লিক */
        $mail = self::mailPanel($entity, $record);
        $docs = self::docPanel($entity, $record);

        return array_merge(self::own($entity, $record), array_values(array_filter([$mail, $docs])));
    }

    /** ⭐ দ্বিতীয় ফাঁক ৭ — রেকর্ড থেকে PDF ভাগ আর কে কতক্ষণ দেখল ([[DocViews]]) */
    private static function docPanel(string $entity, Model $record): ?\Illuminate\Contracts\View\View
    {
        $type = ['sales_lead' => 'lead', 'customer' => 'customer', 'sales_opportunity' => 'opportunity'][$entity] ?? null;
        if ($type === null || ! (auth()->user()?->can('crm.doc.share') ?? false)) {
            return null;
        }
        $column = ['lead' => 'lead_id', 'customer' => 'customer_id', 'opportunity' => 'opportunity_id'][$type];

        return view('crm::doc.panel', [
            'type' => $type,
            'id' => (int) $record->getKey(),
            'docs' => \App\Modules\Crm\Models\SharedDoc::query()->where('company_id', \App\Core\Support\CompanyContext::id())
                ->where($column, $record->getKey())->with('sender')
                ->withCount('views')->withSum('views', 'seconds')->withMax('views', 'viewed_at')
                ->latest('id')->limit(20)->get(),
        ]);
    }

    private static function mailPanel(string $entity, Model $record): ?\Illuminate\Contracts\View\View
    {
        $type = ['sales_lead' => 'lead', 'customer' => 'customer', 'sales_opportunity' => 'opportunity'][$entity] ?? null;
        if ($type === null || ! (auth()->user()?->can('crm.email.send') ?? false)) {
            return null;
        }
        $column = ['lead' => 'lead_id', 'customer' => 'customer_id', 'opportunity' => 'opportunity_id'][$type];

        return view('crm::email.panel', [
            'type' => $type,
            'id' => (int) $record->getKey(),
            'emails' => \App\Modules\Crm\Models\TrackedEmail::query()->where('company_id', \App\Core\Support\CompanyContext::id())
                ->where($column, $record->getKey())->with('sender')->latest('sent_at')->limit(10)->get(),
        ]);
    }

    /** @return list<\Illuminate\Contracts\View\View> */
    private static function own(string $entity, Model $record): array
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
            $panels = [view('crm::deal_stage.panel', [
                'moves' => app(\App\Modules\Crm\Services\StageGates::class)->historyOf((int) $record->id),
                'stuck' => app(\App\Modules\Crm\Services\DealAlerts::class)->stateOf($record),
            ])];
            /* ⭐ দ্বিতীয় ফাঁক ৫ — এই ধাপের প্লেবুক: পরামর্শ, প্রশ্ন, কতটা উত্তর হল ([[Playbooks]]) */
            if (auth()->user()?->can('crm.playbook.use') ?? false) {
                $books = app(\App\Modules\Crm\Services\Playbooks::class)->forDeal($record);
                if ($books->isNotEmpty()) {
                    $panels[] = view('crm::playbook.panel', ['deal' => $record, 'books' => $books]);
                }
            }

            return $panels;
        }
        /* ⭐ C7 — কোটেশনের পাতায় গ্রাহকের অনলাইন উত্তরের লিংক */
        if ($entity === 'sales_quotation' && $record instanceof SalesQuotation) {
            return [view('crm::quote.panel', ['quotation' => $record, 'seen' => app(\App\Modules\Crm\Services\DocViews::class)->forQuotation((int) $record->id)])];
        }

        return [];
    }
}
