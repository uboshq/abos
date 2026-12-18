{{--
    নিজের রিপোর্ট — জিনিস বাছুন, তারপর কলাম, ভাগ, মাপ, তারিখ আর একটা ছাঁকনি ([[ReportBuilder]])। চাওয়াটা ঠিকানায়, তাই টুলবারের
    CSV/প্রিন্ট এই টেবিলটাই দেয়; ফল চালানোর মানুষের দেখার দেয়ালের ভিতরে।
--}}
<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('crm::builder.title') }}</x-slot:title>

    <x-slot:header>
        <x-ui.page-header :title="__('crm::builder.title')" :subtitle="__('crm::builder.title_note')" />
    </x-slot:header>

    @if (session('saved'))
        <div role="status"
             class="mb-4 rounded-(--radius-field) bg-(--color-badge-success-bg) px-3 py-2 text-sm
                    text-(--color-badge-success-ink)">
            {{ session('saved') }}
        </div>
    @endif

    <x-ui.errors />

    <form id="report-form" method="GET" action="{{ route('crm.builder.index') }}" class="mb-4 space-y-3">
        <section data-boxed class="grid gap-3 rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4 sm:grid-cols-3">
            <x-ui.select name="object" id="builder-object" :label="__('crm::builder.object')" required
                         :options="collect($objects)->mapWithKeys(fn ($o) => [$o => __('crm::builder.objects.' . $o)])->all()"
                         :selected="$settings['object'] ?? request('object')" />
            @if ($settings)
                @php($f = $fields[$settings['object']])
                <x-ui.select name="group" id="builder-group" :label="__('crm::builder.group')"
                             :options="collect($f)->filter(fn ($x) => $x['group'])->mapWithKeys(fn ($x, $k) => [$k => __('crm::builder.field.' . $settings['object'] . '.' . $k)])->all()"
                             :placeholder="__('crm::builder.no_group')" :selected="$settings['group']" />
                <x-ui.select name="measure" id="builder-measure" :label="__('crm::builder.measure')"
                             :options="['count' => __('crm::builder.count'), 'sum' => __('crm::builder.sum')]" :selected="$settings['measure']" />
                <x-ui.field name="from" type="date" :label="__('crm::builder.from')" :value="$settings['from']" />
                <x-ui.field name="to" type="date" :label="__('crm::builder.to')" :value="$settings['to']" />
                <div class="grid grid-cols-2 gap-2">
                    <x-ui.select name="where_field" id="builder-where" :label="__('crm::builder.where')"
                                 :options="collect($f)->reject(fn ($x) => $x['type'] === 'date')->mapWithKeys(fn ($x, $k) => [$k => __('crm::builder.field.' . $settings['object'] . '.' . $k)])->all()"
                                 :placeholder="__('crm::builder.no_where')" :selected="$settings['where_field']" />
                    <x-ui.field name="where_value" :label="__('crm::builder.equals')" maxlength="120" :value="$settings['where_value']" />
                </div>
                <fieldset class="sm:col-span-3">
                    <legend class="mb-1 text-sm font-medium">{{ __('crm::builder.columns') }}</legend>
                    <div class="flex flex-wrap gap-3 text-sm">
                        @foreach ($f as $key => $x)
                            <label class="flex items-center gap-1">
                                <input type="checkbox" name="columns[]" value="{{ $key }}" @checked(in_array($key, $settings['columns'], true))>
                                {{ __('crm::builder.field.' . $settings['object'] . '.' . $key) }}
                            </label>
                        @endforeach
                    </div>
                </fieldset>
            @endif
        </section>
        <x-ui.button type="submit" tone="primary">{{ $settings ? __('crm::builder.run') : __('crm::builder.next') }}</x-ui.button>
    </form>

    @if ($settings)
        <div data-boxed data-builder-result class="mb-4 overflow-hidden rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card)">
            <form id="list-form" method="GET" class="contents">
                <x-ui.toolbar :title="__('crm::builder.objects.' . $settings['object'])" :columns="$columns" :search="false" :filter="false" :share="false"
                              :count="$totals ? __('crm::builder.total_rows', ['count' => $totals['count']]) . ($totals['total'] !== null ? ' · ' . \App\Core\Support\Money::format($totals['total']) : '') : null" />
            </form>
            @if ($grouped !== null)
                <x-ui.table :rows="$grouped" :columns="$columns" :empty="__('crm::builder.empty')" />
            @else
                <x-ui.table :rows="$rows" :columns="$columns" :empty="__('crm::builder.empty')" />
                <x-ui.pager :rows="$rows" />
            @endif
        </div>

        <form method="POST" action="{{ route('crm.builder.save') }}" class="mb-6 flex flex-wrap items-end gap-3">
            @csrf
            @foreach (['object', 'group', 'measure', 'from', 'to', 'where_field', 'where_value'] as $k)
                @if ($settings[$k] !== null)
                    <input type="hidden" name="{{ $k }}" value="{{ $settings[$k] }}">
                @endif
            @endforeach
            @foreach ($settings['columns'] as $c)
                <input type="hidden" name="columns[]" value="{{ $c }}">
            @endforeach
            <x-ui.field name="name" :label="__('crm::builder.save_as')" required maxlength="120" />
            <label class="flex items-center gap-2 text-sm">
                <input type="hidden" name="shared" value="0">
                <input type="checkbox" name="shared" value="1"> {{ __('crm::builder.share') }}
            </label>
            <x-ui.button type="submit" tone="secondary">{{ __('crm::builder.save') }}</x-ui.button>
        </form>
    @endif

    <section data-boxed class="rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
        <h2 class="mb-2 font-semibold">{{ __('crm::builder.saved_title') }}</h2>
        @if ($saved->isEmpty())
            <x-ui.empty-state :message="__('crm::builder.saved_none')" />
        @else
            <table class="ui-list w-full text-sm">
                <thead>
                    <tr>
                        <th scope="col" class="text-left">{{ __('crm::builder.save_as') }}</th>
                        <th scope="col" class="text-left">{{ __('crm::builder.object') }}</th>
                        <th scope="col" class="text-left">{{ __('crm::builder.whose') }}</th>
                        <th scope="col" class="text-left">{{ __('crm::builder.every') }}</th>
                        <th scope="col" class="text-right"><span class="sr-only">{{ __('crm::builder.forget') }}</span></th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($saved as $report)
                        <tr data-saved-report="{{ $report->public_id }}">
                            <td><a class="text-(--color-link) hover:underline" href="{{ route('crm.builder.open', $report->id) }}">{{ $report->name }}</a></td>
                            <td>{{ __('crm::builder.objects.' . $report->object) }}</td>
                            <td>{{ $report->is_shared ? __('crm::builder.shared') : __('crm::builder.mine') }}</td>
                            <td>
                                @php($mine = $every->get($report->id))
                                <form method="POST" action="{{ route('crm.builder.every', $report->id) }}" class="flex items-end gap-2">
                                    @csrf
                                    <x-ui.select name="frequency" :id="'every-' . $report->id" :label="__('crm::builder.every')" :options="['off' => __('crm::builder.every_off'), 'daily' => __('crm::builder.every_daily'), 'weekly' => __('crm::builder.every_weekly'), 'monthly' => __('crm::builder.every_monthly')]" :selected="$mine?->is_active ? $mine->frequency : 'off'" />
                                    <x-ui.button type="submit" tone="secondary">{{ __('crm::builder.every_set') }}</x-ui.button>
                                </form>
                                @if ($mine && ! $mine->is_active)
                                    <x-ui.badge tone="danger">{{ __('crm::builder.every_why.' . $mine->stopped_because) }}</x-ui.badge>
                                @endif
                            </td>
                            <td class="text-right">
                                @if ((int) $report->owner_user_id === (int) auth()->id())
                                    <form method="POST" action="{{ route('crm.builder.forget', $report->id) }}">
                                        @csrf
                                        <x-ui.button type="submit" tone="secondary">{{ __('crm::builder.forget') }}</x-ui.button>
                                    </form>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
            <x-ui.pager :rows="$saved" />
        @endif
    </section>
</x-layouts.app>
