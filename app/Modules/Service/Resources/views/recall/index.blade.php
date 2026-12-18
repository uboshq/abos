{{-- ⭐ সার্ভিসের ফাঁক ১০৮ — রিকল/প্রচারের SMS ([[RecallController]], [[RecallDesk]]) --}}
<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('service::field.recall_title') }}</x-slot:title>

    <x-ui.page-header :title="__('service::field.recall_title')" :subtitle="__('service::field.recall_hint', ['max' => $max])" />

    <form method="GET" data-recall-find class="mb-4 grid gap-3 rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4 sm:grid-cols-5">
        <x-ui.field name="brand" :label="__('service::field.brand')" :value="$filters['brand'] ?? ''" required />
        <x-ui.field name="model" :label="__('service::field.model')" :value="$filters['model'] ?? ''" />
        <x-ui.field name="serial_from" :label="__('service::field.recall_serial_from')" :value="$filters['serial_from'] ?? ''" />
        <x-ui.field name="serial_to" :label="__('service::field.recall_serial_to')" :value="$filters['serial_to'] ?? ''" />
        <div class="flex items-end"><x-ui.button type="submit" tone="secondary">{{ __('service::field.recall_find') }}</x-ui.button></div>
    </form>

    @if ($who !== null)
        <section data-boxed data-recall-audience class="mb-4 rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
            <p class="mb-2 text-sm"><span class="font-semibold tabular-nums" data-recall-count>{{ $who['phones']->count() }}</span> {{ __('service::field.recall_will_get') }}
                · <span class="text-(--color-ink-muted)">{{ __('service::field.recall_opted_out', ['n' => $who['opted_out']]) }}</span></p>
            <ul class="mb-3 max-h-40 overflow-y-auto text-xs text-(--color-ink-muted)">
                @foreach ($who['phones']->take(20) as $p)
                    <li>{{ $p['name'] }} · {{ $p['device'] }}</li>
                @endforeach
            </ul>
            @if ($who['phones']->isNotEmpty())
                <form method="POST" action="{{ route('service.recall.store') }}" data-recall-send class="grid gap-3">
                    @csrf
                    @foreach (['brand', 'model', 'serial_from', 'serial_to'] as $k)
                        <input type="hidden" name="{{ $k }}" value="{{ $filters[$k] ?? '' }}">
                    @endforeach
                    <div>
                        <label for="recall-message" class="text-sm font-medium">{{ __('service::field.recall_message') }}</label>
                        <textarea id="recall-message" name="message" rows="3" required maxlength="300"
                            class="mt-1 w-full rounded-(--radius-field) border border-(--color-border) bg-(--color-surface-card) px-3 py-2 text-sm">{{ old('message') }}</textarea>
                        <p class="text-xs text-(--color-ink-muted)">{{ __('service::field.recall_message_hint') }}</p>
                        @error('message')<p class="text-xs text-(--color-danger)">{{ $message }}</p>@enderror
                    </div>
                    @if ($perDay > 0 && $who['phones']->count() > $perDay)
                        <p data-recall-days class="text-sm text-(--color-ink-muted)">{{ __('service::field.recall_days', ['per' => $perDay, 'days' => (int) ceil($who['phones']->count() / $perDay)]) }}</p>
                    @endif
                    <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="confirm" value="1" required> {{ __('service::field.recall_confirm', ['n' => $who['phones']->count()]) }}</label>
                    <div><x-ui.button type="submit">{{ __('service::field.recall_send') }}</x-ui.button></div>
                </form>
            @endif
        </section>
    @endif

    <section data-boxed data-recall-history class="rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
        <h2 class="mb-2 font-semibold">{{ __('service::field.recall_history') }}</h2>
        <ul class="divide-y divide-(--color-border) text-sm">
            @forelse ($history as $r)
                <li class="py-1.5">
                    <span class="tabular-nums">{{ $r->created_at?->format('d/m/Y H:i') }}</span> · {{ trim($r->brand.' '.$r->model) }}
                    @if ($r->serial_from || $r->serial_to)
                        <span class="text-(--color-ink-muted)">({{ $r->serial_from }}–{{ $r->serial_to }})</span>
                    @endif
                    · {{ __('service::field.recall_sent_n', ['sent' => $r->sent, 'out' => $r->opted_out]) }}
                    <div class="text-xs text-(--color-ink-muted)">{{ $r->message }}</div>
                </li>
            @empty
                <li class="py-1.5 text-(--color-ink-muted)">{{ __('service::message.no_rows') }}</li>
            @endforelse
        </ul>
    </section>
</x-layouts.app>
