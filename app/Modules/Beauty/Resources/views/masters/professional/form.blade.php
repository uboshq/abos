{{-- ⭐ বিউটি B1 — কর্মীর ফর্ম ([[ProfessionalController]]): HR কর্মচারী, লগইন, স্তর, engagement, শাখা; ট্যাব — দক্ষতা, সাময়িক বদলি --}}
@php
    use Illuminate\Support\Carbon;

    $p = $pro;
    $tiers = collect(\App\Modules\Beauty\Http\Controllers\Masters\ServiceController::TIERS)->mapWithKeys(fn ($t) => [$t => __('beauty::calendar.tier.'.$t)])->all();
    $engagements = collect(\App\Modules\Beauty\Http\Controllers\Masters\ProfessionalController::ENGAGEMENTS)->mapWithKeys(fn ($e) => [$e => __('beauty::master.engagement.'.$e)])->all();
    $branchOpts = $branches->mapWithKeys(fn ($b) => [$b->id => $b->name()])->all();
    $skillNames = $skills->keyBy('id');
    $soon = Carbon::today()->addDays(\App\Modules\Beauty\Http\Controllers\Masters\ProfessionalController::CERT_WARN_DAYS);
    $box = 'rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4';
@endphp

<x-layouts.app :menu="$menu">
    <x-slot:title>{{ $p->exists ? $p->display_name : __('beauty::master.professional.new') }}</x-slot:title>
    <x-ui.page-header :title="$p->exists ? $p->display_name : __('beauty::master.professional.new')" />
    @if (session('status')) <p class="mb-3 text-sm text-(--color-success)" role="status">{{ session('status') }}</p> @endif

    <form method="POST" data-professional-form action="{{ $p->exists ? route('beauty.professional.update', $p->public_id) : route('beauty.professional.store') }}">
        @csrf
        @if ($p->exists) @method('PUT') @endif
        <fieldset @disabled(! $canEdit) class="contents">
        <section data-boxed class="{{ $box }}">
            <div class="grid gap-3 sm:grid-cols-3">
                <div>
                    <x-ui.field name="display_name" :label="__('beauty::master.professional.name')" :value="old('display_name', $p->display_name)" required />
                    @include('beauty::masters._dup', ['field' => 'display_name'])
                </div>
                @if ($employees !== null)
                <x-ui.select name="employee_id" :label="__('beauty::master.professional.employee')" :options="$employees->mapWithKeys(fn ($e) => [$e->id => $e->code.' · '.$e->name_en])->all()"
                    :selected="old('employee_id', $p->employee_id)" placeholder="—" :hint="__('beauty::master.professional.employee_hint')" />
                @endif
                <x-ui.select name="user_id" :label="__('beauty::master.professional.login')" :options="$users->mapWithKeys(fn ($u) => [$u->id => $u->name.' · '.$u->email])->all()"
                    :selected="old('user_id', $p->user_id)" placeholder="—" :hint="__('beauty::master.professional.login_hint')" />
                <x-ui.select name="tier" :label="__('beauty::master.tier')" :options="$tiers" :selected="old('tier', $p->tier)" required />
                <x-ui.select name="engagement" :label="__('beauty::master.professional.engagement')" :options="$engagements" :selected="old('engagement', $p->engagement)" required />
                <x-ui.select name="home_branch_id" :label="__('beauty::master.professional.home_branch')" :options="$branchOpts" :selected="old('home_branch_id', $p->home_branch_id)" placeholder="—" />
                <x-ui.select name="gender" :label="__('beauty::master.service.gender')" :options="['female' => __('beauty::master.gender.female'), 'male' => __('beauty::master.gender.male')]"
                    :selected="old('gender', $p->gender)" placeholder="—" />
                <div class="sm:col-span-2"><x-ui.field name="bio" :label="__('beauty::master.professional.bio')" :value="old('bio', $p->bio)" /></div>
            </div>
            <div class="mt-3 flex flex-wrap gap-4 text-sm">
                @foreach (['online_visible' => 'online_visible', 'active' => 'active'] as $flag => $word)
                    <label class="flex min-h-(--spacing-touch) items-center gap-2">
                        <input type="checkbox" name="{{ $flag }}" value="1" class="size-4" @checked(old($flag, $p->{$flag}))>
                        {{ __('beauty::master.professional.'.$word) }}
                    </label>
                @endforeach
            </div>
        </section>
        </fieldset>
        @if ($canEdit)
            <x-ui.form-actions :cancel="route('beauty.professional.index')" />
        @endif
    </form>

    @if ($p->exists)
        <nav class="mt-6 flex flex-wrap gap-2 text-sm" data-professional-tabs>
            @foreach (\App\Modules\Beauty\Http\Controllers\Masters\ProfessionalController::PARTS as $part)
                <a href="{{ route('beauty.professional.edit', $p->public_id) }}?tab={{ $part }}" @if ($tab === $part) aria-current="page" @endif
                   class="rounded-(--radius-field) border border-(--color-border) px-3 py-1 {{ $tab === $part ? 'bg-(--color-brand-700) text-(--color-brand-ink)' : '' }}">{{ __('beauty::master.professional.tab.'.$part) }}</a>
            @endforeach
        </nav>

        <section data-boxed data-professional-part="{{ $tab }}" class="mt-3 {{ $box }} text-sm">
            <ul class="divide-y divide-(--color-border)">
                @if ($tab === 'skill')
                    @forelse ($mySkills as $k)
                        <li class="flex items-center justify-between gap-2 py-2" data-part-row>
                            <span>{{ $skillNames->get($k->skill_id)?->name }} · {{ __('beauty::master.level') }} {{ $k->level }}
                                @if ($k->certified_until)
                                    · <span @class(['font-semibold text-(--color-danger)' => Carbon::parse((string) $k->certified_until)->lte($soon)])>{{ __('beauty::master.professional.cert_until') }} {{ Carbon::parse((string) $k->certified_until)->format('d/m/Y') }}</span>
                                @endif
                            </span>
                            @if ($canEdit)
                                <form method="POST" data-confirm="{{ __('core.sure.remove') }}" action="{{ route('beauty.professional.part.destroy', [$p->public_id, 'skill', $k->public_id]) }}">
                                    @csrf @method('DELETE') <x-ui.button type="submit" icon="trash">{{ __('beauty::master.remove') }}</x-ui.button>
                                </form>
                            @endif
                        </li>
                    @empty
                        <li class="py-2 text-(--color-ink-muted)">{{ __('beauty::master.nothing_yet') }}</li>
                    @endforelse
                @else
                    @forelse ($moves as $m)
                        <li class="flex items-center justify-between gap-2 py-2" data-part-row>
                            <span>{{ $branches->firstWhere('id', $m->branch_id)?->name() }} · {{ Carbon::parse((string) $m->from)->format('d/m/Y') }} – {{ $m->to ? Carbon::parse((string) $m->to)->format('d/m/Y') : __('beauty::master.professional.open_ended') }}</span>
                            @if ($canEdit)
                                <form method="POST" data-confirm="{{ __('core.sure.remove') }}" action="{{ route('beauty.professional.part.destroy', [$p->public_id, 'branch', $m->public_id]) }}">
                                    @csrf @method('DELETE') <x-ui.button type="submit" icon="trash">{{ __('beauty::master.remove') }}</x-ui.button>
                                </form>
                            @endif
                        </li>
                    @empty
                        <li class="py-2 text-(--color-ink-muted)">{{ __('beauty::master.nothing_yet') }}</li>
                    @endforelse
                @endif
            </ul>

            @if ($canEdit)
                <form method="POST" action="{{ route('beauty.professional.part.store', [$p->public_id, $tab]) }}" class="mt-3 grid items-end gap-3 sm:grid-cols-4" data-part-add>
                    @csrf
                    @if ($tab === 'skill')
                        <x-ui.select name="skill_id" :label="__('beauty::master.skill')" :options="$skills->mapWithKeys(fn ($k) => [$k->id => $k->name])->all()" placeholder="—" />
                        <x-ui.field name="new_skill" :label="__('beauty::master.new_skill')" />
                        <x-ui.field name="level" type="number" :label="__('beauty::master.level')" value="1" required />
                        <label class="text-sm">{{ __('beauty::master.professional.cert_until') }} <x-ui.date name="certified_until" /></label>
                    @else
                        <x-ui.select name="branch_id" :label="__('beauty::master.branch_word')" :options="$branchOpts" placeholder="—" required />
                        <label class="text-sm">{{ __('beauty::master.professional.from') }} <x-ui.date name="from" required /></label>
                        <label class="text-sm">{{ __('beauty::master.professional.to') }} <x-ui.date name="to" /></label>
                    @endif
                    <x-ui.button type="submit" tone="primary" icon="plus">{{ __('beauty::master.add') }}</x-ui.button>
                </form>
                <x-ui.errors />
            @endif
        </section>
    @endif
</x-layouts.app>
