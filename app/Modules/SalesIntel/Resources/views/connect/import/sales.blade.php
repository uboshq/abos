{{--
    ⭐ বিক্রয়ের ফাইল তোলা — পরিকল্পনার গ-৬ (মালিক, ৭ ডিসেম্বর ২০২৬); চেহারা আমদানির পাতার (নমুনা v4-এর পর্দা ২১) হুবহু।
    ⓘ ধাপ: কার ফাইল আর কী ধরন → ফাইল → কলাম মেলানো (দরকার হলে) → দেখে নিন → আনুন।
      দেখার পরে চারটা সংখ্যা (ঢুকবে · অপেক্ষায় · থামবে · মোট সারি), তারপর এন্ট্রিগুলো — থামবে আগে, কারণসহ। একটাও "থামবে" থাকলে "আনুন" বন্ধ।
--}}
@php
    use App\Modules\SalesIntel\Services\Connect\SalesFile;

    $columnsStep = $state && $state['missing'] !== [];
    $step = $state ? ($columnsStep ? 3 : 4) : 1;
    $tone = ['ready' => 'success', 'waiting' => 'pending', 'stop' => 'danger'];
    $tiles = $state && ! $columnsStep ? [
        ['n' => $state['counts']['ready'], 'label' => __('sales_intel::import.sales.tile.ready'), 'ink' => 'var(--color-badge-success-ink)'],
        ['n' => $state['counts']['waiting'], 'label' => __('sales_intel::import.sales.tile.waiting'), 'ink' => 'var(--color-badge-pending-ink)'],
        ['n' => $state['counts']['stop'], 'label' => __('sales_intel::import.sales.tile.stop'), 'ink' => 'var(--color-badge-danger-ink)'],
        ['n' => $state['rows'], 'label' => __('sales_intel::import.sales.tile.rows'), 'ink' => 'var(--color-badge-info-ink)'],
    ] : [];
    $blocked = $state && ! $columnsStep && ($state['counts']['stop'] > 0 || $state['rows'] === 0);
@endphp

<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('sales_intel::import.sales.title') }}</x-slot:title>

    <div class="space-y-4">
        <div class="flex flex-wrap items-center gap-3">
            <h1 class="flex items-center gap-2 text-xl font-bold text-(--color-page-title,var(--color-ink))">
                {{ __('sales_intel::import.sales.title') }}
                <x-ui.page-info :text="__('sales_intel::import.sales.info', ['max' => number_format($maxRows)])" />
            </h1>
            <div class="ms-auto flex flex-wrap gap-2">
                @can('sales_intel.master.manage')
                    <x-ui.button tone="secondary" :href="route('sales_intel.connect.import')">{{ __('sales_intel::import.sales.masters') }}</x-ui.button>
                @endcan
                <x-ui.button tone="secondary" icon="download" :href="route('sales_intel.connect.sales_file.template')">{{ __('sales_intel::import.sales.template') }}</x-ui.button>
            </div>
        </div>

        @if (session('saved'))
            <div role="status" class="rounded-(--radius-field) bg-(--color-badge-success-bg) px-3 py-2 text-sm text-(--color-badge-success-ink)">{{ session('saved') }}</div>
        @endif
        <x-ui.errors />

        <ol class="flex flex-wrap gap-2 text-sm" aria-label="{{ __('sales_intel::import.steps') }}">
            @foreach ([1 => __('sales_intel::import.sales.connection'),
                       2 => $state ? __('sales_intel::import.step.file_named', ['file' => $state['file']]) : __('sales_intel::import.step.file'),
                       3 => __('sales_intel::import.sales.step_columns'),
                       4 => __('sales_intel::import.step.check'),
                       5 => __('sales_intel::import.step.bring')] as $n => $label)
                @php $done = $n < $step; $on = $n === $step; @endphp
                <li @if ($on) aria-current="step" @endif
                    class="flex items-center gap-2 rounded-full border px-3 py-1 {{ $on ? 'border-(--color-brand-500) font-semibold' : 'border-(--color-border)' }} {{ $done ? 'text-(--color-badge-success-ink)' : '' }}">
                    <span aria-hidden="true" class="grid size-5 place-items-center rounded-full text-xs {{ $done ? 'bg-(--color-badge-success-bg)' : 'bg-(--color-surface-muted)' }}">{{ $done ? '✓' : $n }}</span>
                    <span class="max-w-72 truncate" title="{{ $label }}">{{ $label }}</span>
                </li>
            @endforeach
        </ol>

        @if (! $state)
            @if ($keys === [])
                <x-ui.empty-state :message="__('sales_intel::import.sales.no_connection')">
                    <x-ui.button tone="primary" :href="route('sales_intel.connect.keys')">{{ __('sales_intel::menu.api') }}</x-ui.button>
                </x-ui.empty-state>
            @else
                <form method="POST" action="{{ route('sales_intel.connect.sales_file.check') }}" enctype="multipart/form-data"
                      data-boxed class="flex flex-wrap items-end gap-3 rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
                    @csrf
                    <div class="w-72">
                        <x-ui.select name="key" :label="__('sales_intel::import.sales.connection')" :options="$keys" :selected="old('key')" required />
                    </div>
                    <div class="w-56">
                        <x-ui.select name="kind" :label="__('sales_intel::import.sales.kind')" :options="$kinds" :selected="old('kind', 'secondary')" required />
                    </div>
                    <label class="flex min-w-72 flex-1 flex-col gap-1 text-sm" for="si-sales-file">
                        <span>{{ __('sales_intel::import.file_label') }}</span>
                        <x-ui.file-input id="si-sales-file" name="file" accept=".csv,text/csv,text/plain" required />
                    </label>
                    <x-ui.button type="submit" tone="primary" icon="search">{{ __('sales_intel::import.check') }}</x-ui.button>
                </form>
            @endif
        @elseif ($columnsStep)
            {{-- ⭐ কলাম মেলানো — ডিপোর নিজের Excel; একবার মেলালে সংযোগে মনে থাকে --}}
            <form method="POST" action="{{ route('sales_intel.connect.sales_file.columns') }}"
                  data-boxed class="space-y-3 rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
                @csrf
                <h2 class="text-base font-semibold">{{ __('sales_intel::import.sales.columns_title') }}</h2>
                <p class="text-sm text-(--color-ink-muted)">{{ __('sales_intel::import.sales.columns_info') }}</p>
                <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
                    @foreach (SalesFile::FIELDS as $field => $required)
                        <label class="flex flex-col gap-1 text-sm">
                            <span>{{ __('sales_intel::import.sales.field.'.$field) }}@if ($required)<span aria-hidden="true" class="text-(--color-badge-danger-ink)"> *</span>@endif</span>
                            <select name="map[{{ $field }}]" @required($required)
                                class="h-9 rounded-(--radius-field) border border-(--color-border) bg-(--color-surface-card) px-2 text-sm text-(--color-ink)">
                                <option value="">{{ __('sales_intel::import.sales.not_in_file') }}</option>
                                @foreach ($state['headers'] as $h)
                                    <option value="{{ $h }}" @selected(($state['map'][$field] ?? null) === $h)>{{ $h }}</option>
                                @endforeach
                            </select>
                        </label>
                    @endforeach
                </div>
                <div class="flex flex-wrap justify-end gap-2">
                    <x-ui.button type="submit" tone="primary">{{ __('sales_intel::import.sales.save_columns') }}</x-ui.button>
                </div>
            </form>
            <form method="POST" action="{{ route('sales_intel.connect.sales_file.reset') }}">
                @csrf
                <x-ui.button type="submit" tone="secondary">{{ __('sales_intel::import.new_file') }}</x-ui.button>
            </form>
        @else
            <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
                @foreach ($tiles as $t)
                    <div data-boxed class="rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
                        <b class="block text-3xl font-bold tabular-nums" style="color: {{ $t['ink'] }}">{{ number_format($t['n']) }}</b>
                        <p class="mt-1 text-sm text-(--color-ink-muted)">{{ $t['label'] }}</p>
                    </div>
                @endforeach
            </div>

            <div data-boxed class="overflow-x-auto rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card)">
                <table class="w-full text-sm">
                    <caption class="sr-only">{{ __('sales_intel::import.sales.entries_caption') }}</caption>
                    <thead class="bg-(--color-surface-muted) text-xs text-(--color-ink-muted)">
                        <tr>
                            <th scope="col" class="px-3 py-2 text-start">{{ __('sales_intel::import.sales.lines') }}</th>
                            <th scope="col" class="px-3 py-2 text-start">{{ __('sales_intel::import.sales.date') }}</th>
                            <th scope="col" class="px-3 py-2 text-start">{{ __('sales_intel::import.sales.field.distributor') }}</th>
                            <th scope="col" class="px-3 py-2 text-start">{{ __('sales_intel::import.sales.field.sr') }}</th>
                            <th scope="col" class="px-3 py-2 text-start">{{ __('sales_intel::import.sales.field.outlet') }}</th>
                            <th scope="col" class="px-3 py-2 text-end">{{ __('sales_intel::import.sales.items') }}</th>
                            <th scope="col" class="px-3 py-2 text-start">{{ __('sales_intel::import.will') }}</th>
                            <th scope="col" class="px-3 py-2 text-start">{{ __('sales_intel::import.sales.reasons') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($state['entries'] as $e)
                            <tr class="border-t border-(--color-border)">
                                <td class="px-3 py-2 tabular-nums">{{ $e['lines'][0] }}@if (count($e['lines']) > 1)–{{ end($e['lines']) }}@endif</td>
                                <td class="px-3 py-2 tabular-nums">{{ $e['date'] }}</td>
                                <td class="px-3 py-2" translate="no">{{ $e['distributor'] }}</td>
                                <td class="px-3 py-2" translate="no">{{ $e['sr'] }}</td>
                                <td class="px-3 py-2" translate="no">{{ $e['outlet'] }}</td>
                                <td class="px-3 py-2 text-end tabular-nums">{{ $e['items'] }}</td>
                                <td class="px-3 py-2"><x-ui.badge :tone="$tone[$e['will']]">{{ __('sales_intel::import.sales.will.'.$e['will']) }}</x-ui.badge></td>
                                <td class="min-w-64 px-3 py-2 break-words {{ $e['will'] === 'stop' ? 'text-(--color-badge-danger-ink)' : '' }}">{{ $e['why'] === [] ? '—' : implode(' · ', $e['why']) }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="8" class="px-3 py-8 text-center text-(--color-ink-muted)">{{ __('sales_intel::import.sales.no_entries') }}</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            <div data-boxed class="flex flex-wrap items-center gap-3 rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
                <div class="me-auto">
                    <small class="block text-sm text-(--color-ink-muted)">
                        {{ $blocked ? __('sales_intel::import.sales.blocked', ['n' => $state['counts']['stop']]) : __('sales_intel::import.sales.ready_line', $state['counts']) }}
                    </small>
                </div>
                <form method="POST" action="{{ route('sales_intel.connect.sales_file.reset') }}">
                    @csrf
                    <x-ui.button type="submit" tone="secondary">{{ __('sales_intel::import.new_file') }}</x-ui.button>
                </form>
                <form method="POST" action="{{ route('sales_intel.connect.sales_file.store') }}">
                    @csrf
                    <input type="hidden" name="token" value="{{ $state['token'] }}">
                    <x-ui.button type="submit" tone="primary" :disabled="$blocked" :aria-disabled="$blocked ? 'true' : null">{{ __('sales_intel::import.sales.bring') }}</x-ui.button>
                </form>
            </div>
        @endif
    </div>
</x-layouts.app>
