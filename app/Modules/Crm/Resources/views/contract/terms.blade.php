{{--
    সেবা-চুক্তির CRM শর্ত — চুক্তি নিজে Service-এর; এখানে ঘণ্টা, অভিযোগের সীমা আর CRM-এ কে দেখেন।
    ঘণ্টার দুই ঘর খালি রাখলে সেই অগ্রাধিকার কোম্পানির নিজের ঘণ্টায় চলে।
--}}
@php
    $title = $contract['document_no'] . ' · ' . $contract['title'];
@endphp

<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('crm::desk.terms') }}</x-slot:title>

    <x-slot:header>
        <x-ui.page-header :title="__('crm::desk.terms') . ' · ' . $title" :subtitle="__('crm::desk.terms_note')" />
    </x-slot:header>

    @if (session('saved'))
        <div role="status"
             class="mb-4 rounded-(--radius-field) bg-(--color-badge-success-bg) px-3 py-2 text-sm
                    text-(--color-badge-success-ink)">
            {{ session('saved') }}
        </div>
    @endif

    <x-ui.errors />

    <form method="POST" action="{{ route('crm.contract.terms.update', $contract['id']) }}" class="space-y-4">
        @csrf
        <section data-boxed class="grid gap-3 rounded-(--radius-card) border border-(--color-border)
                        bg-(--color-surface-card) p-4 sm:grid-cols-2">
            <x-ui.field name="tickets_limit" type="number" min="0" :label="__('crm::desk.tickets_limit')"
                        :hint="__('crm::desk.tickets_limit_hint')" :value="old('tickets_limit', $terms?->tickets_limit)" />
            <x-ui.select name="owner_user_id" :label="__('crm::desk.terms_owner')" :options="$people"
                         :placeholder="__('crm::desk.nobody')" :selected="old('owner_user_id', $terms?->owner_user_id)" />
        </section>

        <section data-boxed class="rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
            <h2 class="mb-1 font-semibold">{{ __('crm::desk.terms_hours') }}</h2>
            <p class="mb-3 text-sm text-(--color-ink-muted)">{{ __('crm::desk.terms_hours_hint') }}</p>
            <table class="w-full text-sm">
                <thead>
                    <tr class="text-start">
                        <th scope="col" class="py-1 text-start">{{ __('crm::desk.priority_label') }}</th>
                        <th scope="col" class="py-1 text-start">{{ __('crm::desk.first_hours') }}</th>
                        <th scope="col" class="py-1 text-start">{{ __('crm::desk.resolve_hours') }}</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach (\App\Modules\Crm\Services\TicketDesk::PRIORITIES as $priority)
                        <tr>
                            <th scope="row" class="py-1 text-start font-normal">{{ __('crm::desk.priority.' . $priority) }}</th>
                            <td class="py-1 pe-2">
                                <input type="number" min="1" name="hours[{{ $priority }}][first]"
                                       aria-label="{{ __('crm::desk.priority.' . $priority) }} · {{ __('crm::desk.first_hours') }}"
                                       value="{{ old('hours.' . $priority . '.first', $hours[$priority]->first_hours ?? '') }}"
                                       class="w-28 rounded-(--radius-field) border border-(--color-border) bg-(--color-surface-card) px-2 py-1">
                            </td>
                            <td class="py-1">
                                <input type="number" min="1" name="hours[{{ $priority }}][resolve]"
                                       aria-label="{{ __('crm::desk.priority.' . $priority) }} · {{ __('crm::desk.resolve_hours') }}"
                                       value="{{ old('hours.' . $priority . '.resolve', $hours[$priority]->resolve_hours ?? '') }}"
                                       class="w-28 rounded-(--radius-field) border border-(--color-border) bg-(--color-surface-card) px-2 py-1">
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </section>

        <x-ui.button type="submit" tone="primary">{{ __('core.action.save') }}</x-ui.button>
    </form>
</x-layouts.app>
