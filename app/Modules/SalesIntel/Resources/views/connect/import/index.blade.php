{{--
    ⭐ Excel আমদানি — নমুনা v4-এর পর্দা ২১ (মালিক, ৫ ডিসেম্বর ২০২৬)।
    ⓘ চার ধাপ এক পাতায়: কী আনবেন → ফাইল → দেখে নিন → আনুন। দেখার পরে চারটা সংখ্যা (নতুন · বদল · ভুল · মোট),
      তারপর যে সারিগুলো থামবে বা বদলাবে — কারণসহ। একটাও ভুল থাকলে "আনুন" বন্ধ।
--}}
@php
    use App\Modules\SalesIntel\Http\Controllers\Connect\MasterImportController;

    $kinds = collect($kindKeys ?? array_keys(MasterImportController::KINDS))->mapWithKeys(fn ($k) => [$k => __('sales_intel::import.kind.'.$k)])->all();
    $step = $checked ? 3 : 1;
    $tone = ['new' => 'success', 'update' => 'pending', 'stop' => 'danger'];
    $tiles = $checked ? [
        ['n' => $checked['counts']['new'], 'label' => __('sales_intel::import.tile.new', ['what' => $kinds[$checked['kind']]]), 'ink' => 'var(--color-badge-success-ink)', 'bg' => 'var(--color-badge-success-bg)'],
        ['n' => $checked['counts']['update'], 'label' => __('sales_intel::import.tile.update'), 'ink' => 'var(--color-badge-pending-ink)', 'bg' => 'var(--color-badge-pending-bg)'],
        ['n' => $checked['counts']['stop'], 'label' => __('sales_intel::import.tile.stop'), 'ink' => 'var(--color-badge-danger-ink)', 'bg' => 'var(--color-badge-danger-bg)'],
        ['n' => $checked['total'], 'label' => __('sales_intel::import.tile.total'), 'ink' => 'var(--color-badge-info-ink)', 'bg' => 'var(--color-badge-info-bg)'],
    ] : [];
    $blocked = $checked && ($checked['counts']['stop'] > 0 || $checked['truncated'] || $checked['total'] === 0);
@endphp

<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('sales_intel::menu.import') }}</x-slot:title>

    <div class="space-y-4">
        <div class="flex flex-wrap items-center gap-3">
            <h1 class="flex items-center gap-2 text-xl font-bold text-(--color-page-title,var(--color-ink))">
                {{ __('sales_intel::menu.import') }}
                <x-ui.page-info :text="__('sales_intel::import.info', ['max' => number_format($maxRows)])" />
            </h1>
            <div class="ms-auto flex flex-wrap gap-2">
                @can('sales_intel.entry.create')
                    <x-ui.button tone="secondary" :href="route('sales_intel.connect.sales_file')">{{ __('sales_intel::import.sales.open') }}</x-ui.button>
                @endcan
                <x-ui.button tone="secondary" icon="download" :href="route('sales_intel.connect.import.template', $kind)">
                    {{ __('sales_intel::import.template', ['what' => $kinds[$kind]]) }}
                </x-ui.button>
            </div>
        </div>

        @if (session('saved'))
            <div role="status" class="rounded-(--radius-field) bg-(--color-badge-success-bg) px-3 py-2 text-sm text-(--color-badge-success-ink)">{{ session('saved') }}</div>
        @endif
        <x-ui.errors />

        {{-- ধাপের সারি --}}
        <ol class="flex flex-wrap gap-2 text-sm" aria-label="{{ __('sales_intel::import.steps') }}">
            @foreach ([1 => __('sales_intel::import.step.what', ['what' => $kinds[$kind]]),
                       2 => $checked ? __('sales_intel::import.step.file_named', ['file' => $checked['file']]) : __('sales_intel::import.step.file'),
                       3 => __('sales_intel::import.step.check'),
                       4 => __('sales_intel::import.step.bring')] as $n => $label)
                @php $done = $n < $step || ($n === 2 && $checked); $on = $n === $step; @endphp
                <li @if ($on) aria-current="step" @endif
                    class="flex items-center gap-2 rounded-full border px-3 py-1 {{ $on ? 'border-(--color-brand-500) font-semibold' : 'border-(--color-border)' }} {{ $done ? 'text-(--color-badge-success-ink)' : '' }}">
                    <span aria-hidden="true" class="grid size-5 place-items-center rounded-full text-xs {{ $done ? 'bg-(--color-badge-success-bg)' : 'bg-(--color-surface-muted)' }}">{{ $done ? '✓' : $n }}</span>
                    <span class="max-w-72 truncate" title="{{ $label }}">{{ $label }}</span>
                </li>
            @endforeach
        </ol>

        @unless ($checked)
            <form method="POST" action="{{ route('sales_intel.connect.import.check') }}" enctype="multipart/form-data"
                  data-boxed class="flex flex-wrap items-end gap-3 rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
                @csrf
                <div class="w-56">
                    <x-ui.select name="kind" :label="__('sales_intel::import.what')" :options="$kinds" :selected="old('kind', $kind)" required />
                </div>
                <label class="flex min-w-72 flex-1 flex-col gap-1 text-sm" for="si-import-file">
                    <span>{{ __('sales_intel::import.file_label') }}</span>
                    <x-ui.file-input id="si-import-file" name="file" accept=".csv,text/csv,text/plain" required />
                </label>
                <x-ui.button type="submit" tone="primary" icon="search">{{ __('sales_intel::import.check') }}</x-ui.button>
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
                    <caption class="sr-only">{{ __('sales_intel::import.rows_caption') }}</caption>
                    <thead class="bg-(--color-surface-muted) text-xs text-(--color-ink-muted)">
                        <tr>
                            <th scope="col" class="px-3 py-2 text-start">{{ __('sales_intel::import.row') }}</th>
                            @foreach (array_slice($checked['columns'], 0, 5) as $col)
                                <th scope="col" class="px-3 py-2 text-start" translate="no">{{ $col }}</th>
                            @endforeach
                            <th scope="col" class="px-3 py-2 text-start">{{ __('sales_intel::import.will') }}</th>
                            <th scope="col" class="px-3 py-2 text-start">{{ __('sales_intel::import.problem') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($checked['rows'] as $r)
                            <tr class="border-t border-(--color-border)">
                                <td class="px-3 py-2 tabular-nums">{{ $r['line'] }}</td>
                                @foreach (array_slice($checked['columns'], 0, 5) as $col)
                                    <td class="max-w-64 px-3 py-2 break-words">{{ ($r['data'][$col] ?? '') !== '' ? $r['data'][$col] : '—' }}</td>
                                @endforeach
                                <td class="px-3 py-2"><x-ui.badge :tone="$tone[$r['will']]">{{ __('sales_intel::import.will_'.$r['will']) }}</x-ui.badge></td>
                                <td class="min-w-64 px-3 py-2 break-words {{ $r['will'] === 'stop' ? 'text-(--color-badge-danger-ink)' : '' }}">
                                    {{ $r['will'] === 'stop' ? implode(' · ', $r['errors']) : __('sales_intel::import.code_exists') }}
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="{{ min(count($checked['columns']), 5) + 3 }}" class="px-3 py-8 text-center text-(--color-ink-muted)">{{ __('sales_intel::import.all_new') }}</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            <div data-boxed class="flex flex-wrap items-center gap-3 rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
                <div class="me-auto">
                    <small class="block text-sm text-(--color-ink-muted)">
                        {{ $blocked ? trans_choice('sales_intel::import.blocked', $checked['counts']['stop'], ['n' => $checked['counts']['stop']]) : __('sales_intel::import.ready') }}
                    </small>
                    <b class="text-2xl font-bold tabular-nums {{ $blocked ? 'text-(--color-badge-danger-ink)' : '' }}">
                        {{ number_format($blocked ? 0 : $checked['total']) }} / {{ number_format($checked['total']) }}
                    </b>
                </div>
                <form method="POST" action="{{ route('sales_intel.connect.import.reset') }}">
                    @csrf
                    <x-ui.button type="submit" tone="secondary">{{ __('sales_intel::import.new_file') }}</x-ui.button>
                </form>
                <form method="POST" action="{{ route('sales_intel.connect.import.store') }}">
                    @csrf
                    <input type="hidden" name="token" value="{{ $checked['token'] }}">
                    <x-ui.button type="submit" tone="primary" :disabled="$blocked" :aria-disabled="$blocked ? 'true' : null">{{ __('sales_intel::import.bring') }}</x-ui.button>
                </form>
            </div>
        @endunless
    </div>
</x-layouts.app>
