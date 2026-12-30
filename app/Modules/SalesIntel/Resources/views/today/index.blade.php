{{--
    ⭐ আজকের কাজ — নমুনা v4-এর পর্দা ১৩ (মালিক "ok", ৫ ডিসেম্বর ২০২৬)।

    ⓘ মাথায়: শিরোনাম (ⓘ) · ট্যাব "SR হিসেবে" / "Area Manager হিসেবে" · ডানে আজকের দিন আর জমার শেষ সময়।
    ⓘ SR: চার সংখ্যা (আজকের রুট · বাকি এন্ট্রি · সংশোধনে ফেরত · এ মাসের অনুমোদিত সেকেন্ডারি ও লক্ষ্যের %),
      তারপর বাঁয়ে "আমার আজকের তালিকা", ডানে আজকের রুটের দোকান ক্রম ধরে।
    ⓘ AM: চার সংখ্যা (SR · আজ দেয়নি · অপেক্ষায় · অপেক্ষার টাকা), তারপর SR ধরে আজকের ছবি — প্রতিটা ঘর তার পাতায় যায়।
--}}
@php
    use App\Core\Support\Money;
    use Illuminate\Support\HtmlString;
    $headingTag = \App\Core\Support\PageHeading::tag();
    $link = 'text-(--color-link) underline-offset-2 hover:underline';
    $money = fn ($v) => $v === null ? '—' : '৳'.Money::format($v);
    // ⓘ ছোট অবস্থার চিপ — ব্যাজের টিন্টেড জোড়া (AA ৬.৩:১-এর উপরে, [[badge]])
    // ব্যাজের টিন্টেড জোড়া — পুরো টোকেন-নাম লেখা, যাতে থিমের পাহারা প্রতিটা দেখতে পায় (জোড়া নাম চলবে না)
    $tint = [
        'success' => 'background:var(--color-badge-success-bg);color:var(--color-badge-success-ink)',
        'pending' => 'background:var(--color-badge-pending-bg);color:var(--color-badge-pending-ink)',
        'danger' => 'background:var(--color-badge-danger-bg);color:var(--color-badge-danger-ink)',
        'warning' => 'background:var(--color-badge-warning-bg);color:var(--color-badge-warning-ink)',
        'draft' => 'background:var(--color-badge-draft-bg);color:var(--color-badge-draft-ink)',
    ];
    $chip = fn (string $tone, string $text) => new HtmlString('<span class="inline-flex rounded-full px-2 py-0.5 text-xs font-semibold" style="'.$tint[$tone].'">'.e($text).'</span>');
    $tabs = [['key' => 'sr', 'label' => __('sales_intel::today.tab.sr'), 'url' => route('sales_intel.today.index', ['tab' => 'sr']), 'active' => $tab === 'sr']];
    if ($canReview) {
        $tabs[] = ['key' => 'am', 'label' => __('sales_intel::today.tab.am'), 'url' => route('sales_intel.today.index', ['tab' => 'am']), 'active' => $tab === 'am'];
    }
    // ⓘ জমার শেষ সময় সেটিং থেকে (H:i) — বাংলায় দিনের ভাগসহ ("রাত 10টা")
    [$h, $m] = array_map('intval', explode(':', $deadline) + [1 => 0]);
    $part = match (true) { $h < 12 => 'morning', $h < 15 => 'noon', $h < 18 => 'afternoon', $h < 20 => 'evening', default => 'night' };
    $clock = __('sales_intel::today.clock.'.$part, ['h' => $h % 12 === 0 ? 12 : $h % 12, 'm' => $m === 0 ? '' : ':'.str_pad((string) $m, 2, '0', STR_PAD_LEFT), 'time' => $deadline]);
    $asof = __('sales_intel::today.asof', ['day' => __('sales_intel::message.weekday.'.$today->isoWeekday()), 'date' => $today->format('d-m-Y'), 'clock' => $clock]);
@endphp

<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('sales_intel::menu.today') }}</x-slot:title>

    <div class="space-y-4">
        @include('sales_intel::partials.new-entry')
        <div class="flex flex-wrap items-center gap-x-4 gap-y-2">
            <{{ $headingTag }} data-page-title class="text-xl font-bold text-(--color-ink)">
                {{ __('sales_intel::menu.today') }}
                <x-ui.page-info :text="__('sales_intel::today.info')" />
            </{{ $headingTag }}>
            <x-ui.list-tabs :tabs="$tabs" :label="__('sales_intel::menu.today')" />
            <span data-asof class="ms-auto rounded-full bg-(--color-surface-sunken) px-3 py-1 text-xs text-(--color-ink-muted)">{{ $asof }}</span>
        </div>

        @if ($tab === 'am')
            @php
                $kpis = [
                    ['label' => __('sales_intel::today.am_srs'), 'value' => (string) $teamTotals['srs'], 'tone' => 'chart-1'],
                    ['label' => __('sales_intel::today.am_missing'), 'value' => (string) $teamTotals['missing'], 'tone' => 'warning',
                     'href' => route('sales_intel.review.index', ['tab' => 'missing'])],
                    ['label' => __('sales_intel::today.am_waiting'), 'value' => (string) $teamTotals['waiting'], 'tone' => 'danger',
                     'href' => route('sales_intel.review.index')],
                    ['label' => __('sales_intel::today.am_waiting_amount'), 'value' => $money($teamTotals['waiting_amount']), 'tone' => 'success'],
                ];
                $yes = fn (bool $ok) => $chip($ok ? 'success' : 'pending', $ok ? __('sales_intel::today.sent') : __('sales_intel::today.not_sent'));
                $columns = [
                    ['key' => 'name', 'label' => __('sales_intel::today.col_sr'), 'render' => fn ($s) => new HtmlString('<a class="'.$link.'" href="'.e(route('sales_intel.today.index', ['tab' => 'sr', 'sr' => $s->id])).'">'.e($s->name).'</a>')],
                    ['key' => 'area', 'label' => __('sales_intel::today.col_area'), 'render' => fn ($s) => $s->geoUnit?->name_bn ?? '—'],
                    ['key' => 'secondary', 'label' => __('sales_intel::message.entry_kind.secondary'), 'render' => fn ($s) => $yes($team[$s->id]['secondary'] ?? false)],
                    ['key' => 'collection', 'label' => __('sales_intel::message.entry_kind.collection'), 'render' => fn ($s) => $yes($team[$s->id]['collection'] ?? false)],
                    ['key' => 'waiting', 'label' => __('sales_intel::today.col_waiting'), 'numeric' => true, 'total' => 'shown',
                     'render' => fn ($s) => ($team[$s->id]['waiting'] ?? 0) === 0 ? '—' : new HtmlString('<a class="'.$link.'" href="'.e(route('sales_intel.review.index')).'">'.e($team[$s->id]['waiting']).' · '.e($money($team[$s->id]['waiting_amount'])).'</a>')],
                ];
                // ⓘ সর্বমোট — দলের সবার (সব পাতা) অপেক্ষার সংখ্যা · টাকা, সারির একই চেহারায়
                $grand = ['waiting' => $teamTotals['waiting'] === 0 ? '—' : $teamTotals['waiting'].' · '.$money($teamTotals['waiting_amount'])];
            @endphp

            @include('sales_intel::partials.kpis', ['items' => $kpis])

            <div data-boxed class="overflow-hidden rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card)">
                <x-ui.toolbar :title="__('sales_intel::today.am_title')" :count="trans_choice('sales_intel::today.sr_count', $rows->total(), ['count' => $rows->total()])"
                    :columns="$columns" :search="false" :filter="false" :quiet="['tab']" />
                <x-ui.table :rows="$rows" :columns="$columns" :grand="$grand" :view-url="fn ($s) => route('sales_intel.today.index', ['tab' => 'sr', 'sr' => $s->id])" :compact="\App\Core\Support\Ui::compact()" :empty="__('sales_intel::today.no_team')" />
                <x-ui.pager :rows="$rows" />
                <x-ui.list-totals :rows="$rows" :grand="$grand" :columns="$columns" />
            </div>
        @else
            @if ($pickable !== [])
                <form method="GET" class="flex flex-wrap items-end gap-2" data-today-pick>
                    <input type="hidden" name="tab" value="sr">
                    <x-ui.select name="sr" :label="__('sales_intel::today.pick_sr')" :options="$pickable" :selected="$sr?->id" :placeholder="__('sales_intel::today.pick_placeholder')" />
                    <x-ui.button type="submit" tone="secondary">{{ __('sales_intel::today.show') }}</x-ui.button>
                </form>
            @endif

            @if ($sr === null)
                <x-ui.empty-state :message="$pickable === [] ? __('sales_intel::today.not_sr') : __('sales_intel::today.pick_first')" />
            @else
                @php
                    $pending = collect($tasks)->filter(fn ($t) => in_array($t['kind'], \App\Modules\SalesIntel\Services\TodayBoard::DAILY, true) && ($t['entry'] === null || $t['entry']->status === 'draft'));
                    $taskIds = collect($tasks)->pluck('entry.id')->filter()->all();
                    $more = $returned->reject(fn ($e) => in_array($e->id, $taskIds, true));
                    $kpis = [
                        ['label' => $route === null ? __('sales_intel::today.no_route_label') : __('sales_intel::today.route_note', ['count' => $route->outlets_count, 'distributor' => $route->distributor?->name]),
                         'value' => $route === null ? __('sales_intel::today.no_route') : $route->code.' · '.$route->name, 'tone' => 'chart-1'],
                        ['label' => __('sales_intel::today.pending_note', ['kinds' => $pending->map(fn ($t) => __('sales_intel::today.short.'.$t['kind']))->join(', ') ?: '—']),
                         'value' => __('sales_intel::today.n', ['n' => $pending->count()]), 'tone' => 'warning'],
                        ['label' => __('sales_intel::today.returned_note'), 'value' => __('sales_intel::today.n', ['n' => $returned->count()]), 'tone' => 'danger',
                         'href' => route('sales_intel.submitted.index', ['tab' => 'returned'])],
                        ['label' => $month['percent'] === null ? __('sales_intel::today.month_no_target') : __('sales_intel::today.month_note', ['pct' => Money::round($month['percent'], 1)]),
                         'value' => $money($month['so_far']), 'tone' => 'success',
                         'href' => route('sales_intel.report.show', ['slug' => 'entries', 'si_kind' => 'secondary', 'from' => $today->copy()->startOfMonth()->toDateString(), 'to' => $today->toDateString()])],
                    ];
                    // ⓘ পাতায় একটাই মূল বাটন — প্রথম না-লেখা কাজের "লিখুন" (নমুনা); বাকিগুলো দ্বিতীয় সারির
                    $primaryUsed = false;
                    $icon = ['draft' => ['✎', 'pending'], 'returned' => ['↺', 'danger'], 'submitted' => ['✓', 'success'], 'approved' => ['✓', 'success']];
                @endphp

                @include('sales_intel::partials.kpis', ['items' => $kpis])

                <div class="grid gap-4 xl:grid-cols-2">
                    <section data-today-tasks aria-labelledby="today-tasks-h" class="rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card)">
                        <h2 id="today-tasks-h" class="border-b border-(--color-border) px-4 py-3 text-base font-semibold">{{ __('sales_intel::today.my_list') }}</h2>
                        <ul class="divide-y divide-(--color-border)">
                            @foreach ($tasks as $t)
                                @php
                                    $e = $t['entry'];
                                    $state = $e?->status;
                                    [$glyph, $tone] = $e === null ? [$t['kind'] === 'collection' ? '৳' : '✎', 'pending'] : $icon[$state] ?? ['•', 'draft'];
                                    $writeUrl = $t['kind'] === 'collection' ? route('sales_intel.collections.index')
                                        : (in_array($t['kind'], \App\Modules\SalesIntel\Http\Controllers\EntryController::SCREEN_KINDS, true) ? route('sales_intel.entries.create', ['kind' => $t['kind']]) : null);
                                    $isPrimary = $e === null && $writeUrl !== null && ! $primaryUsed;
                                    $primaryUsed = $primaryUsed || $isPrimary;
                                    $fixUrl = $e === null ? null : ($t['kind'] === 'collection' ? route('sales_intel.collections.index') : route('sales_intel.entries.edit', ['entry' => $e->id]));
                                @endphp
                                <li data-task="{{ $t['kind'] }}" class="flex items-center gap-3 px-4 py-3">
                                    <span aria-hidden="true" class="grid size-8 shrink-0 place-items-center rounded-full" style="{{ $tint[$tone] }}">{{ $glyph }}</span>
                                    <div class="min-w-0 flex-1">
                                        <b class="block text-sm">{{ __('sales_intel::message.entry_kind.'.$t['kind']) }}@if ($e !== null) <span translate="no">{{ $e->drillDocumentNo() }}</span>@endif @if ($route !== null && $e === null) — {{ $route->distributor?->name }}@endif</b>
                                        <span class="block text-xs text-(--color-ink-muted)">
                                            @if ($e === null)
                                                {{ __('sales_intel::today.not_written') }}
                                            @elseif ($state === 'returned' && filled($e->decision_note))
                                                {{ __('sales_intel::today.returned_by', ['who' => $deciders[$e->decided_by] ?? '—', 'note' => $e->decision_note]) }}
                                            @else
                                                {{ __('sales_intel::today.state.'.$state) }} · {{ $money($e->net_amount) }}
                                            @endif
                                        </span>
                                    </div>
                                    @if ($e === null && $writeUrl !== null)
                                        <x-ui.button :tone="$isPrimary ? 'primary' : 'secondary'" :href="$writeUrl">{{ __('sales_intel::today.write') }}</x-ui.button>
                                    @elseif ($e !== null && $e->isEditable())
                                        <x-ui.button tone="secondary" :href="$fixUrl">{{ __('sales_intel::today.fix') }}</x-ui.button>
                                    @elseif ($e !== null)
                                        {{ $chip($state === 'approved' ? 'success' : 'pending', __('sales_intel::message.status.'.$state)) }}
                                    @endif
                                </li>
                            @endforeach
                            @foreach ($more as $e)
                                <li data-task="returned" class="flex items-center gap-3 px-4 py-3">
                                    <span aria-hidden="true" class="grid size-8 shrink-0 place-items-center rounded-full" style="background:var(--color-badge-danger-bg);color:var(--color-badge-danger-ink)">↺</span>
                                    <div class="min-w-0 flex-1">
                                        <b class="block text-sm">{{ __('sales_intel::message.entry_kind.'.$e->kind) }} <span translate="no">{{ $e->drillDocumentNo() }}</span> — {{ __('sales_intel::message.status.returned') }}</b>
                                        <span class="block text-xs text-(--color-ink-muted)">{{ __('sales_intel::today.returned_by', ['who' => $deciders[$e->decided_by] ?? '—', 'note' => $e->decision_note ?: '—']) }}</span>
                                    </div>
                                    <x-ui.button tone="secondary" :href="$e->kind === 'collection' ? route('sales_intel.collections.index') : route('sales_intel.entries.edit', ['entry' => $e->id])">{{ __('sales_intel::today.fix') }}</x-ui.button>
                                </li>
                            @endforeach
                        </ul>
                    </section>

                    <section data-today-outlets aria-labelledby="today-outlets-h" class="overflow-hidden rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card)">
                        <h2 id="today-outlets-h" class="border-b border-(--color-border) px-4 py-3 text-base font-semibold">
                            {{ __('sales_intel::today.route_outlets') }}
                            @if ($route !== null)
                                <span class="text-sm font-normal text-(--color-ink-muted)">· {{ $visited === null ? __('sales_intel::today.outlets_total', ['count' => $route->outlets_count]) : __('sales_intel::today.visited', ['count' => $route->outlets_count, 'n' => $visited]) }}</span>
                            @endif
                        </h2>
                        @if ($route === null)
                            <x-ui.empty-state :message="__('sales_intel::today.no_route_today')" />
                        @else
                            @php
                                $columns = [
                                    ['key' => 'seq', 'label' => __('sales_intel::today.col_seq'), 'width' => '4rem', 'render' => fn ($o) => $o->route_sequence ?? '—'],
                                    ['key' => 'name', 'label' => __('sales_intel::today.col_outlet'), 'render' => fn ($o) => new HtmlString('<a class="'.$link.'" href="'.e(route('sales_intel.outlets.edit', ['outlet' => $o->id])).'">'.e($o->name).'</a>')],
                                    ['key' => 'kind', 'label' => __('sales_intel::today.col_kind'), 'render' => fn ($o) => __('sales_intel::message.kind.'.$o->kind)],
                                    ['key' => 'sale', 'label' => __('sales_intel::today.col_sale'), 'numeric' => true, 'total' => 'money', 'raw' => fn ($o) => $sales[$o->id] ?? null, 'render' => fn ($o) => isset($sales[$o->id]) ? $money($sales[$o->id]) : '—'],
                                    ['key' => 'state', 'label' => __('sales_intel::today.col_state'),
                                     'render' => fn ($o) => $chip(isset($sales[$o->id]) ? 'success' : 'draft', isset($sales[$o->id]) ? __('sales_intel::today.sold') : __('sales_intel::today.no_sale'))],
                                ];
                                // ⓘ সর্বমোট — রুটের সব দোকানের (সব পাতা) আজকের বিক্রি
                                $grand = ['sale' => \App\Core\Support\Money::sumOf($sales, fn ($v) => (string) $v)];
                            @endphp
                            <x-ui.table :rows="$outlets" :columns="$columns" :grand="$grand" :compact="true" :empty="__('sales_intel::today.no_outlets')" />
                            <x-ui.pager :rows="$outlets" />
                            <x-ui.list-totals :rows="$outlets" :grand="$grand" :columns="$columns" />
                        @endif
                    </section>
                </div>
            @endif
        @endif
    </div>
</x-layouts.app>
