{{-- ফেসবুক পেজের পোস্ট — তালিকা, নতুন পোস্ট, পেজের সংযোগ ([[SocialPostController]]) --}}
@php
    $columns = [
        ['key' => 'no', 'label' => __('crm::social.no'), 'width' => '8rem', 'render' => fn ($p) => $p->drillDocumentNo()],
        ['key' => 'network', 'label' => __('crm::social.network'), 'width' => '8rem',
         'render' => fn ($p) => new \Illuminate\Support\HtmlString('<span data-post-network="'.e($p->network).'">'.e(__('crm::social.networks.'.$p->network)).'</span>')],
        ['key' => 'message', 'label' => __('crm::social.message'),
         'render' => fn ($p) => new \Illuminate\Support\HtmlString('<span class="block max-w-md truncate" title="'.e($p->message).'">'.e($p->message).'</span>'
            .($p->link ? '<span class="block max-w-md truncate text-xs text-(--color-ink-muted)">'.e($p->link).'</span>' : '')
            .($p->error ? '<span class="block text-xs text-(--color-badge-danger-ink)">'.e($p->error).'</span>' : ''))],
        ['key' => 'when', 'label' => __('crm::social.when'), 'width' => '10rem',
         'render' => fn ($p) => $p->published_at?->format('d M Y, H:i') ?? $p->publish_at?->format('d M Y, H:i') ?? __('crm::social.asap')],
        ['key' => 'state', 'label' => __('crm::social.state'), 'width' => '9rem',
         'render' => fn ($p) => view('crm::partials.badge', ['tone' => match ($p->status) { 'published' => 'success', 'failed', 'cancelled' => 'danger', default => 'info' }, 'text' => __('crm::social.states.'.$p->status)])],
    ];
@endphp
<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('crm::social.title') }}</x-slot:title>

    <x-slot:header>
        <x-ui.page-header :title="__('crm::social.title')" :subtitle="__('crm::social.note')" />
    </x-slot:header>

    @if (session('saved'))
        <div role="status" class="mb-4 rounded-(--radius-field) bg-(--color-badge-success-bg) px-3 py-2 text-sm text-(--color-badge-success-ink)">{{ session('saved') }}</div>
    @endif
    @if (session('failed'))
        <div role="alert" class="mb-4 rounded-(--radius-field) bg-(--color-badge-danger-bg) px-3 py-2 text-sm text-(--color-badge-danger-ink)">{{ session('failed') }}</div>
    @endif

    <x-ui.errors />

    @if (! $ready)
        <p data-social-off class="mb-4 rounded-(--radius-field) bg-(--color-badge-pending-bg) px-3 py-2 text-sm text-(--color-badge-pending-ink)">{{ __('crm::social.off') }}</p>
    @endif

<div class="mb-4" data-social-posts>
    {{-- ⭐ ABOS-এর তালিকার ছাঁচ — ছাঁকনি প্যানেল (গোনাসহ), বার (খোঁজা, সাজানো, কলাম), ⋮, পাতা, সর্বমোট (CO ২০ ডিসেম্বর ২০২৬) --}}
    <x-ui.filter-layout :filters="$filters" form="list-form">
    <div data-boxed class="overflow-hidden rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card)">
        <form id="list-form" method="GET" class="contents">
            <input type="hidden" name="network" value="{{ $network }}">
            <x-ui.toolbar :facets="$filters" :sort="\App\Core\ListFilter\ListSort::labels(['newest', 'oldest'])" :title="__('crm::social.title')"
                          :columns="$columns" :search-placeholder="__('crm::social.message')" :share="false" :print="false" />
        </form>
        <x-ui.table :rows="$posts" :columns="$columns" :row-menu="fn ($p) => view('crm::social.row-menu', ['p' => $p, 'canManage' => $canManage])" :empty="__('crm::social.none')" />
    </div>
    </x-ui.filter-layout>

    <div class="mt-3"><x-ui.pager :rows="$posts" /></div>
    <x-ui.list-totals :rows="$posts" :columns="$columns" />
    </div>

    @if ($canManage)
        <form method="POST" action="{{ route('crm.social.store') }}" data-boxed
              class="mb-4 grid gap-3 rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4 sm:grid-cols-2">
            @csrf
            <h2 class="text-sm font-semibold sm:col-span-2">{{ __('crm::social.new') }}</h2>
            <x-ui.select name="network" :label="__('crm::social.network')" :hint="__('crm::social.network_limits')" required
                         :options="collect(\App\Modules\Crm\Services\SocialPosts::NETWORKS)->mapWithKeys(fn ($n, $k) => [$k => __('crm::social.networks.' . $k) . ($readyOn[$k] ? '' : ' — ' . __('crm::social.not_joined'))])->all()"
                         :selected="old('network', 'facebook')" />
            <div class="block sm:col-span-2">
                <label for="crm-social-index-message" class="mb-1 block text-sm font-medium">{{ __('crm::social.message') }}</label>
                <textarea id="crm-social-index-message" name="message" rows="5" maxlength="5000" required
                          class="w-full rounded-(--radius-field) border border-(--color-border) bg-(--color-surface-card) px-2 py-1 text-sm">{{ old('message') }}</textarea>
            </div>
            <x-ui.field name="link" type="url" :label="__('crm::social.link')" :value="old('link')" />
            <x-ui.field name="publish_at" type="datetime-local" :label="__('crm::social.when')" :hint="__('crm::social.asap')" :value="old('publish_at')" />
            @if ($branches !== [])
                <x-ui.select name="branch_id" :label="__('crm::social.branch')" :options="$branches" :selected="old('branch_id')" required />
            @endif
            <label class="flex items-center gap-2 text-sm sm:col-span-2">
                <input type="hidden" name="send" value="0">
                <input type="checkbox" name="send" value="1" @checked(old('send', true))>
                {{ __('crm::social.send_now') }}
            </label>
            <div class="sm:col-span-2">
                <x-ui.button type="submit" tone="primary">{{ __('core.action.save') }}</x-ui.button>
            </div>
        </form>
    @endif

    @if ($canConnect)
        <form method="POST" action="{{ route('crm.social.connect') }}" data-boxed data-social-connect
              class="grid gap-3 rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4 sm:grid-cols-2">
            @csrf
            <h2 class="text-sm font-semibold sm:col-span-2">{{ __('crm::social.conn_title_on', ['network' => __('crm::social.networks.' . $network)]) }}</h2>
            <nav class="flex flex-wrap gap-3 text-sm sm:col-span-2" data-social-networks aria-label="{{ __('crm::social.network') }}">
                @foreach (array_keys(\App\Modules\Crm\Services\SocialPosts::NETWORKS) as $n)
                    <a href="{{ route('crm.social.index', ['network' => $n]) }}" @class(['underline', 'font-semibold' => $n === $network]) @if ($n === $network) aria-current="page" @endif>{{ __('crm::social.networks.' . $n) }}</a>
                @endforeach
            </nav>
            <input type="hidden" name="network" value="{{ $network }}">
            <p class="text-xs text-(--color-ink-muted) sm:col-span-2">{{ __('crm::social.conn_help_on.' . $network) }}</p>
            <x-ui.field name="page_id" :label="__('crm::social.page_id_on.' . $network)" :value="old('page_id', $conn['page_id'])" />
            <x-ui.field name="token" type="password" autocomplete="off" :label="__('crm::social.token')"
                        :hint="$conn['has_token'] ? __('crm::social.token_kept') : __('crm::social.token_none')" />
            <label class="flex items-center gap-2 text-sm sm:col-span-2">
                <input type="hidden" name="enabled" value="0">
                <input type="checkbox" name="enabled" value="1" @checked(old('enabled', $conn['enabled']))>
                {{ __('crm::social.enabled') }}
            </label>
            <p class="text-xs sm:col-span-2" data-conn-state>
                @if ($conn['ok'] === true)
                    <x-ui.badge tone="success">{{ __('crm::social.check_ok') }}</x-ui.badge> {{ $conn['page_name'] }}
                @elseif ($conn['ok'] === false)
                    <x-ui.badge tone="danger">{{ __('crm::social.check_bad') }}</x-ui.badge> {{ $conn['error'] }}
                @else
                    <x-ui.badge tone="draft">{{ __('crm::social.unchecked') }}</x-ui.badge>
                @endif
            </p>
            <div class="flex gap-2 sm:col-span-2">
                <x-ui.button type="submit" tone="primary">{{ __('core.action.save') }}</x-ui.button>
                <x-ui.button type="submit" tone="secondary" formaction="{{ route('crm.social.check') }}">{{ __('crm::social.check') }}</x-ui.button>
            </div>
        </form>
    @endif
</x-layouts.app>
