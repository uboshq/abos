{{-- ⭐ গ্যাপ ২০ — দোকান সাময়িক বন্ধ ([[ShopPauseController]]) --}}
<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('commerce::shop_pause.title') }}</x-slot:title>

    <div class="max-w-screen-2xl space-y-4">
        @if (session('saved'))
            <div role="status" class="rounded-(--radius-field) bg-(--color-badge-success-bg) px-3 py-2 text-sm text-(--color-badge-success-ink)">{{ session('saved') }}</div>
        @endif

        <x-ui.errors />

        <p class="text-sm text-(--color-ink-muted)">{{ __('commerce::shop_pause.intro') }}</p>

        <section data-boxed class="overflow-x-auto rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
            @if ($rows->isEmpty())
                <p class="text-sm text-(--color-ink-muted)">{{ __('commerce::shop_pause.none') }}</p>
            @else
                <table class="ui-grid">
                    <thead>
                        <tr>
                            <th scope="col">{{ __('commerce::shop_pause.col.shop') }}</th>
                            <th scope="col">{{ __('commerce::shop_pause.col.from') }}</th>
                            <th scope="col">{{ __('commerce::shop_pause.col.until') }}</th>
                            <th scope="col">{{ __('commerce::shop_pause.col.message') }}</th>
                            <th scope="col">{{ __('commerce::shop_pause.col.state') }}</th>
                            @if ($canManage)<th scope="col"><span class="sr-only">{{ __('commerce::shop_pause.stop') }}</span></th>@endif
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($rows as $p)
                            <tr>
                                <td>{{ $p->storefront?->code }}</td>
                                <td class="tabular-nums">{{ $p->starts_at->format('d M Y H:i') }}</td>
                                <td class="tabular-nums">{{ $p->ends_at?->format('d M Y H:i') ?? __('commerce::shop_pause.until_stopped') }}</td>
                                <td>{{ $p->message() }}</td>
                                <td>{{ $p->is_active ? __('commerce::shop_pause.active') : __('commerce::shop_pause.ended') }}</td>
                                @if ($canManage)
                                    <td>
                                        @if ($p->is_active)
                                            <form method="POST" action="{{ route('commerce.shop_pause.destroy', $p) }}">
                                                @csrf
                                                @method('DELETE')
                                                <button type="submit" class="text-sm underline">{{ __('commerce::shop_pause.stop') }}</button>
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

        @if ($canManage && $shops->isNotEmpty())
            <section data-boxed aria-labelledby="pause-form-h" class="space-y-3 rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
                <h2 id="pause-form-h" class="font-semibold">{{ __('commerce::shop_pause.new_title') }}</h2>
                <form method="POST" action="{{ route('commerce.shop_pause.store') }}" class="grid gap-3 md:grid-cols-3">
                    @csrf
                    <x-ui.select name="storefront_id" :label="__('commerce::shop_pause.col.shop')" :options="$shops->mapWithKeys(fn ($s) => [$s->id => $s->code.' · '.$s->name()])->all()"
                                 :selected="old('storefront_id')" required />
                    <x-ui.field name="starts_at" type="datetime-local" :label="__('commerce::shop_pause.col.from')" :value="old('starts_at')" :hint="__('commerce::shop_pause.from_hint')" />
                    <x-ui.field name="ends_at" type="datetime-local" :label="__('commerce::shop_pause.col.until')" :value="old('ends_at')" :hint="__('commerce::shop_pause.until_hint')" />
                    <x-ui.field name="message_en" :label="__('commerce::shop_pause.field.message_en')" :value="old('message_en')" maxlength="300" required />
                    <x-ui.field name="message_bn" :label="__('commerce::shop_pause.field.message_bn')" :value="old('message_bn')" maxlength="300" />
                    <div class="flex items-end">
                        <x-ui.button type="submit" tone="primary">{{ __('commerce::shop_pause.save') }}</x-ui.button>
                    </div>
                </form>
            </section>
        @endif
    </div>
</x-layouts.app>
