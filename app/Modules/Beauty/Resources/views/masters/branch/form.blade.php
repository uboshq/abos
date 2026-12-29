{{-- ⭐ বিউটি B1 — শাখার প্রোফাইল ([[BranchProfileController]]): সপ্তাহের সময়, রমজান/ঈদের সময়, ছুটি, অনলাইনের সীমা --}}
@php
    use Illuminate\Support\Carbon;

    $p = $profile;
    $box = 'rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4';
    $slots = \App\Modules\Beauty\Http\Controllers\Masters\BranchProfileController::SLOTS;
@endphp

<x-layouts.app :menu="$menu">
    <x-slot:title>{{ $branch->name() }}</x-slot:title>
    <x-ui.page-header :title="__('beauty::master.branch.title').' · '.$branch->name()" />
    @if (session('status')) <p class="mb-3 text-sm text-(--color-success)" role="status">{{ session('status') }}</p> @endif
    <x-ui.errors />

    <form method="POST" action="{{ route('beauty.branch.update', $branch->public_id) }}" data-branch-form>
        @csrf @method('PUT')
        <section data-boxed class="{{ $box }}">
            <div class="grid gap-3 sm:grid-cols-3">
                <x-ui.select name="brand_id" :label="__('beauty::master.brand')" :options="$brands->mapWithKeys(fn ($b) => [$b->id => $b->name_en])->all()" :selected="old('brand_id', $p->brand_id)" placeholder="—" />
                <x-ui.field name="timezone" :label="__('beauty::master.branch.timezone')" :value="old('timezone', $p->timezone ?? 'Asia/Dhaka')" required />
                <x-ui.field name="booking_lead_min" type="number" :label="__('beauty::master.branch.lead')" :value="old('booking_lead_min', $p->booking_lead_min ?? 60)" required :hint="__('beauty::master.branch.lead_hint')" />
                <x-ui.field name="booking_horizon_days" type="number" :label="__('beauty::master.branch.horizon')" :value="old('booking_horizon_days', $p->booking_horizon_days ?? 60)" required :hint="__('beauty::master.branch.horizon_hint')" />
                <x-ui.field name="cancel_window_min" type="number" :label="__('beauty::master.branch.cancel_window')" :value="old('cancel_window_min', $p->cancel_window_min ?? 240)" required />
                <x-ui.select name="backbar_warehouse_id" :label="__('beauty::master.branch.backbar_warehouse')" :options="$warehouses" :selected="old('backbar_warehouse_id', $p->backbar_warehouse_id)" :placeholder="__('beauty::master.branch.backbar_main')" />
                <x-ui.field name="google_review_url" type="url" :label="__('beauty::master.branch.google_review_url')" :value="old('google_review_url', $p->google_review_url)" :hint="__('beauty::master.branch.google_review_hint')" />
                <label class="flex min-h-(--spacing-touch) items-center gap-2 text-sm">
                    <input type="checkbox" name="female_only" value="1" class="size-4" @checked(old('female_only', $p->female_only))> {{ __('beauty::master.branch.female_only') }}
                </label>
            </div>
        </section>

        <section data-boxed data-week class="mt-4 {{ $box }} text-sm">
            <h2 class="mb-1 font-semibold">{{ __('beauty::master.branch.week') }}</h2>
            <p class="mb-2 text-(--color-ink-muted)">{{ __('beauty::master.branch.week_hint') }}</p>
            <ul class="divide-y divide-(--color-border)">
                @foreach ($week as $d => $daySlots)
                    <li class="flex flex-wrap items-center gap-3 py-2" data-day="{{ $d }}">
                        <span class="w-24 font-medium">{{ __('beauty::master.day.'.$d) }}</span>
                        @for ($i = 0; $i < $slots; $i++)
                            <span class="flex items-center gap-1">
                                <div class="w-28"><x-ui.field cell type="time" :name="'open['.$d.']['.$i.']'" :error-key="'open.'.$d.'.'.$i" :value="old('open.'.$d.'.'.$i, $daySlots[$i][0] ?? '')"
                                    :label="__('beauty::master.day.'.$d).' '.__('beauty::master.branch.opens').' '.($i + 1)" class="tabular-nums" /></div>
                                –
                                <div class="w-28"><x-ui.field cell type="time" :name="'close['.$d.']['.$i.']'" :error-key="'close.'.$d.'.'.$i" :value="old('close.'.$d.'.'.$i, $daySlots[$i][1] ?? '')"
                                    :label="__('beauty::master.day.'.$d).' '.__('beauty::master.branch.closes').' '.($i + 1)" class="tabular-nums" /></div>
                            </span>
                        @endfor
                        @if ($daySlots === [] && old('open.'.$d) === null) <span class="text-(--color-ink-muted)">{{ __('beauty::master.branch.closed_day') }}</span> @endif
                    </li>
                @endforeach
            </ul>
        </section>

        <section data-boxed data-special class="mt-4 {{ $box }} text-sm">
            <h2 class="mb-1 font-semibold">{{ __('beauty::master.branch.special') }}</h2>
            <p class="mb-2 text-(--color-ink-muted)">{{ __('beauty::master.branch.special_hint') }}</p>
            <ul class="divide-y divide-(--color-border)">
                @for ($k = 0; $k < \App\Modules\Beauty\Http\Controllers\Masters\BranchProfileController::SPECIALS; $k++)
                    @php
                        $sp = $specials[$k] ?? [];
                    @endphp
                    <li class="flex flex-wrap items-center gap-3 py-2" data-special-row>
                        <div class="w-40"><x-ui.field cell :name="'special['.$k.'][label]'" :error-key="'special.'.$k.'.label'" :value="old('special.'.$k.'.label', $sp['label'] ?? '')"
                            :label="__('beauty::master.branch.special_label')" :placeholder="__('beauty::master.branch.special_label')" /></div>
                        <div class="w-36"><x-ui.field cell type="date" :name="'special['.$k.'][from]'" :error-key="'special.'.$k.'.from'" :value="old('special.'.$k.'.from', $sp['from'] ?? '')"
                            :label="__('beauty::master.professional.from')" /></div>
                        –
                        <div class="w-36"><x-ui.field cell type="date" :name="'special['.$k.'][to]'" :error-key="'special.'.$k.'.to'" :value="old('special.'.$k.'.to', $sp['to'] ?? '')"
                            :label="__('beauty::master.professional.to')" /></div>
                        @for ($i = 0; $i < $slots; $i++)
                            <span class="flex items-center gap-1">
                                <div class="w-28"><x-ui.field cell type="time" :name="'special['.$k.'][open]['.$i.']'" :error-key="'special.'.$k.'.open.'.$i" :value="old('special.'.$k.'.open.'.$i, $sp['slots'][$i][0] ?? '')"
                                    :label="__('beauty::master.branch.opens').' '.($i + 1)" class="tabular-nums" /></div>
                                –
                                <div class="w-28"><x-ui.field cell type="time" :name="'special['.$k.'][close]['.$i.']'" :error-key="'special.'.$k.'.close.'.$i" :value="old('special.'.$k.'.close.'.$i, $sp['slots'][$i][1] ?? '')"
                                    :label="__('beauty::master.branch.closes').' '.($i + 1)" class="tabular-nums" /></div>
                            </span>
                        @endfor
                    </li>
                @endfor
            </ul>
        </section>
        <x-ui.form-actions :cancel="route('beauty.branch.index')" />
    </form>

    <section data-boxed data-closures class="mt-4 {{ $box }} text-sm">
        <h2 class="mb-2 font-semibold">{{ __('beauty::master.branch.closures') }}</h2>
        <ul class="divide-y divide-(--color-border)">
            @forelse ($closures as $c)
                <li class="flex items-center justify-between gap-2 py-2" data-closure-row>
                    <span>{{ Carbon::parse((string) $c->date)->format('d/m/Y') }} · {{ $c->reason }}</span>
                    <form method="POST" data-confirm="{{ __('core.sure.remove') }}" action="{{ route('beauty.branch.closure.destroy', [$branch->public_id, $c->public_id]) }}">
                        @csrf @method('DELETE') <x-ui.button type="submit" icon="trash">{{ __('beauty::master.remove') }}</x-ui.button>
                    </form>
                </li>
            @empty
                <li class="py-2 text-(--color-ink-muted)">{{ __('beauty::master.nothing_yet') }}</li>
            @endforelse
        </ul>
        <form method="POST" action="{{ route('beauty.branch.closure.store', $branch->public_id) }}" class="mt-3 grid items-end gap-3 sm:grid-cols-3" data-closure-add>
            @csrf
            <label class="text-sm">{{ __('beauty::master.branch.closure_date') }} <x-ui.date name="date" required /></label>
            <x-ui.field name="reason" :label="__('beauty::master.branch.closure_reason')" />
            <x-ui.button type="submit" tone="primary" icon="plus">{{ __('beauty::master.add') }}</x-ui.button>
        </form>
    </section>
</x-layouts.app>
