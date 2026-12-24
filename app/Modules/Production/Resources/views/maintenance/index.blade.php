{{--
    ⭐ রক্ষণাবেক্ষণ — [[MaintenanceController::index()]]; প্রোডাকশন স্যুট, ২৩ ডিসেম্বর ২০২৬।
    ⓘ উপরে খোলা বিকল (সারানো লিখুন), তারপর সার্ভিসের ছক (কোনটা পাওনা, সার্ভিস বসান), নতুন বিকল আর নতুন ছক, আর গত ৩০ দিনের বন্ধ।
    ⓘ বন্ধের সময় ধারণক্ষমতার ক্যালেন্ডার থেকে নিজেই কাটে।
--}}
@php
    use App\Core\Support\DateFormat;

    $canFloor = auth()->user()?->can('production.order.manage') ?? false;
    $canSetup = auth()->user()?->can('production.bom.manage') ?? false;
    $centerOptions = $centers->mapWithKeys(fn ($c) => [$c->id => $c->code.' · '.$c->name()])->all();
    $nowLocal = now()->format('Y-m-d\TH:i');
    $hm = fn (int $m) => intdiv($m, 60).'h '.($m % 60).'m';
@endphp

<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('production::menu.maintenance') }}</x-slot:title>

    <x-ui.page-header :title="__('production::menu.maintenance')" :subtitle="__('production::message.mp_lead')">
        <x-slot:actions>
        <x-ui.button tone="secondary" icon="reports" :href="route('production.maintenance.oee')">{{ __('production::menu.oee') }}</x-ui.button>
        </x-slot:actions>
    </x-ui.page-header>

    @if (session('saved'))
        <div role="status" class="mb-4 rounded-(--radius-field) bg-(--color-badge-success-bg) px-3 py-2 text-sm text-(--color-badge-success-ink)">{{ session('saved') }}</div>
    @endif
    @if (session('notice'))
        <div role="status" class="mb-4 rounded-(--radius-field) bg-(--color-badge-warning-bg) px-3 py-2 text-sm text-(--color-badge-warning-ink)">{{ session('notice') }}</div>
    @endif
    <x-ui.errors />

    @if ($open->isNotEmpty())
        <section data-boxed data-open-breakdowns class="mb-4 rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
            <h2 class="mb-3 font-semibold text-(--color-danger)">{{ __('production::section.open_breakdowns') }}</h2>
            <div class="space-y-3">
                @foreach ($open as $d)
                    <div class="flex flex-wrap items-end gap-3 text-sm" data-breakdown="{{ $d->workCenter?->code }}">
                        <div class="min-w-48">
                            <div class="font-semibold">{{ $d->workCenter?->code }} · {{ $d->workCenter?->name() }}</div>
                            <div class="text-(--color-ink-muted)">{{ DateFormat::format($d->starts_at) }} {{ $d->starts_at->format('H:i') }} — {{ $d->reason }}</div>
                        </div>
                        @if ($canFloor)
                            <form method="POST" action="{{ route('production.maintenance.repaired', $d) }}" class="flex flex-wrap items-end gap-2">
                                @csrf
                                <x-ui.field name="ends_at" :id="'rep-'.$d->id" type="datetime-local" :label="__('production::field.down_ends_at')" :value="$nowLocal" required />
                                <x-ui.button type="submit" tone="primary" icon="check">{{ __('production::action.mark_repaired') }}</x-ui.button>
                            </form>
                        @endif
                    </div>
                @endforeach
            </div>
        </section>
    @endif

    <section data-boxed class="overflow-x-auto rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
        <h2 class="mb-3 font-semibold">{{ __('production::section.mp_plans') }}</h2>
        @if ($plans === [])
            <p class="text-sm text-(--color-ink-muted)">{{ __('production::message.mp_none') }}</p>
        @else
            <div role="table" aria-label="{{ __('production::section.mp_plans') }}" class="grid text-sm" style="grid-template-columns: 6rem minmax(10rem, 1.5fr) 9rem 7rem 6rem 9rem minmax(14rem, 2fr); min-width: 64rem">
                    <div role="row" class="contents">
                        <div role="columnheader" class="px-2 py-1 text-start text-2xs uppercase text-(--color-ink-muted)">{{ __('production::field.work_center') }}</div>
                        <div role="columnheader" class="px-2 py-1 text-start text-2xs uppercase text-(--color-ink-muted)">{{ __('production::field.mp_name') }}</div>
                        <div role="columnheader" class="px-2 py-1 text-start text-2xs uppercase text-(--color-ink-muted)">{{ __('production::field.mp_every') }}</div>
                        <div role="columnheader" class="px-2 py-1 text-start text-2xs uppercase text-(--color-ink-muted)">{{ __('production::field.mp_last') }}</div>
                        <div role="columnheader" class="px-2 py-1 text-end text-2xs uppercase text-(--color-ink-muted)">{{ __('production::field.mp_run_hours') }}</div>
                        <div role="columnheader" class="px-2 py-1 text-start text-2xs uppercase text-(--color-ink-muted)">{{ __('production::field.mp_next') }}</div>
                        <div role="columnheader" class="px-2 py-1 text-start text-2xs uppercase text-(--color-ink-muted)">{{ __('production::field.action') }}</div>
                    </div>
                    @foreach ($plans as $row)
                        <div role="row" class="contents" data-plan="{{ $row['plan']->id }}" data-plan-due="{{ $row['due'] ? '1' : '0' }}">
                            <div role="cell" class="px-2 py-1 border-t border-(--color-border) align-top">{{ $row['plan']->workCenter?->code }}</div>
                            <div role="cell" class="px-2 py-1 border-t border-(--color-border) align-top">{{ $row['plan']->name }} <span class="text-(--color-ink-muted)">({{ $row['plan']->duration_minutes }} {{ __('production::field.minutes') }})</span></div>
                            <div role="cell" class="px-2 py-1 border-t border-(--color-border) align-top">
                                @if ($row['plan']->every_days){{ __('production::field.mp_every_days', ['n' => $row['plan']->every_days]) }}@endif
                                @if ($row['plan']->every_days && $row['plan']->every_run_hours) · @endif
                                @if ($row['plan']->every_run_hours){{ __('production::field.mp_every_hours', ['n' => rtrim(rtrim((string) $row['plan']->every_run_hours, '0'), '.')]) }}@endif
                            </div>
                            <div role="cell" class="px-2 py-1 border-t border-(--color-border) align-top">{{ $row['last'] ? DateFormat::format($row['last']) : '—' }}</div>
                            <div role="cell" class="num px-2 py-1 text-end border-t border-(--color-border) align-top">{{ $row['run_hours'] }}</div>
                            <div role="cell" class="px-2 py-1 border-t border-(--color-border) align-top">
                                @if ($row['scheduled'])
                                    <span class="rounded-full bg-(--color-badge-info-bg) px-2 py-0.5 text-2xs text-(--color-badge-info-ink)">{{ __('production::field.mp_scheduled') }} {{ DateFormat::format($row['scheduled']) }}</span>
                                @elseif ($row['due'])
                                    <span class="rounded-full bg-(--color-badge-danger-bg) px-2 py-0.5 text-2xs text-(--color-badge-danger-ink)">{{ __('production::field.mp_due') }}</span>
                                @else
                                    {{ $row['next_on'] ? DateFormat::format($row['next_on']) : '—' }}
                                @endif
                            </div>
                            <div role="cell" class="px-2 py-1 border-t border-(--color-border) align-top">
                                @if ($canSetup)
                                    <form method="POST" action="{{ route('production.maintenance.service', $row['plan']) }}" class="flex flex-wrap items-end gap-2">
                                        @csrf
                                        <x-ui.field name="starts_at" :id="'svc-'.$row['plan']->id" type="datetime-local" :label="__('production::field.down_starts_at')" :value="$nowLocal" required />
                                        <x-ui.button type="submit" tone="secondary" icon="settings">{{ __('production::action.book_service') }}</x-ui.button>
                                    </form>
                                    <form method="POST" action="{{ route('production.maintenance.plan_toggle', $row['plan']) }}" class="mt-1">
                                        @csrf
                                        <button type="submit" class="text-xs text-(--color-link)">{{ __('production::action.turn_off') }}</button>
                                    </form>
                                @endif
                            </div>
                        </div>
                    @endforeach
            </div>
        @endif
    </section>

    <div class="mt-4 grid gap-4 lg:grid-cols-2">
        @if ($canFloor && $centerOptions !== [])
            <section data-boxed class="rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
                <h2 class="mb-3 font-semibold">{{ __('production::section.log_breakdown') }}</h2>
                <form method="POST" action="{{ route('production.maintenance.breakdown') }}" class="grid gap-3" data-breakdown-form>
                    @csrf
                    <x-ui.select name="work_center_id" id="bd-center" :label="__('production::field.work_center')" placeholder="—" :options="$centerOptions" required />
                    <x-ui.field name="starts_at" id="bd-start" type="datetime-local" :label="__('production::field.down_starts_at')" :value="$nowLocal" required />
                    <x-ui.field name="reason" id="bd-reason" :label="__('production::field.down_reason')" maxlength="300" required />
                    <div><x-ui.button type="submit" tone="primary"><x-ui.icon name="alert-triangle" :size="16" class="shrink-0" /> {{ __('production::action.log_breakdown') }}</x-ui.button></div>
                </form>
            </section>
        @endif
        @if ($canSetup && $centerOptions !== [])
            <section data-boxed class="rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
                <h2 class="mb-3 font-semibold">{{ __('production::section.new_mp') }}</h2>
                <form method="POST" action="{{ route('production.maintenance.plan_store') }}" class="grid gap-3 sm:grid-cols-2" data-plan-form>
                    @csrf
                    <x-ui.select name="work_center_id" id="mp-center" :label="__('production::field.work_center')" placeholder="—" :options="$centerOptions" required />
                    <x-ui.field name="name" id="mp-name" :label="__('production::field.mp_name')" maxlength="120" required />
                    <x-ui.field name="every_days" id="mp-days" type="number" numeric step="1" min="1" :label="__('production::field.mp_every_days_field')" />
                    <x-ui.field name="every_run_hours" id="mp-hours" type="number" numeric step="1" min="1" :label="__('production::field.mp_every_hours_field')" />
                    <x-ui.field name="duration_minutes" id="mp-minutes" type="number" numeric step="1" min="1" :label="__('production::field.mp_duration')" value="60" required />
                    <x-ui.field name="last_done_on" id="mp-last" type="date" :label="__('production::field.mp_last')" />
                    <div class="sm:col-span-2"><x-ui.button type="submit" tone="primary" icon="plus">{{ __('production::action.new_mp') }}</x-ui.button></div>
                </form>
            </section>
        @endif
    </div>

    <section data-boxed class="mt-4 overflow-x-auto rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
        <h2 class="mb-3 font-semibold">{{ __('production::section.recent_downtime') }}</h2>
        @if ($recent->isEmpty())
            <p class="text-sm text-(--color-ink-muted)">{{ __('production::message.down_none') }}</p>
        @else
            <div role="table" aria-label="{{ __('production::section.recent_downtime') }}" class="grid text-sm" style="grid-template-columns: 6rem 8rem 9rem 9rem 6rem minmax(10rem, 1fr); min-width: 52rem">
                    <div role="row" class="contents">
                        <div role="columnheader" class="px-2 py-1 text-start text-2xs uppercase text-(--color-ink-muted)">{{ __('production::field.work_center') }}</div>
                        <div role="columnheader" class="px-2 py-1 text-start text-2xs uppercase text-(--color-ink-muted)">{{ __('production::field.down_kind') }}</div>
                        <div role="columnheader" class="px-2 py-1 text-start text-2xs uppercase text-(--color-ink-muted)">{{ __('production::field.down_starts_at') }}</div>
                        <div role="columnheader" class="px-2 py-1 text-start text-2xs uppercase text-(--color-ink-muted)">{{ __('production::field.down_ends_at') }}</div>
                        <div role="columnheader" class="px-2 py-1 text-end text-2xs uppercase text-(--color-ink-muted)">{{ __('production::field.down_length') }}</div>
                        <div role="columnheader" class="px-2 py-1 text-start text-2xs uppercase text-(--color-ink-muted)">{{ __('production::field.down_reason') }}</div>
                    </div>
                    @foreach ($recent as $d)
                        <div role="row" class="contents" data-downtime="{{ $d->kind }}">
                            <div role="cell" class="px-2 py-1 border-t border-(--color-border)">{{ $d->workCenter?->code }}</div>
                            <div role="cell" class="px-2 py-1 border-t border-(--color-border)">{{ __('production::field.down_kind_'.$d->kind) }}</div>
                            <div role="cell" class="px-2 py-1 border-t border-(--color-border)">{{ DateFormat::format($d->starts_at) }} {{ $d->starts_at->format('H:i') }}</div>
                            <div role="cell" class="px-2 py-1 border-t border-(--color-border)">{{ $d->ends_at ? DateFormat::format($d->ends_at).' '.$d->ends_at->format('H:i') : __('production::field.down_still') }}</div>
                            <div role="cell" class="num px-2 py-1 text-end border-t border-(--color-border)">{{ $hm((int) floor((($d->ends_at ?? now())->getTimestamp() - $d->starts_at->getTimestamp()) / 60)) }}</div>
                            <div role="cell" class="px-2 py-1 border-t border-(--color-border)">{{ $d->reason }}</div>
                        </div>
                    @endforeach
            </div>
            <x-ui.pager :rows="$recent" />
            <x-ui.list-totals :rows="$recent" />
        @endif
    </section>
</x-layouts.app>
