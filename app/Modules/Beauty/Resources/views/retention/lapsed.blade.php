{{-- ⭐ বিউটি B4 — হারিয়ে যাওয়া গ্রাহক ৬০/৯০/১২০ দিন আর এক ক্লিকে ডাকা ([[RetentionController::lapsed()]]); সম্মতি ছাড়া কাউকে নয় --}}
<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('beauty::retention.lapsed_title') }}</x-slot:title>

    <x-ui.page-header :title="__('beauty::retention.lapsed_title')" :subtitle="__('beauty::retention.lapsed_hint')" />
    @if (session('status')) <p class="mb-3 text-sm text-(--color-success)" data-lapsed-status>{{ session('status') }}</p> @endif
    <x-ui.errors />

    <nav class="mb-3 flex flex-wrap gap-2" aria-label="{{ __('beauty::retention.bands') }}">
        @foreach (\App\Modules\Beauty\Retention\LapsedGuests::BANDS as $b)
            <x-ui.button :href="route('beauty.lapsed.index', ['band' => $b])" :tone="$b === $band ? 'primary' : 'secondary'">{{ __('beauty::retention.band', ['days' => $b]) }}</x-ui.button>
        @endforeach
    </nav>

    <section data-boxed data-lapsed="{{ $band }}" class="rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4 text-sm">
        @if ($rows->isEmpty())
            <x-ui.empty-state :message="__('beauty::retention.no_lapsed')" />
        @else
            <table class="ui-list w-full">
                <thead><tr>
                    <th scope="col" class="text-left">{{ __('beauty::guest.name') }}</th>
                    <th scope="col" class="text-left">{{ __('beauty::guest.phone') }}</th>
                    <th scope="col" class="text-left">{{ __('beauty::retention.last_visit') }}</th>
                </tr></thead>
                <tbody>
                    @foreach ($rows as $c)
                        <tr data-lapsed-row="{{ $c->public_id }}">
                            <td><a href="{{ route('beauty.customer.show', $c) }}" class="text-(--color-link) hover:underline">{{ $c->name() }}</a></td>
                            <td class="font-mono">{{ $c->phone }}</td>
                            <td>{{ $c->last_visit ? \Illuminate\Support\Carbon::parse($c->last_visit)->format('d/m/Y') : '—' }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
            <x-ui.list-totals :rows="$rows" />
            <x-ui.pager :rows="$rows" />

            @can('beauty.retention.manage')
                <form method="POST" action="{{ route('beauty.lapsed.call') }}" class="mt-4 grid gap-2" data-lapsed-call>
                    @csrf
                    <input type="hidden" name="band" value="{{ $band }}">
                    <x-ui.field name="body" :label="__('beauty::retention.message')" :value="old('body', __('beauty::retention.sms.lapsed_default'))" :hint="__('beauty::retention.message_hint')" required />
                    <div><x-ui.button type="submit" tone="primary" icon="send">{{ __('beauty::retention.call_all', ['n' => $rows->total()]) }}</x-ui.button></div>
                </form>
            @endcan
        @endif
    </section>
</x-layouts.app>
