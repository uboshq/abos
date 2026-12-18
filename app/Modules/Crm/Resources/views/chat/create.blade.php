{{-- নতুন চ্যাট-উইজেট — নাম, শাখা, কোন সাইটগুলোতে বসবে ([[LiveChat::create()]]) --}}
<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('crm::chat.new') }}</x-slot:title>

    <x-slot:header>
        <x-ui.page-header :title="__('crm::chat.new')" :subtitle="__('crm::chat.new_note')" />
    </x-slot:header>

    <x-ui.errors />

    <form method="POST" action="{{ route('crm.chat.store') }}" class="space-y-4">
        @csrf
        <section data-boxed class="grid gap-3 rounded-(--radius-card) border border-(--color-border)
                        bg-(--color-surface-card) p-4 sm:grid-cols-2">
            <x-ui.field name="name" :label="__('crm::chat.name')" required maxlength="120" :value="old('name')" />
            <x-ui.select name="branch_id" id="chat-branch" :label="__('crm::chat.branch')" required
                         :options="$branches->all()" :selected="old('branch_id')" />
            <label class="block sm:col-span-2">
                <span class="mb-1 block text-sm font-medium">{{ __('crm::chat.origins') }}</span>
                <textarea name="origins" rows="3" maxlength="2000" required placeholder="https://shop.example.com"
                          class="w-full rounded-(--radius-field) border border-(--color-border)
                                 bg-(--color-surface-card) px-2 py-1 text-sm">{{ old('origins') }}</textarea>
                <span class="mt-1 block text-2xs text-(--color-ink-muted)">{{ __('crm::chat.origins_hint') }}</span>
            </label>
            <x-ui.field name="greeting" :label="__('crm::chat.greeting')" maxlength="500" :value="old('greeting')" />
            <x-ui.field name="hourly_cap" type="number" min="10" max="5000" :label="__('crm::chat.hourly_cap')"
                        :value="old('hourly_cap', 300)" />
        </section>

        <div class="flex flex-wrap gap-2">
            <x-ui.button type="submit" tone="primary">{{ __('core.action.save') }}</x-ui.button>
            <x-ui.button tone="secondary" :href="route('crm.chat.index')">{{ __('core.action.cancel') }}</x-ui.button>
        </div>
    </form>
</x-layouts.app>
