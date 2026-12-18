{{-- ⭐ সার্ভিসের ফাঁক ২৩৪ — মডেলের সার্ভিস বুলেটিন ([[BulletinController]]) --}}
<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('service::menu.bulletins') }}</x-slot:title>

    <x-ui.page-header :title="__('service::menu.bulletins')" :subtitle="__('service::field.bulletins_hint')" />

    @if (session('saved'))
        <div role="status" class="mb-4 rounded-(--radius-field) bg-(--color-badge-success-bg) px-3 py-2 text-sm text-(--color-badge-success-ink)">
            {{ session('saved') }}
        </div>
    @endif

    <form method="POST" action="{{ route('service.bulletin.store') }}" data-bulletin-add class="mb-4 grid gap-3 rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4 sm:grid-cols-3">
        @csrf
        <x-ui.field name="brand" :label="__('service::field.brand')" />
        <x-ui.field name="model_match" :label="__('service::field.bulletin_model')" required />
        <x-ui.field name="title" :label="__('service::field.bulletin_title')" required />
        <div class="sm:col-span-3">
            <label for="bulletin-body" class="text-sm font-medium">{{ __('service::field.bulletin_body') }}</label>
            <textarea id="bulletin-body" name="body" rows="3" required maxlength="3000" class="mt-1 w-full rounded-(--radius-field) border border-(--color-border) bg-(--color-surface-card) px-3 py-2 text-sm">{{ old('body') }}</textarea>
        </div>
        <div><x-ui.button type="submit">{{ __('service::field.bulletin_add') }}</x-ui.button></div>
    </form>

    <section data-boxed data-bulletin-list class="rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
        <ul class="divide-y divide-(--color-border) text-sm">
            @forelse ($bulletins as $b)
                <li class="flex flex-wrap items-start justify-between gap-2 py-2" data-bulletin="{{ $b->id }}">
                    <div>
                        <b>{{ $b->title }}</b>
                        <x-ui.badge :tone="$b->is_active ? 'success' : 'draft'">{{ $b->is_active ? __('service::field.active') : __('service::field.bulletin_is_off') }}</x-ui.badge>
                        <div class="text-xs text-(--color-ink-muted)">{{ $b->brand ?: __('service::field.any_brand') }} · {{ $b->model_match }}</div>
                        <div class="mt-1 whitespace-pre-line">{{ $b->body }}</div>
                    </div>
                    <form method="POST" action="{{ route('service.bulletin.toggle', ['bulletin' => $b->id]) }}">
                        @csrf
                        <x-ui.button type="submit" tone="secondary">{{ $b->is_active ? __('service::field.bulletin_off') : __('service::field.bulletin_on') }}</x-ui.button>
                    </form>
                </li>
            @empty
                <li class="py-2 text-(--color-ink-muted)">{{ __('service::message.no_rows') }}</li>
            @endforelse
        </ul>
        <x-ui.list-totals :rows="$bulletins" />
        <div class="mt-3">{{ $bulletins->links() }}</div>
    </section>
</x-layouts.app>
