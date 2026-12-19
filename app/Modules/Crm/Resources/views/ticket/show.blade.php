{{--
    একটা অভিযোগ — তথ্য, কথাবার্তা, উত্তর লেখা, অবস্থা আর দায়িত্ব বদল।
    বন্ধ অভিযোগে উত্তর বা অবস্থা বদলের ঘর থাকে না; নিয়মটা [[TicketDesk]]-এ, এখানে কেবল চেহারা।
--}}
@php
    $open = $ticket->status !== 'closed';
    $statuses = collect(\App\Modules\Crm\Services\TicketDesk::STATUSES)
        ->mapWithKeys(fn ($s) => [$s => __('crm::desk.status.' . $s)]);
    $priorities = collect(\App\Modules\Crm\Services\TicketDesk::PRIORITIES)
        ->mapWithKeys(fn ($p) => [$p => __('crm::desk.priority.' . $p)]);
    $late = fn ($due, $done) => $due !== null && $done === null && $due->isPast() && $ticket->isOpen();
@endphp

<x-layouts.app :menu="$menu">
    <x-slot:title>{{ $ticket->ticket_no }}</x-slot:title>

    <x-slot:header>
        {{-- ⓘ "⋯" — সম্পাদনা · ছাপা (?print=1 নিজে ছাপে) · তালিকা (House-Rules, CO ২০ ডিসেম্বর) --}}
        <x-ui.page-header :more="[
            ['label' => __('crm::page.more.print'), 'url' => request()->fullUrlWithQuery(['print' => 1]), 'icon' => 'printer', 'blank' => true],
            ['label' => __('crm::page.more.list'), 'url' => route('crm.ticket.index'), 'icon' => 'list'],
        ]" :title="$ticket->ticket_no . ' · ' . $ticket->subject" :subtitle="__('crm::desk.tickets_note')" />
    </x-slot:header>
    @if (request()->boolean('print'))<span hidden data-print-on-load></span>@endif

    @if (session('saved'))
        <div role="status"
             class="mb-4 rounded-(--radius-field) bg-(--color-badge-success-bg) px-3 py-2 text-sm
                    text-(--color-badge-success-ink)">
            {{ session('saved') }}
        </div>
    @endif

    <x-ui.errors />

    <div class="grid gap-4 lg:grid-cols-3">
        <div class="space-y-4 lg:col-span-2">
            <section data-boxed class="rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
                <h2 class="mb-3 font-semibold">{{ __('crm::desk.messages') }}</h2>

                @if ($ticket->description)
                    <p class="mb-3 whitespace-pre-line text-sm">{{ $ticket->description }}</p>
                @endif

                <ol class="space-y-2">
                    @forelse ($messages as $message)
                        <li class="rounded-(--radius-field) border border-(--color-border) px-3 py-2 text-sm
                                   {{ $message->is_internal ? 'bg-(--color-badge-pending-bg)' : '' }}">
                            <div class="mb-1 flex flex-wrap items-center gap-2 text-xs text-(--color-ink-muted)">
                                <span>{{ $message->from_customer ? __('crm::desk.from_customer') : ($people[$message->author_user_id] ?? '-') }}</span>
                                <span>{{ $message->created_at?->format('d M Y, H:i') }}</span>
                                @if ($message->is_internal)
                                    <x-ui.badge tone="pending">{{ __('crm::desk.internal_badge') }}</x-ui.badge>
                                @endif
                            </div>
                            <p class="whitespace-pre-line">{{ $message->body }}</p>
                        </li>
                    @empty
                        <li class="text-sm text-(--color-ink-muted)">{{ __('crm::desk.no_messages') }}</li>
                    @endforelse
                </ol>

                @if ($open && $canManage)
                    <form method="POST" action="{{ route('crm.ticket.reply', $ticket->id) }}" class="mt-4 space-y-2">
                        @csrf
                        <div class="block">
                            <label for="crm-ticket-show-body" class="mb-1 block text-sm font-medium">{{ __('crm::desk.reply') }}</label>
                            <textarea id="crm-ticket-show-body" name="body" rows="3" maxlength="5000" required
                                      class="w-full rounded-(--radius-field) border border-(--color-border)
                                             bg-(--color-surface-card) px-2 py-1 text-sm">{{ old('body') }}</textarea>
                        </div>
                        <label class="flex items-center gap-2 text-sm">
                            <input type="hidden" name="internal" value="0">
                            <input type="checkbox" name="internal" value="1" @checked(old('internal'))>
                            {{ __('crm::desk.internal') }}
                        </label>
                        <x-ui.button type="submit" tone="primary">{{ __('crm::desk.send_reply') }}</x-ui.button>
                    </form>
                @endif
            </section>

            <x-ui.custom-fields :record="$ticket" readonly />
        </div>

        <div class="space-y-4">
            <section data-boxed class="rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
                <h2 class="mb-3 font-semibold">{{ __('crm::desk.facts') }}</h2>
                <dl class="grid grid-cols-[auto_1fr] gap-x-3 gap-y-1 text-sm">
                    <dt class="text-(--color-ink-muted)">{{ __('crm::desk.status_label') }}</dt>
                    <dd>@include('crm::ticket.partials.status', ['ticket' => $ticket])</dd>
                    <dt class="text-(--color-ink-muted)">{{ __('crm::desk.priority_label') }}</dt>
                    <dd>{{ __('crm::desk.priority.' . $ticket->priority) }}</dd>
                    <dt class="text-(--color-ink-muted)">{{ __('crm::desk.customer') }}</dt>
                    <dd>{{ $customer ?? ($ticket->contact_name ?: '-') }}</dd>
                    <dt class="text-(--color-ink-muted)">{{ __('crm::desk.contact_mobile') }}</dt>
                    <dd>{{ $ticket->contact_mobile ?: '-' }}</dd>
                    <dt class="text-(--color-ink-muted)">{{ __('crm::desk.channel_label') }}</dt>
                    <dd>{{ __('crm::desk.channel.' . $ticket->channel) }}</dd>
                    <dt class="text-(--color-ink-muted)">{{ __('crm::desk.category') }}</dt>
                    <dd>{{ $ticket->category ?: '-' }}</dd>
                    <dt class="text-(--color-ink-muted)">{{ __('crm::desk.assignee') }}</dt>
                    <dd>{{ $people[$ticket->assignee_user_id] ?? __('crm::desk.nobody') }}</dd>
                    <dt class="text-(--color-ink-muted)">{{ __('crm::desk.first_response_due') }}</dt>
                    <dd>{{ $ticket->first_response_due?->format('d M Y, H:i') }}
                        @if ($late($ticket->first_response_due, $ticket->first_responded_at))
                            <x-ui.badge tone="danger">{{ __('crm::desk.late') }}</x-ui.badge>
                        @endif
                    </dd>
                    <dt class="text-(--color-ink-muted)">{{ __('crm::desk.resolve_due') }}</dt>
                    <dd>{{ $ticket->resolve_due?->format('d M Y, H:i') }}
                        @if ($late($ticket->resolve_due, $ticket->resolved_at))
                            <x-ui.badge tone="danger">{{ __('crm::desk.late') }}</x-ui.badge>
                        @endif
                    </dd>
                </dl>
            </section>

            @include('crm::ticket.returns', ['ticket' => $ticket, 'canManage' => $canManage])

            @if ($open && $canManage)
                <section data-boxed class="rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
                    <form method="POST" action="{{ route('crm.ticket.change', $ticket->id) }}" class="space-y-3">
                        @csrf
                        <x-ui.select name="status" :label="__('crm::desk.status_label')" :options="$statuses"
                                     :selected="old('status', $ticket->status)" />
                        <x-ui.select name="priority" :label="__('crm::desk.priority_label')" :options="$priorities"
                                     :selected="old('priority', $ticket->priority)" />
                        <x-ui.field name="csat_score" type="number" min="1" max="5" :label="__('crm::desk.csat')"
                                    :value="old('csat_score', $ticket->csat_score)" />
                        <x-ui.button type="submit" tone="primary">{{ __('crm::desk.change') }}</x-ui.button>
                    </form>
                </section>

                    <section data-boxed class="rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
                        <form method="POST" action="{{ route('crm.ticket.assign', $ticket->id) }}" class="space-y-3">
                            @csrf
                            <x-ui.select name="assignee_user_id" :label="__('crm::desk.assignee')" :options="$people"
                                         :placeholder="__('crm::desk.nobody')" :selected="old('assignee_user_id', $ticket->assignee_user_id)" />
                            <x-ui.button type="submit" tone="secondary">{{ __('crm::desk.assign') }}</x-ui.button>
                        </form>
                    </section>
            @endif
        </div>
    </div>
</x-layouts.app>
