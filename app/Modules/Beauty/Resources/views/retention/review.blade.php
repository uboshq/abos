{{-- ⭐ বিউটি B4 — ভিজিটের পরে মতামত, লগইন ছাড়া ([[ReviewPageController]]); কোনো inline JS নেই (CSP), কেবল দোকানের নাম আর দিন --}}
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" dir="ltr">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title>{{ __('beauty::retention.review_title') }} · {{ $shop }}</title>
    {{-- ⓘ app.css-এর পাতা-বদলের ফেড বাদ পড়লে কনসোলে ভুল নয় ([[ASkippedPageFadeNeverReachesTheConsoleTest]], ba3) --}}
    <x-view-transition-quiet />
    @vite(['resources/css/base.css', 'resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="min-h-screen bg-(--color-surface-app) text-(--color-ink)">
    <main class="mx-auto max-w-md space-y-4 px-4 py-6">
        <section data-boxed data-review-page class="space-y-3 rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4 text-sm">
            <h1 data-page-title class="text-base font-semibold">{{ $shop }}</h1>
            @if ($visit)
                <p class="text-(--color-ink-muted)">{{ __('beauty::retention.visit_on', ['date' => \Illuminate\Support\Carbon::parse($visit)->format('d/m/Y')]) }}</p>
            @endif

            @if ($review->answered_at !== null)
                <p class="rounded-(--radius-field) bg-(--color-badge-success-bg) px-3 py-2 text-(--color-badge-success-ink)" data-review-thanks>{{ __('beauty::retention.thanks') }}</p>
                @if (! empty($google))
                    <p data-review-google>
                        <a href="{{ $google }}" target="_blank" rel="noopener noreferrer nofollow" class="underline">{{ __('beauty::retention.google_too') }}</a>
                    </p>
                @endif
            @else
                <form method="POST" action="{{ route('beauty.public.review.answer', $token) }}" class="space-y-3" data-review-form>
                    @csrf
                    <fieldset>
                        <legend class="mb-2 font-medium">{{ __('beauty::retention.how_was_it') }}</legend>
                        <div class="flex flex-wrap gap-3">
                            @for ($i = 1; $i <= 5; $i++)
                                <label class="flex items-center gap-1"><input type="radio" name="rating" value="{{ $i }}" required @checked((int) old('rating') === $i)> {{ str_repeat('★', $i) }}</label>
                            @endfor
                        </div>
                        @error('rating') <p class="mt-1 text-2xs text-(--color-danger)" role="alert">{{ $message }}</p> @enderror
                    </fieldset>
                    <div>
                        <label for="review-comment" class="mb-1 block">{{ __('beauty::retention.comment') }}</label>
                        <textarea id="review-comment" name="comment" rows="4" maxlength="1000" class="w-full rounded-(--radius-field) border border-(--color-border) bg-(--color-surface-card) p-2">{{ old('comment') }}</textarea>
                    </div>
                    <x-ui.button type="submit" tone="primary">{{ __('beauty::retention.send') }}</x-ui.button>
                </form>
            @endif
        </section>
    </main>
</body>
</html>
