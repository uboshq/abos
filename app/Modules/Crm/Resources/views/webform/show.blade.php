{{--
    ওয়েব-ফর্মের পাতা — বসানোর ঠিকানা আর জমাগুলো ([[WebFormController::show()]])।
--}}
@inject('fieldGuard', 'App\Modules\Crm\Services\FieldGuard')
<x-layouts.app :menu="$menu">
    <x-slot:title>{{ $form->name }}</x-slot:title>

    <x-slot:header>
        {{-- ⓘ "⋯" — সম্পাদনা · ছাপা (?print=1 নিজে ছাপে) · তালিকা (House-Rules, CO ২০ ডিসেম্বর) --}}
        <x-ui.page-header :more="[
            ['label' => __('crm::page.more.print'), 'url' => request()->fullUrlWithQuery(['print' => 1]), 'icon' => 'printer', 'blank' => true],
            ['label' => __('crm::page.more.list'), 'url' => route('crm.webform.index'), 'icon' => 'list'],
        ]" :title="$form->name" :subtitle="$form->is_active ? __('crm::webform.active') : __('crm::webform.closed')" />
    </x-slot:header>
    @if (request()->boolean('print'))<span hidden data-print-on-load></span>@endif

    @if (session('saved'))
        <div role="status"
             class="mb-4 rounded-(--radius-field) bg-(--color-badge-success-bg) px-3 py-2 text-sm
                    text-(--color-badge-success-ink)">
            {{ session('saved') }}
        </div>
    @endif

    <section data-boxed class="mb-4 rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4 text-sm">
        <dl class="grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
            <div><dt class="text-(--color-ink-muted)">{{ __('crm::webform.owner') }}</dt><dd>{{ $owner ?? '-' }}</dd></div>
            <div><dt class="text-(--color-ink-muted)">{{ __('crm::webform.per_hour_limit') }}</dt><dd>{{ $form->per_hour_limit }}</dd></div>
            <div class="sm:col-span-2"><dt class="text-(--color-ink-muted)">{{ __('crm::webform.consent_text') }}</dt><dd>{{ $form->consent_text ?: '-' }}</dd></div>
        </dl>
        @if ($form->is_active)
            <h2 class="mt-4 font-semibold">{{ __('crm::webform.embed') }}</h2>
            <p class="text-xs text-(--color-ink-muted)">{{ __('crm::webform.embed_hint') }}</p>
            <code class="mt-1 block break-all rounded-(--radius-field) bg-(--color-surface-muted) px-2 py-1">{{ $postUrl }}</code>
        @endif
        @if ($canManage && $form->is_active)
            <form method="POST" action="{{ route('crm.webform.close', $form->id) }}" class="mt-3">
                @csrf
                <x-ui.button type="submit" tone="danger">{{ __('crm::webform.close') }}</x-ui.button>
            </form>
        @endif
    </section>

    <section data-boxed class="rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
        <h2 class="mb-2 text-sm font-semibold">{{ __('crm::webform.entries') }}</h2>
        @if ($entries->isEmpty())
            <p class="text-sm text-(--color-ink-muted)">{{ __('crm::webform.no_entries') }}</p>
        @else
            <table class="ui-list w-full text-sm">
                <thead>
                    <tr>
                        <th scope="col" class="text-left">{{ __('crm::webform.at') }}</th>
                        <th scope="col" class="text-left">{{ __('crm::webform.contact') }}</th>
                        <th scope="col" class="text-left">{{ __('crm::webform.status_label') }}</th>
                        <th scope="col" class="text-left">{{ __('crm::webform.lead') }}</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($entries as $entry)
                        <tr>
                            <td>{{ $entry->at?->format('d M Y H:i') }}</td>
                            <td>{{ collect([$entry->payload['name'] ?? null, $fieldGuard->phone($entry->payload['phone'] ?? null), $fieldGuard->email($entry->payload['email'] ?? null)])->filter()->implode(' · ') ?: '-' }}</td>
                            <td>{{ __('crm::webform.status.' . $entry->status) }}</td>
                            <td>
                                @if ($entry->lead_id && \Illuminate\Support\Facades\Route::has('sales.lead.show'))
                                    <a class="text-(--color-link) hover:underline" href="{{ route('sales.lead.show', $entry->lead_id) }}">#{{ $entry->lead_id }}</a>
                                @else
                                    -
                                @endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
            <x-ui.pager :rows="$entries" />
        @endif
    </section>
</x-layouts.app>
