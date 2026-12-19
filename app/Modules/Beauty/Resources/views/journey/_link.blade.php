{{-- ⓘ অতিথির নাম → তাঁর "আজকের পথ" ([[JourneyController::show()]]) --}}
<a class="font-medium text-(--color-link) hover:underline" href="{{ route('beauty.journey.show', ['appointment' => $appointment->public_id]) }}">{{ $text }}</a>
