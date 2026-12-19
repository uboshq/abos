{{-- জ্ঞানভাণ্ডারের একটা লেখা ([[KnowledgeController::show()]]) --}}
<x-layouts.app :menu="$menu">
    <x-slot:title>{{ $article->title }}</x-slot:title>

    <x-slot:header>
        {{-- ⓘ "⋯" — সম্পাদনা · ছাপা (?print=1 নিজে ছাপে) · তালিকা (House-Rules, CO ২০ ডিসেম্বর) --}}
        <x-ui.page-header :more="[
            ['label' => __('crm::page.more.edit'), 'url' => route('crm.kb.edit', $article->id), 'icon' => 'edit', 'peek' => false],
            ['label' => __('crm::page.more.print'), 'url' => request()->fullUrlWithQuery(['print' => 1]), 'icon' => 'printer', 'blank' => true],
            ['label' => __('crm::page.more.list'), 'url' => route('crm.kb.index'), 'icon' => 'list'],
        ]" :title="$article->title" :subtitle="__('crm::kb.status.' . $article->status) . ($article->category ? ' · ' . $article->category : '')" />
    </x-slot:header>
    @if (request()->boolean('print'))<span hidden data-print-on-load></span>@endif

    @if (session('saved'))
        <div role="status" class="mb-4 rounded-(--radius-field) bg-(--color-badge-success-bg) px-3 py-2 text-sm text-(--color-badge-success-ink)">{{ session('saved') }}</div>
    @endif

    <x-ui.errors />

    <section data-boxed class="mb-4 rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
        <div class="whitespace-pre-line text-sm">{{ $article->body }}</div>
        <p class="mt-4 text-xs text-(--color-ink-muted)">
            {{ __('crm::kb.views', ['n' => $article->views]) }} · {{ __('crm::kb.helpful') }} {{ $article->helpful }} / {{ $article->not_helpful }}
            @if ($article->for_customers) · {{ __('crm::kb.for_customers') }} @endif
        </p>
    </section>

    @if ($canManage)
        <div class="flex flex-wrap gap-2">
            @if ($article->status !== 'retired')
                <x-ui.button tone="secondary" :href="route('crm.kb.edit', $article->id)">{{ __('core.action.edit') }}</x-ui.button>
            @endif
            @if ($article->status === 'draft')
                <form method="POST" action="{{ route('crm.kb.publish', $article->id) }}">
                    @csrf
                    <x-ui.button type="submit" tone="primary">{{ __('crm::kb.publish') }}</x-ui.button>
                </form>
            @endif
            @if ($article->status === 'published')
                <form method="POST" action="{{ route('crm.kb.retire', $article->id) }}">
                    @csrf
                    <x-ui.button type="submit" tone="danger">{{ __('crm::kb.retire') }}</x-ui.button>
                </form>
            @endif
        </div>
    @endif
</x-layouts.app>
