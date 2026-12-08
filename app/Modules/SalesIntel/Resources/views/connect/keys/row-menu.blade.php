{{-- API চাবির "অ্যাকশন ▾" — পর্দা ১৯; চাবি বদলায় না (লেখা জানা নেই), কেবল বাতিল; বাতিলের পরে মেনু ফাঁকা --}}
<x-ui.row-actions :label="__('core.table.action_menu')" :items="$key->revoked_at ? [
    ['label' => __('sales_intel::connect.revoked'), 'icon' => 'lock', 'off' => __('sales_intel::connect.revoked_on', ['at' => $key->revoked_at->format('d-m-Y H:i')])],
] : array_values(array_filter([
    $key->consent === 'pending' ? ['label' => __('sales_intel::connect.new_consent_link'), 'icon' => 'link', 'method' => 'post',
     'url' => route('sales_intel.connect.keys.consent_link', $key->id)] : null,
    $key->sheet_url !== null && $key->consentAllows() ? ['label' => __('sales_intel::connect.sheet.sync_now'), 'icon' => 'download', 'method' => 'post',
     'url' => route('sales_intel.connect.keys.sheet_sync', $key->id)] : null,
    ['label' => __('sales_intel::connect.revoke'), 'icon' => 'x', 'tone' => 'danger', 'method' => 'post',
     'url' => route('sales_intel.connect.keys.revoke', $key->id), 'confirm' => __('sales_intel::connect.revoke_confirm', ['name' => $key->name])],
]))" />
