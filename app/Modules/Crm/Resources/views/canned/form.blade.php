{{--
    তৈরি উত্তর — নতুন বা বদল। ছোট নামের নিয়ম আর "একই নাম দুবার নয়" [[Inbox::saveCanned()]]-এ।
--}}
@php
    $editing = $reply->exists;
@endphp

<x-layouts.app :menu="$menu">
    <x-slot:title>{{ $editing ? __('crm::inbox.edit_canned') : __('crm::inbox.new_canned') }}</x-slot:title>

    <x-slot:header>
        <x-ui.page-header :title="$editing ? __('crm::inbox.edit_canned') : __('crm::inbox.new_canned')" :subtitle="__('crm::inbox.canned_note')" />
    </x-slot:header>

    <x-ui.errors />

    <form method="POST" action="{{ $editing ? route('crm.canned.update', $reply->id) : route('crm.canned.store') }}" class="space-y-4">
        @csrf
        <section data-boxed class="grid gap-3 rounded-(--radius-card) border border-(--color-border)
                        bg-(--color-surface-card) p-4 sm:grid-cols-2 xl:grid-cols-3">
            <x-ui.field name="shortcut" :label="__('crm::inbox.shortcut')" :hint="__('crm::inbox.shortcut_hint')" required
                        :value="old('shortcut', $reply->shortcut)" />
            <x-ui.field name="title" :label="__('crm::inbox.title')" required :value="old('title', $reply->title)" />
            <x-ui.field name="category" :label="__('crm::inbox.category')" :value="old('category', $reply->category)" />

            <label class="block sm:col-span-2 xl:col-span-3">
                <span class="mb-1 block text-sm font-medium">{{ __('crm::inbox.body') }}</span>
                <textarea name="body" rows="4" maxlength="2000" required
                          class="w-full rounded-(--radius-field) border border-(--color-border)
                                 bg-(--color-surface-card) px-2 py-1 text-sm">{{ old('body', $reply->body) }}</textarea>
                <span class="mt-1 block text-xs text-(--color-ink-muted)">{{ __('crm::inbox.canned_note') }}</span>
            </label>

            <label class="flex items-center gap-2 text-sm">
                <input type="hidden" name="only_mine" value="0">
                <input type="checkbox" name="only_mine" value="1" @checked(old('only_mine', $reply->owner_user_id !== null))>
                {{ __('crm::inbox.only_mine') }}
            </label>
            <label class="flex items-center gap-2 text-sm">
                <input type="hidden" name="is_active" value="0">
                <input type="checkbox" name="is_active" value="1" @checked(old('is_active', $reply->is_active))>
                {{ __('crm::inbox.active') }}
            </label>
        </section>

        <div class="flex flex-wrap gap-2">
            <x-ui.button type="submit" tone="primary">{{ __('core.action.save') }}</x-ui.button>
            <x-ui.button tone="secondary" :href="route('crm.canned.index')">{{ __('core.action.cancel') }}</x-ui.button>
        </div>
    </form>
</x-layouts.app>
