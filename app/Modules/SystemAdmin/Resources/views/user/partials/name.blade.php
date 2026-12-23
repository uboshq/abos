{{--
    ব্যবহারকারীর নাম — কেবল নাম।

    ── ⚠️ সকালের ছাঁচ থেকে কেন সরানো, ২২ সেপ্টেম্বর ২০২৬ ───────────────
    ⓘ আগে এখানে ছবি, নাম, আর নিচে `@লগইন · ভূমিকা` — তিনটা তথ্য এক ঘরে।
    ⛔ মালিকের নতুন নমুনায় প্রতিটা তথ্যের নিজের কলাম, আর কারণটা কাজের:
    এক ঘরে তিন তথ্য থাকলে **খোঁজা যায় না, সাজানোও যায় না**।

    ⓘ ছবিটাও বাদ — নমুনায় নেই। ⚠️ সারি-প্রতি একটা বৃত্ত এগারো কলামের
    ছকে জায়গা খায়, আর নামটাই তো পরিচয়।

    ⭐ নামটা লিংক — সম্পাদনার পাতায় (মালিক, ২৪ নভেম্বর ২০২৬: "এই পর্দায় কোনোভাবেই কোনো জায়গা থেকে ঢুকতে পারতেছি না";
    হাইপারলিংকের নিয়ম, ২৩ নভেম্বর)। ⓘ আগে পথ ছিল কেবল সারির শেষের ⋯ মেনু।
--}}
{{-- ⓘ নামটা ভাঙে না — কারণটা [[index.blade.php]]-এর `name` কলামে লেখা --}}
{{-- ⓘ মালিকের তালিকায় নিজের অন্য কোম্পানির মানুষও থাকেন; ভূমিকা কোম্পানি ধরে, তাই সম্পাদনা সেই কোম্পানিতে — এখানে লিংক নয়
     (ডেমো হাঁটা, ২৩ ডিসেম্বর ২০২৬: লিংক চাপলে ৪০৪ পেত) --}}
@if (\App\Modules\SystemAdmin\Support\UserRowAccess::canChange($user))
<a href="{{ route('system_admin.user.edit', $user) }}" class="whitespace-nowrap text-(--color-link) underline-offset-2 hover:underline">{{ $user->name }}</a>
@else
<span class="whitespace-nowrap" data-user-elsewhere title="{{ $user->companies->contains('id', \App\Core\Support\CompanyContext::id()) ? __('system_admin::field.user_edit_owner_only') : __('system_admin::field.user_edit_in', ['company' => $user->companies->map(fn ($c) => $c->code)->implode(', ')]) }}">{{ $user->name }}</span>
@endif
