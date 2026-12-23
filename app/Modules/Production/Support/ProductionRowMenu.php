<?php

declare(strict_types=1);

namespace App\Modules\Production\Support;

use App\Core\Support\DateFormat;
use App\Core\Support\Money;
use App\Core\Support\RowMenu;
use App\Modules\Inventory\Models\QualityInspection;
use App\Modules\Production\Models\Bom;
use App\Modules\Production\Models\ProductionJobWork;
use App\Modules\Production\Models\ProductionOrder;
use App\Modules\Production\Models\QcSpec;
use App\Modules\Production\Models\WorkCenter;
use App\Modules\Production\Models\WorkCenterClosure;
use App\Modules\Production\Services\ProductionOrders;

/**
 * ⭐ উৎপাদনের তালিকার "⋮" মেনু — দেখা ভাগ, তারপর কাজ; যে কাজ এখন হয় না সেটা ধূসর, কারণসহ (মালিক, ১৯ ডিসেম্বর ২০২৬: প্রতিটা তালিকায়)।
 */
final class ProductionRowMenu
{
    /** @return list<array<string, mixed>> এক আদেশ — দেখা, ছাপা, ছাড়া, বাতিল (কাঁচামাল আর গ্রহণে সংখ্যা লাগে, তাই আদেশের পাতায়) */
    public static function order(ProductionOrder $o): array
    {
        $url = route('production.order.show', $o);
        $items = [RowMenu::head((string) $o->document_no, __('production::field.status_'.$o->status)), ...RowMenu::look($url, (string) $o->document_no, 'production')];

        $items[] = RowMenu::group('paper');
        $items[] = ['label' => __('production::action.print'), 'icon' => 'printer', 'url' => route('production.order.print', $o), 'peek' => false, 'blank' => true,
            'off' => $o->status === ProductionOrder::CANCELLED ? __('production::message.why_state') : null];

        $items[] = RowMenu::group('work');
        $key = self::key('production.order.manage');
        $items[] = self::post(__('production::action.release'), 'play', route('production.order.release', $o),
            $o->status !== ProductionOrder::PLANNED ? __('production::message.why_state')
                : (app(ProductionOrders::class)->releaseWaiting($o) ? __('production::message.release_waiting_badge') : $key));
        $items[] = ['label' => __('production::action.issue'), 'icon' => 'arrow_up', 'url' => $url.'#issue', 'peek' => false,
            'off' => in_array($o->status, [ProductionOrder::RELEASED, ProductionOrder::IN_PROGRESS], true) ? $key : __('production::message.why_state')];
        $items[] = ['label' => __('production::action.receive'), 'icon' => 'arrow_down', 'url' => $url.'#receive', 'peek' => false,
            'off' => $o->status === ProductionOrder::IN_PROGRESS ? $key : __('production::message.why_state')];
        $items[] = self::post(__('production::action.close'), 'check', route('production.order.close', $o),
            in_array($o->status, [ProductionOrder::IN_PROGRESS, ProductionOrder::DONE], true) ? $key : __('production::message.why_state'), __('production::message.sure_close'));
        $items[] = self::post(__('production::action.cancel'), 'x', route('production.order.cancel', $o),
            in_array($o->status, [ProductionOrder::PLANNED, ProductionOrder::RELEASED], true) ? $key : __('production::message.why_state'), __('production::message.sure_cancel'), 'danger');

        return $items;
    }

    /** @return list<array<string, mixed>> এক BOM — দেখা, সম্পাদনা (আদেশে না চললে), নতুন সংস্করণ, চালু/বন্ধ, এই BOM-এ নতুন আদেশ */
    public static function bom(Bom $b, bool $used = false): array
    {
        $url = route('production.bom.show', $b);
        $items = [RowMenu::head($b->code.' v'.$b->version, $b->is_active ? __('production::field.active') : __('production::field.inactive')),
            ...RowMenu::look($url, (string) $b->code, 'production')];

        $items[] = RowMenu::group('work');
        $key = self::key('production.bom.manage');
        $items[] = ['label' => __('core.row_menu.edit'), 'icon' => 'edit', 'url' => route('production.bom.edit', $b), 'peek' => false,
            'off' => $used ? __('production::message.bom_in_use') : $key];
        $items[] = self::post(__('production::action.new_version'), 'refresh', route('production.bom.version', $b), $key, __('production::message.sure_version'));
        $items[] = self::post($b->is_active ? __('production::action.turn_off') : __('production::action.turn_on'), $b->is_active ? 'pause' : 'play',
            route('production.bom.toggle', $b), $key, null, $b->is_active ? 'danger' : null);
        $items[] = ['label' => __('production::action.new_order'), 'icon' => 'plus', 'url' => route('production.order.create', ['bom' => $b->id]), 'peek' => false,
            'off' => ! $b->is_active ? __('production::message.why_state') : self::key('production.order.manage')];

        return $items;
    }

    /**
     * MRP-র এক সারি — পণ্যের পাতা, আর বানানোর সারিতে BOM আর "এই BOM-এ নতুন আদেশ"।
     *
     * @param  array<string, mixed>  $r
     * @return list<array<string, mixed>>
     */
    public static function planRow(array $r): array
    {
        $product = $r['product'];
        $items = [RowMenu::head((string) $product->name(), Money::quantity((string) $r['net'], 3)), RowMenu::group('look')];
        $items[] = ['label' => __('production::field.product_page'), 'icon' => 'eye', 'url' => route(...$product->drillRoute()), 'peek' => false];

        if (isset($r['bom'])) {
            $items[] = ['label' => __('production::field.bom').' '.$r['bom']->code.' v'.$r['bom']->version, 'icon' => 'book', 'url' => route('production.bom.show', $r['bom']), 'peek' => false];
            $items[] = RowMenu::group('work');
            $items[] = ['label' => __('production::action.new_order'), 'icon' => 'plus', 'url' => route('production.order.create', ['bom' => $r['bom']->id]), 'peek' => false,
                'off' => self::key('production.order.manage')];
        }

        return $items;
    }

    /** @return list<array<string, mixed>> এক কাজের জায়গা — সম্পাদনা, চালু/বন্ধ, ইতিহাস (ধাপ ৪) */
    public static function workCenter(WorkCenter $c): array
    {
        $items = [RowMenu::head($c->code.' · '.$c->name(), $c->is_active ? __('production::field.active') : __('production::field.inactive')),
            ...RowMenu::look(null, (string) $c->code, 'production')];
        $items[] = RowMenu::group('work');
        $key = self::key('production.bom.manage');
        $items[] = ['label' => __('core.row_menu.edit'), 'icon' => 'edit', 'url' => route('production.workcenter.edit', $c), 'peek' => false, 'off' => $key];
        $items[] = self::post($c->is_active ? __('production::action.turn_off') : __('production::action.turn_on'), $c->is_active ? 'pause' : 'play',
            route('production.workcenter.toggle', $c), $key, null, $c->is_active ? 'danger' : null);

        return $items;
    }

    /** @return list<array<string, mixed>> মাপকাঠির ছক — সারি বদলানো, চালু/বন্ধ */
    public static function qcSpec(QcSpec $s): array
    {
        $items = [RowMenu::head($s->code.' · '.$s->name, $s->is_active ? __('production::field.active') : __('production::field.inactive')),
            ...RowMenu::look(null, (string) $s->code, 'production')];
        $items[] = RowMenu::group('work');
        $key = self::key('production.bom.manage');
        $items[] = ['label' => __('core.row_menu.edit'), 'icon' => 'edit', 'url' => route('production.qcspec.edit', $s), 'peek' => false, 'off' => $key];
        $items[] = self::post($s->is_active ? __('production::action.turn_off') : __('production::action.turn_on'), $s->is_active ? 'pause' : 'play',
            route('production.qcspec.toggle', $s), $key, null, $s->is_active ? 'danger' : null);

        return $items;
    }

    /** তৈরি মালের পরিদর্শন — রায় মজুদের মান-পরীক্ষার পাতায়, আদেশ উৎপাদনে */
    public static function inspection(QualityInspection $q, ?ProductionOrder $order): array
    {
        $qcView = self::key('inventory.qc.view');
        $items = [RowMenu::head((string) $q->document_no, __('inventory::status.qc_'.$q->status)), RowMenu::group('look')];
        $items[] = ['label' => __('production::action.open_inspection'), 'icon' => 'eye', 'url' => route('inventory.qc.show', $q), 'peek' => false, 'off' => $qcView];
        if ($order !== null) {
            $items[] = ['label' => __('production::doc.order').' '.$order->document_no, 'icon' => 'list', 'url' => route('production.order.show', $order), 'peek' => false];
        }
        $items[] = RowMenu::group('work');
        $items[] = ['label' => __('production::action.decide'), 'icon' => 'check', 'url' => route('inventory.qc.show', $q), 'peek' => false,
            'off' => $q->isPending() ? self::key('inventory.qc.decide') : __('production::message.why_state')];

        return $items;
    }

    /** বাইরে কাজ — মাল কোন কারিগরের কাছে; ফেরত লেখা আদেশের পাতায় */
    public static function jobWork(ProductionJobWork $j): array
    {
        $order = $j->order;
        $url = $order === null ? null : route('production.order.show', $order);
        $items = [RowMenu::head((string) $order?->document_no, $j->isOut() ? __('production::field.job_out') : __('production::field.job_back')),
            RowMenu::group('look')];
        if ($url !== null) {
            $items[] = ['label' => __('production::doc.order').' '.$order->document_no, 'icon' => 'list', 'url' => $url, 'peek' => false];
        }
        $items[] = RowMenu::group('work');
        $items[] = ['label' => __('production::action.job_back'), 'icon' => 'check', 'url' => ($url ?? '#').'#job', 'peek' => false,
            'off' => $j->isOut() ? self::key('production.order.manage') : __('production::message.job_already_back')];

        return $items;
    }

    /** @return array<string, mixed> POST-এর কাজ */
    /**
     * ⭐ বন্ধের দিনের সারি (ধারণক্ষমতার ক্যালেন্ডার) — দেখার পাতা নেই; কাজ একটাই: আবার খোলা (মোছা), কাজের জায়গার চাবিতে।
     *
     * @return list<array<string, mixed>>
     */
    public static function closure(WorkCenterClosure $c): array
    {
        $where = $c->work_center_id === null ? __('production::field.cap_whole_factory') : (string) $c->workCenter?->code;
        $items = [RowMenu::head(DateFormat::format($c->closed_on), $where), RowMenu::group('work')];
        $items[] = array_filter(['label' => __('production::action.cap_reopen'), 'icon' => 'x', 'url' => route('production.capacity.reopen', $c),
            'method' => 'delete', 'off' => self::key('production.bom.manage'), 'confirm' => __('production::action.cap_reopen').'?', 'tone' => 'danger'], fn ($v) => $v !== null);

        return $items;
    }

    private static function post(string $label, string $icon, string $url, ?string $off, ?string $confirm = null, ?string $tone = null): array
    {
        return array_filter(['label' => $label, 'icon' => $icon, 'url' => $url, 'method' => 'post', 'off' => $off, 'confirm' => $confirm, 'tone' => $tone],
            fn ($v) => $v !== null);
    }

    private static function key(string $permission): ?string
    {
        return auth()->user()?->can($permission) ? null : __('core.row_menu.why_no_key');
    }
}
