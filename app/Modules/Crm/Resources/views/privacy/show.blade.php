{{-- একটা তথ্য-অনুরোধ — ফাইল নামানো বা মোছা সইয়ে ([[PersonalDataController::show()]]) --}}
<x-layouts.app :menu="$menu">
    <x-slot:title>{{ $record->request_no }}</x-slot:title>

    <x-slot:header>
        {{-- ⓘ "⋯" — সম্পাদনা · ছাপা (?print=1 নিজে ছাপে) · তালিকা (House-Rules, CO ২০ ডিসেম্বর) --}}
        <x-ui.page-header :more="[
            ['label' => __('crm::page.more.print'), 'url' => request()->fullUrlWithQuery(['print' => 1]), 'icon' => 'printer', 'blank' => true],
            ['label' => __('crm::page.more.list'), 'url' => route('crm.privacy.index'), 'icon' => 'list'],
        ]" :title="$record->request_no . ' · ' . __('crm::privacy.kinds.' . $record->kind)" :subtitle="__('crm::privacy.status.' . $record->status)" />
    </x-slot:header>
    @if (request()->boolean('print'))<span hidden data-print-on-load></span>@endif

    @if (session('saved'))
        <div role="status" class="mb-4 rounded-(--radius-field) bg-(--color-badge-success-bg) px-3 py-2 text-sm text-(--color-badge-success-ink)">{{ session('saved') }}</div>
    @endif

    <x-ui.errors />

    <section data-boxed class="mb-4 rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4 text-sm">
        <dl class="grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
            <div><dt class="text-(--color-ink-muted)">{{ __('crm::privacy.customer') }}</dt><dd>{{ $customer ?? '-' }}</dd></div>
            <div><dt class="text-(--color-ink-muted)">{{ __('crm::privacy.asked_via') }}</dt><dd>{{ __('crm::privacy.vias.' . $record->asked_via) }}</dd></div>
            @if ($approval)
                <div><dt class="text-(--color-ink-muted)">{{ __('crm::privacy.signature') }}</dt><dd>{{ __('crm::campaign.approval_state.' . $approval->status) }}</dd></div>
            @endif
            @if ($record->note)
                <div><dt class="text-(--color-ink-muted)">{{ __('crm::privacy.note_label') }}</dt><dd>{{ $record->note }}</dd></div>
            @endif
        </dl>
        @if ($record->kind === 'erase')
            <p class="mt-3 text-xs text-(--color-ink-muted)">{{ __('crm::privacy.erase_scope') }}</p>
        @endif
    </section>

    @if ($record->result)
        <section data-boxed class="mb-4 rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
            <h2 class="mb-2 text-sm font-semibold">{{ __('crm::privacy.result') }}</h2>
            <table class="ui-list w-full text-sm">
                <tbody>
                    @foreach ($record->result as $part => $n)
                        <tr><th scope="row" class="text-left font-normal">{{ __('crm::privacy.parts.' . $part) }}</th><td class="text-right tabular-nums">{{ $n }}</td></tr>
                    @endforeach
                </tbody>
            </table>
        </section>
    @endif

    <div class="flex flex-wrap gap-2">
        @if ($record->kind === 'export' && in_array($record->status, ['open', 'done'], true))
            <x-ui.button tone="primary" icon="download" :href="route('crm.privacy.download', $record->id)">{{ __('crm::privacy.download') }}</x-ui.button>
        @endif
        @if ($record->kind === 'erase' && $record->status === 'open')
            <form method="POST" action="{{ route('crm.privacy.erase', $record->id) }}">
                @csrf
                <x-ui.button type="submit" tone="danger">{{ __('crm::privacy.erase') }}</x-ui.button>
            </form>
        @endif
        @if (in_array($record->status, ['open', 'waiting'], true))
            <form method="POST" action="{{ route('crm.privacy.cancel', $record->id) }}">
                @csrf
                <x-ui.button type="submit" tone="secondary">{{ __('crm::privacy.cancel') }}</x-ui.button>
            </form>
        @endif
    </div>
</x-layouts.app>
