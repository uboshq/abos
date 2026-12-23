{{-- ⭐ "অ্যাকশন ▾" — মালিক, ৯ নভেম্বর ২০২৬ ("Abos er sokol list sob skin dekhe deke update koro"): আগের লেখা-লিংকগুলো গ্রাহকের তালিকার মতো মেনুতে --}}
@php
    // ⓘ চলতি কোম্পানির সদস্য না হলে এখানে সম্পাদনা নয় — সেই কোম্পানিতে গিয়ে (ডেমো হাঁটা, ২৩ ডিসেম্বর ২০২৬)
    $items = ($user->companies->contains('id', \App\Core\Support\CompanyContext::id()) && (auth()->user()?->can('update', $user) ?? false))
        ? [['label' => __('core.action.edit'), 'url' => route('system_admin.user.edit', $user)]]
        : [['label' => __('core.action.edit'), 'url' => route('system_admin.user.edit', $user),
            'off' => $user->companies->contains('id', \App\Core\Support\CompanyContext::id())
                ? __('system_admin::field.user_edit_not_yours')
                : __('system_admin::field.user_edit_in', ['company' => $user->companies->map(fn ($c) => $c->code)->implode(', ')])]];
@endphp
<x-ui.row-actions :label="__('core.table.action_menu')" :items="\App\Core\Support\RowMenu::dress($items, \App\Core\Support\RowMenu::title($user), \App\Core\Support\RowMenu::activeState($user), null, $user->email ?? null, 'system_admin')" />
