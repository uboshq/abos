{{-- ⭐ লক্ষ্য ও বাজেট — সংস্করণের ট্যাব: নম্বর · অবস্থা · কে কবে সিদ্ধান্ত দিলেন · মন্তব্য (টাকা নেই; বছরে কয়েকটা সারি) --}}
<x-ui.table :rows="$versions" :columns="$columns" :view-url="fn ($v) => route('sales_intel.targets.index', ['year' => $v->year, 'v' => $v->version])"
            :compact="\App\Core\Support\Ui::compact()" :empty="__('sales_intel::target.no_plan', ['year' => $year])" />
<x-ui.list-totals :rows="$versions->count()" />
