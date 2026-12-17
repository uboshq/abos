{{-- ⭐ CRM তৃতীয় ফাঁক ১৬ — লিড আর সুযোগের হাতবদল ([[HandoverController]]) --}}
<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('crm::handover.title') }}</x-slot:title>

    <x-slot:header>
        <x-ui.page-header :title="__('crm::handover.title')" :subtitle="__('crm::handover.title_note')" />
    </x-slot:header>

    <x-ui.errors />
    @if (session('saved'))
        <p class="mb-3 text-sm" role="status">{{ session('saved') }}</p>
    @endif

    <form method="GET" action="{{ route('crm.handover.index') }}" class="mb-4 flex flex-wrap items-end gap-2">
        <x-ui.select name="from" id="handover-from-pick" :label="__('crm::handover.from')" :options="['' => __('crm::handover.pick')] + $people" :selected="$from" />
        <x-ui.button type="submit">{{ __('crm::handover.see') }}</x-ui.button>
    </form>

    @if ($from !== null)
        <section data-boxed class="rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
            @if ($open === null)
                <x-ui.empty-state :message="__('crm::handover.sales_off')" />
            @else
                <div data-handover-totals class="mb-4 grid gap-3 sm:grid-cols-3">
                    <div><p class="text-xs text-(--color-ink-muted)">{{ __('crm::handover.open_leads') }}</p><p class="font-semibold tabular-nums">{{ $open['leads'] }}</p></div>
                    <div><p class="text-xs text-(--color-ink-muted)">{{ __('crm::handover.open_deals') }}</p><p class="font-semibold tabular-nums">{{ $open['deals'] }}</p></div>
                    <div><p class="text-xs text-(--color-ink-muted)">{{ __('crm::handover.open_activities') }}</p><p class="font-semibold tabular-nums">{{ $activities }}</p></div>
                </div>

                <form method="POST" action="{{ route('crm.handover.store') }}" class="flex flex-wrap items-end gap-3">
                    @csrf
                    <input type="hidden" name="from_user_id" value="{{ $from }}">
                    <x-ui.select name="to_user_id" id="handover-to" :label="__('crm::handover.to')" :options="['' => __('crm::handover.pick')] + collect($receivers)->except($from)->all()" :selected="old('to_user_id')" required />
                    <label class="flex items-center gap-2 text-sm">
                        <input type="hidden" name="leads" value="0">
                        <input type="checkbox" name="leads" value="1" @checked(old('leads', true))>
                        {{ __('crm::handover.move_leads') }}
                    </label>
                    <label class="flex items-center gap-2 text-sm">
                        <input type="hidden" name="deals" value="0">
                        <input type="checkbox" name="deals" value="1" @checked(old('deals', true))>
                        {{ __('crm::handover.move_deals') }}
                    </label>
                    <x-ui.button type="submit" tone="primary">{{ __('crm::handover.hand_over') }}</x-ui.button>
                </form>
                <p class="mt-2 text-xs text-(--color-ink-muted)">{{ __('crm::handover.what_moves') }}</p>
            @endif
        </section>
    @endif
</x-layouts.app>
