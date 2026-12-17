{{--
    ⭐ সার্ভিসের ফাঁক ৬৭ — যন্ত্রের ধরনের নিজস্ব ঘর ([[JobFields]]); ঘর বানানো সেটিংয়ে ([[JobFieldController]])।
    ⓘ প্রতিটা ধরনের ঘর আলাদা ভাগে, বাছা ধরনেরটাই দেখায় (ফর্মের `dtype`); পাঠানো সব ভাগই যায়, সার্ভার নেয় কেবল বাছা ধরনেরটা।
    ⓘ দরকারি ঘরে ব্রাউজারের required নেই (লুকানো ভাগ জমা আটকাত) — খালি থাকলে সার্ভার ফেরায়, ঘরের পাশে বার্তা।
--}}
@php($cfGroups = app(\App\Modules\Service\Services\JobFields::class)->forForm())
@if ($cfGroups !== [])
    <section data-boxed class="{{ $box }}" data-job-custom-fields>
        <h2 class="mb-3 font-semibold">{{ __('service::field.cf_section') }}</h2>
        @foreach ($cfGroups as $type => $fields)
            <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-4" data-cf-type="{{ $type }}" x-show="dtype === @js($type)" @if ($type !== old('device_type', 'phone')) x-cloak @endif>
                @foreach ($fields as $f)
                    @if ($f->type === 'boolean')
                        <label class="flex min-h-(--spacing-touch) items-center gap-2 text-sm">
                            <input type="hidden" name="custom[{{ $type }}][{{ $f->key }}]" value="0">
                            <input type="checkbox" name="custom[{{ $type }}][{{ $f->key }}]" value="1" class="size-4" @checked(old('custom.'.$type.'.'.$f->key) === '1')>
                            {{ $f->label() }}
                        </label>
                    @elseif ($f->type === 'select')
                        <x-ui.select :name="'custom['.$type.']['.$f->key.']'" :id="'cf-'.$type.'-'.$f->key" :error-key="'custom.'.$type.'.'.$f->key"
                                     :label="$f->label().($f->is_required ? ' *' : '')" placeholder="—"
                                     :options="collect($f->optionList())->mapWithKeys(fn ($o) => [$o => $o])->all()"
                                     :selected="old('custom.'.$type.'.'.$f->key)" />
                    @else
                        <x-ui.field :name="'custom['.$type.']['.$f->key.']'" :id="'cf-'.$type.'-'.$f->key" :error-key="'custom.'.$type.'.'.$f->key"
                                    :type="$f->type === 'number' ? 'number' : ($f->type === 'date' ? 'date' : 'text')" :numeric="$f->type === 'number'"
                                    :label="$f->label().($f->is_required ? ' *' : '')" :value="old('custom.'.$type.'.'.$f->key)" maxlength="1000" />
                    @endif
                @endforeach
            </div>
        @endforeach
    </section>
@endif
