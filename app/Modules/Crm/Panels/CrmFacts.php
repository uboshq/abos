<?php

declare(strict_types=1);

namespace App\Modules\Crm\Panels;

use App\Core\Contracts\ContributesFacts;
use App\Core\Panels\Fact;
use App\Core\Support\DateFormat;
use App\Modules\Crm\Models\Ticket;
use App\Modules\Crm\Services\ServiceContracts;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Route;

/**
 * গ্রাহকের পাতায় CRM-এর দুই তথ্য: চালু সেবা-চুক্তি (খাতা Service-এর, [[ServiceContracts]]) আর খোলা অভিযোগ।
 *
 * ⓘ গ্রাহক মডিউলের ফাইলে হাত না দিয়ে — পাতার তথ্যের সারি মডিউলেরা নিজেরাই যোগ করে ([[FactRegistry]])।
 * ⛔ Service বন্ধ থাকলে চুক্তির সারি নেই (খালি মান আঁকা হয় না); অভিযোগের চাবি না থাকলে অভিযোগের সারি নেই।
 */
final class CrmFacts implements ContributesFacts
{
    public static function factsFor(string $entity, int $id): array
    {
        if ($entity !== 'customer') {
            return [];
        }
        $facts = [];

        $contract = app(ServiceContracts::class)->coverFor($id, CarbonImmutable::today());
        if ($contract !== null) {
            $facts[] = new Fact(
                label: 'crm::desk.service_contract',
                value: $contract['document_no'].' · '.__('crm::desk.until', ['date' => DateFormat::format($contract['ends_on'])]),
                url: Route::has('service.contract.show') && auth()->user()?->can('service.job.view')
                    ? route('service.contract.show', $contract['id']) : null,
                sort: 40,
            );
            if (auth()->user()?->can('crm.contract.manage')) {
                $facts[] = new Fact(
                    label: 'crm::desk.terms',
                    value: __('crm::desk.terms_open'),
                    url: route('crm.contract.terms', $contract['id']),
                    sort: 42,
                );
            }
        }

        if (auth()->user()?->can('crm.ticket.view')) {
            $open = Ticket::query()->where('customer_id', $id)->whereIn('status', ['open', 'in_progress'])->count();
            $facts[] = new Fact(
                label: 'crm::desk.open_tickets',
                value: $open > 0 ? (string) $open : null,
                url: route('crm.ticket.index', ['customer' => $id]),
                sort: 41,
            );
        }

        /* ⭐ C4 — এই গ্রাহকের খোলা কথোপকথন, ইনবক্সে তাঁর নামে ছাঁকা */
        if (auth()->user()?->can('crm.inbox.view')) {
            $talking = \App\Modules\Crm\Models\Conversation::query()->where('customer_id', $id)->whereIn('status', ['open', 'pending'])->count();
            $facts[] = new Fact(
                label: 'crm::inbox.open_conversations',
                value: $talking > 0 ? (string) $talking : null,
                url: route('crm.inbox.index', ['customer' => $id]),
                sort: 42,
            );
        }

        return $facts;
    }
}
