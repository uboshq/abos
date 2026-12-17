{{--
    ⭐ অপচয় — লেখা, তারিখ ধরে তালিকা, কারণ ধরে খরচ (মালিক, ১৭ ডিসেম্বর ২০২৬; [[WastageController]])।
    ⓘ Alpine নেই — CSP-নিরাপদ; পণ্য বাছা datalist দিয়ে।
--}}
@php($field = 'rounded-(--radius-field) border border-(--color-border) bg-(--color-surface-card) px-2 py-1 font-normal')
@php($money = fn ($v) => '৳'.\App\Core\Support\Money::format((string) $v, 2))
<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('restaurant::menu.wastage') }}</x-slot:title>

    <div class="space-y-4" data-rest-wastage>
        <div class="flex flex-wrap items-end justify-between gap-3">
            <div>
                <h1 data-page-title class="text-xl font-semibold">{{ __('restaurant::menu.wastage') }}</h1>
                <p class="text-sm text-(--color-ink-muted)">{{ __('restaurant::wastage.lead') }}</p>
            </div>
            <form method="GET" class="flex flex-wrap items-end gap-2">
                <label class="flex flex-col gap-1 text-sm font-medium">{{ __('restaurant::wastage.from') }}
                    <input type="date" name="from" value="{{ $from->toDateString() }}" class="{{ $field }}">
                </label>
                <label class="flex flex-col gap-1 text-sm font-medium">{{ __('restaurant::wastage.to') }}
                    <input type="date" name="to" value="{{ $to->toDateString() }}" class="{{ $field }}">
                </label>
                <x-ui.button type="submit">{{ __('restaurant::wastage.show') }}</x-ui.button>
            </form>
        </div>

        <x-ui.errors />
        @include('restaurant::partials.no-branch')
        @if (session('status'))
            <p class="rounded-(--radius-card) border border-(--color-success) bg-(--color-surface-card) p-3 text-sm font-semibold text-(--color-success)" role="status">{{ session('status') }}</p>
        @endif

        @if ($canManage)
            @if ($reasons->isEmpty())
                <p class="rounded-(--radius-card) border border-(--color-warning) bg-(--color-surface-card) p-3 text-sm" data-wastage-no-reasons>{{ __('restaurant::wastage.no_reasons') }}</p>
            @else
                <form method="POST" action="{{ route('restaurant.wastage.store') }}" class="grid gap-3 rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4 sm:grid-cols-4" data-wastage-new>
                    @csrf
                    <h2 class="font-semibold sm:col-span-4">{{ __('restaurant::wastage.new') }}</h2>
                    <label class="flex flex-col gap-1 text-sm font-medium sm:col-span-2">{{ __('restaurant::wastage.item') }}
                        <input name="product" list="waste-products" value="{{ old('product') }}" required maxlength="120" autocomplete="off" class="{{ $field }}">
                    </label>
                    <datalist id="waste-products">
                        @foreach ($products as $p)
                            <option value="{{ $p->code }} · {{ $p->name() }}"></option>
                        @endforeach
                    </datalist>
                    <label class="flex flex-col gap-1 text-sm font-medium">{{ __('restaurant::wastage.qty') }}
                        <input name="qty" type="number" min="0.001" step="0.001" value="{{ old('qty', 1) }}" required class="{{ $field }} text-right">
                    </label>
                    <label class="flex flex-col gap-1 text-sm font-medium">{{ __('restaurant::wastage.cause') }}
                        <select name="cause" class="{{ $field }}">
                            @foreach (\App\Modules\Restaurant\Models\Wastage::CAUSES as $c)
                                <option value="{{ $c }}" @selected(old('cause') === $c)>{{ __('restaurant::wastage.cause_'.$c) }}</option>
                            @endforeach
                        </select>
                    </label>
                    <label class="flex flex-col gap-1 text-sm font-medium">{{ __('restaurant::wastage.reason') }}
                        <select name="reason_code_id" required class="{{ $field }}">
                            @foreach ($reasons as $r)
                                <option value="{{ $r->id }}" @selected((int) old('reason_code_id') === $r->id)>{{ $r->code }} · {{ $r->name_bn && app()->getLocale() === 'bn' ? $r->name_bn : $r->name_en }}</option>
                            @endforeach
                        </select>
                    </label>
                    <label class="flex flex-col gap-1 text-sm font-medium">{{ __('restaurant::wastage.warehouse') }}
                        <select name="warehouse_id" class="{{ $field }}">
                            <option value="">{{ __('restaurant::wastage.default_store') }}</option>
                            @foreach ($warehouses as $w)
                                <option value="{{ $w->id }}">{{ $w->name() }}</option>
                            @endforeach
                        </select>
                    </label>
                    <label class="flex flex-col gap-1 text-sm font-medium">{{ __('restaurant::wastage.date') }}
                        <input name="trx_date" type="date" value="{{ old('trx_date', today()->toDateString()) }}" max="{{ today()->toDateString() }}" class="{{ $field }}">
                    </label>
                    <label class="flex flex-col gap-1 text-sm font-medium">{{ __('restaurant::wastage.note') }}
                        <input name="note" value="{{ old('note') }}" maxlength="300" class="{{ $field }}">
                    </label>
                    <div class="sm:col-span-4"><x-ui.button type="submit" tone="danger">{{ __('restaurant::wastage.save') }}</x-ui.button></div>
                </form>
            @endif
        @endif

        <section class="grid gap-3 sm:grid-cols-4" data-wastage-summary>
            <div class="rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
                <p class="text-sm text-(--color-ink-muted)">{{ __('restaurant::wastage.total') }}</p>
                <p class="text-2xl font-bold tabular-nums" data-wastage-total>{{ $money($total) }}</p>
            </div>
            @foreach ($byCause as $cause => $c)
                <div class="rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4" data-wastage-cause="{{ $cause }}">
                    <p class="text-sm text-(--color-ink-muted)">{{ __('restaurant::wastage.cause_'.$cause) }} · {{ $c->n }}</p>
                    <p class="text-lg font-semibold tabular-nums">{{ $money($c->cost) }}</p>
                </div>
            @endforeach
        </section>

        <section class="rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4" data-wastage-list>
            <div class="overflow-x-auto">
                <table class="ui-list w-full text-sm">
                    <thead class="text-left text-(--color-ink-muted)">
                        <tr>
                            <th>{{ __('restaurant::wastage.no') }}</th>
                            <th>{{ __('restaurant::wastage.date') }}</th>
                            <th>{{ __('restaurant::wastage.item') }}</th>
                            <th class="text-right">{{ __('restaurant::wastage.qty') }}</th>
                            <th>{{ __('restaurant::wastage.cause') }}</th>
                            <th>{{ __('restaurant::wastage.reason') }}</th>
                            <th class="text-right">{{ __('restaurant::wastage.cost') }}</th>
                            <th>{{ __('restaurant::wastage.by') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($rows as $w)
                            <tr data-wastage-row="{{ $w->waste_no }}">
                                <td class="tabular-nums">{{ $w->waste_no }}</td>
                                <td class="tabular-nums">{{ $w->trx_date->format('d-m-Y') }}</td>
                                <td>{{ $w->product?->name() }}@if ($w->by_recipe) <span class="text-xs">({{ __('restaurant::wastage.by_recipe') }})</span>@endif @if ($w->note)<br><span class="text-xs">{{ $w->note }}</span>@endif</td>
                                <td class="text-right tabular-nums">{{ \App\Core\Support\Money::quantity((string) $w->qty, 3) }}</td>
                                <td>{{ __('restaurant::wastage.cause_'.$w->cause) }}</td>
                                <td>{{ $w->reason?->code }}</td>
                                <td class="text-right tabular-nums">{{ $money($w->cost) }}</td>
                                <td>{{ $w->creator?->name }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="8" class="p-3 text-center text-(--color-ink-muted)">{{ __('restaurant::wastage.none') }}</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            <x-ui.list-totals :rows="$rows" />
            <div class="mt-3">{{ $rows->links() }}</div>
        </section>
    </div>
</x-layouts.app>
