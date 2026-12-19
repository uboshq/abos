{{-- নিয়মের ছক — নিয়ম, চলার গোনা, শেষ ৫০ বার চলা ([[WorkflowController]]) --}}
<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('crm::workflow.title') }}</x-slot:title>

    <x-slot:header>
        <x-ui.page-header :title="__('crm::workflow.title')" :subtitle="__('crm::workflow.note')" />
    </x-slot:header>

    @if (session('saved'))
        <div role="status" class="mb-4 rounded-(--radius-field) bg-(--color-badge-success-bg) px-3 py-2 text-sm text-(--color-badge-success-ink)">{{ session('saved') }}</div>
    @endif

    <x-ui.errors />

    @if ($canManage)
        <form method="GET" action="{{ route('crm.workflow.create') }}" class="mb-4 flex flex-wrap items-end gap-2">
            <x-ui.select name="trigger" id="new-rule-trigger" :label="__('crm::workflow.when')"
                         :options="collect(array_keys(\App\Modules\Crm\Services\Workflows::TRIGGERS))->mapWithKeys(fn ($t) => [$t => (__('crm::workflow.triggers')[$t] ?? $t)])->all()" required />
            <x-ui.button type="submit" tone="primary" icon="plus">{{ __('crm::workflow.new') }}</x-ui.button>
        </form>
    @endif

    <section data-boxed class="mb-4 rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
        <table class="ui-list w-full text-sm" data-workflows>
            <thead>
                <tr>
                    <th scope="col" class="text-left">{{ __('crm::workflow.name') }}</th>
                    <th scope="col" class="text-left">{{ __('crm::workflow.when') }}</th>
                    <th scope="col" class="text-right">{{ __('crm::workflow.if_count') }}</th>
                    <th scope="col" class="text-right">{{ __('crm::workflow.then_count') }}</th>
                    <th scope="col" class="text-right">{{ __('crm::workflow.waiting') }}</th>
                    <th scope="col" class="text-right">{{ __('crm::workflow.done') }}</th>
                    <th scope="col" class="text-right">{{ __('crm::workflow.skipped') }}</th>
                    <th scope="col" class="text-right">{{ __('crm::workflow.failed') }}</th>
                    <th scope="col" class="text-left">{{ __('crm::workflow.state') }}</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($rules as $r)
                    @php($n = $counts[$r->id] ?? [])
                    <tr>
                        <td>
                            @if ($canManage)
                                <a class="text-(--color-link) hover:underline" href="{{ route('crm.workflow.edit', $r->id) }}">{{ $r->name }}</a>
                            @else
                                {{ $r->name }}
                            @endif
                        </td>
                        <td>{{ (__('crm::workflow.triggers')[$r->trigger] ?? $r->trigger) }}</td>
                        <td class="text-right tabular-nums">{{ count((array) $r->conditions) }}</td>
                        <td class="text-right tabular-nums">{{ count((array) $r->actions) }}</td>
                        <td class="text-right tabular-nums" data-waiting>{{ $waiting[$r->id] ?? 0 }}@if ($r->wait_days > 0)<span class="block text-xs text-(--color-ink-muted)">{{ __('crm::workflow.after_days', ['n' => $r->wait_days]) }}</span>@endif</td>
                        <td class="text-right tabular-nums">{{ $n['done'] ?? 0 }}</td>
                        <td class="text-right tabular-nums">{{ $n['skipped'] ?? 0 }}</td>
                        <td class="text-right tabular-nums">{{ $n['failed'] ?? 0 }}</td>
                        <td>
                            <x-ui.badge :tone="$r->is_active ? 'success' : 'draft'">{{ __($r->is_active ? 'crm::workflow.on' : 'crm::workflow.off') }}</x-ui.badge>
                            @if ($canManage)
                                <form method="POST" action="{{ route('crm.workflow.toggle', $r->id) }}" class="inline">
                                    @csrf
                                    <x-ui.button type="submit" tone="secondary">{{ __($r->is_active ? 'crm::workflow.turn_off' : 'crm::workflow.turn_on') }}</x-ui.button>
                                </form>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="8" class="text-(--color-ink-muted)">{{ __('crm::workflow.none') }}</td></tr>
                @endforelse
            </tbody>
        </table>
    </section>

    <section data-boxed class="rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
        <h2 class="mb-2 text-sm font-semibold">{{ __('crm::workflow.last_runs') }}</h2>
        <table class="ui-list w-full text-sm" data-workflow-runs>
            <thead>
                <tr>
                    <th scope="col" class="text-left">{{ __('crm::workflow.at') }}</th>
                    <th scope="col" class="text-left">{{ __('crm::workflow.name') }}</th>
                    <th scope="col" class="text-left">{{ __('crm::workflow.on_what') }}</th>
                    <th scope="col" class="text-left">{{ __('crm::workflow.state') }}</th>
                    <th scope="col" class="text-left">{{ __('crm::workflow.detail') }}</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($runs as $run)
                    <tr>
                        <td class="tabular-nums">{{ $run->at?->format('d M Y, H:i') }}</td>
                        <td>{{ $names[$run->workflow_id] ?? '-' }}</td>
                        <td>{{ $run->subject_type }} #{{ $run->subject_id }}</td>
                        <td>
                            <x-ui.badge :tone="match ($run->status) { 'done' => 'success', 'failed' => 'danger', default => 'draft' }">{{ __('crm::workflow.' . $run->status) }}</x-ui.badge>
                        </td>
                        <td class="text-xs">{{ \Illuminate\Support\Str::limit(json_encode($run->detail, JSON_UNESCAPED_UNICODE), 160) }}</td>
                    </tr>
                @empty
                    <tr><td colspan="5" class="text-(--color-ink-muted)">{{ __('crm::workflow.no_runs') }}</td></tr>
                @endforelse
            </tbody>
        </table>
    </section>
</x-layouts.app>
