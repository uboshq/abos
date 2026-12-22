{{-- Beauty plan row 36 - the staff app's offline page ([[StaffAppController]]): the only page its worker keeps; nothing personal on it, and nothing it needs from the network --}}
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ __('beauty::pwa.offline_title') }} · {{ __('beauty::pwa.staff_name') }}</title>
</head>
<body>
    <main id="main" data-offline data-staff-offline>
        <h1 data-page-title>{{ __('beauty::pwa.offline_title') }}</h1>
        <p>{{ __('beauty::pwa.staff_offline_note') }}</p>
        <p><a href="{{ \App\Modules\Beauty\Http\Controllers\Digital\StaffAppController::SCOPE }}">{{ __('beauty::pwa.try_again') }}</a></p>
    </main>
</body>
</html>
