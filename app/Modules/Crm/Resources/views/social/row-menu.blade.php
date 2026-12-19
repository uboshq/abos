{{-- ⭐ পোস্টের সারির ⋮ — মাধ্যমে খোলা, সইয়ে পাঠানো, আবার চেষ্টা, বাতিল; House-Rules তালিকা, CO ২০ ডিসেম্বর ২০২৬ --}}
@php
    $items = [\App\Core\Support\RowMenu::head((string) $p->drillDocumentNo(), __('crm::social.states.'.$p->status))];
    $out = $p->status === 'published' ? \App\Modules\Crm\Services\SocialPosts::url($p) : null;
    if ($out) {
        $items[] = ['label' => __('crm::social.open_on', ['network' => __('crm::social.networks.'.$p->network)]), 'icon' => 'eye', 'url' => $out, 'blank' => true, 'peek' => false];
    }
    if ($canManage && $p->status === 'draft') {
        $items[] = ['label' => __('crm::social.submit'), 'icon' => 'messaging', 'url' => route('crm.social.submit', $p->id), 'method' => 'POST'];
    }
    if ($canManage && $p->status === 'failed') {
        $items[] = ['label' => __('crm::social.retry'), 'icon' => 'settings', 'url' => route('crm.social.retry', $p->id), 'method' => 'POST'];
    }
    if ($canManage && in_array($p->status, ['draft', 'approved', 'failed'], true)) {
        $items[] = ['label' => __('crm::social.cancel'), 'icon' => 'close', 'url' => route('crm.social.cancel', $p->id), 'method' => 'POST', 'tone' => 'danger', 'confirm' => __('crm::social.cancel').'?'];
    }
@endphp
<x-ui.row-actions :items="$items" :label="__('core.table.action_menu')" />
