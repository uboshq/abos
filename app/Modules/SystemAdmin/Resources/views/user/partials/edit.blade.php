{{-- ⭐ "অ্যাকশন ▾" — মালিক, ৯ নভেম্বর ২০২৬ ("Abos er sokol list sob skin dekhe deke update koro"): আগের লেখা-লিংকগুলো গ্রাহকের তালিকার মতো মেনুতে --}}
@php
    // ⓘ চলতি কোম্পানির সদস্য না হলে এখানে সম্পাদনা নয় — সেই কোম্পানিতে গিয়ে (ডেমো হাঁটা, ২৩ ডিসেম্বর ২০২৬)
    $items = ($user->companies->contains('id', \App\Core\Support\CompanyContext::id()))
        ? [['label' => __('core.action.edit'), 'url' => route('system_admin.user.edit', $user)]]
        : [['label' => __('core.action.edit'), 'url' => route('system_admin.user.edit', $user),
            'off' => __('system_admin::field.user_edit_in', ['company' => $user->companies->map(fn ($c) => $c->code)->implode(', ')])]];
    // ⓘ সারি-প্রতি নীতির (UserPolicy::update) প্রশ্ন এখানে নয় — সেটা প্রতিটা কোম্পানির ভূমিকা পড়ে, আর তালিকায় সারি-প্রতি কোয়েরি হত
    //   (a1, ২৩ ডিসেম্বর ২০২৬); সম্পাদনার পাতা নিজেই নীতি দেখে ৪০৩ দেয়।
@endphp
<x-ui.row-actions :label="__('core.table.action_menu')" :items="\App\Core\Support\RowMenu::dress($items, \App\Core\Support\RowMenu::title($user), \App\Core\Support\RowMenu::activeState($user), null, $user->email ?? null, 'system_admin')" />
