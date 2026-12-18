{{-- ⭐ পোর্টালে একটা সাহায্যের লেখা আর "কাজে লাগল?" ([[PortalSupportController::article()]]) --}}
<x-sales::portal.layout :customer="$customer" :title="$article->title">
    @if (session('saved'))
        <div role="status" class="mb-4 rounded-(--radius-field) bg-(--color-badge-success-bg) px-3 py-2 text-sm text-(--color-badge-success-ink)">{{ session('saved') }}</div>
    @endif
    <h1 class="mb-3 text-lg font-semibold">{{ $article->title }}</h1>
    <div class="whitespace-pre-line text-sm">{{ $article->body }}</div>
    <form method="POST" action="{{ route('crm.portal.article.vote', $article->id) }}" class="mt-4 flex items-center gap-2 text-sm">
        @csrf
        <span>{{ __('crm::portal.was_it_useful') }}</span>
        <x-ui.button type="submit" name="helpful" value="1" tone="secondary">{{ __('crm::portal.yes') }}</x-ui.button>
        <x-ui.button type="submit" name="helpful" value="0" tone="secondary">{{ __('crm::portal.no') }}</x-ui.button>
    </form>
    <p class="mt-4 text-sm">{{ __('crm::portal.still_stuck') }}
        <a class="text-(--color-link) hover:underline" href="{{ route('crm.portal.create') }}">{{ __('crm::portal.new') }}</a></p>
</x-sales::portal.layout>
