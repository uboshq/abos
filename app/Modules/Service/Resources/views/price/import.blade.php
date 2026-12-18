{{-- ⭐ সার্ভিসের ফাঁক ১৩১ — দামের তালিকা ফাইল থেকে: তোলা → দেখা → বসানো ([[PriceImportController]]) --}}
<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('service::field.import_title') }}</x-slot:title>

    <x-ui.page-header :title="__('service::field.import_title')" :subtitle="__('service::field.import_hint', ['cols' => implode(', ', \App\Modules\Service\Services\PriceImport::COLUMNS)])" />

    <section data-boxed class="mb-4 rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
        <form method="POST" action="{{ route('service.price.import.preview') }}" enctype="multipart/form-data" class="flex flex-wrap items-end gap-3">
            @csrf
            <div class="w-72"><x-ui.field name="file" type="file" accept=".csv,.xlsx" :label="__('service::field.import_file')" required /></div>
            <x-ui.button type="submit" tone="secondary">{{ __('service::field.import_preview') }}</x-ui.button>
            <a class="text-sm text-(--color-link) hover:underline" href="{{ route('service.price.export') }}">{{ __('service::field.import_download') }}</a>
        </form>
        <x-ui.errors />
    </section>

    @if ($rows !== [])
        @php($bad = collect($rows)->filter(fn ($r) => $r['errors'] !== [])->count())
        <section data-boxed data-import-preview class="overflow-x-auto rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
            <p class="mb-2 text-sm">{{ __('service::field.import_summary', ['rows' => count($rows), 'new' => collect($rows)->whereNull('match')->count(), 'bad' => $bad]) }}</p>
            <table class="w-full text-sm">
                <thead><tr class="text-(--color-ink-muted)">
                    <th class="px-2 py-1 text-start">#</th>
                    <th class="px-2 py-1 text-start">{{ __('service::field.device') }}</th>
                    <th class="px-2 py-1 text-start">{{ __('service::field.price_name') }}</th>
                    <th class="px-2 py-1 text-end">{{ __('service::field.labour_price') }}</th>
                    <th class="px-2 py-1 text-start"></th>
                </tr></thead>
                <tbody>
                    @foreach ($rows as $r)
                        <tr class="border-t border-(--color-border)" data-import-row="{{ $r['errors'] === [] ? 'ok' : 'bad' }}">
                            <td class="px-2 py-1">{{ $r['line'] }}</td>
                            <td class="px-2 py-1">{{ trim(implode(' · ', array_filter([$r['data']['device_type'], $r['data']['brand'], $r['data']['model']]))) ?: '—' }}</td>
                            <td class="px-2 py-1">{{ $r['data']['name'] }}</td>
                            <td class="px-2 py-1 text-end tabular-nums">{{ $r['data']['labour_price'] }}</td>
                            <td class="px-2 py-1">
                                @if ($r['errors'] !== [])
                                    <span class="text-(--color-danger)">{{ implode(' ', $r['errors']) }}</span>
                                @else
                                    <x-ui.badge :tone="$r['match'] ? 'info' : 'success'">{{ $r['match'] ? __('service::field.import_update') : __('service::field.import_new') }}</x-ui.badge>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
            @if ($bad === 0)
                <form method="POST" action="{{ route('service.price.import.run') }}" class="mt-3">
                    @csrf
                    <x-ui.button type="submit" tone="primary">{{ __('service::field.import_run') }}</x-ui.button>
                </form>
            @endif
        </section>
    @endif
</x-layouts.app>
