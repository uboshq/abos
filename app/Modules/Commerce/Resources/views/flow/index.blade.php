{{-- ⭐ D6 Flow (29 Dec 2026) — নিয়মের তালিকা আর শেষ চলাগুলো ([[FlowController::index()]]) --}}
@php($canManage = auth()->user()?->can('commerce.flow.manage') ?? false)
<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('commerce::flow.title') }}</x-slot:title>

    <div class="max-w-screen-2xl space-y-4">
        @if (session('saved'))
            <div role="status" class="rounded-(--radius-field) bg-(--color-badge-success-bg) px-3 py-2 text-sm text-(--color-badge-success-ink)">{{ session('saved') }}</div>
        @endif

        <div class="flex flex-wrap items-center justify-between gap-3">
            <p class="text-sm text-(--color-ink-muted)">{{ __('commerce::flow.note') }}</p>
            @if ($canManage)
                <x-ui.button tone="primary" :href="route('commerce.flow.create')">{{ __('commerce::flow.add') }}</x-ui.button>
            @endif
        </div>

        <section data-boxed aria-labelledby="flows-h" class="overflow-x-auto rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
            <h2 id="flows-h" class="text-base font-semibold">{{ __('commerce::flow.list') }}</h2>
            @if ($flows->isEmpty())
                <p class="mt-2 text-sm text-(--color-ink-muted)">{{ __('commerce::flow.none') }}</p>
            @else
                <table class="ui-grid mt-2">
                    <thead>
                        <tr>
                            <th scope="col">{{ __('commerce::flow.name') }}</th>
                            <th scope="col">{{ __('commerce::flow.when') }}</th>
                            <th scope="col">{{ __('commerce::flow.if') }}</th>
                            <th scope="col">{{ __('commerce::flow.then') }}</th>
                            <th scope="col" class="text-right">{{ __('commerce::flow.runs') }}</th>
                            <th scope="col">{{ __('commerce::flow.active') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($flows as $f)
                            <tr>
                                <td>
                                    @if ($canManage)<a href="{{ route('commerce.flow.edit', $f) }}" class="underline">{{ $f->name }}</a>@else{{ $f->name }}@endif
                                    <br><span class="text-xs text-(--color-ink-muted)">{{ $f->storefront?->code ?? __('commerce::flow.all_shops') }}</span>
                                </td>
                                <td>{{ __('commerce::flow.trigger.'.str_replace('.', '_', $f->trigger)) }}</td>
                                <td class="text-sm">
                                    @forelse ($f->conditions as $c)
                                        <span class="block">{{ __('commerce::flow.field.'.$c['field']) }} {{ __('commerce::flow.op.'.$c['op']) }} {{ $c['value'] }}</span>
                                    @empty
                                        —
                                    @endforelse
                                </td>
                                <td class="text-sm">
                                    @foreach ($f->actions as $a)
                                        <span class="block">{{ __('commerce::flow.action.'.$a['type']) }}</span>
                                    @endforeach
                                </td>
                                <td class="text-right tabular-nums">{{ $f->runs }}</td>
                                <td>{{ $f->is_active ? __('commerce::flow.on') : __('commerce::flow.off') }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            @endif
        </section>

        <section data-boxed aria-labelledby="runs-h" class="overflow-x-auto rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
            <h2 id="runs-h" class="text-base font-semibold">{{ __('commerce::flow.recent') }}</h2>
            @if ($runs->isEmpty())
                <p class="mt-2 text-sm text-(--color-ink-muted)">{{ __('commerce::flow.none') }}</p>
            @else
                <table class="ui-list mt-2">
                    <thead>
                        <tr>
                            <th scope="col">{{ __('commerce::flow.at') }}</th>
                            <th scope="col">{{ __('commerce::flow.name') }}</th>
                            <th scope="col">{{ __('commerce::flow.order') }}</th>
                            <th scope="col">{{ __('commerce::flow.result') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($runs as $r)
                            <tr>
                                <td class="tabular-nums">{{ $r->created_at?->format('d M H:i') }}</td>
                                <td>{{ $r->flow?->name }}</td>
                                <td><a href="{{ route('commerce.order.show', $r->online_order_id) }}" class="underline">{{ $r->order?->salesOrder?->document_no }}</a></td>
                                <td>{{ __('commerce::flow.status.'.$r->status) }}@if ($r->note) <span class="text-xs text-(--color-ink-muted)">· {{ $r->note }}</span>@endif</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            @endif
        </section>
    </div>
</x-layouts.app>
