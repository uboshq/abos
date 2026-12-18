{{-- ⭐ সার্ভিসের ফাঁক ১৩২ — গ্রাহকের সাথে যোগাযোগের খাতা (জব দেখতে পারলেই লেখা) --}}
@php($contacts = \App\Modules\Service\Models\JobContact::query()->with('author')->where('job_card_id', $job->id)->latest('id')->limit(20)->get())
<section data-boxed data-job-contacts class="mt-4 rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
    <h2 class="font-semibold">{{ __('service::field.contacts_title') }}</h2>
    <form method="POST" action="{{ route('service.job.contact', ['job' => $job->id]) }}" class="mt-3 grid gap-3 sm:grid-cols-5">
        @csrf
        <x-ui.select name="channel" :label="__('service::field.contact_channel')" required
            :options="collect(\App\Modules\Service\Models\JobContact::CHANNELS)->mapWithKeys(fn ($c) => [$c => __('service::field.contact_channel_is.'.$c)])->all()" />
        <x-ui.select name="outcome" :label="__('service::field.contact_outcome')" required placeholder="—"
            :options="collect(\App\Modules\Service\Models\JobContact::OUTCOMES)->mapWithKeys(fn ($o) => [$o => __('service::field.contact_outcome_is.'.$o)])->all()" />
        <x-ui.field name="note" :label="__('service::field.note')" list="svc-canned-note" />
        <x-ui.field type="datetime-local" name="next_at" :label="__('service::field.contact_next_at')" />
        <div class="flex items-end"><x-ui.button type="submit" tone="secondary">{{ __('service::field.contact_add') }}</x-ui.button></div>
    </form>
    @if ($contacts->isNotEmpty())
        <ul class="mt-3 divide-y divide-(--color-border) text-sm">
            @foreach ($contacts as $c)
                <li class="py-1.5" data-contact-row>
                    <span class="text-(--color-ink-muted)">{{ $c->created_at?->format('d/m H:i') }} · {{ $c->author?->name }}</span>
                    · {{ __('service::field.contact_channel_is.'.$c->channel) }}
                    · <b>{{ __('service::field.contact_outcome_is.'.$c->outcome) }}</b>{{ $c->note ? ' · '.$c->note : '' }}
                    @if ($c->next_at) · {{ __('service::field.contact_next_at') }} {{ $c->next_at->format('d/m H:i') }} @endif
                </li>
            @endforeach
        </ul>
    @endif
</section>
