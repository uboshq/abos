{{-- জ্ঞানভাণ্ডারের লেখা — নতুন বা বদল ([[Knowledge::write()]], [[Knowledge::rewrite()]]) --}}
@php
    $editing = $article->exists;
@endphp

<x-layouts.app :menu="$menu">
    <x-slot:title>{{ $editing ? $article->title : __('crm::kb.new') }}</x-slot:title>

    <x-slot:header>
        <x-ui.page-header :title="$editing ? $article->title : __('crm::kb.new')" :subtitle="__('crm::kb.note')" />
    </x-slot:header>

    <x-ui.errors />

    <form method="POST" action="{{ $editing ? route('crm.kb.update', $article->id) : route('crm.kb.store') }}" class="space-y-4">
        @csrf
        <section data-boxed class="grid gap-3 rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4 sm:grid-cols-2">
            <x-ui.field name="title" :label="__('crm::kb.title_label')" required :value="old('title', $article->title)" />
            <x-ui.field name="category" :label="__('crm::kb.category')" :value="old('category', $article->category)" />
            <label class="block sm:col-span-2">
                <span class="mb-1 block text-sm font-medium">{{ __('crm::kb.body') }}</span>
                <textarea name="body" rows="12" maxlength="20000" required
                          class="w-full rounded-(--radius-field) border border-(--color-border) bg-(--color-surface-card) px-2 py-1 text-sm">{{ old('body', $article->body) }}</textarea>
            </label>
            <label class="flex items-center gap-2 text-sm">
                <input type="hidden" name="for_customers" value="0">
                <input type="checkbox" name="for_customers" value="1" @checked(old('for_customers', $article->for_customers))>
                {{ __('crm::kb.for_customers') }}
            </label>
        </section>
        <div class="flex flex-wrap gap-2">
            <x-ui.button type="submit" tone="primary">{{ __('core.action.save') }}</x-ui.button>
            <x-ui.button tone="secondary" :href="route('crm.kb.index')">{{ __('core.action.cancel') }}</x-ui.button>
        </div>
    </form>
</x-layouts.app>
