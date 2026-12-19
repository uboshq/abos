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
                         :options="collect($objects)->mapWithKeys(fn ($o) => [$o => $objectLabels[$o]])->all()"
                         :selected="$settings['object'] ?? request('object')" />
            @if ($settings)
                @php($f = $fields[$settings['object']])
                <x-ui.select name="group" id="builder-group" :label="__('crm::builder.group')"
                             :options="collect($f)->filter(fn ($x) => $x['group'])->mapWithKeys(fn ($x, $k) => [$k => $x['label']])->all()"
                             :placeholder="__('crm::builder.no_group')" :selected="$settings['group']" />
                <x-ui.select name="measure" id="builder-measure" :label="__('crm::builder.measure')"
                             :options="['count' => __('crm::builder.count'), 'sum' => __('crm::builder.sum')]" :selected="$settings['measure']" />
                <x-ui.field name="from" type="date" :label="__('crm::builder.from')" :value="$settings['from']" />
                <x-ui.field name="to" type="date" :label="__('crm::builder.to')" :value="$settings['to']" />
                <div class="grid grid-cols-2 gap-2">
                    <x-ui.select name="where_field" id="builder-where" :label="__('crm::builder.where')"
                                 :options="collect($f)->reject(fn ($x) => $x['type'] === 'date')->mapWithKeys(fn ($x, $k) => [$k => $x['label']])->all()"
                                 :placeholder="__('crm::builder.no_where')" :selected="$settings['where_field']" />
                    <x-ui.field name="where_value" :label="__('crm::builder.equals')" maxlength="120" :value="$settings['where_value']" />
                </div>
                <fieldset class="sm:col-span-3">
                    <legend class="mb-1 text-sm font-medium">{{ __('crm::builder.columns') }}</legend>
                    <div class="flex flex-wrap gap-3 text-sm">
                        @foreach ($f as $key => $x)
                            <label class="flex items-center gap-1">
                                <input type="checkbox" name="columns[]" value="{{ $key }}" @checked(in_array($key, $settings['columns'], true))>
                                {{ $x['label'] }}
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
                <x-ui.toolbar :title="($objectLabels[$settings['object']] ?? $settings['object'])" :columns="$columns" :search="false" :filter="false" :share="false"
                              :count="$totals ? __('crm::builder.total_rows', ['count' => $totals['count']]) : null" />
            </form>
            @if ($grouped !== null)
                <x-ui.table :rows="$grouped" :columns="$columns" :grand="$grand" :empty="__('crm::builder.empty')" />
            @else
                {{-- ⓘ টাকার ঘরের সর্বমোট (সব পাতার, ReportBuilder::totals) টেবিলের নিজের শেষ সারিতে; ঘরটা না বাছলে যোগ দেখানোর জায়গা নেই --}}
                <x-ui.table :rows="$rows" :columns="$columns" :grand="$grand" :empty="__('crm::builder.empty')" />
                <x-ui.pager :rows="$rows" />
                <x-ui.list-totals :rows="$rows" />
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
        {{-- ⓘ রাখা রিপোর্ট — x-ui.table, ⋮ থেকে খোলা আর ভুলে যাওয়া; কত দিন পরপর পাঠানো সারির ঘরে --}}
        <x-ui.table :rows="$saved" :empty="__('crm::builder.saved_none')"
                    :row-attributes="fn ($r) => ['data-saved-report' => $r->public_id]"
                    :row-menu="fn ($r) => view('crm::builder.saved-menu', ['report' => $r])" :columns="[
            ['key' => 'name', 'label' => __('crm::builder.save_as'),
             'render' => fn ($r) => new \Illuminate\Support\HtmlString('<a class=\'text-(--color-link) hover:underline\' href=\''.e(route('crm.builder.open', $r->id)).'\'>'.e($r->name).'</a>')],
            ['key' => 'object', 'label' => __('crm::builder.object'), 'width' => '9rem', 'render' => fn ($r) => ($objectLabels[$r->object] ?? __('crm::builder.objects.'.$r->object))],
            ['key' => 'whose', 'label' => __('crm::builder.whose'), 'width' => '8rem', 'render' => fn ($r) => $r->is_shared ? __('crm::builder.shared') : __('crm::builder.mine')],
            ['key' => 'every', 'label' => __('crm::builder.every'), 'width' => '18rem', 'render' => fn ($r) => view('crm::builder.every-cell', ['report' => $r, 'mine' => $every->get($r->id)])],
        ]" />
        <div class="mt-3"><x-ui.pager :rows="$saved" /></div>
    </section>
</x-layouts.app>
