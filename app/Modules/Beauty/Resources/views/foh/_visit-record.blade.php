{{--
    ⭐ সেবার পরের নোট আর আগে/পরের ছবি — এক লাইনের ([[VisitRecordController]]); চেকআউট আর "আমার দিন" দুই জায়গায়।
    ⓘ $r = BeautyVisitRecordStore::forLines()-এর এক সারি। ছবির সম্মতি না থাকলে তোলার ঘর নেই, কারণ লেখা।
--}}
<div class="mt-2 space-y-2" data-visit-record="{{ $r['public_id'] }}">
    @if (old('_line') === $r['public_id'])
        @foreach (['note', 'photo', 'side', 'line'] as $f) @error($f) <p role="alert" class="text-xs text-(--color-danger)">{{ $message }}</p> @enderror @endforeach
    @endif
    <form method="POST" action="{{ route('beauty.visit.note', $r['public_id']) }}" class="flex flex-wrap items-end gap-2">
        @csrf <input type="hidden" name="_line" value="{{ $r['public_id'] }}">
        <div class="min-w-48 flex-1"><x-ui.field name="note" :id="'note-'.$r['public_id']" :label="__('beauty::foh.visit.note')" :value="$r['note']" /></div>
        <x-ui.button type="submit" data-visit-note-save>{{ __('beauty::foh.visit.save_note') }}</x-ui.button>
    </form>
    @if ($r['photos'] !== [])
        <div class="flex flex-wrap gap-2" data-visit-photos>
            @foreach ($r['photos'] as $p)
                <a href="{{ route('beauty.visit.photo.show', $p['id']) }}" target="_blank" class="text-xs">
                    <img src="{{ route('beauty.visit.photo.show', $p['id']) }}" alt="{{ __('beauty::foh.visit.side_is.'.$p['side']) }}" loading="lazy" class="h-16 w-16 rounded-(--radius-field) border border-(--color-border) object-cover">
                    <span class="block text-center text-(--color-ink-muted)">{{ __('beauty::foh.visit.side_is.'.$p['side']) }}</span>
                </a>
            @endforeach
        </div>
    @endif
    @if ($r['photo_ok'])
        <form method="POST" action="{{ route('beauty.visit.photo', $r['public_id']) }}" enctype="multipart/form-data" class="flex flex-wrap items-end gap-2" data-visit-photo-form>
            @csrf <input type="hidden" name="_line" value="{{ $r['public_id'] }}">
            <x-ui.select name="side" :id="'side-'.$r['public_id']" :label="__('beauty::foh.visit.side')"
                :options="collect(\App\Core\Engines\VisitRecord\VisitRecordEngine::SIDES)->mapWithKeys(fn ($s) => [$s => __('beauty::foh.visit.side_is.'.$s)])->all()" selected="after" />
            <div class="text-sm"><span class="block">{{ __('beauty::foh.visit.photo') }}</span>
                <x-ui.file-input name="photo" accept="image/*" capture="environment" required :aria-label="__('beauty::foh.visit.photo')" />
            </div>
            <x-ui.button type="submit" icon="plus">{{ __('beauty::foh.visit.add_photo') }}</x-ui.button>
        </form>
    @else
        <p class="text-xs text-(--color-ink-muted)" data-visit-no-photo-consent>{{ __('beauty::foh.visit.no_photo_consent') }}</p>
    @endif

    {{-- ⭐ ক্লিনিক্যালের মুখের চার্ট (সারি 97) — কেবল ক্লিনিক্যাল সেবায়, সুইচ চালু থাকলে; স্বাস্থ্যের তথ্য, তাই কেবল নিজের কর্মী বা চার্টের চাবিধারী --}}
    @if (($r['chart'] ?? null) !== null)
        <fieldset class="rounded-(--radius-field) border border-(--color-border) p-2" data-face-chart="{{ $r['public_id'] }}">
            <legend class="px-1 text-sm font-semibold">{{ __('beauty::foh.visit.chart') }}</legend>
            @if (old('_line') === $r['public_id'])
                @error('chart') <p role="alert" class="text-xs text-(--color-danger)">{{ $message }}</p> @enderror
            @endif
            @if (! $r['chart']['allowed'])
                <p class="text-xs text-(--color-ink-muted)" data-face-chart-hidden>{{ __('beauty::foh.visit.chart_hidden') }}</p>
            @elseif (! $r['chart']['consent'])
                <p class="text-xs text-(--color-ink-muted)" data-face-chart-no-consent>{{ __('beauty::foh.visit.chart_no_consent') }}</p>
            @else
                <p class="mb-2 text-xs text-(--color-ink-muted)">{{ __('beauty::foh.visit.chart_hint') }}</p>
                <form method="POST" action="{{ route('beauty.visit.chart', $r['public_id']) }}" class="space-y-2">
                    @csrf <input type="hidden" name="_line" value="{{ $r['public_id'] }}">
                    @foreach ([...$r['chart']['points'], ...array_fill(0, 3, [])] as $i => $pt)
                        <div class="grid gap-2 sm:grid-cols-6" data-face-chart-row>
                            <x-ui.select :name="'points['.$i.'][zone]'" :id="'fc-'.$r['public_id'].'-'.$i.'-zone'" :label="__('beauty::foh.visit.zone')" :selected="$pt['zone'] ?? null"
                                :placeholder="'—'" :options="collect(\App\Core\Engines\VisitRecord\VisitRecordEngine::ZONES)->mapWithKeys(fn ($z) => [$z => __('beauty::foh.visit.zone_is.'.$z)])->all()" />
                            <x-ui.select :name="'points['.$i.'][product_id]'" :id="'fc-'.$r['public_id'].'-'.$i.'-product'" :label="__('beauty::foh.visit.product')" :selected="$pt['product_id'] ?? null"
                                :placeholder="'—'" :options="$r['chart']['products']" />
                            <x-ui.select :name="'points['.$i.'][batch_id]'" :id="'fc-'.$r['public_id'].'-'.$i.'-batch'" :label="__('beauty::foh.visit.batch')" :selected="$pt['batch_id'] ?? null"
                                :placeholder="'—'" :options="$r['chart']['batches']" />
                            <x-ui.field :name="'points['.$i.'][amount]'" :id="'fc-'.$r['public_id'].'-'.$i.'-amount'" :label="__('beauty::foh.visit.amount')" :value="$pt['amount'] ?? null" inputmode="decimal" />
                            <x-ui.select :name="'points['.$i.'][unit]'" :id="'fc-'.$r['public_id'].'-'.$i.'-unit'" :label="__('beauty::foh.visit.unit')" :selected="$pt['unit'] ?? null"
                                :placeholder="'—'" :options="collect(\App\Core\Engines\VisitRecord\VisitRecordEngine::UNITS)->mapWithKeys(fn ($u) => [$u => __('beauty::foh.visit.unit_is.'.$u)])->all()" />
                            <x-ui.field :name="'points['.$i.'][note]'" :id="'fc-'.$r['public_id'].'-'.$i.'-note'" :label="__('beauty::foh.visit.point_note')" :value="$pt['note'] ?? null" maxlength="200" />
                        </div>
                    @endforeach
                    <x-ui.button type="submit" data-face-chart-save>{{ __('beauty::foh.visit.save_chart') }}</x-ui.button>
                </form>
            @endif
        </fieldset>
    @endif
</div>
