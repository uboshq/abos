{{-- ⭐ সাপোর্ট যখন কোম্পানির চোখে দেখছেন — সবসময় চোখে পড়া ব্যানার, কেবল পড়া, শেষ করার বোতাম (১৬ ডিসেম্বর ২০২৬) --}}
@php $va = \App\Core\Platform\ViewAs::state(request()); @endphp
@if ($va)
    <div role="alert" data-view-as-banner class="sticky top-0 z-50 flex flex-wrap items-center justify-center gap-3 bg-amber-700 px-4 py-2 text-sm font-semibold text-white">
        <span>{{ __('platform.va.banner', ['name' => auth()->user()?->name, 'until' => $va['until'] !== '' ? \Illuminate\Support\Carbon::parse($va['until'])->format('H:i') : '—']) }}</span>
        <form method="POST" action="{{ route('platform.view_as.stop') }}">@csrf
            <button type="submit" class="rounded-(--radius-field) bg-white/20 px-3 py-1 hover:bg-white/30">{{ __('platform.va.stop') }}</button></form>
    </div>
@endif
