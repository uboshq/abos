{{-- ⭐ সার্ভিসের ফাঁক ১২৪ — এই গ্রাহকের সতর্কতা যোগ (জব দেখতে পারলেই; খাতায় থাকে) --}}
<details data-boxed data-flag-add class="mt-4 rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
    <summary class="cursor-pointer font-semibold">{{ __('service::field.flag_add') }}</summary>
    <form method="POST" action="{{ route('service.job.flag', ['job' => $job->id]) }}" class="mt-3 grid gap-3 sm:grid-cols-3">
        @csrf
        <x-ui.select name="kind" :label="__('service::field.flag_kind')" required placeholder="—"
            :options="collect(\App\Modules\Service\Models\CustomerFlag::KINDS)->mapWithKeys(fn ($k) => [$k => __('service::field.flag_is.'.$k)])->all()" />
        <x-ui.field name="note" :label="__('service::field.note')" />
        <div class="flex items-end"><x-ui.button type="submit" tone="secondary">{{ __('service::field.flag_add') }}</x-ui.button></div>
    </form>
</details>
