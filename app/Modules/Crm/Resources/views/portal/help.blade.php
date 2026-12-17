{{-- ⭐ পোর্টালে সাহায্যের লেখা — কেবল প্রকাশিত আর "গ্রাহকের জন্য" ([[PortalSupportController::help()]]) --}}
<x-sales::portal.layout :customer="$customer" :title="__('crm::portal.help')">
    <h1 class="mb-3 text-lg font-semibold">{{ __('crm::portal.help') }}</h1>
    <form method="GET" action="{{ route('crm.portal.help') }}" class="mb-4 flex items-end gap-2">
        <x-ui.field name="q" :label="__('crm::portal.help_search')" :value="$q" />
        <x-ui.button type="submit" tone="secondary">{{ __('crm::portal.find') }}</x-ui.button>
    </form>
    <ul class="space-y-2">
        @forelse ($articles as $article)
            <li><a class="text-(--color-link) hover:underline" href="{{ route('crm.portal.article', $article->id) }}">{{ $article->title }}</a></li>
        @empty
            <li class="text-sm text-(--color-ink-muted)">{{ __('crm::portal.no_help') }}</li>
        @endforelse
    </ul>
    <a class="mt-4 block text-sm text-(--color-link) hover:underline" href="{{ route('crm.portal.index') }}">{{ __('crm::portal.back') }}</a>
</x-sales::portal.layout>
