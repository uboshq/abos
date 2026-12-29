{{-- ⭐ বিউটি B1 — সেবার ফর্ম আর ভেতরের ট্যাব ([[ServiceController]]): রূপ, বিশেষ দাম, রেসিপি, রুম/যন্ত্র, দক্ষতা --}}
@php
    use App\Core\Support\Money;

    $s = $service;
    $opt = fn ($rows, $label = 'name_en') => $rows->mapWithKeys(fn ($r) => [$r->id => ($r->code ?? null) ? $r->code.' · '.$r->{$label} : $r->{$label}])->all();
    $tiers = collect(\App\Modules\Beauty\Http\Controllers\Masters\ServiceController::TIERS)->mapWithKeys(fn ($t) => [$t => __('beauty::calendar.tier.'.$t)])->all();
    $genders = collect(\App\Modules\Beauty\Http\Controllers\Masters\ServiceController::GENDERS)->mapWithKeys(fn ($g) => [$g => __('beauty::master.gender.'.$g)])->all();
    $kinds = ['work' => __('beauty::master.service.piece_work'), 'wait' => __('beauty::master.service.piece_wait')];
    $oldKinds = old('piece_kind', array_column($pieces, 'kind'));
    $oldMins = old('piece_min', array_column($pieces, 'min'));
    $productNames = $stock->keyBy('id');
    $typeNames = $types->keyBy('id');
    $skillNames = $skills->keyBy('id');
    $brandNames = $brands->keyBy('id');
    $branchNames = $branches->keyBy('id');
    $box = 'rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4';
@endphp

<x-layouts.app :menu="$menu">
    <x-slot:title>{{ $s->exists ? $s->name_en : __('beauty::master.service.new') }}</x-slot:title>

    <x-ui.page-header :title="$s->exists ? $s->code.' · '.$s->name_en : __('beauty::master.service.new')"
        :subtitle="$price !== null ? __('beauty::master.service.price_here').': ৳'.Money::format($price) : null" />
    @if (session('status')) <p class="mb-3 text-sm text-(--color-success)" role="status">{{ session('status') }}</p> @endif

    <form method="POST" data-service-form action="{{ $s->exists ? route('beauty.service.update', $s->public_id) : route('beauty.service.store') }}">
        @csrf
        @if ($s->exists) @method('PUT') @endif
        <fieldset @disabled(! $canEdit) class="contents">
        <section data-boxed class="{{ $box }}">
            <div class="grid gap-3 sm:grid-cols-3">
                <x-ui.field name="code" :label="__('beauty::master.service.code')" :value="old('code', $s->code)" required />
                <div>
                    <x-ui.field name="name_en" :label="__('beauty::master.service.name_en')" :value="old('name_en', $s->name_en)" required />
                    @include('beauty::masters._dup', ['field' => 'name_en'])
                </div>
                <x-ui.field name="name_bn" :label="__('beauty::master.service.name_bn')" :value="old('name_bn', $s->name_bn)" />
                <x-ui.select name="category_id" :label="__('beauty::master.service.category')" :options="$opt($categories)" :selected="old('category_id', $s->category_id)" placeholder="—" />
                <x-ui.field name="price" type="number" numeric :label="__('beauty::master.service.base_price')" :value="old('price', $s->price)" required
                    :hint="__('beauty::master.service.base_price_hint')" />
                <x-ui.select name="vat_rate_id" :label="__('beauty::master.service.vat')" :options="$taxes->mapWithKeys(fn ($t) => [$t->id => $t->name_en.' · '.$t->rate.'%'])->all()" :selected="old('vat_rate_id', $s->vat_rate_id)" placeholder="—" />
                <x-ui.select name="product_id" :label="__('beauty::master.service.bill_product')" :options="$opt($products)" :selected="old('product_id', $s->product_id)" placeholder="—"
                    :hint="__('beauty::master.service.bill_product_hint')" />
                <x-ui.select name="consent_form_id" :label="__('beauty::master.service.consent_form')" :options="$opt($forms, 'name')" :selected="old('consent_form_id', $s->consent_form_id)" placeholder="—" />
                <x-ui.select name="gender" :label="__('beauty::master.service.gender')" :options="$genders" :selected="old('gender', $s->gender ?? 'any')" required />
            </div>

            <h2 class="mt-4 mb-2 text-sm font-semibold">{{ __('beauty::master.service.time') }}</h2>
            <div class="grid gap-3 sm:grid-cols-3">
                <x-ui.field name="prep_min" type="number" :label="__('beauty::master.service.prep_min')" :value="old('prep_min', $s->prep_min ?? 0)" />
                <x-ui.field name="duration_min" type="number" :label="__('beauty::master.service.duration_min')" :value="old('duration_min', $s->duration_min)" required />
                <x-ui.field name="cleanup_min" type="number" :label="__('beauty::master.service.cleanup_min')" :value="old('cleanup_min', $s->cleanup_min ?? 0)" />
                <x-ui.field name="rebook_days" type="number" :label="__('beauty::retention.rebook_days')" :hint="__('beauty::retention.rebook_days_hint')" :value="old('rebook_days', $s->rebook_days)" />
            </div>
            <p class="mt-3 text-sm text-(--color-ink-muted)">{{ __('beauty::master.service.pieces_hint') }}</p>
            <div class="mt-2 grid gap-2 sm:grid-cols-4" data-pieces>
                @for ($i = 0; $i < 4; $i++)
                    <div class="flex gap-2">
                        <x-ui.select :name="'piece_kind['.$i.']'" :id="'piece_kind_'.$i" :label="__('beauty::master.service.piece').' '.($i + 1)" :options="$kinds" :selected="$oldKinds[$i] ?? null" placeholder="—" />
                        <x-ui.field :name="'piece_min['.$i.']'" :id="'piece_min_'.$i" type="number" :label="__('beauty::master.service.min')" :value="$oldMins[$i] ?? null" />
                    </div>
                @endfor
            </div>
            @error('piece_min') <p class="mt-1 text-sm text-(--color-danger)" role="alert">{{ $message }}</p> @enderror

            <x-ui.field name="description" :label="__('beauty::master.service.description')" :value="old('description', $s->description)" />
            <div class="mt-3 flex flex-wrap gap-4 text-sm">
                @foreach (['online_bookable' => 'online', 'clinical' => 'clinical', 'active' => 'active'] as $flag => $word)
                    <label class="flex min-h-(--spacing-touch) items-center gap-2">
                        <input type="checkbox" name="{{ $flag }}" value="1" class="size-4" @checked(old($flag, $s->{$flag}))>
                        {{ __('beauty::master.service.'.$word) }}
                    </label>
                @endforeach
            </div>
        </section>
        </fieldset>
        @if ($canEdit)
            <x-ui.form-actions :cancel="route('beauty.service.index')" />
        @endif
    </form>

    @if ($s->exists)
        <nav class="mt-6 flex flex-wrap gap-2 text-sm" aria-label="{{ __('beauty::master.service.parts') }}" data-service-tabs>
            @foreach (\App\Modules\Beauty\Http\Controllers\Masters\ServiceController::PARTS as $part)
                <a href="{{ route('beauty.service.edit', $s->public_id) }}?tab={{ $part }}" @if ($tab === $part) aria-current="page" @endif
                   class="rounded-(--radius-field) border border-(--color-border) px-3 py-1 {{ $tab === $part ? 'bg-(--color-brand-700) text-(--color-brand-ink)' : '' }}">{{ __('beauty::master.service.tab.'.$part) }}</a>
            @endforeach
        </nav>

        <section data-boxed data-service-part="{{ $tab }}" class="mt-3 {{ $box }} text-sm">
            @php
                $rowsFor = match ($tab) {
                    'variant' => $variants->map(fn ($v) => [$v, $v->name.' · '.($v->extra_min >= 0 ? '+' : '').$v->extra_min.' '.__('beauty::master.service.min').' · ৳'.Money::format((string) $v->extra_price)]),
                    'price' => $priceRows->map(fn ($p) => [$p, implode(' · ', array_filter([
                        $p->branch_id ? $branchNames->get($p->branch_id)?->name() : null,
                        $p->brand_id ? $brandNames->get($p->brand_id)?->name_en : null,
                        $p->tier ? __('beauty::calendar.tier.'.$p->tier) : null,
                        '৳'.Money::format((string) $p->price),
                        $p->valid_from ? __('beauty::master.service.from').' '.\Illuminate\Support\Carbon::parse((string) $p->valid_from)->format('d/m/Y') : null,
                    ]))]),
                    'recipe' => $recipe->map(fn ($r) => [$r, ($productNames->get($r->product_id)?->code ?? '#'.$r->product_id).' · '.($productNames->get($r->product_id)?->name_en ?? '').' · '.Money::format((string) $r->qty, 2).' '.($r->unit ?? '').($r->role ? ' · '.__('beauty::master.service.role.'.$r->role) : '')]),
                    'need' => $needs->map(fn ($n) => [$n, ($typeNames->get($n->resource_type_id)?->name ?? '').' × '.$n->qty]),
                    'skill' => $serviceSkills->map(fn ($k) => [$k, ($skillNames->get($k->skill_id)?->name ?? '').' · '.__('beauty::master.level').' '.$k->min_level]),
                };
                $canPart = $tab === 'price' ? $canPrice : $canEdit;
            @endphp
            <p class="mb-2 text-(--color-ink-muted)">{{ __('beauty::master.service.tab_hint.'.$tab) }}</p>
            <ul class="divide-y divide-(--color-border)">
                @forelse ($rowsFor as [$row, $text])
                    <li class="flex items-center justify-between gap-2 py-2" data-part-row>
                        <span>{{ $text }}</span>
                        @if ($canPart)
                            <form method="POST" data-confirm="{{ __('core.sure.remove') }}" action="{{ route('beauty.service.part.destroy', [$s->public_id, $tab, $row->public_id]) }}">
                                @csrf @method('DELETE')
                                <x-ui.button type="submit" icon="trash">{{ __('beauty::master.remove') }}</x-ui.button>
                            </form>
                        @endif
                    </li>
                @empty
                    <li class="py-2 text-(--color-ink-muted)">{{ __('beauty::master.nothing_yet') }}</li>
                @endforelse
            </ul>

            @if ($canPart)
                <form method="POST" action="{{ route('beauty.service.part.store', [$s->public_id, $tab]) }}" class="mt-3 grid items-end gap-3 sm:grid-cols-4" data-part-add>
                    @csrf
                    @switch($tab)
                        @case('variant')
                            <x-ui.field name="name" :label="__('beauty::master.service.variant_name')" required />
                            <x-ui.field name="extra_min" type="number" :label="__('beauty::master.service.extra_min')" value="0" required />
                            <x-ui.field name="extra_price" type="number" numeric :label="__('beauty::master.service.extra_price')" value="0" required />
                            @break
                        @case('price')
                            <x-ui.select name="branch_id" :label="__('beauty::master.branch_word')" :options="$branches->mapWithKeys(fn ($b) => [$b->id => $b->name()])->all()" placeholder="—" />
                            <x-ui.select name="brand_id" :label="__('beauty::master.brand')" :options="$opt($brands)" placeholder="—" />
                            <x-ui.select name="tier" :label="__('beauty::master.tier')" :options="$tiers" placeholder="—" />
                            <x-ui.field name="price" type="number" numeric :label="__('beauty::master.service.price')" required />
                            <label class="text-sm">{{ __('beauty::master.service.from') }} <x-ui.date name="valid_from" /></label>
                            @break
                        @case('recipe')
                            <x-ui.select name="product_id" :label="__('beauty::master.service.recipe_product')" :options="$opt($stock)" placeholder="—" required />
                            <x-ui.field name="qty" type="number" numeric :label="__('beauty::master.qty')" required />
                            <x-ui.field name="unit" :label="__('beauty::master.unit')" />
                            <x-ui.select name="role" :label="__('beauty::master.service.role_label')" :options="['colour' => __('beauty::master.service.role.colour'), 'developer' => __('beauty::master.service.role.developer')]"
                                placeholder="—" :hint="__('beauty::master.service.role_hint')" />
                            @break
                        @case('need')
                            <x-ui.select name="resource_type_id" :label="__('beauty::master.resource.type')" :options="$types->mapWithKeys(fn ($t) => [$t->id => $t->name])->all()" placeholder="—" required />
                            <x-ui.field name="qty" type="number" :label="__('beauty::master.qty')" value="1" required />
                            @break
                        @case('skill')
                            <x-ui.select name="skill_id" :label="__('beauty::master.skill')" :options="$skills->mapWithKeys(fn ($k) => [$k->id => $k->name])->all()" placeholder="—" />
                            <x-ui.field name="new_skill" :label="__('beauty::master.new_skill')" />
                            <x-ui.field name="min_level" type="number" :label="__('beauty::master.min_level')" value="1" required />
                            @break
                    @endswitch
                    <x-ui.button type="submit" tone="primary" icon="plus">{{ __('beauty::master.add') }}</x-ui.button>
                </form>
                <x-ui.errors />
            @endif
        </section>
    @endif
</x-layouts.app>
