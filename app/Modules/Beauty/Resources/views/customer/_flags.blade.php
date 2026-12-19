{{-- ⭐ অতিথির চিহ্ন — জন্মদিন (সাত দিনের মধ্যে), প্রথমবার, CRM-এর চিহ্ন যেমন VIP (পরিকল্পনা ৪৪; [[GuestFlags]]) --}}
@if (! empty($flags))
    <span class="inline-flex flex-wrap gap-1" data-guest-flags>
        @if ($flags['birthday'])
            <x-ui.badge tone="pending" data-guest-flag="birthday">{{ __('beauty::guest.flag_birthday', ['date' => \Illuminate\Support\Carbon::parse($flags['birthday'])->format('d/m')]) }}</x-ui.badge>
        @endif
        @if ($flags['first'])
            <x-ui.badge tone="info" data-guest-flag="first">{{ __('beauty::guest.flag_first') }}</x-ui.badge>
        @endif
        @foreach ($flags['marks'] as $mark)
            <x-ui.badge :tone="$mark['tone'] ?? 'success'" data-guest-flag="mark">{{ $mark['name'] }}</x-ui.badge>
        @endforeach
    </span>
@endif
