{{--
    একটা কথোপকথন — বার্তা আর নোট সময় ধরে, উত্তর (পাঠানোর পথ থাকলে), নোট, দায়িত্ব, অবস্থা, অভিযোগ খোলা।
    নিয়ম সব [[Inbox]]-এ; এখানে কেবল চেহারা।
--}}
@php
    $statuses = collect(\App\Modules\Crm\Services\Inbox::STATUSES)
        ->mapWithKeys(fn ($s) => [$s => __('crm::inbox.status.' . $s)]);
    $priorities = collect(\App\Modules\Crm\Services\TicketDesk::PRIORITIES)
        ->mapWithKeys(fn ($p) => [$p => __('crm::desk.priority.' . $p)]);
    $who = $customer ?? ($conversation->contact_name ?: $conversation->address);
    $closed = $conversation->status === 'closed';
@endphp

<x-layouts.app :menu="$menu">
    <x-slot:title>{{ $who }}</x-slot:title>

    <x-slot:header>
        {{-- ⓘ "⋯" — সম্পাদনা · ছাপা (?print=1 নিজে ছাপে) · তালিকা (House-Rules, CO ২০ ডিসেম্বর) --}}
        <x-ui.page-header :more="[
            ['label' => __('crm::page.more.print'), 'url' => request()->fullUrlWithQuery(['print' => 1]), 'icon' => 'printer', 'blank' => true],
            ['label' => __('crm::page.more.list'), 'url' => route('crm.inbox.index'), 'icon' => 'list'],
        ]" :title="$who . ' · ' . __('crm::inbox.channel.' . $conversation->channel)" :subtitle="__('crm::inbox.inbox_note')" />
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
                <h2 class="mb-3 font-semibold">{{ __('crm::inbox.messages') }}</h2>

                <ol class="space-y-2" data-inbox-thread>
                    @forelse ($messages as $message)
                        <li class="rounded-(--radius-field) border border-(--color-border) px-3 py-2 text-sm
                                   {{ $message->direction === 'note' ? 'bg-(--color-badge-pending-bg)' : '' }}
                                   {{ $message->direction === 'out' ? 'ms-8' : 'me-8' }}">
                            <div class="mb-1 flex flex-wrap items-center gap-2 text-xs text-(--color-ink-muted)">
                                <span>{{ $message->direction === 'in' ? $who : ($people[$message->sent_by_user_id] ?? '-') }}</span>
                                <span>{{ $message->at?->format('d M Y, H:i') }}</span>
                                @if ($message->direction === 'note')
                                    <x-ui.badge tone="pending">{{ __('crm::inbox.note_badge') }}</x-ui.badge>
                                @elseif ($message->direction === 'out')
                                    <span>{{ __('crm::inbox.delivery.' . $message->status) }}</span>
                                @endif
                            </div>
                            @if ($message->subject)
                                <p class="font-medium">{{ $message->subject }}</p>
                            @endif
                            <p class="whitespace-pre-line">{{ $message->body }}</p>
                        </li>
                    @empty
                        <li class="text-sm text-(--color-ink-muted)">{{ __('crm::inbox.no_messages') }}</li>
                    @endforelse
                </ol>

                @if ($canManage)
                    @if ($canReply)
                        <form method="POST" action="{{ route('crm.inbox.reply', $conversation->id) }}" class="mt-4 space-y-2">
                            @csrf
                            @if ($canned->isNotEmpty())
                                <x-ui.select name="canned_reply_id" :label="__('crm::inbox.canned')" :options="$canned"
                                             :placeholder="__('crm::inbox.canned_pick')" :selected="old('canned_reply_id')"
                                             :hint="__('crm::inbox.canned_hint')" />
                            @endif
                            <div class="block">
                                <label for="crm-inbox-show-body" class="mb-1 block text-sm font-medium">{{ __('crm::inbox.reply') }}</label>
                                <textarea id="crm-inbox-show-body" name="body" rows="3" maxlength="5000"
                                          class="w-full rounded-(--radius-field) border border-(--color-border)
                                                 bg-(--color-surface-card) px-2 py-1 text-sm">{{ old('body') }}</textarea>
                            </div>
                            <x-ui.button type="submit" tone="primary">{{ __('crm::inbox.send_reply') }}</x-ui.button>
                        </form>
                    @else
                        <p class="mt-4 text-sm text-(--color-ink-muted)" data-no-reply>
                            {{ $closed ? __('crm::inbox.closed_note') : ($conversation->channel === 'email' ? __('crm::inbox.no_sender_mail') : __('crm::inbox.no_sender')) }}
                        </p>
                    @endif

                    <form method="POST" action="{{ route('crm.inbox.note', $conversation->id) }}" class="mt-4 space-y-2">
                        @csrf
                        <div class="block">
                            <label for="crm-inbox-show-note" class="mb-1 block text-sm font-medium">{{ __('crm::inbox.note') }}</label>
                            <textarea id="crm-inbox-show-note" name="note" rows="2" maxlength="5000" required
                                      class="w-full rounded-(--radius-field) border border-(--color-border)
                                             bg-(--color-surface-card) px-2 py-1 text-sm">{{ old('note') }}</textarea>
                            <span class="mt-1 block text-xs text-(--color-ink-muted)">{{ __('crm::inbox.note_hint') }}</span>
                        </div>
                        <x-ui.button type="submit" tone="secondary">{{ __('crm::inbox.add_note') }}</x-ui.button>
                    </form>
                @endif
            </section>
        </div>

        <div class="space-y-4">
            <section data-boxed class="rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
                <h2 class="mb-3 font-semibold">{{ __('crm::inbox.facts') }}</h2>
                <dl class="grid grid-cols-[auto_1fr] gap-x-3 gap-y-1 text-sm">
                    <dt class="text-(--color-ink-muted)">{{ __('crm::inbox.status_label') }}</dt>
                    <dd>{{ __('crm::inbox.status.' . $conversation->status) }}</dd>
                    <dt class="text-(--color-ink-muted)">{{ __('crm::inbox.customer') }}</dt>
                    <dd>
                        @if ($customer !== null && $customerUrl !== null)
                            <a class="text-(--color-link) hover:underline" href="{{ $customerUrl }}">{{ $customer }}</a>
                        @else
                            {{ $customer ?? __('crm::inbox.unknown') }}
                        @endif
                    </dd>
                    <dt class="text-(--color-ink-muted)">{{ __('crm::inbox.address') }}</dt>
                    <dd class="break-all">{{ $conversation->address }}</dd>
                    <dt class="text-(--color-ink-muted)">{{ __('crm::inbox.owner') }}</dt>
                    <dd>{{ $people[$conversation->owner_user_id] ?? __('crm::inbox.nobody') }}</dd>
                    <dt class="text-(--color-ink-muted)">{{ __('crm::inbox.first_reply') }}</dt>
                    <dd>{{ $conversation->first_human_at?->format('d M Y, H:i') ?? '-' }}</dd>
                    @if ($ticket !== null)
                        <dt class="text-(--color-ink-muted)">{{ __('crm::inbox.ticket') }}</dt>
                        <dd><a class="text-(--color-link) hover:underline" href="{{ route('crm.ticket.show', $ticket->id) }}">{{ $ticket->ticket_no }}</a></dd>
                    @endif
                </dl>
            </section>

            @if ($canManage)
                <section data-boxed class="rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
                    <form method="POST" action="{{ route('crm.inbox.status', $conversation->id) }}" class="space-y-3">
                        @csrf
                        <x-ui.select name="status" :label="__('crm::inbox.status_label')" :options="$statuses"
                                     :selected="old('status', $conversation->status)" />
                        <x-ui.button type="submit" tone="primary">{{ __('crm::inbox.change') }}</x-ui.button>
                    </form>
                </section>

                <section data-boxed class="rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
                    <form method="POST" action="{{ route('crm.inbox.assign', $conversation->id) }}" class="space-y-3">
                        @csrf
                        <x-ui.select name="owner_user_id" :label="__('crm::inbox.owner')" :options="$people"
                                     :placeholder="__('crm::inbox.nobody')" :selected="old('owner_user_id', $conversation->owner_user_id)" />
                        <x-ui.button type="submit" tone="secondary">{{ __('crm::inbox.assign') }}</x-ui.button>
                    </form>
                </section>

                @if ($canTicket && $ticket === null)
                    <section data-boxed class="rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
                        <form method="POST" action="{{ route('crm.inbox.ticket', $conversation->id) }}" class="space-y-3">
                            @csrf
                            <x-ui.field name="subject" :label="__('crm::inbox.ticket_subject')" :hint="__('crm::inbox.ticket_subject_hint')"
                                        :value="old('subject')" />
                            <x-ui.select name="priority" :label="__('crm::inbox.priority')" :options="$priorities"
                                         :selected="old('priority', 'normal')" />
                            <x-ui.button type="submit" tone="secondary">{{ __('crm::inbox.open_ticket') }}</x-ui.button>
                        </form>
                    </section>
                @endif
            @endif
        </div>
    </div>
</x-layouts.app>
