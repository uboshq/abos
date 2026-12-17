{{--
    ⭐ মেনু ব্যবস্থাপনা — কার্ডের তালিকা (মালিক, ১৭ ডিসেম্বর ২০২৬; [[MenuCardController]])।
    প্রতিটা সারি নিজেই ফর্ম: নাম, শাখা, পথ, দিন, সময়, চালু। ⓘ Alpine নেই — CSP-নিরাপদ।
--}}
@php($field = 'rounded-(--radius-field) border border-(--color-border) bg-(--color-surface-card) px-2 py-1 font-normal')
<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('restaurant::menu.menu_cards') }}</x-slot:title>

    <div class="space-y-4" data-menu-cards>
        <div>
            <h1 data-page-title class="text-xl font-semibold">{{ __('restaurant::menu.menu_cards') }}</h1>
            <p class="text-sm text-(--color-ink-muted)">{{ __('restaurant::cards.lead') }}</p>
        </div>

        <x-ui.errors />
        @if (session('status'))
            <p class="rounded-(--radius-card) border border-(--color-success) bg-(--color-surface-card) p-3 text-sm font-semibold text-(--color-success)" role="status">{{ session('status') }}</p>
        @endif

        <section class="rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
            @if ($canManage)
                @foreach ($cards as $c)
                    <form id="card-{{ $c->id }}" method="POST" action="{{ route('restaurant.card.update', $c->id) }}">@csrf @method('PUT')</form>
                @endforeach
                <form id="card-new" method="POST" action="{{ route('restaurant.card.store') }}">@csrf</form>
            @endif
            <div class="overflow-x-auto">
                <table class="{{ $canManage ? 'ui-grid is-dense' : 'ui-list' }} w-full text-sm">
                    <thead class="text-left text-(--color-ink-muted)">
                        <tr>
                            <th>{{ __('restaurant::cards.code') }}</th>
                            <th>{{ __('restaurant::cards.name_bn') }} / {{ __('restaurant::cards.name_en') }}</th>
                            <th>{{ __('restaurant::cards.branch') }}</th>
                            <th>{{ __('restaurant::cards.channel') }}</th>
                            <th>{{ __('restaurant::cards.days') }}</th>
                            <th>{{ __('restaurant::cards.hours') }}</th>
                            <th class="text-right">{{ __('restaurant::cards.items') }}</th>
                            <th>{{ __('restaurant::cards.active') }}</th>
                            <th></th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($cards as $c)
                            @php($f = 'card-'.$c->id)
                            <tr data-card-row="{{ $c->code }}">
                                @if ($canManage)
                                    <td><input form="{{ $f }}" name="code" value="{{ $c->code }}" required maxlength="20" class="{{ $field }} w-24 uppercase" aria-label="{{ __('restaurant::cards.code') }}"></td>
                                    <td>
                                        <input form="{{ $f }}" name="name_bn" value="{{ $c->name_bn }}" maxlength="80" class="{{ $field }} w-36" aria-label="{{ __('restaurant::cards.name_bn') }}">
                                        <input form="{{ $f }}" name="name_en" value="{{ $c->name_en }}" required maxlength="80" class="{{ $field }} mt-1 w-36" aria-label="{{ __('restaurant::cards.name_en') }}">
                                    </td>
                                    <td>
                                        <select form="{{ $f }}" name="branch_id" class="{{ $field }}" aria-label="{{ __('restaurant::cards.branch') }}">
                                            <option value="">{{ __('restaurant::cards.all_branches') }}</option>
                                            @foreach ($branches as $b)
                                                <option value="{{ $b->id }}" @selected($c->branch_id === $b->id)>{{ $b->name() }}</option>
                                            @endforeach
                                        </select>
                                    </td>
                                    <td>
                                        <select form="{{ $f }}" name="channel" class="{{ $field }}" aria-label="{{ __('restaurant::cards.channel') }}">
                                            @foreach ($channels as $ch)
                                                <option value="{{ $ch }}" @selected($c->channel === $ch)>{{ __('restaurant::cards.channel_'.$ch) }}</option>
                                            @endforeach
                                        </select>
                                    </td>
                                    <td>
                                        <fieldset class="flex flex-wrap gap-1 text-xs" aria-label="{{ __('restaurant::cards.days') }}">
                                            @for ($d = 1; $d <= 7; $d++)
                                                <label class="flex items-center gap-0.5"><input form="{{ $f }}" type="checkbox" name="days[]" value="{{ $d }}" @checked(str_contains($c->days, (string) $d))>{{ __('restaurant::cards.day_'.$d) }}</label>
                                            @endfor
                                        </fieldset>
                                    </td>
                                    <td class="whitespace-nowrap">
                                        <input form="{{ $f }}" name="starts_at" type="time" value="{{ $c->starts_at ? substr($c->starts_at, 0, 5) : '' }}" class="{{ $field }}" aria-label="{{ __('restaurant::cards.starts_at') }}">
                                        <input form="{{ $f }}" name="ends_at" type="time" value="{{ $c->ends_at ? substr($c->ends_at, 0, 5) : '' }}" class="{{ $field }}" aria-label="{{ __('restaurant::cards.ends_at') }}">
                                    </td>
                                    <td class="text-right tabular-nums">{{ $c->items_count }}</td>
                                    <td><input form="{{ $f }}" type="checkbox" name="is_active" value="1" @checked($c->is_active) aria-label="{{ __('restaurant::cards.active') }}">
                                        @if (in_array($c->id, $openNow, true))<x-ui.badge tone="success">{{ __('restaurant::cards.open_now') }}</x-ui.badge>@endif</td>
                                    <td class="whitespace-nowrap"><x-ui.button type="submit" form="{{ $f }}" tone="primary">{{ __('restaurant::cards.save') }}</x-ui.button>
                                        <x-ui.button :href="route('restaurant.card.show', $c->id)">{{ __('restaurant::cards.open') }}</x-ui.button></td>
                                @else
                                    <td class="font-semibold">{{ $c->code }}</td>
                                    <td>{{ $c->name() }}</td>
                                    <td>{{ $c->branch?->name() ?? __('restaurant::cards.all_branches') }}</td>
                                    <td>{{ __('restaurant::cards.channel_'.$c->channel) }}</td>
                                    <td>{{ collect(str_split($c->days))->map(fn ($d) => __('restaurant::cards.day_'.$d))->implode(' ') }}</td>
                                    <td>{{ $c->starts_at ? substr($c->starts_at, 0, 5).'–'.substr((string) $c->ends_at, 0, 5) : __('restaurant::cards.all_day') }}</td>
                                    <td class="text-right tabular-nums">{{ $c->items_count }}</td>
                                    <td>@if (in_array($c->id, $openNow, true))<x-ui.badge tone="success">{{ __('restaurant::cards.open_now') }}</x-ui.badge>@else{{ $c->is_active ? '✓' : '—' }}@endif</td>
                                    <td><x-ui.button :href="route('restaurant.card.show', $c->id)">{{ __('restaurant::cards.open') }}</x-ui.button></td>
                                @endif
                            </tr>
                        @endforeach
                        @if ($canManage)
                            <tr data-card-new>
                                <td><input form="card-new" name="code" required maxlength="20" class="{{ $field }} w-24 uppercase" aria-label="{{ __('restaurant::cards.code') }}"></td>
                                <td>
                                    <input form="card-new" name="name_bn" maxlength="80" placeholder="{{ __('restaurant::cards.name_bn') }}" class="{{ $field }} w-36" aria-label="{{ __('restaurant::cards.name_bn') }}">
                                    <input form="card-new" name="name_en" required maxlength="80" placeholder="{{ __('restaurant::cards.name_en') }}" class="{{ $field }} mt-1 w-36" aria-label="{{ __('restaurant::cards.name_en') }}">
                                </td>
                                <td>
                                    <select form="card-new" name="branch_id" class="{{ $field }}" aria-label="{{ __('restaurant::cards.branch') }}">
                                        <option value="">{{ __('restaurant::cards.all_branches') }}</option>
                                        @foreach ($branches as $b)
                                            <option value="{{ $b->id }}">{{ $b->name() }}</option>
                                        @endforeach
                                    </select>
                                </td>
                                <td>
                                    <select form="card-new" name="channel" class="{{ $field }}" aria-label="{{ __('restaurant::cards.channel') }}">
                                        @foreach ($channels as $ch)
                                            <option value="{{ $ch }}">{{ __('restaurant::cards.channel_'.$ch) }}</option>
                                        @endforeach
                                    </select>
                                </td>
                                <td>
                                    <fieldset class="flex flex-wrap gap-1 text-xs" aria-label="{{ __('restaurant::cards.days') }}">
                                        @for ($d = 1; $d <= 7; $d++)
                                            <label class="flex items-center gap-0.5"><input form="card-new" type="checkbox" name="days[]" value="{{ $d }}" checked>{{ __('restaurant::cards.day_'.$d) }}</label>
                                        @endfor
                                    </fieldset>
                                </td>
                                <td class="whitespace-nowrap">
                                    <input form="card-new" name="starts_at" type="time" class="{{ $field }}" aria-label="{{ __('restaurant::cards.starts_at') }}">
                                    <input form="card-new" name="ends_at" type="time" class="{{ $field }}" aria-label="{{ __('restaurant::cards.ends_at') }}">
                                </td>
                                <td></td>
                                <td></td>
                                <td><x-ui.button type="submit" form="card-new" tone="primary">{{ __('restaurant::cards.add') }}</x-ui.button></td>
                            </tr>
                        @endif
                        @if ($cards->isEmpty() && ! $canManage)
                            <tr><td colspan="9" class="p-3 text-center text-(--color-ink-muted)">{{ __('restaurant::cards.none') }}</td></tr>
                        @endif
                    </tbody>
                </table>
            </div>
        </section>
    </div>
</x-layouts.app>
