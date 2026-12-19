{{-- ⭐ টেবিল সাজানোর এক ঘর ([[tables/index]]) — সারির নিজের ফর্মে (`tbl-{id}`) জমা হয়; লেবেল পর্দায় কলামের মাথা, স্ক্রিন রিডারে ঘরের নিজের --}}
@php($f = 'tbl-'.$t->id)
@if ($which === 'shape')
    <div class="[&_label]:sr-only">
        <x-ui.select :id="'shape-'.$t->id" name="shape" :form="$f" :selected="$t->shape" :label="__('restaurant::tables.shape').' — '.$t->code"
            :options="collect($shapes)->mapWithKeys(fn ($s) => [$s => __('restaurant::tables.shape_'.$s)])->all()" />
    </div>
@elseif ($which === 'active')
    <input form="{{ $f }}" type="checkbox" name="is_active" value="1" @checked($t->is_active) aria-label="{{ __('restaurant::tables.active') }} — {{ $t->code }}">
@elseif ($which === 'save')
    <x-ui.button type="submit" :form="$f" tone="primary">{{ __('restaurant::tables.save') }}</x-ui.button>
@else
    <div class="[&_label]:sr-only">
        @if ($which === 'code')
            <x-ui.field :id="'code-'.$t->id" name="code" :form="$f" :value="$t->code" required maxlength="20" :label="__('restaurant::tables.code').' — '.$t->code" />
        @elseif ($which === 'area')
            <x-ui.field :id="'area-'.$t->id" name="area" :form="$f" :value="$t->area" maxlength="40" :label="__('restaurant::tables.area').' — '.$t->code" />
        @elseif ($which === 'seats')
            <x-ui.field :id="'seats-'.$t->id" name="seats" :form="$f" type="number" min="1" max="99" :value="$t->seats" required numeric :label="__('restaurant::tables.seats').' — '.$t->code" />
        @else
            <x-ui.field :id="'sort-'.$t->id" name="sort" :form="$f" type="number" min="0" max="9999" :value="$t->sort" numeric :label="__('restaurant::tables.sort').' — '.$t->code" />
        @endif
    </div>
@endif
