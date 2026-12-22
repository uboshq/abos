{{--
    ⭐ "সব শাখা" বাছা থাকলে পাতার ওপরে স্পষ্ট বার — "সব শাখা দেখছেন, কাজ করতে একটা শাখা বাছুন" আর প্রতিটা শাখার বোতাম
    (গভীর অডিট, ২১ ডিসেম্বর ২০২৬)।

    ⛔ রেস্টুরেন্টে "অর্ডার খুলুন", সেলুনে "এসেছেন" — সব ধূসর ছিল, কারণ লেখা কেবল মাউস রাখলে ([[all-branches-view.js]])।
    ক্যাশিয়ার/ওয়েটার বুঝত না কেন কাজ হচ্ছে না। নিয়ম বদলায়নি (সব শাখায় লেখা যায় না — মালিক, ২০ নভেম্বর ২০২৬), শুধু দেখানো।
    ⓘ শাখা বদলের দরজা "সব শাখা"-তেও খোলা ([[AllBranchesView]]); `data-allow-all-branches` বাড়তি নিশ্চয়তা।
--}}
@php
    $abUser = auth()->user();
    $abOn = $abUser !== null && app(\App\Core\Services\AllBranchesView::class)->on($abUser);
    $abBranches = $abOn ? app(\App\Core\Services\ShellFacts::class)->branches() : collect();
@endphp
@if ($abOn && $abBranches->count() > 1)
    <div class="form-draft-bar" role="status" data-allow-all-branches data-all-branches-bar>
        <span>{{ __('core.all_branches.bar') }}</span>
        @foreach ($abBranches as $abBranch)
            <form method="POST" action="{{ route('branch.switch') }}">
                @csrf
                <input type="hidden" name="branch_id" value="{{ $abBranch->id }}">
                <button type="submit" class="form-draft-btn">{{ $abBranch->name() }}</button>
            </form>
        @endforeach
        {{-- ⭐ লগইনে কোথায় শুরু — টিক দিলে "সব শাখা", নইলে নিজের শাখা (২২ ডিসেম্বর ২০২৬) --}}
        <form method="POST" action="{{ route('branch.start_all') }}" class="ms-auto" data-start-all-branches>
            @csrf
            <input type="hidden" name="on" value="{{ $abUser->start_all_branches ? '0' : '1' }}">
            <button type="submit" class="form-draft-btn" aria-pressed="{{ $abUser->start_all_branches ? 'true' : 'false' }}">{{ __('core.all_branches.start_here') }}: {{ $abUser->start_all_branches ? __('core.all_branches.start_on') : __('core.all_branches.start_off') }}</button>
        </form>
    </div>
@endif
