{{--
    ⭐ কার্ড মেশিনের বদল, আর জোড়া মেশিনের ঠিকানা ও চাবি ([[CardMachineController::edit()]])।
    ⛔ চাবি কেবল বানানোর পরের পাতায়, একবার — হারালে নতুন চাবি।
--}}
<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('pos::card_machine.edit') }}</x-slot:title>

    <x-ui.page-header :title="__('pos::card_machine.edit')" :subtitle="$machine->name" />

    <div class="max-w-2xl space-y-4" data-machine-edit>
        <x-ui.errors />
        <x-ui.saved flush />
        <a href="{{ route('pos.card_machines') }}" class="text-sm font-medium text-(--color-link) hover:underline">← {{ __('pos::card_machine.back') }}</a>

        @if (session('card_machine_secret'))
            <section role="status" class="rounded-(--radius-card) border border-(--color-border) bg-(--color-badge-warning-bg) p-4 text-sm text-(--color-badge-warning-ink)" data-machine-secret>
                <h2 class="font-semibold">{{ __('pos::card_machine.secret') }}</h2>
                <p class="mt-1">{{ __('pos::card_machine.secret_once') }}</p>
                <code class="mt-2 block font-mono break-all select-all">{{ session('card_machine_secret') }}</code>
            </section>
        @endif

        <form method="POST" action="{{ route('pos.card_machines.update', $machine) }}" class="grid gap-3 rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4 sm:grid-cols-2">
            @csrf
            @method('PUT')
            <label class="flex flex-col gap-1 text-sm font-medium">{{ __('pos::card_machine.name') }}
                <input name="name" value="{{ old('name', $machine->name) }}" required maxlength="60" class="rounded-(--radius-field) border border-(--color-border) bg-(--color-surface-card) px-3 py-1.5 font-normal">
            </label>
            <label class="flex flex-col gap-1 text-sm font-medium">{{ __('pos::card_machine.method') }}
                <select name="payment_method_id" required @disabled($used) class="rounded-(--radius-field) border border-(--color-border) bg-(--color-surface-card) px-3 py-1.5 font-normal">
                    @foreach ($methods as $method)
                        <option value="{{ $method->id }}" @selected((int) old('payment_method_id', $machine->payment_method_id) === $method->id)>{{ $method->name() }}</option>
                    @endforeach
                </select>
            </label>
            <label class="flex flex-col gap-1 text-sm font-medium">{{ __('pos::card_machine.driver') }}
                <select name="driver" required class="rounded-(--radius-field) border border-(--color-border) bg-(--color-surface-card) px-3 py-1.5 font-normal">
                    @foreach ($drivers as $driver)
                        <option value="{{ $driver }}" @selected(old('driver', $machine->driver) === $driver)>{{ __('pos::card_machine.driver_'.$driver) }}</option>
                    @endforeach
                </select>
            </label>
            <label class="flex flex-col gap-1 text-sm font-medium">{{ __('pos::card_machine.ref') }}
                <input name="terminal_ref" value="{{ old('terminal_ref', $machine->terminal_ref) }}" maxlength="40" autocomplete="off" class="rounded-(--radius-field) border border-(--color-border) bg-(--color-surface-card) px-3 py-1.5 font-normal tabular-nums">
            </label>
            @if ($used)<p class="text-xs text-(--color-ink-muted) sm:col-span-2">{{ __('sales::card_machine.method_locked') }}</p>@endif
            @if ($doors !== null)
                <label class="inline-flex items-center gap-2 text-sm font-medium sm:col-span-2">
                    <input type="checkbox" name="new_secret" value="1" class="size-5">{{ __('pos::card_machine.new_secret') }}
                </label>
            @endif
            <div class="sm:col-span-2"><x-ui.button type="submit" tone="primary">{{ __('pos::card_machine.save') }}</x-ui.button></div>
        </form>

        @if ($doors !== null)
            <section class="rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4 text-sm" data-machine-doors>
                <h2 class="mb-2 text-base font-semibold">{{ __('pos::card_machine.doors') }}</h2>
                <p class="mb-3 text-(--color-ink-muted)">{{ __('pos::card_machine.doors_how') }}</p>
                <dl class="space-y-2">
                    <div><dt class="font-medium">{{ __('pos::card_machine.door_next') }}</dt><dd><code class="font-mono break-all select-all">GET {{ $doors['next'] }}</code></dd></div>
                    <div><dt class="font-medium">{{ __('pos::card_machine.door_result') }}</dt><dd><code class="font-mono break-all select-all">POST {{ $doors['result'] }}</code></dd></div>
                </dl>
            </section>
        @endif
    </div>
</x-layouts.app>
