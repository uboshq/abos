{{-- ⭐ প্ল্যাটফর্ম নিজে টিকিট খোলে (মালিক, ১৬ ডিসেম্বর ২০২৬) --}}
@php $fl = 'mt-1 h-(--spacing-field) w-full rounded-(--radius-field) border border-(--color-border) bg-(--color-surface-card) px-2 text-sm'; @endphp
@component('platform._new-panel', ['id' => 'new-ticket', 'title' => __('platform.ticket.new'), 'open' => $errors->any()])
    <form method="POST" action="{{ route('platform.tickets.store') }}" class="grid gap-3 md:grid-cols-4">@csrf
        <label class="text-sm md:col-span-2">{{ __('platform.col_company') }}
            <select name="company_id" required class="{{ $fl }}">@foreach (\App\Models\Company::query()->whereNotIn('platform_status', ['closed'])->orderBy('name_en')->get() as $co)<option value="{{ $co->id }}" @selected((string) old('company_id') === (string) $co->id)>{{ $co->name() }}</option>@endforeach</select></label>
        <label class="text-sm">{{ __('platform.ticket.category') }}
            <select name="category" class="{{ $fl }}">@foreach (\App\Core\Platform\Models\PlatformTicket::CATEGORIES as $c)<option value="{{ $c }}">{{ __('platform.ticket.categories.'.$c) }}</option>@endforeach</select></label>
        <label class="text-sm">{{ __('platform.ticket.priority') }}
            <select name="priority" class="{{ $fl }}">@foreach (\App\Core\Platform\Models\PlatformTicket::PRIORITIES as $c)<option value="{{ $c }}" @selected($c === 'normal')>{{ __('platform.ticket.priorities.'.$c) }}</option>@endforeach</select></label>
        <label class="text-sm md:col-span-4">{{ __('platform.ticket.subject') }}<input name="subject" required maxlength="191" value="{{ old('subject') }}" class="{{ $fl }}"></label>
        <label class="text-sm md:col-span-4">{{ __('platform.ticket.body') }}<textarea name="body" required rows="4" maxlength="10000" class="mt-1 w-full rounded-(--radius-field) border border-(--color-border) bg-(--color-surface-card) p-2 text-sm">{{ old('body') }}</textarea></label>
        <div class="md:col-span-4"><x-ui.button type="submit">{{ __('platform.ticket.send') }}</x-ui.button></div>
    </form>
@endcomponent
