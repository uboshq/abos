{{-- Beauty franchise: inspections of the franchisee's branches - scores, no money (its own file) --}}
@php
    $inspectionColumns = [
        ['key' => 'inspected_at', 'label' => __('beauty::franchise.insp.f.inspected_at'), 'width' => '8rem', 'render' => fn ($i) => $i->inspected_at->format('d/m/Y')],
        ['key' => 'branch', 'label' => __('beauty::franchise.insp.f.branch'), 'width' => '12rem', 'render' => fn ($i) => $i->branch?->name_bn ?: $i->branch?->name_en],
        ['key' => 'checklist', 'label' => __('beauty::franchise.insp.f.checklist'), 'width' => '12rem', 'render' => fn ($i) => $i->checklist?->name],
        ['key' => 'score', 'label' => __('beauty::franchise.insp.f.score'), 'numeric' => true, 'width' => '6rem',
         'render' => fn ($i) => view('beauty::shop-floor._badge', ['tone' => bccomp((string) $i->score, '80', 2) >= 0 ? 'success' : (bccomp((string) $i->score, '60', 2) >= 0 ? 'pending' : 'danger'), 'text' => (string) $i->score])],
    ];
@endphp
            <x-ui.table :empty="__('beauty::franchise.empty')" :rows="$inspections" :compact="\App\Core\Support\Ui::compact()" :columns="$inspectionColumns"
                        :row-menu="fn ($i) => view('beauty::partials.row-menu', ['items' => \App\Modules\Beauty\Support\BeautyRowMenu::inspection($i)])" />
