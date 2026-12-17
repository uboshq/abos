{{-- একটা ইভেন্ট — লিংক, গোনা, দরজায় কোড, কে নাম লেখালেন ([[EventController::show()]]) --}}
<x-layouts.app :menu="$menu">
    <x-slot:title>{{ $event->title }}</x-slot:title>

    <x-slot:header>
        <x-ui.page-header :title="$event->title" :subtitle="$event->starts_at->format('d M Y, H:i') . ' – ' . $event->ends_at->format('H:i')" />
    </x-slot:header>

    @if (session('saved'))
        <div role="status" class="mb-4 rounded-(--radius-field) bg-(--color-badge-success-bg) px-3 py-2 text-sm text-(--color-badge-success-ink)">{{ session('saved') }}</div>
    @endif

    <x-ui.errors />

    <section data-boxed class="mb-4 grid gap-3 rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4 sm:grid-cols-2">
        <div>
            <p class="text-xs text-(--color-ink-muted)">{{ __('crm::event.address') }}</p>
            <input type="text" readonly value="{{ $link }}" aria-label="{{ __('crm::event.address') }}"
                   class="w-full rounded-(--radius-field) border border-(--color-border) bg-(--color-surface-card) px-2 py-1 text-xs">
        </div>
        <div class="text-sm" data-event-counts>
            @foreach ($counts as $status => $n)
                <span class="mr-3">{{ __('crm::event.status.' . $status) }}: <strong class="tabular-nums">{{ $n }}</strong></span>
            @endforeach
            @if ($left !== null)
                <span>{{ __('crm::event.left') }}: <strong class="tabular-nums">{{ $left }}</strong></span>
            @endif
        </div>
    </section>

    <div class="mb-4 flex flex-wrap items-end gap-3">
        <form method="POST" action="{{ route('crm.event.checkin', $event->id) }}" class="flex flex-wrap items-end gap-2">
            @csrf
            <x-ui.field name="code" :label="__('crm::event.door_code')" :value="old('code')" required />
            <x-ui.button type="submit" tone="primary">{{ __('crm::event.check_in') }}</x-ui.button>
        </form>
        @if ($canManage)
            @if ($event->ends_at->isPast())
                <form method="POST" action="{{ route('crm.event.noshows', $event->id) }}">
                    @csrf
                    <x-ui.button type="submit" tone="secondary">{{ __('crm::event.mark_no_shows') }}</x-ui.button>
                </form>
            @endif
            @if ($event->is_open)
                <form method="POST" action="{{ route('crm.event.close', $event->id) }}">
                    @csrf
                    <x-ui.button type="submit" tone="secondary">{{ __('crm::event.close') }}</x-ui.button>
                </form>
            @endif
        @endif
    </div>

    <section data-boxed class="rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
        <table class="ui-list w-full text-sm" data-event-people>
            <thead>
                <tr>
                    <th scope="col" class="text-left">{{ __('crm::event.name') }}</th>
                    <th scope="col" class="text-left">{{ __('crm::event.contact') }}</th>
                    <th scope="col" class="text-left">{{ __('crm::event.code') }}</th>
                    <th scope="col" class="text-left">{{ __('crm::event.state') }}</th>
                    <th scope="col" class="text-left">{{ __('crm::event.lead') }}</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($people as $p)
                    <tr>
                        <td>{{ $p->name }}</td>
                        <td>{{ $p->phone ?? $p->email }}</td>
                        <td class="tabular-nums">{{ $p->code }}</td>
                        <td>{{ __('crm::event.status.' . $p->status) }}</td>
                        <td>
                            @if ($p->lead_id && auth()->user()?->can('sales.lead.view'))
                                <a class="text-(--color-link) hover:underline" href="{{ route('sales.lead.show', $p->lead_id) }}">#{{ $p->lead_id }}</a>
                            @else
                                -
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="5" class="text-(--color-ink-muted)">{{ __('crm::event.nobody') }}</td></tr>
                @endforelse
            </tbody>
        </table>
    </section>
</x-layouts.app>
