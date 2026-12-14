{{-- ⭐ প্ল্যাটফর্মের কর্মী — নমুনা ৭ (মালিক, ১৩ ডিসেম্বর ২০২৬: "আমি ছাড়া আরও কয়েকজন থাকবে, সেটা যাতে ক্রিয়েট করে নেওয়া যায়");
     ১৪ ডিসেম্বর: প্ল্যাটফর্ম অ্যাডমিন একজনই, তৈরি চারটা ভূমিকা, আর অ্যাডমিন নিজে ভূমিকা বানান ([[\App\Core\Platform\PlatformRole]]) --}}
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
            <div class="overflow-x-auto"><table class="ui-list w-full">
                <thead><tr><th class="{{ $th }}">{{ __('platform.col_name') }}</th><th class="{{ $th }}">{{ __('platform.col_email') }}</th><th class="{{ $th }}">{{ __('platform.col_role') }}</th><th class="{{ $th }}">{{ __('platform.sa.last_login') }}</th><th class="{{ $th }}">{{ __('platform.activity.where') }}</th></tr></thead>
                <tbody>
                @php
                    // ⭐ কর্মীর শেষ লগইন, IP, যন্ত্র, শেষ ৩০ দিনের ব্যর্থ চেষ্টা (পরিকল্পনা ধাপ B — কর্মীর সেশন/IP)
                    $lastOk = \App\Models\LoginAttempt::query()->whereIn('user_id', $staff->pluck('id'))->where('succeeded', true)->latest('id')->get()->unique('user_id')->keyBy('user_id');
                    $fails = \App\Models\LoginAttempt::query()->whereIn('user_id', $staff->pluck('id'))->where('succeeded', false)->where('created_at', '>=', now()->subDays(30))->selectRaw('user_id, count(*) as n')->groupBy('user_id')->pluck('n', 'user_id');
                @endphp
                @foreach ($staff as $s)
                    <tr data-staff="{{ $s->id }}">
                        <td class="{{ $td }} font-medium">{{ $s->name }}</td>
                        <td class="{{ $td }}">{{ $s->email }}</td>
                        <td class="{{ $td }}">
                            @if (auth()->id() !== $s->id && $s->platform_role !== \App\Core\Platform\PlatformRole::ADMIN && auth()->user()->can('platform.staff'))
                                <form method="POST" action="{{ route('platform.staff.update', $s) }}" class="flex items-center gap-2">
                                    @csrf @method('PUT')
                                    <select name="role" aria-label="{{ __('platform.col_role') }}" class="h-(--spacing-field) rounded-(--radius-field) border border-(--color-border) bg-(--color-surface-card) px-2 text-sm">
                                        @foreach ($assignable as $r => $rName)<option value="{{ $r }}" @selected($s->platform_role === $r)>{{ $rName }}</option>@endforeach
                                        <option value="">{{ __('platform.remove_role') }}</option>
                                    </select>
                                    <x-ui.button tone="secondary" type="submit">{{ __('platform.save') }}</x-ui.button>
                                </form>
                            @else
                                <x-ui.badge tone="info">{{ \App\Core\Platform\PlatformRole::label($s->platform_role) }}</x-ui.badge>
                            @endif
                        </td>
                        <td class="{{ $td }} whitespace-nowrap text-xs">{{ $s->last_login_at ? \Illuminate\Support\Carbon::parse($s->last_login_at)->translatedFormat('j M Y, g:i A') : '—' }}@if (($fails[$s->id] ?? 0) > 0)<span class="block text-(--color-danger)">{{ __('platform.staff_fails', ['n' => $fails[$s->id]]) }}</span>@endif</td>
                        <td class="{{ $td }} text-xs text-(--color-ink-muted)">{{ $lastOk[$s->id]->ip_address ?? '—' }}@if ($lastOk[$s->id]->user_agent ?? null)<span class="block max-w-[14rem] truncate" title="{{ $lastOk[$s->id]->user_agent }}">{{ $lastOk[$s->id]->user_agent }}</span>@endif</td>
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
                    <select name="role" aria-label="{{ __('platform.col_role') }}" class="{{ $field }}">@foreach ($assignable as $r => $rName)<option value="{{ $r }}">{{ $rName }}</option>@endforeach</select>
                    <x-ui.button tone="primary" type="submit">{{ __('platform.add_staff') }}</x-ui.button>
                </form>
            @endcan
        </section>

        <section class="{{ $card }}" data-platform-who-can>
            <h2 class="mb-1 font-semibold">{{ __('platform.who_can') }}</h2>
            <p class="mb-3 text-sm text-(--color-ink-muted)">{{ __('platform.one_admin_note') }}</p>
            <div class="overflow-x-auto"><table class="ui-list w-full">
                <thead><tr><th class="{{ $th }}"></th>@foreach ($columns as $r => $rName)<th class="{{ $th }} text-center" data-role-col="{{ $r }}">{{ $rName }}</th>@endforeach</tr></thead>
                <tbody>
                @foreach ($abilities as $ability)
                    <tr><td class="{{ $td }}">{{ __('platform.abilities.'.$ability) }}</td>
                        @foreach ($columns as $r => $rName)<td class="{{ $td }} text-center">@if (in_array($ability, \App\Core\Platform\PlatformRole::abilitiesOf($r), true))<x-ui.icon name="check" :size="16" class="inline text-(--color-success)" /><span class="sr-only">✓</span>@else<span class="text-(--color-ink-muted)">—</span>@endif</td>@endforeach
                    </tr>
                @endforeach
                </tbody>
            </table></div>

            @can('platform.staff')
                {{-- ⭐ অ্যাডমিনের নিজের ভূমিকা — নাম আর টিক; বানানোগুলোও এখানেই বদলায় --}}
                @foreach (['' => ['name' => '', 'abilities' => []]] + $custom as $key => $row)
                    <form method="POST" action="{{ route('platform.staff.roles.save') }}" class="mt-4 grid gap-2 rounded-(--radius-field) border border-(--color-border) p-3" data-platform-role-form="{{ $key === '' ? 'new' : $key }}">
                        @csrf
                        @if ($key !== '')<input type="hidden" name="key" value="{{ $key }}">@endif
                        <label class="text-sm font-semibold" for="role-name-{{ $key === '' ? 'new' : $key }}">{{ $key === '' ? __('platform.new_role') : __('platform.edit_role') }}</label>
                        <input id="role-name-{{ $key === '' ? 'new' : $key }}" name="name" required maxlength="80" value="{{ $row['name'] }}" placeholder="{{ __('platform.role_name') }}" class="{{ $field }}">
                        <div class="flex flex-wrap gap-x-4 gap-y-1 text-sm">
                            @foreach ($grantable as $ability)
                                <label class="inline-flex items-center gap-2"><input type="checkbox" name="abilities[]" value="{{ $ability }}" @checked(in_array($ability, $row['abilities'], true))>{{ __('platform.abilities.'.$ability) }}</label>
                            @endforeach
                        </div>
                        <div><x-ui.button tone="{{ $key === '' ? 'primary' : 'secondary' }}" type="submit">{{ __('platform.save') }}</x-ui.button></div>
                    </form>
                @endforeach
            @endcan
        </section>
    </div>
    @include('platform._audit', ['actions' => ['staff_added', 'staff_role', 'role_added', 'role_changed']])
</x-layouts.app>
