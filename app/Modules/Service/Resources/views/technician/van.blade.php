{{-- ⭐ সার্ভিসের ফাঁক ৭৯ — টেকনিশিয়ানের ভ্যানের মজুদ আর আবার ভরার তালিকা ([[VanController::show()]], [[VanStock]]) --}}
@php
    use Illuminate\Support\HtmlString;

    $qty = fn (string $q) => rtrim(rtrim($q, '0'), '.') ?: '0';
    $columns = [
        ['key' => 'product', 'label' => __('service::field.van_part'), 'width' => '16rem', 'render' => fn ($r) => $r['product']->name().' · '.$r['product']->code],
        ['key' => 'par', 'label' => __('service::field.van_par'), 'width' => '7rem', 'render' => fn ($r) => $qty($r['par'])],
        ['key' => 'have', 'label' => __('service::field.van_have'), 'width' => '7rem', 'render' => fn ($r) => $qty($r['have'])],
        ['key' => 'short', 'label' => __('service::field.van_short'), 'width' => '7rem', 'render' => fn ($r) => bccomp($r['short'], '0', 4) > 0
            ? new HtmlString('<span class="font-semibold text-(--color-danger)" data-van-short="'.e((string) $r['product']->id).'">'.e($qty($r['short'])).'</span>') : '—'],
    ];
    $rowsList = collect($rows);
@endphp

<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('service::field.van_title', ['name' => $technician->name()]) }}</x-slot:title>
    <p class="mb-3 text-sm text-(--color-ink-muted)">
        @if ($technician->van)
            {{ __('service::field.van_is', ['code' => $technician->van->code]) }}
        @else
            {{ __('service::field.van_none') }}
        @endif
        · {{ __('service::field.van_hint') }}
    </p>
    @if ($manage && ! $technician->van)
        <form method="POST" action="{{ route('service.technician.van.open', ['technician' => $technician->id]) }}" class="mb-3">
            @csrf
            <x-ui.button type="submit" tone="primary">{{ __('service::field.van_open') }}</x-ui.button>
        </form>
    @endif
    <div data-boxed class="overflow-hidden rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card)">
        <x-ui.toolbar :title="__('service::field.van_refill_list')" :count="(string) $rowsList->count()" :columns="$columns" />
        <x-ui.table :empty="__('service::field.van_no_levels')" :rows="$rowsList" :compact="\App\Core\Support\Ui::compact()" :columns="$columns" />
    </div>
    @if ($manage)
        <form method="GET" action="{{ route('service.technician.van', ['technician' => $technician->id]) }}" class="mt-3 flex flex-wrap items-end gap-2" data-van-search>
            <div class="w-72"><x-ui.field name="q" :label="__('service::field.van_search')" :value="request('q')" /></div>
            <x-ui.button type="submit" tone="secondary">{{ __('service::field.van_search') }}</x-ui.button>
        </form>
        <form method="POST" action="{{ route('service.technician.van.level', ['technician' => $technician->id]) }}" class="mt-3 flex flex-wrap items-end gap-2">
            @csrf
            <div class="w-72"><x-ui.select name="product_id" :label="__('service::field.van_part')" required :options="$products" :placeholder="__('core.form.choose')" /></div>
            <div class="w-28"><x-ui.field name="par_qty" type="number" :label="__('service::field.van_par')" required /></div>
            <x-ui.button type="submit" tone="secondary">{{ __('service::field.van_level_save') }}</x-ui.button>
        </form>
        @if ($technician->van && $rowsList->contains(fn ($r) => bccomp($r['short'], '0', 4) > 0))
            <form method="POST" action="{{ route('service.technician.van.refill', ['technician' => $technician->id]) }}" class="mt-3">
                @csrf
                <x-ui.button type="submit" tone="primary">{{ __('service::field.van_refill') }}</x-ui.button>
                <p class="mt-1 text-xs text-(--color-ink-muted)">{{ __('service::field.van_refill_hint') }}</p>
            </form>
        @endif
    @endif
    {{-- ⭐ ফাঁক ২০৩ — ভ্যানের মাল গোনা: খাতার সংখ্যা পাশে, গোনা লিখে মজুদের গণনার খসড়া (পার্থক্য মজুদের অনুমোদনে) --}}
    @if ($sheet !== [])
        <section data-boxed data-van-count class="mt-4 overflow-x-auto rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
            <h2 class="mb-2 font-semibold">{{ __('service::field.van_count') }}</h2>
            <form method="POST" action="{{ route('service.technician.van.count', ['technician' => $technician->id]) }}">
                @csrf
                <table class="w-full text-sm">
                    <thead><tr class="text-xs text-(--color-ink-muted)">
                        <th class="text-start">{{ __('service::field.van_part') }}</th>
                        <th class="text-end">{{ __('service::field.van_book') }}</th>
                        <th class="text-end">{{ __('service::field.van_counted') }}</th>
                    </tr></thead>
                    <tbody>
                        @foreach ($sheet as $r)
                            <tr class="border-t border-(--color-border)" data-van-count-row="{{ $r['product']->id }}">
                                <td>{{ $r['product']->code }} · {{ $r['product']->name() }}</td>
                                <td class="text-end tabular-nums">{{ rtrim(rtrim($r['book'], '0'), '.') ?: '0' }}</td>
                                <td class="text-end"><input type="number" step="any" min="0" name="counted[{{ $r['product']->id }}]" aria-label="{{ __('service::field.van_counted') }} {{ $r['product']->code }}"
                                    class="w-24 rounded-(--radius-field) border border-(--color-border) px-2 py-1 text-end"></td>
                            </tr>
                        @endforeach
                    </tbody>
                    <tfoot><tr class="border-t border-(--color-border) font-semibold">
                        <td colspan="3">{{ __('service::field.van_count_lines', ['n' => count($sheet)]) }}</td>
                    </tr></tfoot>
                </table>
                @error('counted')<p class="mt-1 text-sm text-(--color-danger)">{{ $message }}</p>@enderror
                <div class="mt-3"><x-ui.button type="submit" tone="primary">{{ __('service::field.van_count_save') }}</x-ui.button></div>
                <p class="mt-1 text-xs text-(--color-ink-muted)">{{ __('service::field.van_count_hint') }}</p>
            </form>
        </section>
    @endif
</x-layouts.app>
