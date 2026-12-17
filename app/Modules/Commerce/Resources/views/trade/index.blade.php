{{-- ⭐ গ্যাপ ৫ — B2B প্রতিষ্ঠানের লোক ([[TradeMemberController]]) --}}
<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('commerce::trade.list_title') }}</x-slot:title>

    <div class="max-w-screen-2xl space-y-4">
        @if (session('saved'))
            <div role="status" class="rounded-(--radius-field) bg-(--color-badge-success-bg) px-3 py-2 text-sm text-(--color-badge-success-ink)">{{ session('saved') }}</div>
        @endif

        <x-ui.errors />

        <p class="text-sm text-(--color-ink-muted)">{{ __('commerce::trade.intro') }}</p>

        <section data-boxed class="overflow-x-auto rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
            @if ($rows->isEmpty())
                <p class="text-sm text-(--color-ink-muted)">{{ __('commerce::trade.none') }}</p>
            @else
                <table class="ui-grid">
                    <thead>
                        <tr>
                            <th scope="col">{{ __('commerce::trade.col.customer') }}</th>
                            <th scope="col">{{ __('commerce::trade.col.name') }}</th>
                            <th scope="col">{{ __('commerce::trade.col.phone') }}</th>
                            <th scope="col">{{ __('commerce::trade.col.role') }}</th>
                            <th scope="col" class="text-right">{{ __('commerce::trade.col.limit') }}</th>
                            <th scope="col">{{ __('commerce::trade.col.state') }}</th>
                            @if ($canManage)<th scope="col"><span class="sr-only">{{ __('commerce::trade.edit') }}</span></th>@endif
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($rows as $m)
                            <tr>
                                <td>{{ $m->customer?->code }} · {{ $m->customer?->nameWithPoint() }}</td>
                                <td>{{ $m->name }}</td>
                                <td class="tabular-nums">{{ $m->phone }}</td>
                                <td>{{ __('commerce::trade.role.'.$m->role) }}</td>
                                <td class="text-right tabular-nums">{{ $m->order_limit === null ? __('commerce::trade.no_limit') : \App\Core\Support\Money::format($m->order_limit, 2) }}</td>
                                <td>{{ $m->is_active ? __('commerce::trade.active') : __('commerce::trade.stopped_state') }}</td>
                                @if ($canManage)
                                    <td><a href="{{ route('commerce.trade.index', ['edit' => $m->id]) }}" class="underline">{{ __('commerce::trade.edit') }}</a></td>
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
            <section data-boxed aria-labelledby="trade-form-h" class="space-y-3 rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
                <h2 id="trade-form-h" class="font-semibold">{{ $editing ? __('commerce::trade.edit_title', ['name' => $editing->name]) : __('commerce::trade.new_title') }}</h2>
                <form method="POST" action="{{ route('commerce.trade.save', $editing?->id) }}" class="space-y-3">
                    @csrf
                    <div class="grid gap-3 md:grid-cols-3">
                        @if ($editing)
                            <p class="text-sm">{{ __('commerce::trade.col.customer') }}: {{ $editing->customer?->code }} · {{ $editing->customer?->nameWithPoint() }}</p>
                        @else
                            <x-ui.field name="customer_code" :label="__('commerce::trade.field.customer_code')" :value="old('customer_code')" maxlength="40" required spellcheck="false" />
                        @endif
                        <x-ui.field name="name" :label="__('commerce::trade.col.name')" :value="old('name', $editing?->name)" maxlength="120" required />
                        <x-ui.field name="phone" type="tel" :label="__('commerce::trade.col.phone')" :value="old('phone', $editing?->phone)" maxlength="20" required />
                        <x-ui.select name="role" :label="__('commerce::trade.col.role')" :options="['buyer' => __('commerce::trade.role.buyer'), 'approver' => __('commerce::trade.role.approver')]"
                                     :selected="old('role', $editing?->role ?? 'buyer')" required />
                        <x-ui.field name="order_limit" type="number" step="0.01" min="0" :label="__('commerce::trade.col.limit')" :value="old('order_limit', $editing?->order_limit)"
                                    :hint="__('commerce::trade.field.limit_hint')" />
                    </div>
                    <div class="flex flex-wrap items-end gap-4">
                        <label class="flex items-center gap-2 text-sm">
                            <input type="hidden" name="is_active" value="0">
                            <input type="checkbox" name="is_active" value="1" class="size-4" @checked(old('is_active', $editing?->is_active ?? true))>
                            {{ __('commerce::trade.active') }}
                        </label>
                        <x-ui.button type="submit" tone="primary">{{ __('commerce::trade.save') }}</x-ui.button>
                    </div>
                </form>
                @if ($editing && $editing->is_active)
                    <form method="POST" action="{{ route('commerce.trade.destroy', $editing) }}">
                        @csrf
                        @method('DELETE')
                        <x-ui.button type="submit" tone="secondary">{{ __('commerce::trade.stop') }}</x-ui.button>
                    </form>
                @endif
            </section>
        @endif
    </div>
</x-layouts.app>
