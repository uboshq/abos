{{-- ⭐ গ্যাপ ২১ — ক্রেতার ক্যাশ অন ডেলিভারি বন্ধ ([[CodBlockController]]) --}}
<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('commerce::cod_block.title') }}</x-slot:title>

    <div class="max-w-screen-2xl space-y-4">
        @if (session('saved'))
            <div role="status" class="rounded-(--radius-field) bg-(--color-badge-success-bg) px-3 py-2 text-sm text-(--color-badge-success-ink)">{{ session('saved') }}</div>
        @endif

        <x-ui.errors />

        <p class="text-sm text-(--color-ink-muted)">{{ __('commerce::cod_block.intro') }}</p>

        <section data-boxed class="overflow-x-auto rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
            @if ($rows->isEmpty())
                <p class="text-sm text-(--color-ink-muted)">{{ __('commerce::cod_block.none') }}</p>
            @else
                <table class="ui-grid">
                    <thead>
                        <tr>
                            <th scope="col">{{ __('commerce::cod_block.col.customer') }}</th>
                            <th scope="col">{{ __('commerce::cod_block.col.reason') }}</th>
                            <th scope="col">{{ __('commerce::cod_block.col.since') }}</th>
                            <th scope="col">{{ __('commerce::cod_block.col.state') }}</th>
                            @if ($canManage)<th scope="col"><span class="sr-only">{{ __('commerce::cod_block.lift') }}</span></th>@endif
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($rows as $b)
                            <tr>
                                <td>{{ $b->customer?->code }} · {{ $b->customer?->nameWithPoint() }}</td>
                                <td>{{ $b->reason }}</td>
                                <td class="tabular-nums">{{ $b->created_at?->format('d M Y') }}</td>
                                <td>{{ $b->is_active ? __('commerce::cod_block.active') : __('commerce::cod_block.lifted_state') }}</td>
                                @if ($canManage)
                                    <td>
                                        @if ($b->is_active)
                                            <form method="POST" action="{{ route('commerce.cod_block.destroy', $b) }}">
                                                @csrf
                                                @method('DELETE')
                                                <button type="submit" class="text-sm underline">{{ __('commerce::cod_block.lift') }}</button>
                                            </form>
                                        @endif
                                    </td>
                                @endif
                            </tr>
                        @endforeach
                    </tbody>
                </table>
                {{ $rows->links() }}
                <x-ui.list-totals :rows="$rows" />
            @endif
        </section>

        @if ($canManage)
            <section data-boxed aria-labelledby="cod-block-form-h" class="space-y-3 rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
                <h2 id="cod-block-form-h" class="font-semibold">{{ __('commerce::cod_block.new_title') }}</h2>
                <form method="POST" action="{{ route('commerce.cod_block.store') }}" class="grid gap-3 md:grid-cols-3">
                    @csrf
                    <x-ui.field name="customer_code" :label="__('commerce::cod_block.field.customer_code')" :value="old('customer_code')" maxlength="40" required />
                    <x-ui.field name="reason" :label="__('commerce::cod_block.col.reason')" :value="old('reason')" maxlength="300" :hint="__('commerce::cod_block.reason_hint')" required />
                    <div class="flex items-end">
                        <x-ui.button type="submit" tone="primary">{{ __('commerce::cod_block.save') }}</x-ui.button>
                    </div>
                </form>
            </section>
        @endif
    </div>
</x-layouts.app>
