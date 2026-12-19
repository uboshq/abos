{{-- Beauty plan rows 17/73 - the desk marks a reply as dealt with --}}
@can('beauty.appointment.update')
    <form method="POST" action="{{ route('beauty.replies.seen', $r->id) }}">
        @csrf
        <x-ui.button type="submit" size="sm" data-reply-seen>{{ __('beauty::booking.two_way.seen') }}</x-ui.button>
    </form>
@endcan
