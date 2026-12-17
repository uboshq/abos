{{--
    ⭐ EFD / SDC সংযোগ (NBR) — উপরে যন্ত্র (শাখা/কাউন্টার ধরে), নিচে প্রতিটা বিলের পাঠানোর লগ (মালিক, ১৭ ডিসেম্বর ২০২৬; [[EfdController]])।
    ⓘ Alpine নেই — সাধারণ ফর্ম, তাই CSP-নিরাপদ।
--}}
@php($money = fn ($v) => '৳'.\App\Core\Support\Money::format((string) $v, 2))
@php($field = 'rounded-(--radius-field) border border-(--color-border) bg-(--color-surface-card) px-2 py-1 font-normal')
<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('pos::menu.efd_link') }}</x-slot:title>

    <div class="space-y-4" data-efd-link>
        <div>
            <h1 data-page-title class="text-xl font-semibold">{{ __('pos::menu.efd_link') }}</h1>
            <p class="text-sm text-(--color-ink-muted)">{{ __('pos::efd.lead') }}</p>
        </div>

        <x-ui.errors />
        @if (session('status'))
            <p class="rounded-(--radius-card) border border-(--color-success) bg-(--color-surface-card) p-3 text-sm font-semibold text-(--color-success)" role="status">{{ session('status') }}</p>
        @endif

        <p class="rounded-(--radius-card) border border-(--color-warning) bg-(--color-surface-card) p-3 text-sm" data-efd-manual-note>{{ __('pos::efd.manual_note') }}</p>

        <section class="rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4" data-efd-devices>
            <h2 class="mb-3 font-semibold">{{ __('pos::efd.devices_h') }}</h2>
            <div class="overflow-x-auto">
                <table class="w-full text-sm">
                    <thead class="text-left text-(--color-ink-muted)">
                        <tr>
                            <th class="p-2">{{ __('pos::efd.device_no') }}</th>
                            <th class="p-2">{{ __('pos::efd.name') }}</th>
                            <th class="p-2">{{ __('pos::efd.branch') }}</th>
                            <th class="p-2">{{ __('pos::efd.till') }}</th>
                            <th class="p-2">{{ __('pos::efd.driver') }}</th>
                            <th class="p-2">{{ __('pos::efd.active') }}</th>
                            @if ($canManage)<th class="p-2"></th>@endif
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($devices as $d)
                            <tr class="border-t border-(--color-border)" data-efd-device="{{ $d->device_no }}">
                                <td class="p-2 font-semibold tabular-nums">{{ $d->device_no }}</td>
                                <td class="p-2">{{ $d->name }}</td>
                                <td class="p-2">{{ $d->branch?->name() }}</td>
                                <td class="p-2">{{ $d->till?->name() ?? __('pos::efd.whole_branch') }}</td>
                                <td class="p-2">{{ __('pos::efd.driver_'.$d->driver) }}</td>
                                <td class="p-2">{{ $d->is_active ? '✓' : '—' }}</td>
                                @if ($canManage)
                                    <td class="p-2">
                                        <form method="POST" action="{{ route('pos.efd_link.toggle', $d->id) }}">
                                            @csrf
                                            <x-ui.button type="submit">{{ __($d->is_active ? 'pos::efd.turn_off' : 'pos::efd.turn_on') }}</x-ui.button>
                                        </form>
                                    </td>
                                @endif
                            </tr>
                        @empty
                            <tr><td colspan="7" class="p-3 text-center text-(--color-ink-muted)">{{ __('pos::efd.no_devices') }}</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            @if ($canManage)
                <form method="POST" action="{{ route('pos.efd_link.devices') }}" class="mt-4 grid gap-3 border-t border-(--color-border) pt-4 sm:grid-cols-6" data-efd-add>
                    @csrf
                    <label class="flex flex-col gap-1 text-sm font-medium">{{ __('pos::efd.branch') }}
                        <select name="branch_id" required class="{{ $field }}">
                            @foreach ($branches as $b)
                                <option value="{{ $b->id }}" @selected((int) old('branch_id') === $b->id)>{{ $b->name() }}</option>
                            @endforeach
                        </select>
                    </label>
                    <label class="flex flex-col gap-1 text-sm font-medium">{{ __('pos::efd.till') }}
                        <select name="cash_till_id" class="{{ $field }}">
                            <option value="">{{ __('pos::efd.whole_branch') }}</option>
                            @foreach ($tills as $t)
                                <option value="{{ $t->id }}" @selected((int) old('cash_till_id') === $t->id)>{{ $t->code }} · {{ $t->name() }}</option>
                            @endforeach
                        </select>
                    </label>
                    <label class="flex flex-col gap-1 text-sm font-medium">{{ __('pos::efd.device_no') }}
                        <input name="device_no" value="{{ old('device_no') }}" required maxlength="40" autocomplete="off" class="{{ $field }} tabular-nums">
                    </label>
                    <label class="flex flex-col gap-1 text-sm font-medium">{{ __('pos::efd.name') }}
                        <input name="name" value="{{ old('name') }}" maxlength="80" class="{{ $field }}">
                    </label>
                    <label class="flex flex-col gap-1 text-sm font-medium">{{ __('pos::efd.driver') }}
                        <select name="driver" class="{{ $field }}">
                            @foreach ($drivers as $key)
                                <option value="{{ $key }}">{{ __('pos::efd.driver_'.$key) }}</option>
                            @endforeach
                        </select>
                    </label>
                    <div class="flex items-end"><x-ui.button type="submit" tone="primary">{{ __('pos::efd.add') }}</x-ui.button></div>
                </form>
            @endif
        </section>

        <section class="rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4" data-efd-log>
            <div class="mb-3 flex flex-wrap items-center justify-between gap-3">
                <h2 class="font-semibold">{{ __('pos::efd.log_h') }}</h2>
                <nav class="flex flex-wrap gap-2 text-sm" aria-label="{{ __('pos::efd.status') }}">
                    <a href="{{ route('pos.efd_link') }}" class="rounded-full border border-(--color-border) px-3 py-1 {{ $status === '' ? 'font-semibold' : '' }}" @if ($status === '') aria-current="page" @endif>{{ __('pos::efd.filter_all') }}</a>
                    @foreach ($statuses as $s)
                        <a href="{{ route('pos.efd_link', ['status' => $s]) }}" class="rounded-full border border-(--color-border) px-3 py-1 {{ $status === $s ? 'font-semibold' : '' }}" @if ($status === $s) aria-current="page" @endif data-efd-filter="{{ $s }}">{{ __('pos::efd.status_'.$s) }} <span class="tabular-nums">({{ (int) ($counts[$s] ?? 0) }})</span></a>
                    @endforeach
                </nav>
            </div>
            <div class="overflow-x-auto">
                <table class="w-full text-sm">
                    <thead class="text-left text-(--color-ink-muted)">
                        <tr>
                            <th class="p-2">{{ __('pos::efd.bill') }}</th>
                            <th class="p-2">{{ __('pos::efd.date') }}</th>
                            <th class="p-2 text-right">{{ __('pos::efd.amount') }}</th>
                            <th class="p-2">{{ __('pos::efd.device') }}</th>
                            <th class="p-2">{{ __('pos::efd.status') }}</th>
                            <th class="p-2 text-right">{{ __('pos::efd.attempts') }}</th>
                            <th class="p-2">{{ __('pos::efd.efd_no') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($sends as $s)
                            <tr class="border-t border-(--color-border) align-top" data-efd-send="{{ $s->status }}">
                                <td class="p-2 tabular-nums">{{ $s->invoice?->document_no }}</td>
                                <td class="p-2 tabular-nums">{{ $s->invoice?->trx_date?->format('d-m-Y') }}</td>
                                <td class="p-2 text-right tabular-nums">{{ $money($s->invoice?->total ?? 0) }}</td>
                                <td class="p-2 tabular-nums">{{ $s->device?->device_no }}</td>
                                <td class="p-2 {{ $s->status === 'failed' ? 'text-(--color-danger)' : '' }}">{{ __('pos::efd.status_'.$s->status) }}@if ($s->error)<br><span class="text-xs">{{ $s->error }}</span>@endif</td>
                                <td class="p-2 text-right tabular-nums">{{ $s->attempts }}</td>
                                <td class="p-2">
                                    @if ($s->status === 'sent')
                                        <span class="font-semibold tabular-nums">{{ $s->efd_no }}</span>
                                    @elseif ($canManage)
                                        <form method="POST" action="{{ route('pos.efd_link.record', $s->id) }}" class="flex flex-wrap items-end gap-2" data-efd-record>
                                            @csrf
                                            <input name="efd_no" required maxlength="60" autocomplete="off" placeholder="{{ __('pos::efd.efd_no') }}" aria-label="{{ __('pos::efd.efd_no') }}" class="{{ $field }} w-36 tabular-nums">
                                            <input name="qr" maxlength="500" autocomplete="off" placeholder="{{ __('pos::efd.qr') }}" aria-label="{{ __('pos::efd.qr') }}" class="{{ $field }} w-44">
                                            <x-ui.button type="submit" tone="primary">{{ __('pos::efd.record') }}</x-ui.button>
                                        </form>
                                        @if ($s->status === 'failed' || $s->status === 'pending')
                                            <form method="POST" action="{{ route('pos.efd_link.retry', $s->id) }}" class="mt-2">
                                                @csrf
                                                <x-ui.button type="submit">{{ __('pos::efd.retry') }}</x-ui.button>
                                            </form>
                                        @endif
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="7" class="p-3 text-center text-(--color-ink-muted)">{{ __('pos::efd.none') }}</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            <div class="mt-3">{{ $sends->links() }}</div>
        </section>
    </div>
</x-layouts.app>
