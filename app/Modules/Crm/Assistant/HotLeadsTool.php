<?php

declare(strict_types=1);

namespace App\Modules\Crm\Assistant;

use App\Core\Engines\Assistant\AssistantTool;
use App\Models\User;
use App\Modules\Crm\Models\LeadChanceRow;
use App\Modules\Sales\Models\Lead;
use App\Modules\Sales\Services\LeadService;

/**
 * ⭐ কোপাইলটের দরজা — "কোন লিড আগে ধরব?" — শেখা সম্ভাবনায় সাজানো খোলা লিড ([[LeadChance]])।
 * ⛔ লিড দেখার দেয়াল ([[LeadService::visibleTo()]]) — বিক্রয়কর্মী কেবল নিজের লিড পান; কেবল পড়া।
 * ⓘ শেখার ইতিহাস না থাকলে নিয়মের স্কোরে সাজায়, আর তা-ই বলে।
 */
final class HotLeadsTool implements AssistantTool
{
    public static function name(): string
    {
        return 'crm.hot_leads';
    }

    public static function permission(): string
    {
        return 'sales.lead.view';
    }

    public static function describe(): array
    {
        return [
            'description' => ['bn' => 'কেনার সম্ভাবনা সবচেয়ে বেশি এমন খোলা লিড — আগে কাকে ধরব', 'en' => 'Open leads most likely to buy — whom to call first'],
            'parameters' => [],
            'keywords' => ['লিড', 'গরম লিড', 'কাকে ফোন', 'সম্ভাবনা', 'lead', 'hot lead', 'kake phone', 'best leads', 'likely to buy', 'who to call'],
        ];
    }

    public function run(User $user, array $args): array
    {
        $open = app(LeadService::class)->visibleTo($user)->whereIn('status', [Lead::NEW, Lead::CONTACTED, Lead::QUALIFIED]);
        $chances = LeadChanceRow::query()->whereIn('lead_id', (clone $open)->select('id'))->orderByDesc('chance')->limit(10)->pluck('chance', 'lead_id');
        $learned = $chances->isNotEmpty();
        $leads = $learned
            ? (clone $open)->whereIn('id', $chances->keys())->get()->sortByDesc(fn (Lead $l) => $chances[$l->id] ?? 0)->values()
            : (clone $open)->orderByDesc('score')->orderByDesc('id')->limit(10)->get();

        return [
            'rows' => $leads->map(fn (Lead $l) => [
                'lead' => $l->document_no.' · '.$l->name,
                'chance' => $learned ? ($chances[$l->id] ?? 0).'%' : (string) __('crm::assistant.score', ['n' => (int) $l->score]),
            ])->all(),
            'columns' => ['lead', 'chance'],
            'summary' => (string) __($learned ? 'crm::assistant.hot_learned' : 'crm::assistant.hot_by_score', ['n' => $leads->count()]),
            'sources' => [['label' => (string) __('crm::assistant.leads'), 'href' => route('sales.lead.index')]],
        ];
    }
}
