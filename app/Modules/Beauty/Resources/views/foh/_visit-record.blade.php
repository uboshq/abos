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
            <label class="text-sm">{{ __('beauty::foh.visit.photo') }}
                <input type="file" name="photo" accept="image/*" capture="environment" required class="block text-sm">
            </label>
            <x-ui.button type="submit" icon="plus">{{ __('beauty::foh.visit.add_photo') }}</x-ui.button>
        </form>
    @else
        <p class="text-xs text-(--color-ink-muted)" data-visit-no-photo-consent>{{ __('beauty::foh.visit.no_photo_consent') }}</p>
    @endif
</div>
