{{-- ⭐ E3 (1 Jan 2028) — কিটের তালিকা আর ফর্ম ([[BundleController]]) --}}
<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('commerce::bundle.list_title') }}</x-slot:title>

    <div class="max-w-screen-2xl space-y-4">
        @if (session('saved'))
            <div role="status" class="rounded-(--radius-field) bg-(--color-badge-success-bg) px-3 py-2 text-sm text-(--color-badge-success-ink)">{{ session('saved') }}</div>
        @endif

        <x-ui.errors />
        <p class="text-sm text-(--color-ink-muted)">{{ __('commerce::bundle.list_note') }}</p>

        <section data-boxed class="overflow-x-auto rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
            @if ($rows->isEmpty())
                <p class="text-sm text-(--color-ink-muted)">{{ __('commerce::bundle.none') }}</p>
            @else
                <table class="ui-grid">
                    <thead>
                        <tr>
                            <th scope="col">{{ __('commerce::bundle.col.name') }}</th>
                            <th scope="col">{{ __('commerce::bundle.col.shop') }}</th>
                            <th scope="col">{{ __('commerce::bundle.col.items') }}</th>
                            <th scope="col">{{ __('commerce::bundle.col.state') }}</th>
                            @if ($canManage)<th scope="col"><span class="sr-only">{{ __('commerce::bundle.edit') }}</span></th>@endif
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($rows as $b)
                            <tr>
                                <td>{{ $b->name_en }}@if ($b->name_bn)<br><span class="text-xs text-(--color-ink-muted)">{{ $b->name_bn }}</span>@endif</td>
                                <td>{{ $b->storefront?->code }}</td>
                                <td>{{ $b->items->map(fn ($i) => ($i->product?->code ?? '#'.$i->product_id).' × '.rtrim(rtrim(number_format((float) $i->qty, 4, '.', ''), '0'), '.'))->implode(' + ') }}</td>
                                <td>{{ $b->is_active ? __('commerce::bundle.on') : __('commerce::bundle.off') }}</td>
                                @if ($canManage)
                                    <td><a href="{{ route('commerce.bundle.index', ['edit' => $b->id]) }}" class="underline">{{ __('commerce::bundle.edit') }}</a></td>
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
            <section data-boxed aria-labelledby="bundle-form-h" class="space-y-3 rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
                <h2 id="bundle-form-h" class="font-semibold">{{ $editing ? __('commerce::bundle.edit_title', ['name' => $editing->name_en]) : __('commerce::bundle.new_title') }}</h2>
                <form method="POST" action="{{ route('commerce.bundle.save', $editing?->id) }}" class="space-y-3">
                    @csrf
                    <div class="grid gap-3 md:grid-cols-3">
                        <x-ui.select name="storefront_id" :label="__('commerce::bundle.col.shop')" :options="$shops" :selected="old('storefront_id', $editing?->storefront_id)" required />
                        <x-ui.field name="name_en" :label="__('commerce::bundle.field.name_en')" :value="old('name_en', $editing?->name_en)" maxlength="120" required />
                        <x-ui.field name="name_bn" :label="__('commerce::bundle.field.name_bn')" :value="old('name_bn', $editing?->name_bn)" maxlength="120" />
                    </div>
                    <label class="block space-y-1 text-sm">
                        <span class="font-medium">{{ __('commerce::bundle.col.items') }}</span>
                        <textarea name="items" rows="5" maxlength="2000" spellcheck="false" aria-describedby="items-hint" required
                                  class="w-full rounded-(--radius-field) border border-(--color-border) bg-(--color-surface-card) p-2 font-mono">{{ old('items', $editing?->items->map(fn ($i) => $i->product?->code.' '.rtrim(rtrim(number_format((float) $i->qty, 4, '.', ''), '0'), '.'))->implode("\n")) }}</textarea>
                        <span id="items-hint" class="block text-xs text-(--color-ink-muted)">{{ __('commerce::bundle.field.items_hint', ['max' => \App\Modules\Commerce\Models\Bundle::MAX_ITEMS]) }}</span>
                        @error('items')<span class="block text-xs text-(--color-badge-danger-ink)">{{ $message }}</span>@enderror
                    </label>
                    <div class="flex flex-wrap items-end gap-4">
                        <x-ui.field name="sort" type="number" :label="__('commerce::bundle.field.sort')" :value="old('sort', $editing?->sort ?? 0)" min="0" max="9999" />
                        <label class="flex items-center gap-2 text-sm">
                            <input type="hidden" name="is_active" value="0">
                            <input type="checkbox" name="is_active" value="1" class="size-4" @checked(old('is_active', $editing?->is_active ?? true))>
                            {{ __('commerce::bundle.on') }}
                        </label>
                        <x-ui.button type="submit" tone="primary">{{ __('commerce::bundle.save') }}</x-ui.button>
                    </div>
                </form>
                @if ($editing)
                    <form method="POST" action="{{ route('commerce.bundle.destroy', $editing) }}">
                        @csrf
                        @method('DELETE')
                        <x-ui.button type="submit" tone="secondary">{{ __('commerce::bundle.delete') }}</x-ui.button>
                    </form>
                @endif
            </section>
        @endif
    </div>
</x-layouts.app>
