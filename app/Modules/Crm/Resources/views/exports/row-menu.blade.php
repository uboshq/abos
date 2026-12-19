{{-- ⭐ রপ্তানির খাতার সারির ⋮ — যে পাতা যে ছাঁকনিতে রপ্তানি হয়েছিল সেটাই খোলা; House-Rules তালিকা, CO ২০ ডিসেম্বর ২০২৬ --}}
@php
    $filters = array_filter((array) ($row->filters ?? []), fn ($v, $k) => ! str_starts_with((string) $k, '_') && is_scalar($v), ARRAY_FILTER_USE_BOTH);
    $page = null;
    if (\Illuminate\Support\Facades\Route::has((string) $row->route)) {
        try {
            $page = route((string) $row->route, $filters);
        } catch (\Throwable) {
            $page = null; // ⓘ ঠিকানার নিজের অংশ লাগে এমন পাতা — খোলার লিংক নেই
        }
    }
    $items = [\App\Core\Support\RowMenu::head((string) $row->route, '')];
    if ($page !== null) {
        $items[] = ['label' => __('crm::page.row.open_page'), 'icon' => 'eye', 'url' => $page, 'peek' => false];
    }
@endphp
<x-ui.row-actions :items="$items" :label="__('core.table.action_menu')" />
