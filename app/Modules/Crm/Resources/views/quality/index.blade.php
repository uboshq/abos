{{-- ⭐ CRM চতুর্থ ফাঁক ২৫ — ডেটার মান ([[DataQualityController]]) --}}
<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('crm::quality.title') }}</x-slot:title>

    <x-slot:header>
        <x-ui.page-header :title="__('crm::quality.title')" :subtitle="__('crm::quality.title_note')" />
    </x-slot:header>

    <nav class="mb-3 flex flex-wrap items-end gap-3 text-sm" aria-label="{{ __('crm::quality.title') }}">
        @foreach (\App\Modules\Crm\Http\Controllers\DataQualityController::OBJECTS as $o)
            <a href="{{ route('crm.quality.index', ['object' => $o]) }}" @class(['underline', 'font-semibold' => $object === $o])>{{ __('crm::quality.objects.' . $o) }}</a>
        @endforeach
    </nav>

    @if ($object === 'leads')
        <form method="GET" action="{{ route('crm.quality.index') }}" class="mb-4 flex flex-wrap items-end gap-3">
            <input type="hidden" name="object" value="leads">
            <x-ui.select name="owner" id="quality-owner" :label="__('crm::quality.owner')" :options="['' => __('crm::quality.everyone')] + $people" :selected="$owner" />
            <x-ui.button type="submit">{{ __('crm::quality.show') }}</x-ui.button>
        </form>
    @endif

    <p data-quality-totals class="mb-4 text-sm">{{ __('crm::quality.totals', ['n' => $found['total'], 'avg' => $found['average'] ?? '—']) }}</p>

    <section data-boxed class="mb-4 rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
        <h2 class="mb-2 font-semibold">{{ __('crm::quality.by_field') }}</h2>
        <dl class="grid grid-cols-[auto_1fr] gap-x-4 gap-y-1 text-sm sm:grid-cols-4">
            @foreach ($found['fields'] as $f)
                <dt>{{ __('crm::quality.fields.' . $f) }}</dt>
                <dd class="tabular-nums">{{ $found['fill'][$f] !== null ? $found['fill'][$f] . '%' : '—' }}</dd>
            @endforeach
        </dl>
    </section>

    <section data-boxed class="mb-4 rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
        <h2 class="mb-1 font-semibold">{{ __('crm::quality.worklist') }}</h2>
        <p class="mb-2 text-xs text-(--color-ink-muted)">{{ __('crm::quality.worklist_note') }}</p>
        @if ($found['rows']->isEmpty())
            <x-ui.empty-state :message="__('crm::quality.none')" />
        @else
            <table class="ui-list w-full text-sm">
                <thead>
                    <tr>
                        <th scope="col" class="text-left">{{ __('crm::quality.record') }}</th>
                        <th scope="col" class="text-right">{{ __('crm::quality.score') }}</th>
                        <th scope="col" class="text-left">{{ __('crm::quality.missing') }}</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($found['rows'] as $r)
                        <tr data-quality-row="{{ $r['id'] }}">
                            <td>
                                @if ($object === 'customers')
                                    {{ $r['code'] }}<span class="block text-xs text-(--color-ink-muted)">{{ $r['name_bn'] ?: $r['name_en'] }}</span>
                                @elseif ($object === 'contacts')
                                    {{ $r['name'] }}
                                @else
                                    {{ $r['document_no'] }}<span class="block text-xs text-(--color-ink-muted)">{{ $r['name'] }} · {{ $people[(int) $r['owner_user_id']] ?? '—' }}</span>
                                @endif
                            </td>
                            <td class="text-right tabular-nums">
                                <x-ui.badge :tone="$r['score'] >= 80 ? 'success' : ($r['score'] >= 50 ? 'pending' : 'danger')">{{ $r['score'] }}%</x-ui.badge>
                            </td>
                            <td>{{ collect($r['missing'])->map(fn ($f) => __('crm::quality.fields.' . $f))->implode(', ') ?: '—' }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
            <x-ui.pager :rows="$found['rows']" />
        @endif
    </section>

    @if ($object === 'leads')
        <section data-boxed data-quality-quiet class="rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
            <h2 class="mb-1 font-semibold">{{ __('crm::quality.quiet', ['n' => $quietCount, 'days' => \App\Modules\Crm\Services\DataQuality::QUIET_DAYS]) }}</h2>
            @forelse ($quiet as $q)
                <p class="text-sm">{{ $q['document_no'] }} · {{ $q['name'] }} <span class="text-xs text-(--color-ink-muted)">{{ $people[(int) $q['owner_id']] ?? '—' }} · {{ \Carbon\CarbonImmutable::parse($q['updated_at'])->format('d M Y') }}</span></p>
            @empty
                <p class="text-sm text-(--color-ink-muted)">{{ __('crm::quality.no_quiet') }}</p>
            @endforelse
        </section>
    @endif
</x-layouts.app>
