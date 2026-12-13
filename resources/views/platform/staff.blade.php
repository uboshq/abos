{{-- ⭐ প্ল্যাটফর্মের কর্মী — নমুনা ৭ (মালিক, ১৩ ডিসেম্বর ২০২৬: "আমি ছাড়া আরও কয়েকজন থাকবে, সেটা যাতে ক্রিয়েট করে নেওয়া যায়") --}}
@php
    $card = 'rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4';
    $field = 'h-(--spacing-field) w-full rounded-(--radius-field) border border-(--color-border) bg-(--color-surface-card) px-3';
    $th = 'border-b border-(--color-border) px-3 py-2 text-left text-xs font-semibold text-(--color-ink-muted)';
    $td = 'border-b border-(--color-border) px-3 py-2 text-sm';
@endphp
<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('platform.staff') }}</x-slot:title>
    @include('platform._nav')

    <div class="grid gap-4 xl:grid-cols-2">
        <section class="{{ $card }}" data-platform-staff>
            <p class="mb-3 text-sm text-(--color-ink-muted)">{{ __('platform.staff_note') }}</p>
            <div class="overflow-x-auto"><table class="w-full">
                <thead><tr><th class="{{ $th }}">{{ __('platform.col_name') }}</th><th class="{{ $th }}">{{ __('platform.col_email') }}</th><th class="{{ $th }}">{{ __('platform.col_role') }}</th></tr></thead>
                <tbody>
                @foreach ($staff as $s)
                    <tr data-staff="{{ $s->id }}">
                        <td class="{{ $td }} font-medium">{{ $s->name }}</td>
                        <td class="{{ $td }}">{{ $s->email }}</td>
                        <td class="{{ $td }}">
                            @if (auth()->id() !== $s->id && auth()->user()->can('platform.staff'))
                                <form method="POST" action="{{ route('platform.staff.update', $s) }}" class="flex items-center gap-2">
                                    @csrf @method('PUT')
                                    <select name="role" aria-label="{{ __('platform.col_role') }}" class="h-(--spacing-field) rounded-(--radius-field) border border-(--color-border) bg-(--color-surface-card) px-2 text-sm">
                                        @foreach ($roles as $r)<option value="{{ $r }}" @selected($s->platform_role === $r)>{{ __('platform.roles.'.$r) }}</option>@endforeach
                                        <option value="">{{ __('platform.remove_role') }}</option>
                                    </select>
                                    <x-ui.button tone="secondary" type="submit">{{ __('platform.save') }}</x-ui.button>
                                </form>
                            @else
                                <x-ui.badge tone="info">{{ __('platform.roles.'.$s->platform_role) }}</x-ui.badge>
                            @endif
                        </td>
                    </tr>
                @endforeach
                </tbody>
            </table></div>
            <x-ui.list-totals :rows="$staff" />
            <x-ui.pager :rows="$staff" />

            @can('platform.staff')
                <form method="POST" action="{{ route('platform.staff.store') }}" class="mt-4 grid gap-2 sm:grid-cols-4" data-platform-staff-new>
                    @csrf
                    <input name="name" required maxlength="120" placeholder="{{ __('platform.col_name') }}" aria-label="{{ __('platform.col_name') }}" value="{{ old('name') }}" class="{{ $field }}">
                    <input name="email" type="email" required maxlength="191" placeholder="{{ __('platform.col_email') }}" aria-label="{{ __('platform.col_email') }}" value="{{ old('email') }}" class="{{ $field }}">
                    <select name="role" aria-label="{{ __('platform.col_role') }}" class="{{ $field }}">@foreach ($roles as $r)<option value="{{ $r }}">{{ __('platform.roles.'.$r) }}</option>@endforeach</select>
                    <x-ui.button tone="primary" type="submit">{{ __('platform.add_staff') }}</x-ui.button>
                </form>
            @endcan
        </section>

        <section class="{{ $card }}" data-platform-who-can>
            <h2 class="mb-3 font-semibold">{{ __('platform.who_can') }}</h2>
            <div class="overflow-x-auto"><table class="w-full">
                <thead><tr><th class="{{ $th }}"></th>@foreach ($roles as $r)<th class="{{ $th }} text-center">{{ __('platform.roles.'.$r) }}</th>@endforeach</tr></thead>
                <tbody>
                @foreach ($abilities as $ability => $allowed)
                    <tr><td class="{{ $td }}">{{ __('platform.abilities.'.$ability) }}</td>
                        @foreach ($roles as $r)<td class="{{ $td }} text-center">@if (in_array($r, $allowed, true))<x-ui.icon name="check" :size="16" class="inline text-(--color-success)" /><span class="sr-only">✓</span>@else<span class="text-(--color-ink-muted)">—</span>@endif</td>@endforeach
                    </tr>
                @endforeach
                </tbody>
            </table></div>
        </section>
    </div>
</x-layouts.app>
