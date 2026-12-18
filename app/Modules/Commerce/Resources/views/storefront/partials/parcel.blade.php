{{--
    ⭐ গ্যাপ ৩১ — পার্সেল কোথায় ([[BuyerParcels]]): কুরিয়ার, পার্সেল নম্বর, অবস্থা, শেষ বদল।
    ⓘ $parcels = এই অর্ডারের পার্সেল; $compact = অ্যাকাউন্টের তালিকার ছোট রূপ।
--}}
@if (($parcels ?? collect())->isNotEmpty())
    @if ($compact ?? false)
        @foreach ($parcels as $p)
            <span class="block text-xs text-(--color-ink-muted)" data-parcel>
                {{ __('commerce::shipment.courier.'.$p->courier) }} · {{ __('commerce::shipment.status.'.$p->status->value) }}@if ($p->courier !== 'own' && filled($p->tracking_code ?: $p->consignment_id)) · {{ $p->tracking_code ?: $p->consignment_id }}@endif
            </span>
        @endforeach
    @else
        <div class="space-y-1 border-t border-(--color-border) pt-3" data-parcel>
            <h2 class="font-semibold">{{ __('commerce::shipment.buyer.title') }}</h2>
            @foreach ($parcels as $p)
                <dl class="grid grid-cols-3 gap-x-3 gap-y-1">
                    <dt class="text-(--color-ink-muted)">{{ __('commerce::shipment.buyer.courier') }}</dt>
                    <dd class="col-span-2">{{ __('commerce::shipment.courier.'.$p->courier) }}</dd>
                    @if ($p->courier !== 'own' && filled($p->tracking_code ?: $p->consignment_id))
                        <dt class="text-(--color-ink-muted)">{{ __('commerce::shipment.buyer.number') }}</dt>
                        <dd class="col-span-2 font-mono">{{ $p->tracking_code ?: $p->consignment_id }}</dd>
                    @endif
                    <dt class="text-(--color-ink-muted)">{{ __('commerce::shipment.buyer.state') }}</dt>
                    <dd class="col-span-2">{{ __('commerce::shipment.status.'.$p->status->value) }}
                        <span class="text-xs text-(--color-ink-muted)">· {{ __('commerce::shipment.buyer.since', ['when' => ($p->delivered_at ?? $p->updated_at)?->format('d M Y H:i')]) }}</span>
                    </dd>
                </dl>
            @endforeach
            <p class="text-xs text-(--color-ink-muted)">{{ __('commerce::shipment.buyer.hint') }}</p>
        </div>
    @endif
@endif
