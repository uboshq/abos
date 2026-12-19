{{-- Beauty franchise: the disclosure documents given and their cooling-off - dates, no money (its own file) --}}
@php
    $disclosureColumns = [
        ['key' => 'version', 'label' => __('beauty::franchise.f.version'), 'width' => '6rem'],
        ['key' => 'given_on', 'label' => __('beauty::franchise.f.given_on'), 'width' => '8rem', 'render' => fn ($d) => $d->given_on->format('d/m/Y')],
        ['key' => 'acknowledged_on', 'label' => __('beauty::franchise.f.acknowledged_on'), 'width' => '16rem', 'render' => fn ($d) => view('beauty::franchise._ack', ['d' => $d, 'agreement' => $agreement])],
        ['key' => 'cooling_ends', 'label' => __('beauty::franchise.f.cooling_ends'), 'width' => '8rem', 'render' => fn ($d) => $d->coolingEnds()->format('d/m/Y')],
    ];
@endphp
            <x-ui.table :empty="__('beauty::franchise.empty')" :rows="$agreement->disclosures" :compact="\App\Core\Support\Ui::compact()" :columns="$disclosureColumns"
                        :row-attributes="fn ($d) => ['data-disclosure' => $d->id]"
                        :row-menu="fn ($d) => view('beauty::partials.row-menu', ['items' => \App\Modules\Beauty\Support\BeautyRowMenu::disclosure($d)])" />
