<?php

declare(strict_types=1);

namespace App\Modules\Crm\Services;

use App\Core\Support\CompanyContext;
use App\Models\User;
use App\Modules\Crm\Models\SavedReport;
use App\Modules\Crm\Models\Ticket;
use App\Modules\MasterData\Models\OpportunityStage;
use App\Modules\Sales\Models\Lead;
use App\Modules\Sales\Models\Opportunity;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * ⭐ CRM দ্বিতীয় ফাঁক ৬ (২০ ডিসেম্বর ২০২৬) — নিজের রিপোর্ট (SF Report Builder, HubSpot custom reports, Zoho Analytics)।
 *
 * - জিনিস: ডিল, লিড, অভিযোগ — প্রতিটার নিজের দেখার দেয়াল আর চাবি; চালানোর মানুষের দেয়াল খাটে, রিপোর্ট যিনি বানিয়েছেন তাঁর নয়।
 * - কেবল তালিকার ঘর (সাদা তালিকা) — কোনো লেখা কলামের নাম কোয়েরিতে যায় না।
 * - ভাগ (group): একটা ঘর ধরে, বা তারিখের মাস ধরে; মাপ: গুনতি, বা টাকার ঘরের যোগ — সবচেয়ে বড় আগে, ২০০ সারি পর্যন্ত।
 * - ভাগ ছাড়া: সারিগুলো, পাতা ভাগ, নিচে মোট। পর্দার টেবিল থেকেই CSV/প্রিন্ট ([[ListExport]])।
 */
final class ReportBuilder
{
    public const MAX_GROUPS = 200;

    /**
     * জিনিস => [চাবি, তারিখের ঘর, ঘরগুলো]; ঘরের ধরন: text, money, number, date, user, stage।
     *
     * @return array<string, array{permission: string, date: string, fields: array<string, array{type: string, group: bool}>}>
     */
    public static function objects(): array
    {
        return [
            'deals' => ['permission' => 'sales.opportunity.view', 'date' => 'created_at', 'fields' => [
                'document_no' => ['type' => 'text', 'group' => false],
                'title' => ['type' => 'text', 'group' => false],
                'stage_id' => ['type' => 'stage', 'group' => true],
                'salesperson_user_id' => ['type' => 'user', 'group' => true],
                'estimated_value' => ['type' => 'money', 'group' => false],
                'probability' => ['type' => 'number', 'group' => true],
                'expected_close_date' => ['type' => 'date', 'group' => true],
                'competitor' => ['type' => 'text', 'group' => true],
                'lost_reason' => ['type' => 'text', 'group' => true],
                'created_at' => ['type' => 'date', 'group' => true],
                'closed_at' => ['type' => 'date', 'group' => true],
            ]],
            'leads' => ['permission' => 'sales.lead.view', 'date' => 'created_at', 'fields' => [
                'document_no' => ['type' => 'text', 'group' => false],
                'name' => ['type' => 'text', 'group' => false],
                'source' => ['type' => 'text', 'group' => true],
                'status' => ['type' => 'text', 'group' => true],
                'owner_user_id' => ['type' => 'user', 'group' => true],
                'score' => ['type' => 'number', 'group' => true],
                'expected_value' => ['type' => 'money', 'group' => false],
                'created_at' => ['type' => 'date', 'group' => true],
            ]],
            'tickets' => ['permission' => 'crm.ticket.view', 'date' => 'created_at', 'fields' => [
                'ticket_no' => ['type' => 'text', 'group' => false],
                'subject' => ['type' => 'text', 'group' => false],
                'status' => ['type' => 'text', 'group' => true],
                'priority' => ['type' => 'text', 'group' => true],
                'channel' => ['type' => 'text', 'group' => true],
                'category' => ['type' => 'text', 'group' => true],
                'assignee_user_id' => ['type' => 'user', 'group' => true],
                'csat_score' => ['type' => 'number', 'group' => true],
                'created_at' => ['type' => 'date', 'group' => true],
                'resolved_at' => ['type' => 'date', 'group' => true],
            ]],
        ];
    }

    /**
     * ⭐ CRM-এর নিজের জিনিস আর অন্য মডিউলের দেওয়া ([[\App\Core\Contracts\ContributesBuilderObjects]], module.php-র `builder_objects`;
     *   পরিকল্পনার সারি ৮১, ২০ ডিসেম্বর ২০২৬) — বাইরের জিনিসের সাথে তার দাতা (`provider`), প্রশ্ন আর নাম সেখান থেকে।
     *
     * @return array<string, array<string, mixed>>
     */
    public function all(): array
    {
        $out = self::objects();
        foreach ($this->providers() as $provider) {
            foreach ($provider->builderObjects((int) CompanyContext::id()) as $key => $def) {
                $out[$key] = $def + ['provider' => $provider];
            }
        }

        return $out;
    }

    /** জিনিসের নাম — বাইরের জিনিস নিজের লেখা দেয়, CRM-এর নিজেরটা অনুবাদ থেকে */
    public function objectLabel(string $object): string
    {
        return (string) ($this->all()[$object]['label'] ?? __('crm::builder.objects.'.$object));
    }

    /** ঘরের নাম — একই নিয়ম */
    public function fieldLabel(string $object, string $field): string
    {
        return (string) ($this->all()[$object]['fields'][$field]['label'] ?? __('crm::builder.field.'.$object.'.'.$field));
    }

    /** @return list<string> যে জিনিসগুলো এই মানুষ দেখতে পান */
    public function objectsFor(User $user): array
    {
        return array_values(array_keys(array_filter($this->all(), fn ($o) => $user->can($o['permission']))));
    }

    /**
     * রিপোর্টের চাওয়া ঠিক করা — সাদা তালিকার বাইরে কিছু নয়।
     *
     * @param  array<string, mixed>  $raw
     * @return array{object: string, columns: list<string>, group: ?string, month: bool, measure: string, sum: ?string, from: ?string, to: ?string, where_field: ?string, where_value: ?string}
     */
    /**
     * ⭐ চতুর্থ ফাঁক ২৬ — এই মানুষ যে ঘরগুলো দেখতে পারে ([[FieldGuard]])। ⛔ অঙ্কের চাবি না থাকলে টাকার ঘর কলাম, যোগফল বা
     * ছাঁকনি — কোনোটাতেই থাকে না (ছাঁকনি দিয়ে অঙ্ক আন্দাজ করা যেত); রাখা রিপোর্ট আর নিজে-আসা রিপোর্টও এখান দিয়ে যায়।
     *
     * @return array<string, array{type: string, group: bool}>
     */
    public function fieldsFor(string $object, User $user): array
    {
        $fields = $this->all()[$object]['fields'] ?? [];

        $fields = app(FieldGuard::class)->seesValue($user) ? $fields : array_filter($fields, fn ($f) => $f['type'] !== 'money');

        // ⓘ প্রতিটা ঘরের নাম সাথে — পর্দা চাবি জোড়া দিয়ে অনুবাদ খোঁজে না ([[fieldLabel()]])
        $out = [];
        foreach ($fields as $key => $f) {
            $out[$key] = $f + ['label' => (string) __('crm::builder.field.'.$object.'.'.$key)];
        }

        return $out;
    }

    public function clean(array $raw, User $user): array
    {
        $object = (string) ($raw['object'] ?? '');
        $this->mustBe(in_array($object, $this->objectsFor($user), true), __('crm::builder.object_bad'));
        $fields = $this->fieldsFor($object, $user);

        $columns = array_values(array_intersect(array_keys($fields), array_map('strval', (array) ($raw['columns'] ?? []))));
        if ($columns === []) {
            $columns = array_slice(array_keys($fields), 0, 4);
        }

        $group = filled($raw['group'] ?? null) ? (string) $raw['group'] : null;
        $this->mustBe($group === null || ($fields[$group]['group'] ?? false), __('crm::builder.group_bad'));
        $month = $group !== null && $fields[$group]['type'] === 'date';

        $money = array_keys(array_filter($fields, fn ($f) => $f['type'] === 'money'));
        $measure = ($raw['measure'] ?? 'count') === 'sum' && $money !== [] ? 'sum' : 'count';

        $whereField = filled($raw['where_field'] ?? null) ? (string) $raw['where_field'] : null;
        $this->mustBe($whereField === null || (isset($fields[$whereField]) && $fields[$whereField]['type'] !== 'date'), __('crm::builder.where_bad'));

        $date = fn ($v) => filled($v) && strtotime((string) $v) !== false ? CarbonImmutable::parse((string) $v)->toDateString() : null;

        return [
            'object' => $object,
            'columns' => $columns,
            'group' => $group,
            'month' => $month,
            'measure' => $measure,
            'sum' => $measure === 'sum' ? $money[0] : null,
            'from' => $date($raw['from'] ?? null),
            'to' => $date($raw['to'] ?? null),
            'where_field' => $whereField,
            'where_value' => $whereField !== null ? Str::limit(trim((string) ($raw['where_value'] ?? '')), 120, '') : null,
        ];
    }

    /** @return Builder<\Illuminate\Database\Eloquent\Model> দেখার দেয়াল আর ছাঁকনিসহ */
    public function query(array $s, User $user): Builder
    {
        $object = $this->all()[$s['object']];
        $query = match ($s['object']) {
            'deals' => Opportunity::query()->visibleTo($user),
            'leads' => Lead::query()->visibleTo($user),
            'tickets' => Ticket::query()->when(CompanyContext::branchId() !== null, fn ($q) => $q->where('branch_id', CompanyContext::branchId())),
            // ⓘ অন্য মডিউলের জিনিস — দেখার দেয়াল তার নিজের প্রশ্নে
            default => $object['provider']->builderQuery($s['object'], $user),
        };
        $table = $query->getModel()->getTable();
        $dateCol = $table.'.'.$object['date'];

        return $query
            ->when($s['from'] !== null, fn ($q) => $q->where($dateCol, '>=', $s['from'].' 00:00:00'))
            ->when($s['to'] !== null, fn ($q) => $q->where($dateCol, '<=', $s['to'].' 23:59:59'))
            ->when($s['where_field'] !== null && $s['where_value'] !== '', fn ($q) => $q->where($table.'.'.$s['where_field'], $s['where_value']));
    }

    /**
     * ভাগ করা ফল — লেবেল, গুনতি, যোগফল; সবচেয়ে বড় আগে।
     *
     * @return Collection<int, object{label: string, count: int, total: string}>
     */
    public function grouped(array $s, User $user): Collection
    {
        $query = $this->query($s, $user);
        $table = $query->getModel()->getTable();
        $col = $table.'.'.$s['group'];
        $key = $s['month'] ? $this->monthExpr($col) : $col;
        $sum = $s['sum'] !== null ? 'SUM('.$table.'.'.$s['sum'].')' : '0';

        $rows = $query->toBase()->selectRaw($key.' as grp, COUNT(*) as cnt, '.$sum.' as total')
            ->groupByRaw($key)->orderByDesc($s['measure'] === 'sum' ? 'total' : 'cnt')->limit(self::MAX_GROUPS)->get();

        $type = $this->all()[$s['object']]['fields'][$s['group']]['type'];
        $names = $this->names($type, $rows->pluck('grp')->filter()->all());

        return $rows->map(fn ($r) => (object) [
            'label' => $r->grp === null || $r->grp === '' ? '—' : (string) ($names[$r->grp] ?? $r->grp),
            'count' => (int) $r->cnt,
            'total' => \App\Core\Support\Money::round($r->total, 2),
        ]);
    }

    /** ভাগ ছাড়া — সারি, পাতা ভাগ */
    public function rows(array $s, User $user, int $perPage = 25): LengthAwarePaginator
    {
        $query = $this->query($s, $user);
        $table = $query->getModel()->getTable();

        return $query->select(array_map(fn ($c) => $table.'.'.$c, array_unique([...$s['columns'], 'id'])))
            ->orderByDesc($table.'.id')->paginate($perPage)->withQueryString();
    }

    /** @return array{count: int, total: ?string, field: ?string} সব সারির মোট (পাতা নয়); field — যে টাকার ঘরের যোগ */
    public function totals(array $s, User $user): array
    {
        $query = $this->query($s, $user);
        $table = $query->getModel()->getTable();
        $money = array_keys(array_filter($this->fieldsFor($s['object'], $user), fn ($f) => $f['type'] === 'money'));

        return [
            'count' => (clone $query)->count(),
            'total' => $money !== [] ? \App\Core\Support\Money::round((clone $query)->sum($table.'.'.$money[0]), 2) : null,
            'field' => $money[0] ?? null,
        ];
    }

    /** ঘরের মান পর্দার লেখায় — ব্যবহারকারী আর ধাপের নাম, তারিখ */
    public function display(string $object, string $field, mixed $value, array $names): string
    {
        if ($value === null || $value === '') {
            return '—';
        }
        $type = $this->all()[$object]['fields'][$field]['type'];

        return match ($type) {
            'date' => CarbonImmutable::parse($value)->toDateString(),
            'money' => \App\Core\Support\Money::format($value),
            'text', 'number' => (string) $value,
            // ⓘ নামওয়ালা ঘর — ব্যবহারকারী, ধাপ, বা অন্য মডিউলের নিজের ধরন
            default => (string) ($names[$type][$value] ?? $value),
        };
    }

    /** @return array<string, array<int|string, string>> এক পাতার নামগুলো একবারে — ধরন => [id => নাম] */
    public function namesFor(string $object, iterable $rows): array
    {
        $out = ['user' => [], 'stage' => []];
        foreach ($this->all()[$object]['fields'] as $field => $f) {
            if (! in_array($f['type'], ['text', 'money', 'number', 'date'], true)) {
                $ids = collect($rows)->pluck($field)->filter()->unique()->values()->all();
                $out[$f['type']] = ($out[$f['type']] ?? []) + $this->names($f['type'], $ids);
            }
        }

        return $out;
    }

    /** @param  array<string, mixed>  $settings */
    public function save(string $name, array $settings, User $user, bool $shared): SavedReport
    {
        return SavedReport::create([
            'company_id' => CompanyContext::id(),
            'owner_user_id' => $user->id,
            'name' => Str::limit(trim($name), 120, ''),
            'object' => $settings['object'],
            'settings' => $settings,
            'is_shared' => $shared,
        ]);
    }

    /** @return Builder<SavedReport> নিজের আর ভাগ করা */
    public function savedFor(User $user): Builder
    {
        return SavedReport::query()->where('company_id', CompanyContext::id())
            ->where(fn ($q) => $q->where('owner_user_id', $user->id)->orWhere('is_shared', true));
    }

    /** @return array<int|string, string> */
    private function names(string $type, array $ids): array
    {
        if ($ids === []) {
            return [];
        }

        return match ($type) {
            'user' => User::query()->whereKey($ids)->pluck('name', 'id')->all(),
            'stage' => OpportunityStage::query()->withTrashed()->whereKey($ids)->get()
                ->mapWithKeys(fn ($s) => [$s->id => $s->name_bn ?: $s->name_en])->all(),
            default => collect($this->providers())->reduce(fn (array $carry, $p): array => $carry + $p->builderNames($type, $ids), []),
        };
    }

    /** @return list<\App\Core\Contracts\ContributesBuilderObjects> */
    private function providers(): array
    {
        $out = [];
        foreach (app(\App\Core\Module\ModuleRegistry::class)->all() as $module) {
            foreach ($module->builderObjects as $class) {
                $out[] = app($class);
            }
        }

        return $out;
    }

    private function monthExpr(string $col): string
    {
        return DB::connection()->getDriverName() === 'sqlite' ? "strftime('%Y-%m', {$col})" : "DATE_FORMAT({$col}, '%Y-%m')";
    }

    private function mustBe(bool $ok, string $message): void
    {
        if (! $ok) {
            throw new InvalidArgumentException($message);
        }
    }
}
