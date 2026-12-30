{{-- রিসাইকেল বিনের সারির দুই কাজ (§১৯) — ফেরানো, আর নিজের চাবিতে চিরতরে মোছা --}}
<div class="flex flex-wrap justify-end gap-2">
    @can('restore', $document)
        <form method="POST" action="{{ route('documents.bin.restore', $document->id) }}">
            @csrf
            <x-ui.button size="link" type="submit">{{ __('documents::action.restore_from_bin') }}</x-ui.button>
        </form>
    @endcan

    @can('forceDelete', $document)
        <form method="POST" action="{{ route('documents.bin.purge', $document->id) }}"
              data-confirm="{{ __('documents::message.purge_confirm') }}">
            @csrf
            @method('DELETE')
            <x-ui.button size="link" tone="danger" type="submit">{{ __('documents::action.purge') }}</x-ui.button>
        </form>
    @endcan
</div>
