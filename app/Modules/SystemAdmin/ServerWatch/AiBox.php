<?php

declare(strict_types=1);

namespace App\Modules\SystemAdmin\ServerWatch;

use App\Core\Engines\Assistant\AssistantEngine;
use App\Core\Engines\Assistant\ModelClient;
use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Models\AssistantEvent;
use App\Models\Company;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * ⭐ "এআই — কী করছে" (sample, phase d): what Copilot did, from its own ledger (`assistant_events`) — nothing made up.
 *
 * ⛔ The platform admin sees counts, times and results only: **never a question's text and never a person's name** (owner,
 *   7 Dec 2026). A customer on its own server sees its own company only; the name and the text only for one who holds the
 *   Copilot audit key (`assistant.audit`), the same key the Copilot audit page asks.
 * ⓘ What ABOS cannot know is said so: the engine runs elsewhere (its loaded models and memory are that server's), and no
 *   call records a cost.
 */
final class AiBox
{
    /** The kinds that are Copilot's work — searches and page visits are not (they would drown the list). */
    public const WORK = [AssistantEvent::QUESTION, AssistantEvent::BLOCKED, AssistantEvent::DRAFT, AssistantEvent::SUGGESTION,
        AssistantEvent::WATCH, AssistantEvent::BRIEF];

    /** Which ledger kind each switchable part writes. */
    public const PART_KIND = ['ask' => AssistantEvent::QUESTION, 'watch' => AssistantEvent::WATCH, 'brief' => AssistantEvent::BRIEF,
        'suggest' => AssistantEvent::SUGGESTION, 'draft' => AssistantEvent::DRAFT];

    public const RECENT = 8;

    private const POINTS = 48;

    public function __construct(private readonly SettingsService $settings) {}

    /**
     * @return array<string, mixed>
     */
    public function for(?int $onlyCompany, int $hours, ?User $viewer): array
    {
        $companies = $onlyCompany === null ? Company::query()->orderBy('id')->pluck('id')->map(fn ($id) => (int) $id)->all() : [$onlyCompany];
        $showWho = $onlyCompany !== null && $viewer !== null && $viewer->can('assistant.audit');
        $today = Carbon::today();
        $ledger = fn () => DB::table('assistant_events')->when($onlyCompany !== null, fn ($q) => $q->where('assistant_events.company_id', $onlyCompany));

        $asked = (int) $ledger()->where('kind', AssistantEvent::QUESTION)->where('created_at', '>=', $today)->count();
        $answered = (int) $ledger()->where('kind', AssistantEvent::QUESTION)->where('outcome', 'answered')->where('created_at', '>=', $today)->count();
        $avgMs = $ledger()->where('kind', AssistantEvent::QUESTION)->where('outcome', 'answered')->where('created_at', '>=', $today)->whereNotNull('ms')->avg('ms');
        $engines = $this->engines($companies);
        $configured = array_sum(array_column($engines, 'companies')) > 0;

        return [
            'engines' => $engines,
            'loaded_models' => ['state' => Reading::UNAVAILABLE, 'reason' => 'engine_elsewhere', 'reason_text' => __('system_admin::server.reason.engine_elsewhere')],
            'today' => [
                'questions' => $asked,
                'answered_pct' => $asked > 0 ? round($answered * 100 / $asked, 1) : null,
                'avg_ms' => $avgMs === null ? null : (int) round((float) $avgMs),
                /* ⓘ the engine did not answer and the word list took over (model "words" or none) — only meaningful when one is set */
                'engine_missed' => $configured ? (int) $ledger()->whereIn('kind', [AssistantEvent::QUESTION, AssistantEvent::BLOCKED])
                    ->where('created_at', '>=', $today)->where(fn ($q) => $q->whereNull('model')->orWhere('model', 'words'))
                    ->where(fn ($q) => $q->whereNull('outcome')->orWhere('outcome', '!=', 'daily_limit'))->count() : null,
                'blocked_limit' => (int) $ledger()->where('kind', AssistantEvent::BLOCKED)->where('outcome', 'daily_limit')->where('created_at', '>=', $today)->count(),
                'blocked_key' => (int) $ledger()->where('kind', AssistantEvent::BLOCKED)->where('outcome', 'like', 'no\_key:%')->where('created_at', '>=', $today)->count(),
            ],
            'cost_month' => ['state' => Reading::UNAVAILABLE, 'reason' => 'no_cost_record', 'reason_text' => __('system_admin::server.reason.no_cost_record')],
            'parts' => $this->parts($companies, $ledger),
            'chart' => $this->chart($ledger, $hours),
            'recent' => $this->recent($ledger, $showWho, $onlyCompany === null),
            'shows_who' => $showWho,
        ];
    }

    /**
     * Which engine each company's Copilot calls — the kind and the model's name, never its address or key.
     *
     * @param  list<int>  $companies
     * @return list<array{kind: string, model: string, companies: int}>
     */
    private function engines(array $companies): array
    {
        $seen = [];

        foreach ($companies as $id) {
            [$url, $kind, $model] = CompanyContext::forCompany($id, fn () => [
                trim((string) $this->settings->get('assistant.model_url', '')),
                (string) $this->settings->get('assistant.model_kind', ModelClient::NEXUS) === ModelClient::CHAT ? ModelClient::CHAT : ModelClient::NEXUS,
                trim((string) $this->settings->get('assistant.model_name', ModelClient::DEFAULT_MODEL)) ?: ModelClient::DEFAULT_MODEL,
            ]);

            if ($url === '') {
                continue;
            }

            $seen[$kind.'|'.$model] ??= ['kind' => $kind, 'model' => $model, 'companies' => 0];
            $seen[$kind.'|'.$model]['companies']++;
        }

        return array_values($seen);
    }

    /**
     * Each part: how many companies have it on, and how often it worked today.
     *
     * @param  list<int>  $companies
     * @param  callable(): \Illuminate\Database\Query\Builder  $ledger
     * @return list<array{part: string, on: int, of: int, today: int}>
     */
    private function parts(array $companies, callable $ledger): array
    {
        $today = $ledger()->whereIn('kind', array_values(self::PART_KIND))->where('created_at', '>=', Carbon::today())
            ->groupBy('kind')->selectRaw('kind, COUNT(*) as n')->pluck('n', 'kind');
        $engine = app(AssistantEngine::class);
        $rows = [];

        foreach (self::PART_KIND as $part => $kind) {
            $on = 0;

            foreach ($companies as $id) {
                $on += CompanyContext::forCompany($id, fn () => $engine->on($part)) ? 1 : 0;
            }

            $rows[] = ['part' => $part, 'on' => $on, 'of' => count($companies), 'today' => (int) ($today[$kind] ?? 0)];
        }

        return $rows;
    }

    /**
     * Questions and the ones that went wrong (not understood, blocked) per time slot — every slot has a point, empty ones 0.
     *
     * @param  callable(): \Illuminate\Database\Query\Builder  $ledger
     * @return array{asked: list<array{at: string, value: int}>, failed: list<array{at: string, value: int}>}
     */
    private function chart(callable $ledger, int $hours): array
    {
        $bucket = max(3600, (int) ceil($hours * 3600 / self::POINTS / 3600) * 3600);
        $from = intdiv(Carbon::now()->subHours($hours)->getTimestamp(), $bucket) * $bucket;
        $rows = $ledger()->whereIn('kind', [AssistantEvent::QUESTION, AssistantEvent::BLOCKED])
            ->where('created_at', '>=', Carbon::createFromTimestamp($from, config('app.timezone')))->get(['kind', 'outcome', 'created_at']);
        $asked = [];
        $failed = [];

        for ($slot = $from; $slot <= Carbon::now()->getTimestamp(); $slot += $bucket) {
            $asked[$slot] = 0;
            $failed[$slot] = 0;
        }

        foreach ($rows as $r) {
            $slot = intdiv(Carbon::parse((string) $r->created_at, config('app.timezone'))->getTimestamp(), $bucket) * $bucket;

            if (! array_key_exists($slot, $asked)) {
                continue;
            }

            $asked[$slot]++;
            $failed[$slot] += $r->kind === AssistantEvent::BLOCKED || $r->outcome === 'not_understood' ? 1 : 0;
        }

        $points = fn (array $slots) => array_map(fn (int $slot, int $n) => ['at' => Carbon::createFromTimestamp($slot, config('app.timezone'))->toIso8601String(), 'value' => $n],
            array_keys($slots), $slots);

        return ['asked' => $points($asked), 'failed' => $points($failed)];
    }

    /**
     * The last pieces of work. ⛔ `who` and `text` only when $showWho; the platform admin gets the company's code instead.
     *
     * @param  callable(): \Illuminate\Database\Query\Builder  $ledger
     * @return list<array<string, mixed>>
     */
    private function recent(callable $ledger, bool $showWho, bool $platform): array
    {
        $rows = $ledger()->whereIn('assistant_events.kind', self::WORK)->orderByDesc('assistant_events.id')->limit(self::RECENT)
            ->leftJoin('companies', 'companies.id', '=', 'assistant_events.company_id')
            ->when($showWho, fn ($q) => $q->leftJoin('users', 'users.id', '=', 'assistant_events.user_id'))
            ->get(array_merge(['assistant_events.kind', 'assistant_events.module', 'assistant_events.outcome', 'assistant_events.ms',
                'assistant_events.created_at', 'companies.code as company'], $showWho ? ['users.name as who', 'assistant_events.text'] : []));

        return $rows->map(function ($r) use ($showWho, $platform) {
            $outcome = (string) ($r->outcome ?? '');
            $row = [
                'at' => Carbon::parse((string) $r->created_at, config('app.timezone'))->toIso8601String(),
                'kind' => (string) $r->kind,
                'module' => $r->module,
                'ms' => $r->ms === null ? null : (int) $r->ms,
                'state' => match (true) {
                    $r->kind === AssistantEvent::BLOCKED => Reading::BAD,
                    $outcome === 'not_understood' => Reading::WARN,
                    $r->kind === AssistantEvent::QUESTION && $outcome === 'answered' => Reading::OK,
                    default => Reading::INFO,
                },
                'result' => match (true) {
                    $outcome === 'daily_limit' => 'limit',
                    str_starts_with($outcome, 'no_key:') => 'no_key',
                    $outcome === 'not_understood' => 'not_understood',
                    $outcome === 'answered' => 'answered',
                    default => 'done',
                },
            ];

            if ($platform) {
                $row['company'] = (string) $r->company;
            }

            if ($showWho) {
                $row['who'] = $r->who;
                $row['text'] = $r->text === null ? null : mb_substr((string) $r->text, 0, 120);
            }

            return $row;
        })->all();
    }
}
