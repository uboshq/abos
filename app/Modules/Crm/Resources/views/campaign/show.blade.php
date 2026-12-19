{{--
    প্রচারণার পাতা — জমা (অনুমোদনে), বাতিল, এখনই পাঠানো, ফল আর A/B-র জয়ী ([[CampaignController::show()]])।
    ⛔ "অনুমোদন" বোতাম নেই — অনুমোদন হয় Approval Centre-এ।
--}}
<x-layouts.app :menu="$menu">
    <x-slot:title>{{ $campaign->document_no }} · {{ $campaign->name }}</x-slot:title>

    <x-slot:header>
        {{-- ⓘ "⋯" — সম্পাদনা · ছাপা (?print=1 নিজে ছাপে) · তালিকা (House-Rules, CO ২০ ডিসেম্বর) --}}
        <x-ui.page-header :more="[
            ['label' => __('crm::page.more.print'), 'url' => request()->fullUrlWithQuery(['print' => 1]), 'icon' => 'printer', 'blank' => true],
            ['label' => __('crm::page.more.list'), 'url' => route('crm.campaign.index'), 'icon' => 'list'],
        ]" :title="$campaign->document_no . ' · ' . $campaign->name"
                          :subtitle="__('crm::campaign.status.' . $campaign->status)" />
    </x-slot:header>
    @if (request()->boolean('print'))<span hidden data-print-on-load></span>@endif

    @if (session('saved'))
        <div role="status"
             class="mb-4 rounded-(--radius-field) bg-(--color-badge-success-bg) px-3 py-2 text-sm
                    text-(--color-badge-success-ink)">
            {{ session('saved') }}
        </div>
    @endif

    <x-ui.errors />

    <section data-boxed class="mb-4 rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
        <dl class="grid gap-3 text-sm sm:grid-cols-2 xl:grid-cols-4">
            <div><dt class="text-(--color-ink-muted)">{{ __('crm::campaign.road') }}</dt>
                <dd>{{ __('crm::campaign.roads.' . $campaign->road) }}</dd></div>
            <div><dt class="text-(--color-ink-muted)">{{ __('crm::campaign.segment') }}</dt>
                <dd>{{ $segment ?? '-' }}</dd></div>
            <div><dt class="text-(--color-ink-muted)">{{ __('crm::campaign.planned') }}</dt>
                <dd>{{ $campaign->planned ?? '-' }}</dd></div>
            <div><dt class="text-(--color-ink-muted)">{{ __('crm::campaign.send_at') }}</dt>
                <dd>{{ $campaign->send_at?->format('d M Y H:i') ?? __('crm::campaign.asap') }}</dd></div>
            @if ($approval)
                <div><dt class="text-(--color-ink-muted)">{{ __('crm::campaign.approval') }}</dt>
                    <dd>{{ __('crm::campaign.approval_state.' . $approval->status) }}</dd></div>
            @endif
            @if ($campaign->cancel_reason)
                <div class="sm:col-span-2"><dt class="text-(--color-ink-muted)">{{ __('crm::campaign.reason') }}</dt>
                    <dd>{{ $campaign->cancel_reason }}</dd></div>
            @endif
        </dl>
        @if ($campaign->subject)
            <p class="mt-3 text-sm font-medium">{{ $campaign->subject }}</p>
        @endif
        <p class="mt-2 whitespace-pre-line text-sm">{{ $campaign->body }}</p>
        @if ($campaign->body_b)
            <p class="mt-2 text-xs text-(--color-ink-muted)">{{ __('crm::campaign.body_b') }} · {{ $campaign->ab_share }}%</p>
            <p class="whitespace-pre-line text-sm">{{ $campaign->body_b }}</p>
        @endif
    </section>

    @if ($canManage)
        <div class="mb-4 flex flex-wrap items-end gap-2">
            @if ($campaign->status === 'draft')
                <form method="POST" action="{{ route('crm.campaign.submit', $campaign->id) }}">
                    @csrf
                    <x-ui.button type="submit" tone="primary" :title="__('crm::campaign.submit_hint')">
                        {{ __('crm::campaign.submit') }}
                    </x-ui.button>
                </form>
            @endif
            @if (in_array($campaign->status, ['approved', 'sending'], true) && $due)
                <form method="POST" action="{{ route('crm.campaign.send', $campaign->id) }}">
                    @csrf
                    <x-ui.button type="submit" tone="primary" :title="__('crm::campaign.send_hint')">
                        {{ __('crm::campaign.send_now') }}
                    </x-ui.button>
                </form>
            @endif
            @if (in_array($campaign->status, ['draft', 'waiting', 'approved'], true))
                <form method="POST" action="{{ route('crm.campaign.cancel', $campaign->id) }}" class="flex items-end gap-2">
                    @csrf
                    <x-ui.field name="reason" :label="__('crm::campaign.reason')" required :value="old('reason')" />
                    <x-ui.button type="submit" tone="danger">{{ __('crm::campaign.cancel') }}</x-ui.button>
                </form>
            @endif
        </div>
    @endif

    <section data-boxed class="rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
        <h2 class="mb-2 text-sm font-semibold">{{ __('crm::campaign.results') }}</h2>
        <table class="ui-list w-full text-sm">
            <tbody>
                @foreach (['queued', 'sent', 'no_consent', 'no_address', 'unsubscribed', 'mail_failed', 'a', 'b'] as $k)
                    @continue(in_array($k, ['a', 'b'], true) && ! $campaign->body_b)
                    <tr>
                        <th scope="row" class="text-left font-normal">{{ __('crm::campaign.res.' . $k) }}</th>
                        <td class="text-right tabular-nums">{{ $results[$k] ?? 0 }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>

        @if ($campaign->body_b)
            <p class="mt-3 text-sm">{{ __('crm::campaign.winner') }}: {{ $campaign->ab_winner ? strtoupper($campaign->ab_winner) : '-' }}</p>
            @if ($canManage && ! $campaign->ab_winner && in_array($campaign->status, ['sending', 'done'], true))
                <form method="POST" action="{{ route('crm.campaign.winner', $campaign->id) }}" class="mt-2 flex items-end gap-2">
                    @csrf
                    <x-ui.select name="variant" id="campaign-winner" :label="__('crm::campaign.pick_winner')"
                                 :options="['a' => 'A', 'b' => 'B']" required />
                    <x-ui.button type="submit" tone="secondary">{{ __('core.action.save') }}</x-ui.button>
                </form>
            @endif
        @endif
    </section>

    @if ($tracking !== null)
        <section data-boxed data-tracking class="mt-4 rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
            <h2 class="mb-1 text-sm font-semibold">{{ __('crm::campaign.tracking') }}</h2>
            <p class="mb-2 text-xs text-(--color-ink-muted)">{{ __('crm::campaign.tracking_note') }}</p>
            <table class="ui-list w-full text-sm">
                <thead>
                    <tr>
                        <th scope="col" class="text-left"></th>
                        <th scope="col" class="text-right">{{ __('crm::campaign.res.sent') }}</th>
                        <th scope="col" class="text-right">{{ __('crm::campaign.opened') }}</th>
                        <th scope="col" class="text-right">{{ __('crm::campaign.clicked') }}</th>
                    </tr>
                </thead>
                <tbody>
                    <tr>
                        <th scope="row" class="text-left font-normal">{{ __('crm::campaign.all') }}</th>
                        <td class="text-right tabular-nums">{{ $tracking['sent'] }}</td>
                        <td class="text-right tabular-nums">{{ $tracking['opened'] }} @if ($tracking['open_pct'] !== null) ({{ $tracking['open_pct'] }}%) @endif</td>
                        <td class="text-right tabular-nums">{{ $tracking['clicked'] }} @if ($tracking['click_pct'] !== null) ({{ $tracking['click_pct'] }}%) @endif</td>
                    </tr>
                    @if ($campaign->body_b)
                        @foreach ($tracking['by_variant'] as $v => $row)
                            <tr>
                                <th scope="row" class="text-left font-normal">{{ strtoupper($v) }}</th>
                                <td class="text-right tabular-nums">{{ $row['sent'] }}</td>
                                <td class="text-right tabular-nums">{{ $row['opened'] }}</td>
                                <td class="text-right tabular-nums">{{ $row['clicked'] }}</td>
                            </tr>
                        @endforeach
                    @endif
                </tbody>
            </table>
            @if ($tracking['by_link'] !== [])
                <table class="ui-list mt-3 w-full text-sm">
                    <thead>
                        <tr>
                            <th scope="col" class="text-left">{{ __('crm::campaign.link') }}</th>
                            <th scope="col" class="text-right">{{ __('crm::campaign.clicks') }}</th>
                            <th scope="col" class="text-right">{{ __('crm::campaign.people') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($tracking['by_link'] as $l)
                            <tr>
                                <td class="break-all">{{ $l['url'] }}</td>
                                <td class="text-right tabular-nums">{{ $l['clicks'] }}</td>
                                <td class="text-right tabular-nums">{{ $l['people'] }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            @endif
        </section>
    @endif
</x-layouts.app>
