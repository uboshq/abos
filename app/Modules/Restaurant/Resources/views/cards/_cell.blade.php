{{-- ⭐ মেনু কার্ডের এক ঘর ([[cards/index]]) — চাবি থাকলে সারির নিজের ফর্মে (`card-{id}`) জমা হয়, নইলে কেবল লেখা; লেবেল পর্দায় কলামের মাথা --}}
@php($f = 'card-'.$c->id)
@if (! $canManage)
    @switch ($which)
        @case ('code') <span class="font-semibold">{{ $c->code }}</span> @break
        @case ('name') {{ $c->name() }} @break
        @case ('branch') {{ $c->branch?->name() ?? __('restaurant::cards.all_branches') }} @break
        @case ('channel') {{ __('restaurant::cards.channel_'.$c->channel) }} @break
        @case ('days') {{ collect(str_split($c->days))->map(fn ($d) => __('restaurant::cards.day_'.$d))->implode(' ') }} @break
        @case ('hours') {{ $c->starts_at ? substr($c->starts_at, 0, 5).'–'.substr((string) $c->ends_at, 0, 5) : __('restaurant::cards.all_day') }} @break
        @case ('active') @if (in_array($c->id, $openNow, true))<x-ui.badge tone="success">{{ __('restaurant::cards.open_now') }}</x-ui.badge>@else{{ $c->is_active ? '✓' : '—' }}@endif @break
    @endswitch
@elseif ($which === 'days')
    <fieldset class="flex flex-wrap gap-1 text-xs" aria-label="{{ __('restaurant::cards.days') }} — {{ $c->code }}">
        @for ($d = 1; $d <= 7; $d++)
            <label class="flex items-center gap-0.5"><input form="{{ $f }}" type="checkbox" name="days[]" value="{{ $d }}" @checked(str_contains($c->days, (string) $d))>{{ __('restaurant::cards.day_'.$d) }}</label>
        @endfor
    </fieldset>
@elseif ($which === 'active')
    <input form="{{ $f }}" type="checkbox" name="is_active" value="1" @checked($c->is_active) aria-label="{{ __('restaurant::cards.active') }} — {{ $c->code }}">
    @if (in_array($c->id, $openNow, true))<x-ui.badge tone="success">{{ __('restaurant::cards.open_now') }}</x-ui.badge>@endif
@elseif ($which === 'save')
    <x-ui.button type="submit" :form="$f" tone="primary">{{ __('restaurant::cards.save') }}</x-ui.button>
@else
    <div class="flex flex-col gap-1 [&_label]:sr-only">
        @if ($which === 'code')
            <x-ui.field :id="'card-code-'.$c->id" name="code" :form="$f" :value="$c->code" required maxlength="20" class="uppercase" :label="__('restaurant::cards.code').' — '.$c->code" />
        @elseif ($which === 'name')
            <x-ui.field :id="'card-bn-'.$c->id" name="name_bn" :form="$f" :value="$c->name_bn" maxlength="80" :label="__('restaurant::cards.name_bn').' — '.$c->code" />
            <x-ui.field :id="'card-en-'.$c->id" name="name_en" :form="$f" :value="$c->name_en" required maxlength="80" :label="__('restaurant::cards.name_en').' — '.$c->code" />
        @elseif ($which === 'branch')
            <x-ui.select :id="'card-branch-'.$c->id" name="branch_id" :form="$f" :selected="$c->branch_id" :placeholder="__('restaurant::cards.all_branches')"
                :options="$branches->mapWithKeys(fn ($b) => [$b->id => $b->name()])->all()" :label="__('restaurant::cards.branch').' — '.$c->code" />
        @elseif ($which === 'channel')
            <x-ui.select :id="'card-channel-'.$c->id" name="channel" :form="$f" :selected="$c->channel"
                :options="collect($channels)->mapWithKeys(fn ($ch) => [$ch => __('restaurant::cards.channel_'.$ch)])->all()" :label="__('restaurant::cards.channel').' — '.$c->code" />
        @else
            <x-ui.field :id="'card-start-'.$c->id" name="starts_at" :form="$f" type="time" :value="$c->starts_at ? substr($c->starts_at, 0, 5) : ''" :label="__('restaurant::cards.starts_at').' — '.$c->code" />
            <x-ui.field :id="'card-end-'.$c->id" name="ends_at" :form="$f" type="time" :value="$c->ends_at ? substr($c->ends_at, 0, 5) : ''" :label="__('restaurant::cards.ends_at').' — '.$c->code" />
        @endif
    </div>
@endif
