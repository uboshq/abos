{{-- ⓘ তালিকার কলামে একটা ব্যাজ — x-ui.table-এর render থেকে `view('crm::partials.badge', ['tone' => …, 'text' => …])` --}}
<x-ui.badge :tone="$tone ?? 'draft'">{{ $text }}</x-ui.badge>
