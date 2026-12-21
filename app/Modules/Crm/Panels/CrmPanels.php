<?php

declare(strict_types=1);

namespace App\Modules\Crm\Panels;

use App\Core\Contracts\ContributesPanels;
use App\Modules\Customer\Models\Customer;
use App\Modules\Sales\Models\Lead;
use App\Modules\Sales\Models\Opportunity;
use Illuminate\Database\Eloquent\Model;

/**
 * অন্যের পাতায় CRM-এর অংশ: লিডের পাতায় স্কোর আর একই লিড; কোটেশনের পাতায় অনলাইন উত্তরের লিংক ([[PanelRegistry]] — বিক্রির পাতা CRM-এর নাম জানে না)।
 */
final class CrmPanels implements ContributesPanels
{
    public static function panelsFor(string $entity, Model $record): array
    {
        // ⛔ CRM-এর পাতাগুলো কেবল কর্মীর — গ্রাহকের পোর্টালে লগইন করা মানুষটি Customer, User নয়; তাঁর `can()` নেই, পোর্টালের হোম 500 দিত
        //   (Mac dl1, ২০ ডিসেম্বর ২০২৬: ThePortalHomeReadEveryBillAsZeroTest)
        //   ⓘ একটাই ব্যতিক্রম — পোর্টালের প্রথম পাতার "আমার অভিযোগ" লিংক ঠিক ওই গ্রাহকের জন্যই; ছাঁকনির আগেই (Mac rt21v2:
        //   ACustomerWritesAComplaintFromThePortalTest — ছাঁকনি লিংকটাও মুছে দিচ্ছিল)
        if ($entity === 'portal_home' && $record instanceof Customer) {
            return (int) auth('portal')->id() === (int) $record->getKey() ? [view('crm::portal.home-card')] : [];
        }
        if (! auth()->user() instanceof \App\Models\User) {
            return [];
        }

        /* ⭐ দ্বিতীয় ফাঁক ৪ — লিড, গ্রাহক আর সুযোগের পাতায় "মেইল লিখুন" আর পাঠানো মেইলের খোলা/ক্লিক */
        $mail = self::mailPanel($entity, $record);
        $docs = self::docPanel($entity, $record);
        $team = self::teamPanel($entity, $record);
        $people = self::contactPanel($entity, $record);
        /* ⭐ তৃতীয় ফাঁক ১২ — গ্রাহকের এখনকার স্বাস্থ্য ([[CustomerHealth]]) */
        $health = $entity === 'customer' && $record instanceof Customer && (auth()->user()?->can('crm.health.view') ?? false)
            ? view('crm::health.panel', ['health' => app(\App\Modules\Crm\Services\CustomerHealth::class)->now($record)]) : null;

        return array_merge(self::own($entity, $record), array_values(array_filter([$health, $people, $mail, $docs, $team])));
    }

    /** ⭐ তৃতীয় ফাঁক ১১ — গ্রাহক বা লিডের মানুষেরা; সুযোগে তাঁদের ভূমিকা ([[Contacts]]) */
    private static function contactPanel(string $entity, Model $record): ?\Illuminate\Contracts\View\View
    {
        $user = auth()->user();
        if ($user === null || ! $user->can('crm.contact.view')) {
            return null;
        }
        $contacts = app(\App\Modules\Crm\Services\Contacts::class);
        $canManage = $user->can('crm.contact.manage');

        return match (true) {
            $entity === 'customer' && $record instanceof Customer => view('crm::contact.panel', [
                'type' => 'customer', 'id' => (int) $record->id, 'contacts' => $contacts->ofCustomer($record), 'canManage' => $canManage]),
            $entity === 'sales_lead' && $record instanceof Lead => view('crm::contact.panel', [
                'type' => 'lead', 'id' => (int) $record->id, 'contacts' => $contacts->ofLead($record), 'canManage' => $canManage]),
            $entity === 'sales_opportunity' && $record instanceof Opportunity => view('crm::contact.deal', [
                'deal' => $record, 'roles' => $contacts->rolesOf($record), 'people' => $contacts->forDeal($record),
                'canEdit' => $canManage && app(\App\Modules\Sales\Services\OpportunityService::class)->mayEdit($record, $user)]),
            default => null,
        };
    }

    /** ⭐ দ্বিতীয় ফাঁক ১০ — সুযোগের বা গ্রাহকের দল ([[Teams]]); দেখেন সবাই যাঁরা রেকর্ডটা দেখেন, সাজান কেবল অধিকারী */
    private static function teamPanel(string $entity, Model $record): ?\Illuminate\Contracts\View\View
    {
        $type = ['sales_opportunity' => 'opportunity', 'customer' => 'customer'][$entity] ?? null;
        $user = auth()->user();
        if ($type === null || $user === null) {
            return null;
        }
        $teams = app(\App\Modules\Crm\Services\Teams::class);
        $canArrange = $teams->mayArrange($user, $record instanceof Opportunity ? $record : null);
        $members = $teams->of($type === 'opportunity' ? 'opportunity_id' : 'customer_id', (int) $record->getKey());
        if ($members->isEmpty() && ! $canArrange) {
            return null;
        }

        return view('crm::team.panel', [
            'type' => $type,
            'id' => (int) $record->getKey(),
            'members' => $members,
            'canArrange' => $canArrange,
            'people' => $canArrange ? \App\Models\User::query()->where('is_active', true)
                ->whereHas('companies', fn ($q) => $q->whereKey(\App\Core\Support\CompanyContext::id()))
                ->orderBy('name')->pluck('name', 'id')->all() : [],
        ]);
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
        /* ⓘ C7-এর পোর্টাল-লিংক এখন panelsFor()-এর মাথায় — কর্মী-ছাঁকনির আগে */
        /* ⭐ গ্রাহকের পাতায় ৩৬০° টাইমলাইন — বিল, আদায়, বার্তা, মেইল, অভিযোগ… নতুন আগে ([[CustomerTimeline]]) */
        if ($entity === 'customer' && $record instanceof Customer && (auth()->user()?->can('crm.timeline.view') ?? false)) {
            return [view('crm::timeline.panel', ['entries' => app(\App\Modules\Crm\Services\CustomerTimeline::class)->for($record, null, null, 50),
                'customerId' => (int) $record->id])];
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
                    $panels[] = view('crm::playbook.panel', ['deal' => $record, 'books' => $books,
                        /* ⛔ দলের "read" ভূমিকায় উত্তরের বোতাম নেই (দ্বিতীয় ফাঁক ১০) */
                        'canAnswer' => app(\App\Modules\Sales\Services\OpportunityService::class)->mayEdit($record, auth()->user())]);
                }
            }

            return $panels;
        }
        /* ⭐ C7 — কোটেশনের পাতায় গ্রাহকের অনলাইন উত্তরের লিংক */
        if ($entity === 'sales_quotation' && $record instanceof \Illuminate\Database\Eloquent\Model) {
            return [view('crm::quote.panel', ['quotation' => $record, 'seen' => app(\App\Modules\Crm\Services\DocViews::class)->forQuotation((int) $record->id)])];
        }

        return [];
    }
}
