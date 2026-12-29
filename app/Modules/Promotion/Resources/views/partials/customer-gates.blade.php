{{--
    ⭐ ক্রেতা-দরজা — জন্মদিন, রেফারেল, স্ট্যাম্প কার্ড ([[CustomerGates]])। ⓘ বসালে অফার কেবল তখনই খোলে।
    ⛔ বসানো/সরানো কেবল খসড়ায় — সই হয় দরজাসহ।
--}}
@php($gates = $offer->conditions->filter(fn ($c) => in_array($c->kind->value, ['birthday', 'referral', 'stamps'], true))->keyBy(fn ($c) => $c->kind->value))
@php($isDraft = $offer->status === \App\Modules\Promotion\Support\PromotionStatus::DRAFT)
<section data-boxed class="rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
    <h2 class="mb-1 font-semibold">{{ __('promotion::gates.title') }}</h2>
    <p class="mb-3 text-xs text-(--color-ink-muted)">{{ __('promotion::gates.hint') }}</p>

    @foreach (['birthday', 'referral', 'stamps'] as $kind)
        <div class="border-b border-(--color-border) py-2 text-sm">
            <div class="flex flex-wrap items-center justify-between gap-2">
                <span><b>{{ __('promotion::condition.'.$kind) }}</b> ·
                    @if ($gates->has($kind)){{ __('promotion::gates.is.'.$kind, ['n' => (int) $gates->get($kind)->value_from]) }}@else<span class="text-(--color-ink-muted)">{{ __('promotion::gates.off') }}</span>@endif
                </span>
                @if ($isDraft && $gates->has($kind))
                    @can('promotion.update')
                        <form method="POST" data-confirm="{{ __('core.sure.remove') }}" action="{{ route('promotion.gate.destroy', $offer) }}">
                            @csrf
                            @method('DELETE')
                            <input type="hidden" name="gate" value="{{ $kind }}">
                            <x-ui.button type="submit" tone="danger">{{ __('promotion::gates.clear') }}</x-ui.button>
                        </form>
                    @endcan
                @endif
            </div>
            @if ($isDraft)
                @can('promotion.update')
                    <form method="POST" action="{{ route('promotion.gate.store', $offer) }}" class="mt-2 flex flex-wrap items-end gap-2">
                        @csrf
                        <input type="hidden" name="gate" value="{{ $kind }}">
                        <div class="w-56"><x-ui.field name="gate_value" :id="'gate_'.$kind" type="number" :label="__('promotion::gates.value.'.$kind)" :value="$gates->has($kind) ? (int) $gates->get($kind)->value_from : null" required /></div>
                        <x-ui.button type="submit" tone="secondary">{{ __('promotion::gates.save') }}</x-ui.button>
                    </form>
                @endcan
            @endif
        </div>
    @endforeach
</section>
