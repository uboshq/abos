{{-- ⭐ বিউটির গ্রাহক — কোম্পানি-জোড়া এক প্রোফাইলের তালিকা ([[CustomerController::index()]]) --}}
<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('beauty::guest.title') }}</x-slot:title>

    <x-ui.page-header :title="__('beauty::guest.title')" :subtitle="__('beauty::guest.hint')" />

    <section data-boxed data-guest-list class="rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
        <form method="GET" action="{{ route('beauty.customer.index') }}" class="mb-3 flex flex-wrap items-end gap-2">
            <x-ui.field name="q" :label="__('beauty::guest.search')" :value="$q" />
            <x-ui.button type="submit">{{ __('beauty::guest.find') }}</x-ui.button>
        </form>

        @if ($rows->isEmpty())
            <x-ui.empty-state :message="__('beauty::guest.none')" />
        @else
            <table class="ui-list w-full text-sm">
                <thead>
                    <tr>
                        <th scope="col" class="text-left">{{ __('beauty::guest.name') }}</th>
                        <th scope="col" class="text-left">{{ __('beauty::guest.phone') }}</th>
                        <th scope="col" class="text-right">{{ __('beauty::guest.visits') }}</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($rows as $c)
                        <tr data-guest-row="{{ $c->public_id }}">
                            <td><a href="{{ route('beauty.customer.show', $c) }}" class="text-(--color-link) hover:underline">{{ $c->nameWithPoint() }}</a></td>
                            <td class="font-mono">{{ $c->phone }}</td>
                            <td class="text-right tabular-nums">{{ (int) $c->beauty_visits }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
            <x-ui.list-totals :rows="$rows" :totals="[['label' => __('beauty::guest.visits_on_page'), 'value' => (string) $totals['visits']]]" />
            <x-ui.pager :rows="$rows" />
        @endif
    </section>
</x-layouts.app>
