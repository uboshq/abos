{{--
    ⭐ টেবিল ও মেঝে (মালিক, ১৭ ডিসেম্বর ২০২৬; [[TableController]], [[FloorBoard]])।
    উপরে: এলাকা ধরে মেঝের ছবি (এখনকার অবস্থা, "পরিষ্কার হলো") । নিচে: টেবিল সাজানোর ছক।
    ⓘ Alpine নেই — সাধারণ ফর্ম, তাই CSP-নিরাপদ।
--}}
@php($field = 'rounded-(--radius-field) border border-(--color-border) bg-(--color-surface-card) px-2 py-1 font-normal')
@php($tones = \App\Modules\Restaurant\Services\FloorBoard::TONES)
<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('restaurant::menu.tables') }}</x-slot:title>

    <div class="space-y-4" data-rest-tables>
        <div class="flex flex-wrap items-end justify-between gap-3">
            <div>
                <h1 data-page-title class="text-xl font-semibold">{{ __('restaurant::menu.tables') }}</h1>
                <p class="text-sm text-(--color-ink-muted)">{{ __('restaurant::tables.lead') }}</p>
            </div>
            <form method="GET" class="flex items-end gap-2">
                <label class="flex flex-col gap-1 text-sm font-medium">{{ __('restaurant::tables.branch') }}
                    <select name="branch" class="{{ $field }}">
                        @foreach ($branches as $b)
                            <option value="{{ $b->id }}" @selected($branchId === $b->id)>{{ $b->name() }}</option>
                        @endforeach
                    </select>
                </label>
                <x-ui.button type="submit">{{ __('restaurant::tables.show') }}</x-ui.button>
            </form>
        </div>

        <x-ui.errors />
        @include('restaurant::partials.no-branch')
        @if (session('status'))
            <p class="rounded-(--radius-card) border border-(--color-success) bg-(--color-surface-card) p-3 text-sm font-semibold text-(--color-success)" role="status">{{ session('status') }}</p>
        @endif

        <section class="rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4" data-floor>
            <p class="mb-3 text-sm text-(--color-ink-muted)">{{ __('restaurant::tables.seats_total', ['tables' => $tables->where('is_active', true)->count(), 'seats' => $tables->where('is_active', true)->sum('seats')]) }}</p>
            @forelse ($tables->groupBy(fn ($t) => $t->area ?? '—') as $area => $group)
                <h2 class="mt-2 mb-2 text-sm font-semibold">{{ $area }}</h2>
                <div class="grid grid-cols-2 gap-2 sm:grid-cols-4 lg:grid-cols-6">
                    @foreach ($group as $t)
                        @php($state = $states[$t->id] ?? 'free')
                        <div class="rounded-(--radius-card) border border-(--color-border) p-3" data-floor-table="{{ $t->code }}" data-state="{{ $state }}">
                            <p class="text-lg font-bold">{{ $t->code }}</p>
                            <p class="text-xs text-(--color-ink-muted)">{{ $t->seats }} · {{ __('restaurant::tables.shape_'.$t->shape) }}</p>
                            <x-ui.badge :tone="$tones[$state] ?? 'draft'">{{ __('restaurant::tables.state_'.$state) }}</x-ui.badge>
                            @if ($state === 'cleaning')
                                <form method="POST" action="{{ route('restaurant.table.cleaned', $t->id) }}" class="mt-2">
                                    @csrf
                                    <x-ui.button type="submit">{{ __('restaurant::tables.mark_cleaned') }}</x-ui.button>
                                </form>
                            @endif
                        </div>
                    @endforeach
                </div>
            @empty
                <p class="text-sm text-(--color-ink-muted)">{{ __('restaurant::tables.none') }}</p>
            @endforelse
        </section>

        @if ($canManage)
            <section class="rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4" data-table-editor>
                @foreach ($tables as $t)
                    <form id="tbl-{{ $t->id }}" method="POST" action="{{ route('restaurant.table.update', $t->id) }}">@csrf @method('PUT')</form>
                @endforeach
                <form id="tbl-new" method="POST" action="{{ route('restaurant.table.store') }}">@csrf<input type="hidden" name="branch_id" value="{{ $branchId }}"></form>
                <div class="overflow-x-auto">
                    <table class="ui-grid is-dense w-full text-sm">
                        <thead class="text-left text-(--color-ink-muted)">
                            <tr>
                                <th>{{ __('restaurant::tables.code') }}</th>
                                <th>{{ __('restaurant::tables.area') }}</th>
                                <th class="text-right">{{ __('restaurant::tables.seats') }}</th>
                                <th>{{ __('restaurant::tables.shape') }}</th>
                                <th class="text-right">{{ __('restaurant::tables.sort') }}</th>
                                <th>{{ __('restaurant::tables.active') }}</th>
                                <th></th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($tables as $t)
                                @php($f = 'tbl-'.$t->id)
                                <tr data-table-row="{{ $t->code }}">
                                    <td><input form="{{ $f }}" name="code" value="{{ $t->code }}" required maxlength="20" class="{{ $field }} w-20" aria-label="{{ __('restaurant::tables.code') }}"></td>
                                    <td><input form="{{ $f }}" name="area" value="{{ $t->area }}" maxlength="40" class="{{ $field }} w-32" aria-label="{{ __('restaurant::tables.area') }}"></td>
                                    <td class="text-right"><input form="{{ $f }}" name="seats" type="number" min="1" max="99" value="{{ $t->seats }}" required class="{{ $field }} w-16 text-right" aria-label="{{ __('restaurant::tables.seats') }}"></td>
                                    <td>
                                        <select form="{{ $f }}" name="shape" class="{{ $field }}" aria-label="{{ __('restaurant::tables.shape') }}">
                                            @foreach ($shapes as $s)
                                                <option value="{{ $s }}" @selected($t->shape === $s)>{{ __('restaurant::tables.shape_'.$s) }}</option>
                                            @endforeach
                                        </select>
                                    </td>
                                    <td class="text-right"><input form="{{ $f }}" name="sort" type="number" min="0" max="9999" value="{{ $t->sort }}" class="{{ $field }} w-16 text-right" aria-label="{{ __('restaurant::tables.sort') }}"></td>
                                    <td><input form="{{ $f }}" type="checkbox" name="is_active" value="1" @checked($t->is_active) aria-label="{{ __('restaurant::tables.active') }}"></td>
                                    <td><x-ui.button type="submit" form="{{ $f }}" tone="primary">{{ __('restaurant::tables.save') }}</x-ui.button></td>
                                </tr>
                            @endforeach
                            <tr data-table-new>
                                <td><input form="tbl-new" name="code" required maxlength="20" class="{{ $field }} w-20" aria-label="{{ __('restaurant::tables.code') }}"></td>
                                <td><input form="tbl-new" name="area" maxlength="40" class="{{ $field }} w-32" aria-label="{{ __('restaurant::tables.area') }}"></td>
                                <td class="text-right"><input form="tbl-new" name="seats" type="number" min="1" max="99" value="4" required class="{{ $field }} w-16 text-right" aria-label="{{ __('restaurant::tables.seats') }}"></td>
                                <td>
                                    <select form="tbl-new" name="shape" class="{{ $field }}" aria-label="{{ __('restaurant::tables.shape') }}">
                                        @foreach ($shapes as $s)
                                            <option value="{{ $s }}">{{ __('restaurant::tables.shape_'.$s) }}</option>
                                        @endforeach
                                    </select>
                                </td>
                                <td class="text-right"><input form="tbl-new" name="sort" type="number" min="0" max="9999" value="0" class="{{ $field }} w-16 text-right" aria-label="{{ __('restaurant::tables.sort') }}"></td>
                                <td></td>
                                <td><x-ui.button type="submit" form="tbl-new" tone="primary">{{ __('restaurant::tables.add') }}</x-ui.button></td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </section>
        @endif
    </div>
</x-layouts.app>
