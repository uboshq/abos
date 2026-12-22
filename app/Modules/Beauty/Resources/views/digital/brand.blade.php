{{-- Beauty digital (D1) — the brand's booking start: pick a branch --}}
@extends('beauty::digital.layout')

@section('title', __('beauty::booking.title', ['brand' => $brand->name_en]))

@section('page')
    <section data-boxed class="space-y-3 rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
        <h1 data-page-title class="text-lg font-semibold">{{ __('beauty::booking.pick_branch') }}</h1>
        @if ($branches->isEmpty())
            <p class="text-sm text-(--color-ink-muted)">{{ __('beauty::booking.no_branch') }}</p>
        @else
            <ul class="divide-y divide-(--color-border)">
                @foreach ($branches as $row)
                    <li class="py-2" data-branch="{{ $row['branch']->public_id }}">
                        <a href="{{ route('beauty.public.book.branch', [$brand->booking_slug, $row['branch']->public_id]) }}" class="inline-flex min-h-6 items-center font-medium underline">{{ $row['branch']->name() }}</a>
                    </li>
                @endforeach
            </ul>
        @endif
    </section>
@endsection
