{{-- ⭐ গ্যাপ ১৮ — তোলার তালিকা, ছাপার জন্য: পণ্য ধরে মোট বাকি পরিমাণ আর কয়টা অর্ডারে ([[PickListController::print()]]) --}}
<style @nonce>
    * { box-sizing: border-box; }
    body { font-family: hindsiliguri, sans-serif; color: #000; font-size: 10pt; }
    h1 { font-size: 14pt; margin: 0 0 1mm; }
    .meta { font-size: 9pt; margin-bottom: 3mm; }
    table { width: 100%; border-collapse: collapse; }
    th, td { padding: 1.2mm; border-bottom: 0.1mm solid #999; text-align: left; vertical-align: top; }
    td.n, th.n { text-align: right; width: 15%; }
    td.box { width: 8mm; }
</style>

<h1 data-page-title>{{ $title }}</h1>
<div class="meta">{{ __('commerce::pick_list.count', ['n' => $orders->count()]) }} · {{ $printedAt->format('d M Y H:i') }}</div>

<table>
    <thead>
        <tr>
            <th></th>
            <th>{{ __('commerce::pick_list.col.product') }}</th>
            <th class="n">{{ __('commerce::pick_list.col.qty') }}</th>
            <th class="n">{{ __('commerce::pick_list.col.orders') }}</th>
        </tr>
    </thead>
    <tbody>
        @foreach ($picks as $p)
            <tr>
                <td class="box">☐</td>
                <td>{{ $p['code'] }} · {{ $p['name'] }}</td>
                <td class="n">{{ rtrim(rtrim(\App\Core\Support\Money::round($p['qty'], 4), '0'), '.') }}</td>
                <td class="n">{{ $p['orders'] }}</td>
            </tr>
        @endforeach
    </tbody>
</table>
