{{-- ইভেন্ট আর ওয়েবিনার — তালিকা আর নতুন ([[EventController]]) --}}
<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('crm::event.title') }}</x-slot:title>

    <x-slot:header>
        <x-ui.page-header :title="__('crm::event.title')" :subtitle="__('crm::event.note')" />
    </x-slot:header>

    @if (session('saved'))
        <div role="status" class="mb-4 rounded-(--radius-field) bg-(--color-badge-success-bg) px-3 py-2 text-sm text-(--color-badge-success-ink)">{{ session('saved') }}</div>
    @endif

    <x-ui.errors />

    <section data-boxed class="mb-4 rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
        <table class="ui-list w-full text-sm" data-events>
            <thead>
                <tr>
                    <th scope="col" class="text-left">{{ __('crm::event.when') }}</th>
                    <th scope="col" class="text-left">{{ __('crm::event.event_title') }}</th>
                    <th scope="col" class="text-right">{{ __('crm::event.signed_up') }}</th>
                    <th scope="col" class="text-right">{{ __('crm::event.seats') }}</th>
                    <th scope="col" class="text-left">{{ __('crm::event.state') }}</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($events as $e)
                    <tr>
                        <td class="tabular-nums">{{ $e->starts_at->format('d M Y, H:i') }}</td>
                        <td><a class="text-(--color-link) hover:underline" href="{{ route('crm.event.show', $e->id) }}">{{ $e->title }}</a></td>
                        <td class="text-right tabular-nums">{{ $counts[$e->id] ?? 0 }}</td>
                        <td class="text-right tabular-nums">{{ $e->seats ?? '-' }}</td>
                        <td>{{ $e->is_open && $e->ends_at->isFuture() ? __('crm::event.open') : __('crm::event.closed') }}</td>
                    </tr>
                @empty
                    <tr><td colspan="5" class="text-(--color-ink-muted)">{{ __('crm::event.none') }}</td></tr>
                @endforelse
            </tbody>
        </table>
    </section>

    @if ($canManage)
        <form method="POST" action="{{ route('crm.event.store') }}" data-boxed
              class="grid gap-3 rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4 sm:grid-cols-2">
            @csrf
            <h2 class="text-sm font-semibold sm:col-span-2">{{ __('crm::event.new') }}</h2>
            <x-ui.field name="title" :label="__('crm::event.event_title')" :value="old('title')" required />
            @if ($branches !== [])
                <x-ui.select name="branch_id" :label="__('crm::event.branch')" :options="$branches" :selected="old('branch_id')" required />
            @endif
            <x-ui.field name="starts_at" type="datetime-local" :label="__('crm::event.starts')" :value="old('starts_at')" required />
            <x-ui.field name="ends_at" type="datetime-local" :label="__('crm::event.ends')" :value="old('ends_at')" required />
            <x-ui.field name="place" :label="__('crm::event.place')" :value="old('place')" />
            <x-ui.field name="online_link" :label="__('crm::event.online_link')" :value="old('online_link')" />
            <x-ui.field name="seats" type="number" min="1" :label="__('crm::event.seats')" :value="old('seats')" />
            <div class="block sm:col-span-2">
                <label for="crm-event-index-about" class="mb-1 block text-sm font-medium">{{ __('crm::event.about') }}</label>
                <textarea id="crm-event-index-about" name="about" rows="4" maxlength="3000"
                          class="w-full rounded-(--radius-field) border border-(--color-border) bg-(--color-surface-card) px-2 py-1 text-sm">{{ old('about') }}</textarea>
            </div>
            <div class="sm:col-span-2">
                <x-ui.button type="submit" tone="primary">{{ __('core.action.save') }}</x-ui.button>
            </div>
        </form>
    @endif
</x-layouts.app>
