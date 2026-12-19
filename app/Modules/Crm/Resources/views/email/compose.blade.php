{{-- রেকর্ড থেকে ১:১ মেইল লেখা — তৈরি লেখা বাছলে চলক বসে আসে ([[SalesEmails]]); পাঠানো কর্মীর নিজের বাক্স থেকে --}}
<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('crm::email.write') }}</x-slot:title>

    <x-slot:header>
        <x-ui.page-header :title="__('crm::email.write_to', ['name' => $record['name']])" :subtitle="__('crm::email.write_note')" />
    </x-slot:header>

    <x-ui.errors />

    @unless ($canSend)
        <div role="alert" class="mb-4 rounded-(--radius-field) bg-(--color-badge-pending-bg) px-3 py-2 text-sm text-(--color-badge-pending-ink)">
            {{ __('crm::email.no_mailbox') }}
        </div>
    @endunless

    @if ($stopped)
        <div role="alert" data-unsubscribed
             class="mb-4 rounded-(--radius-field) bg-(--color-badge-danger-bg) px-3 py-2 text-sm text-(--color-badge-danger-ink)">
            {{ __('crm::email.unsubscribed') }}
        </div>
    @endif

    @if ($templates->isNotEmpty())
        <nav class="mb-3 flex flex-wrap items-center gap-2 text-sm" aria-label="{{ __('crm::email.templates') }}">
            <span class="text-(--color-ink-muted)">{{ __('crm::email.use_template') }}</span>
            @foreach ($templates as $t)
                <a class="text-(--color-link) hover:underline" @if ($template?->id === $t->id) aria-current="true" @endif
                   href="{{ route('crm.email.compose', ['type' => $record['type'], 'id' => $record['id'], 'template' => $t->id]) }}">{{ $t->name }}</a>
            @endforeach
        </nav>
    @endif

    <form method="POST" action="{{ route('crm.email.send') }}" class="space-y-4">
        @csrf
        <input type="hidden" name="type" value="{{ $record['type'] }}">
        <input type="hidden" name="id" value="{{ $record['id'] }}">
        @if ($template)
            <input type="hidden" name="template_id" value="{{ $template->id }}">
        @endif
        <section data-boxed class="space-y-3 rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
            <x-ui.field name="to" type="email" :label="__('crm::email.to')" required maxlength="200" :value="old('to', $record['email'])" />
            <x-ui.field name="subject" :label="__('crm::email.subject')" required maxlength="200" :value="old('subject', $subject)" />
            <div class="block">
                <label for="crm-email-compose-body" class="mb-1 block text-sm font-medium">{{ __('crm::email.body') }}</label>
                <textarea id="crm-email-compose-body" name="body" rows="10" maxlength="20000" required
                          class="w-full rounded-(--radius-field) border border-(--color-border)
                                 bg-(--color-surface-card) px-2 py-1 text-sm">{{ old('body', $body) }}</textarea>
                <span class="mt-1 block text-2xs text-(--color-ink-muted)">{{ __('crm::email.tracking_note') }}</span>
            </div>
        </section>

        <div class="flex flex-wrap gap-2">
            <x-ui.button type="submit" tone="primary" icon="mail">{{ __('crm::email.send') }}</x-ui.button>
            <x-ui.button tone="secondary" :href="$record['url']">{{ __('core.action.cancel') }}</x-ui.button>
        </div>
    </form>
</x-layouts.app>
