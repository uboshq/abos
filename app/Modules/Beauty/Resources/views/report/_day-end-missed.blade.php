{{-- Beauty day-end: guests who did not come or cancelled - a list of people, no money (its own file, the money tables above end in sums) --}}
@php
    $missedColumns = [
        ['key' => 'time', 'label' => __('beauty::dayend.time'), 'width' => '5rem'],
        ['key' => 'customer', 'label' => __('beauty::dayend.customer'), 'width' => '12rem'],
        ['key' => 'phone', 'label' => __('beauty::dayend.phone'), 'width' => '9rem'],
        ['key' => 'state', 'label' => __('beauty::dayend.state'), 'width' => '8rem',
         'render' => fn ($r) => view('beauty::shop-floor._badge', ['tone' => $r['state'] === 'no_show' ? 'danger' : 'draft', 'text' => __('beauty::dayend.states.'.$r['state'])])],
    ];
@endphp
<x-ui.table :empty="__('beauty::dayend.none')" :rows="$missed" :compact="\App\Core\Support\Ui::compact()" :columns="$missedColumns"
            :row-menu="fn ($r) => view('beauty::partials.row-menu', ['items' => \App\Modules\Beauty\Support\BeautyRowMenu::dayEndMissed($r)])" />
