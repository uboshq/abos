{{-- ১:১ মেইলের তৈরি লেখা — নিজের বা (manage চাবিতে) সবার; {name} {agent} {company} {deal} বসে ([[SalesEmails]]) --}}
@php
    $columns = [
        ['key' => 'name', 'label' => __('crm::email.template_name'), 'render' => fn ($t) => $t->name],
        ['key' => 'subject', 'label' => __('crm::email.subject'), 'wrap' => true, 'render' => fn ($t) => $t->subject],
        ['key' => 'whose', 'label' => __('crm::email.whose'), 'width' => '8rem', 'render' => fn ($t) => $t->owner_user_id === null ? __('crm::email.shared') : __('crm::email.mine')],
        ['key' => 'uses', 'label' => __('crm::email.uses'), 'numeric' => true, 'width' => '6rem', 'total' => 'quantity', 'raw' => fn ($t) => (string) $t->uses, 'render' => fn ($t) => (string) $t->uses],
    ];
@endphp
<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('crm::email.templates') }}</x-slot:title>

    <x-slot:header>
        <x-ui.page-header :title="__('crm::email.templates')" :subtitle="__('crm::email.templates_note')" />
    </x-slot:header>

    @if (session('saved'))
        <div role="status"
             class="mb-4 rounded-(--radius-field) bg-(--color-badge-success-bg) px-3 py-2 text-sm
                    text-(--color-badge-success-ink)">
            {{ session('saved') }}
        </div>
    @endif

    <x-ui.errors />

<div class="mb-4">
    {{-- ⭐ ABOS-এর তালিকার ছাঁচ — ছাঁকনি প্যানেল (গোনাসহ), বার (খোঁজা, সাজানো, কলাম), ⋮, পাতা, সর্বমোট (CO ২০ ডিসেম্বর ২০২৬) --}}
    <x-ui.filter-layout :filters="$filters" form="list-form">
    <div data-boxed class="overflow-hidden rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card)">
        <form id="list-form" method="GET" class="contents">
            <x-ui.toolbar :facets="$filters" :sort="\App\Core\ListFilter\ListSort::labels(['name_az', 'name_za', 'newest'])" :title="__('crm::email.templates')"
                          :columns="$columns" :search-placeholder="__('crm::email.template_name')" :share="false" :print="false" />
        </form>
        <x-ui.table :rows="$templates" :columns="$columns" :row-menu="fn ($t) => view('crm::email.template-menu', ['t' => $t, 'mayShare' => $mayShare])" :empty="__('crm::email.templates_none')" />
    </div>
    </x-ui.filter-layout>

    <div class="mt-3"><x-ui.pager :rows="$templates" /></div>
    <x-ui.list-totals :rows="$templates" :columns="$columns" />
    </div>

    @if ($mayShare && $branches->isNotEmpty())
        <section data-boxed data-branch-senders
                 class="mb-4 rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
            <h2 class="font-semibold">{{ __('crm::email.senders') }}</h2>
            <p class="mb-3 text-sm text-(--color-ink-muted)">{{ __('crm::email.senders_note') }}</p>
            <table class="ui-list w-full text-sm">
                <thead>
                    <tr>
                        <th scope="col" class="text-left">{{ __('crm::email.branch') }}</th>
                        <th scope="col" class="text-left">{{ __('crm::email.mailbox') }}</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($branches as $b)
                        <tr>
                            <td>{{ $b->name() }}</td>
                            <td>
                                <form method="POST" action="{{ route('crm.email.templates.sender') }}" class="flex items-center gap-2">
                                    @csrf
                                    <input type="hidden" name="branch_id" value="{{ $b->id }}">
                                    <select name="mailbox" aria-label="{{ __('crm::email.mailbox') }}"
                                            class="rounded-(--radius-field) border border-(--color-border) bg-(--color-surface-card) px-2 py-1 text-sm">
                                        <option value="">{{ __('crm::email.sender_own') }}</option>
                                        @foreach ($boxes as $id => $title)
                                            <option value="{{ $id }}" @selected(($senders[$b->id] ?? null) === $id)>{{ $title }}</option>
                                        @endforeach
                                    </select>
                                    <x-ui.button type="submit" tone="secondary">{{ __('core.action.save') }}</x-ui.button>
                                </form>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </section>
    @endif

    <form method="POST" action="{{ route('crm.email.templates.store') }}" class="space-y-4">
        @csrf
        <section data-boxed class="space-y-3 rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
            <h2 class="font-semibold">{{ __('crm::email.new_template') }}</h2>
            <x-ui.field name="name" :label="__('crm::email.template_name')" required maxlength="120" :value="old('name')" />
            <x-ui.field name="subject" :label="__('crm::email.subject')" required maxlength="200" :value="old('subject')" />
            <div class="block">
                <label for="crm-email-templates-body" class="mb-1 block text-sm font-medium">{{ __('crm::email.body') }}</label>
                <textarea id="crm-email-templates-body" name="body" rows="6" maxlength="20000" required
                          class="w-full rounded-(--radius-field) border border-(--color-border)
                                 bg-(--color-surface-card) px-2 py-1 text-sm">{{ old('body') }}</textarea>
                <span class="mt-1 block text-2xs text-(--color-ink-muted)">{{ __('crm::email.fields_hint') }}</span>
            </div>
            @if ($mayShare)
                <label class="flex items-center gap-2 text-sm">
                    <input type="hidden" name="shared" value="0">
                    <input type="checkbox" name="shared" value="1" @checked(old('shared'))>
                    {{ __('crm::email.share') }}
                </label>
            @endif
        </section>
        <x-ui.button type="submit" tone="primary">{{ __('core.action.save') }}</x-ui.button>
    </form>
</x-layouts.app>
