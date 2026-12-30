{{-- ছাঁচ থেকে লেখা শুরু — একটা ছোট ফর্ম, কারণ এটা অবস্থা বদলায় --}}
<form method="POST" action="{{ route('system_admin.notice.template.use', $row->id) }}">
    @csrf
    <x-ui.button size="link" type="submit">
        {{ __('core.notice.use_template') }}
    </x-ui.button>
</form>
