{{-- ⭐ কর্মীর ব্যক্তিগত ব্লক সময় — এই সময়ে নতুন বুকিং বসে না --}}
<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('beauty::desk.block.title') }}</x-slot:title>

    <x-ui.page-header :title="__('beauty::desk.block.title')" />

    @if (session('saved'))
        <div role="status" class="mb-3 rounded-(--radius-field) bg-(--color-badge-success-bg) px-3 py-2 text-sm text-(--color-badge-success-ink)">{{ session('saved') }}</div>
    @endif

    <section data-boxed data-blocks-new class="rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
        <h2 class="mb-1 font-semibold">{{ __('beauty::desk.block.new') }}</h2>
        <p class="mb-3 text-xs text-(--color-ink-muted)">{{ __('beauty::desk.block.hint') }}</p>
        <form method="POST" action="{{ route('beauty.blocks.store') }}" class="grid gap-3 sm:grid-cols-5">
            @csrf
            <x-ui.select name="professional_id" :label="__('beauty::desk.professional')" :options="$pros" :selected="old('professional_id')" required />
            <x-ui.field name="date" type="date" :label="__('beauty::desk.block.date')" :value="old('date', now()->toDateString())" required />
            <x-ui.field name="from" type="time" :label="__('beauty::desk.block.from')" :value="old('from')" required />
            <x-ui.field name="to" type="time" :label="__('beauty::desk.block.to')" :value="old('to')" required />
            <x-ui.field name="reason" :label="__('beauty::desk.block.reason')" :value="old('reason')" required />
            <div class="sm:col-span-5"><x-ui.button type="submit" data-blocks-save>{{ __('beauty::desk.block.save') }}</x-ui.button></div>
        </form>
    </section>

    <section data-boxed data-blocks-list class="mt-4 rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
        <h2 class="mb-2 font-semibold">{{ __('beauty::desk.block.coming') }}</h2>
        @if ($blocks->isEmpty())
            <p class="text-sm text-(--color-ink-muted)">{{ __('beauty::desk.block.none') }}</p>
        @else
            <ul class="divide-y divide-(--color-border) text-sm">
                @foreach ($blocks as $b)
                    <li class="flex flex-wrap items-center justify-between gap-2 py-2" data-block="{{ $b['model']->public_id }}">
                        <span><b>{{ $b['pro'] }}</b> · <span class="tabular-nums">{{ $b['from']->format('d M, H:i') }}–{{ $b['to']->format('H:i') }}</span> · {{ $b['model']->reason }}</span>
                        <form method="POST" action="{{ route('beauty.blocks.destroy', $b['model']->public_id) }}">
                            @csrf
                            <x-ui.button type="submit" tone="danger" data-block-remove>{{ __('beauty::desk.block.remove') }}</x-ui.button>
                        </form>
                    </li>
                @endforeach
            </ul>
        @endif
    </section>
</x-layouts.app>
