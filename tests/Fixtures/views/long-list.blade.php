@php app(\App\Core\Services\ListExport::class)->numeric(['amount']); @endphp
<x-ui.table :rows="$rows" :columns="[
    ['key' => 'no', 'label' => 'No', 'render' => fn ($r) => $r['no']],
    ['key' => 'amount', 'label' => 'Amount', 'render' => fn ($r) => $r['amount']],
    ['key' => 'branch', 'label' => 'Branch', 'render' => fn ($r) => $r['branch']],
]" />
