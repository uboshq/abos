<?php

declare(strict_types=1);

namespace App\Modules\Crm\Assistant;

use App\Core\Engines\Assistant\AssistantTool;
use App\Core\Support\CompanyContext;
use App\Models\User;
use App\Modules\Crm\Models\Survey;
use Carbon\CarbonImmutable;

/**
 * ⭐ কোপাইলটের দরজা — "গ্রাহক কতটা খুশি?" — এ মাসের NPS আর CSAT, দেখার শাখার।
 * ⓘ একই হিসাব [[Surveys::nps()]]/[[Surveys::csat()]]-এর মতো (NPS = ৯–১০ শতাংশ − ০–৬ শতাংশ; CSAT = ৪–৫), শুধু শাখা ধরে।
 */
final class SatisfactionTool implements AssistantTool
{
    public static function name(): string
    {
        return 'crm.satisfaction';
    }

    public static function permission(): string
    {
        return 'crm.survey.view';
    }

    public static function describe(): array
    {
        return [
            'description' => ['bn' => 'এ মাসে গ্রাহক কতটা খুশি — NPS আর CSAT', 'en' => 'How happy customers are this month — NPS and CSAT'],
            'parameters' => [],
            'keywords' => ['খুশি', 'সন্তুষ্টি', 'জরিপ', 'nps', 'csat', 'khushi', 'satisfaction', 'survey', 'happy'],
        ];
    }

    public function run(User $user, array $args): array
    {
        $from = CarbonImmutable::now()->startOfMonth();
        $answered = fn (string $kind) => Survey::query()->where('kind', $kind)->whereNotNull('answered_at')->where('answered_at', '>=', $from)
            ->when(CompanyContext::branchId() !== null, fn ($q) => $q->where('branch_id', CompanyContext::branchId()))->pluck('score');

        $nps = $answered('nps');
        $csat = $answered('csat');
        $npsValue = $nps->isEmpty() ? null : (int) round(100 * ($nps->filter(fn ($s) => $s >= 9)->count() - $nps->filter(fn ($s) => $s <= 6)->count()) / $nps->count());
        $csatValue = $csat->isEmpty() ? null : (int) round(100 * $csat->filter(fn ($s) => $s >= 4)->count() / $csat->count());

        return [
            'rows' => [
                ['what' => 'NPS', 'value' => $npsValue === null ? '-' : (string) $npsValue, 'answers' => (string) $nps->count()],
                ['what' => 'CSAT', 'value' => $csatValue === null ? '-' : $csatValue.'%', 'answers' => (string) $csat->count()],
            ],
            'columns' => ['what', 'value', 'answers'],
            'summary' => (string) __('crm::assistant.satisfaction', ['nps' => $npsValue ?? '-', 'csat' => $csatValue === null ? '-' : $csatValue.'%',
                'n' => $nps->count() + $csat->count()]),
            'sources' => [['label' => (string) __('crm::survey.title'), 'href' => route('crm.survey.index')]],
        ];
    }
}
