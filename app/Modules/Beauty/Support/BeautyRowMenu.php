<?php

namespace App\Modules\Beauty\Support;

use App\Core\Support\RowMenu;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;

/**
 * ⭐ বিউটির প্রতিটা তালিকার "অ্যাকশন ▾" (⋮) — মালিক, ১৯ ডিসেম্বর ২০২৬: "কোনো তালিকাতেই নাই"; ABOS-এর বাকি তালিকার মতো
 * ([[x-ui.row-actions]], গ্রাহকের তালিকার নমুনা)। তিন ভাগ — দেখা · কাগজ · কাজ; যা এখন করা যায় না তা ধূসর, কারণসহ।
 *
 * ⓘ ঘরের ভেতরে ছড়ানো বোতাম আর লিংক এখানে এসেছে। কেবল যে কাজে লেখার ঘর লাগে (টাকার অঙ্ক, কী করা হলো), সেটা সারিতেই থাকে,
 *   আর মেনু সেখানে নিয়ে যায়।
 */
final class BeautyRowMenu
{
    /** @return list<array<string, mixed>> একাডেমির ব্যাচ */
    public static function batch(object $b): array
    {
        $url = route('beauty.academy.batch', ['batch' => $b->public_id]);
        $items = [RowMenu::head((string) $b->name, __('beauty::academy.state.'.$b->state)), ...self::look($url, (string) $b->name)];
        $items[] = RowMenu::group('work');
        $items[] = self::post(__('beauty::academy.start'), 'play', route('beauty.academy.start', ['batch' => $b->public_id]),
            $b->state === 'open' ? null : __('beauty::rowmenu.why_state'));
        $items[] = self::post(__('beauty::academy.close'), 'lock', route('beauty.academy.close', ['batch' => $b->public_id]),
            $b->state !== 'closed' ? null : __('beauty::rowmenu.why_state'), __('beauty::rowmenu.sure'));

        return $items;
    }

    /** @return list<array<string, mixed>> একাডেমির কোর্স — নতুন ব্যাচের ফর্ম কোর্স বাছা অবস্থায় খোলে */
    public static function course(object $c): array
    {
        $items = [RowMenu::head((string) $c->name, (string) $c->code), ...self::look(null, (string) $c->name)];
        $items[] = RowMenu::group('work');
        $items[] = ['label' => __('beauty::academy.new_batch'), 'icon' => 'plus', 'url' => route('beauty.academy.index', ['course' => $c->id]).'#new-batch', 'peek' => false,
            'off' => $c->active ? null : __('beauty::rowmenu.why_state')];

        return $items;
    }

    /** @return list<array<string, mixed>> ব্যাচের এক ছাত্র */
    public static function enrolment(object $batch, object $e, string $due): array
    {
        $p = ['batch' => $batch->public_id, 'enrolment' => $e->public_id];
        $items = [RowMenu::head((string) ($e->student?->name ?? ''), __('beauty::academy.state.'.$e->state))];

        $items[] = RowMenu::group('paper');
        $items[] = ['label' => __('beauty::academy.certificate'), 'icon' => 'printer', 'url' => route('beauty.academy.certificate', $p), 'blank' => true,
            'off' => $e->certificate_no ? null : __('beauty::rowmenu.why_no_certificate')];

        $items[] = RowMenu::group('work');
        $items[] = ['label' => __('beauty::academy.pay'), 'icon' => 'cash', 'url' => '#pay-'.$e->public_id, 'peek' => false,
            'off' => $e->state !== 'dropped' && bccomp($due, '0', 4) > 0 ? null : __('beauty::rowmenu.why_no_due')];
        $items[] = self::post(__('beauty::academy.certify'), 'check', route('beauty.academy.certify', $p),
            $e->state === 'active' ? null : __('beauty::rowmenu.why_state'));
        $items[] = self::post(__('beauty::academy.drop'), 'x', route('beauty.academy.drop', $p),
            $e->state === 'active' ? null : __('beauty::rowmenu.why_state'), __('beauty::rowmenu.sure'), 'danger');
        $held = $e->state === 'dropped' && bccomp((string) ($e->held ?? '0'), '0', 4) > 0;
        $items[] = self::post(__('beauty::academy.forfeit'), 'wallet', route('beauty.academy.forfeit', $p),
            $held ? null : __('beauty::rowmenu.why_nothing_held'), __('beauty::rowmenu.sure'), null, ['key' => (string) Str::uuid()]);

        return $items;
    }

    /** @return list<array<string, mixed>> ব্যাকবারের মাল */
    public static function backbar(object $p): array
    {
        $items = [RowMenu::head((string) $p->name(), __($p->short ? 'beauty::backbar.short' : 'beauty::backbar.enough'))];
        $items[] = RowMenu::group('look');
        if (Route::has('inventory.product.show')) {
            $items[] = ['label' => __('core.row_menu.view'), 'icon' => 'eye', 'url' => route('inventory.product.show', $p->id), 'peek' => false, 'opens' => true];
        }
        $items[] = RowMenu::group('work');
        $items[] = ['label' => __('beauty::backbar.f.move'), 'icon' => 'swap', 'url' => '#move-'.$p->id, 'peek' => false,
            'off' => auth()->user()?->can('inventory.transfer.create') ? null : __('core.row_menu.why_no_key')];

        return $items;
    }

    /** @return list<array<string, mixed>> কমিশন — এক কর্মীর মাস */
    public static function commissionPerson(object $r, string $name, string $period): array
    {
        $url = route('beauty.commission.statement', ['professional' => $r->professional_id, 'period' => $period]);
        $items = [RowMenu::head($name, $period)];
        $items[] = RowMenu::group('look');
        $items[] = ['label' => __('beauty::rowmenu.statement'), 'icon' => 'eye', 'url' => $url, 'peek' => false, 'key' => 'Enter', 'opens' => true];
        $items[] = RowMenu::group('paper');
        $items[] = ['label' => __('core.row_menu.print'), 'icon' => 'printer', 'blank' => true,
            'url' => route('beauty.commission.statement', ['professional' => $r->professional_id, 'period' => $period, 'print' => 1])];

        return $items;
    }

    /** @return list<array<string, mixed>> কমিশনের হার — এক কর্মী; হার বদলানো সারির ঘরেই (লেখার ঘর লাগে) */
    public static function commissionRate(object $p): array
    {
        $items = [RowMenu::head((string) $p->display_name, __('beauty::commission.engagement.'.($p->engagement ?? 'staff'))), ...self::look(null, (string) $p->display_name)];
        $items[] = ['label' => __('beauty::rowmenu.statement'), 'icon' => 'receipt', 'url' => route('beauty.commission.statement', ['professional' => $p->id]), 'peek' => false];
        if (Route::has('beauty.professional.edit') && $p->public_id) {
            $items[] = ['label' => __('core.row_menu.edit'), 'icon' => 'edit', 'url' => route('beauty.professional.edit', ['professional' => $p->public_id]), 'peek' => false,
                'off' => auth()->user()?->can('beauty.professional.view') ? null : __('core.row_menu.why_no_key')];
        }

        return $items;
    }

    /** @return list<array<string, mixed>> কমিশনের এক লাইন */
    public static function commissionLine(object $l, object $professional, string $period): array
    {
        $items = [RowMenu::head((string) $l->source_ref, __('beauty::commission.state.'.$l->state))];
        $items[] = RowMenu::group('paper');
        $items[] = ['label' => __('core.row_menu.print'), 'icon' => 'printer', 'blank' => true,
            'url' => route('beauty.commission.statement', ['professional' => $professional->id, 'period' => $period, 'print' => 1])];
        foreach (['accrual_ref', 'payroll_ref'] as $ref) {
            if (filled($l->{$ref}) && Route::has('governance.audit.index') && auth()->user()?->can('governance.audit.view')) {
                $items[] = ['label' => __('beauty::rowmenu.'.$ref), 'icon' => 'clock', 'peek' => false,
                    'url' => route('governance.audit.index', ['q' => (string) $l->{$ref}])];
            }
        }

        return $items;
    }

    /** @return list<array<string, mixed>> ফ্র্যাঞ্চাইজ চুক্তি */
    public static function agreement(object $a): array
    {
        $items = [RowMenu::head((string) $a->document_no, __('beauty::franchise.state.'.$a->state)),
            ...self::look(route('beauty.franchise.show', ['agreement' => $a->id]), (string) $a->document_no)];
        $items[] = RowMenu::group('work');
        $items[] = ['label' => __('beauty::franchise.run'), 'icon' => 'scale', 'url' => route('beauty.franchise.show', ['agreement' => $a->id]).'#royalty-runs', 'peek' => false,
            'off' => auth()->user()?->can('beauty.franchise.royalty') ? null : __('core.row_menu.why_no_key')];

        return $items;
    }

    /** @return list<array<string, mixed>> রয়্যালটির এক মাস (চুক্তির পাতায়) */
    public static function royaltyRun(object $a, object $r): array
    {
        $p = ['agreement' => $a->id, 'run' => $r->id];
        $can = (bool) auth()->user()?->can('beauty.franchise.royalty');
        $items = [RowMenu::head((string) $r->period, __('beauty::franchise.run_state.'.$r->state))];
        $items[] = RowMenu::group('paper');
        $items[] = ['label' => __('beauty::franchise.rs.print'), 'icon' => 'printer', 'url' => route('beauty.franchise.royalty.statement', $p), 'blank' => true];
        $items[] = RowMenu::group('work');
        $items[] = self::post(__('beauty::franchise.approve'), 'check', route('beauty.franchise.approve', $p),
            ! $can ? __('core.row_menu.why_no_key') : ($r->state === 'draft' ? null : __('beauty::rowmenu.why_state')));
        $items[] = self::post(__('beauty::franchise.rs.invoice'), 'receipt', route('beauty.franchise.invoice', $p),
            ! $can ? __('core.row_menu.why_no_key') : ($r->state === 'approved' ? null : __('beauty::rowmenu.why_state')));

        return $items;
    }

    /** @return list<array<string, mixed>> চুক্তির প্রকাশপত্র (FDD) */
    public static function disclosure(object $d): array
    {
        $items = [RowMenu::head((string) $d->version, $d->acknowledged_on ? __('beauty::rowmenu.acknowledged') : __('beauty::rowmenu.waiting'))];
        $items[] = RowMenu::group('work');
        $items[] = ['label' => __('beauty::franchise.acknowledge'), 'icon' => 'check', 'url' => '#ack-'.$d->id, 'peek' => false,
            'off' => $d->acknowledged_on ? __('beauty::rowmenu.why_state')
                : (auth()->user()?->can('beauty.franchise.manage') ? null : __('core.row_menu.why_no_key'))];

        return $items;
    }

    /** @return list<array<string, mixed>> মান-পরিদর্শন */
    public static function inspection(object $i): array
    {
        $url = route('beauty.franchise.inspection', ['inspection' => $i->id]);
        $items = [RowMenu::head(($i->inspected_at?->format('d/m/Y') ?? '').' · '.($i->checklist?->name ?? ''), (string) $i->score)];
        $items[] = RowMenu::group('look');
        $items[] = ['label' => __('core.row_menu.view'), 'icon' => 'eye', 'url' => $url, 'peek' => false, 'key' => 'Enter', 'opens' => true];
        $items[] = ['label' => __('core.row_menu.preview'), 'icon' => 'search', 'url' => $url];
        $items[] = RowMenu::group('paper');
        $items[] = ['label' => __('core.row_menu.print'), 'icon' => 'printer', 'url' => $url.'?print=1', 'blank' => true];

        return $items;
    }

    /** @return list<array<string, mixed>> পরিদর্শনের চেকলিস্ট */
    public static function inspectionChecklist(object $c): array
    {
        $can = (bool) auth()->user()?->can('beauty.inspection.manage');
        $items = [RowMenu::head((string) $c->name, __($c->active ? 'customer::filter.active' : 'customer::filter.inactive')), ...self::look(null, (string) $c->name)];
        $items[] = RowMenu::group('work');
        $items[] = ['label' => __('beauty::franchise.insp.start'), 'icon' => 'plus', 'peek' => false,
            'url' => route('beauty.franchise.inspections.create', ['checklist' => $c->id]),
            'off' => ! $can ? __('core.row_menu.why_no_key') : ($c->active ? null : __('beauty::rowmenu.why_off'))];
        $items[] = self::post(__($c->active ? 'beauty::franchise.insp.switch_off' : 'beauty::franchise.insp.switch_on'), $c->active ? 'pause' : 'play',
            route('beauty.franchise.checklists.toggle', ['checklist' => $c->id]), $can ? null : __('core.row_menu.why_no_key'));

        return $items;
    }

    /** @return list<array<string, mixed>> ক্রস-রিডেম্পশন */
    public static function redemption(object $r): array
    {
        $items = [RowMenu::head((string) ($r->reference ?: $r->redeemed_at?->format('d/m/Y')), $r->statement_no ? __('beauty::franchise.xr.settled') : __('beauty::franchise.xr.open'))];
        $items[] = RowMenu::group('paper');
        $items[] = ['label' => __('beauty::rowmenu.statement'), 'icon' => 'printer', 'blank' => true,
            'url' => $r->statement_no ? route('beauty.franchise.redemptions.statement', ['statement' => $r->statement_no]) : '#',
            'off' => $r->statement_no ? null : __('beauty::rowmenu.why_not_settled')];

        return $items;
    }

    /** @return list<array<string, mixed>> রোস্টার বনাম হাজিরা — এক শিফট */
    public static function rotaShift(object $r): array
    {
        $date = (string) $r->date;
        $items = [RowMenu::head(trim(($r->name ?? '').' · '.\Carbon\CarbonImmutable::parse($date)->format('d/m/Y')), __('beauty::rota.att.outcomes.'.$r->outcome))];
        $items[] = RowMenu::group('look');
        $items[] = ['label' => __('beauty::rowmenu.rota_week'), 'icon' => 'calendar', 'peek' => false,
            'url' => route('beauty.rota.index', array_filter(['week' => \Carbon\CarbonImmutable::parse($date)->startOfWeek()->toDateString(),
                'professional_id' => $r->professional_id ?? null, 'date' => $date]))];
        $items[] = RowMenu::group('work');
        $items[] = ['label' => __('core.row_menu.edit'), 'icon' => 'edit', 'peek' => false,
            'url' => route('beauty.rota.index', array_filter(['week' => \Carbon\CarbonImmutable::parse($date)->startOfWeek()->toDateString(),
                'professional_id' => $r->professional_id ?? null, 'date' => $date])).'#rota-form',
            'off' => auth()->user()?->can('beauty.rota.manage') ? null : __('core.row_menu.why_no_key')];

        return $items;
    }

    /** @return list<array<string, mixed>> আজকের চেকলিস্টের ইতিহাসের এক দিন */
    public static function shopCheck(object $r): array
    {
        $items = [RowMenu::head(trim(\Carbon\CarbonImmutable::parse((string) $r->day)->format('d/m/Y').' · '.($r->checklist?->name ?? '')),
            (string) ((int) $r->done_count).'/'.((int) $r->item_count))];
        $items[] = RowMenu::group('look');
        $items[] = ['label' => __('beauty::rowmenu.today_checks'), 'icon' => 'eye', 'peek' => false,
            'url' => route('beauty.shop_check.today', ['branch' => $r->branch_id]).'#check-'.($r->checklist?->public_id ?? '')];
        if (auth()->user()?->can('beauty.checklist.manage')) {
            $items[] = ['label' => __('beauty::rowmenu.checklist'), 'icon' => 'list', 'url' => route('beauty.shop_check.lists'), 'peek' => false];
        }

        return $items;
    }

    /** @return list<array<string, mixed>> চেকলিস্টের ছাঁচ */
    public static function shopChecklist(object $c): array
    {
        $items = [RowMenu::head((string) $c->name, __($c->active ? 'customer::filter.active' : 'customer::filter.inactive')), ...self::look(null, (string) $c->name)];
        $items[] = RowMenu::group('work');
        $items[] = self::post(__($c->active ? 'beauty::shopfloor.turn_off' : 'beauty::shopfloor.turn_on'), $c->active ? 'pause' : 'play',
            route('beauty.shop_check.lists.toggle', ['checklist' => $c->public_id]),
            auth()->user()?->can('beauty.checklist.manage') ? null : __('core.row_menu.why_no_key'));

        return $items;
    }

    /** @return list<array<string, mixed>> ঘটনা */
    public static function incident(object $r): array
    {
        $items = [RowMenu::head(\Illuminate\Support\Str::limit((string) $r->summary, 40), __('beauty::shopfloor.states.'.$r->state))];
        if ($r->customer_id && Route::has('customer.show')) {
            $items[] = RowMenu::group('look');
            $items[] = ['label' => __('beauty::rowmenu.customer'), 'icon' => 'person', 'url' => route('customer.show', $r->customer_id), 'peek' => false];
        }
        $items[] = RowMenu::group('work');
        $items[] = ['label' => __('beauty::shopfloor.close'), 'icon' => 'check', 'url' => '#close-'.$r->public_id, 'peek' => false,
            'off' => $r->state !== 'open' ? __('beauty::rowmenu.why_state')
                : (auth()->user()?->can('beauty.incident.close') ? null : __('core.row_menu.why_no_key'))];

        return $items;
    }

    /** @return list<array<string, mixed>> তোয়ালের এক রকম (মজুত) */
    public static function linenItem(object $i, bool $low): array
    {
        $items = [RowMenu::head((string) $i->name, __($low ? 'beauty::linen.low' : 'beauty::linen.ok')), ...self::look(null, (string) $i->name)];
        $items[] = RowMenu::group('work');
        $items[] = ['label' => __('beauty::linen.new_move'), 'icon' => 'refresh', 'url' => '?item='.$i->id.'#linen-move', 'peek' => false,
            'off' => auth()->user()?->can('beauty.linen.move') ? null : __('core.row_menu.why_no_key')];
        $items[] = ['label' => __('core.row_menu.edit'), 'icon' => 'edit', 'url' => '#linen-item-'.$i->public_id, 'peek' => false,
            'off' => auth()->user()?->can('beauty.linen.manage') ? null : __('core.row_menu.why_no_key')];

        return $items;
    }

    /** @return list<array<string, mixed>> তোয়ালের এক চলাচল */
    public static function linenMove(object $m): array
    {
        $items = [RowMenu::head(trim(($m->item?->name ?? '').' · '.$m->qty), __('beauty::linen.kinds.'.$m->kind))];
        $items[] = RowMenu::group('work');
        $items[] = ['label' => __('beauty::rowmenu.again'), 'icon' => 'refresh', 'url' => '?item='.$m->item_id.'&kind='.$m->kind.'#linen-move', 'peek' => false,
            'off' => auth()->user()?->can('beauty.linen.move') ? null : __('core.row_menu.why_no_key')];

        return $items;
    }

    /** @return list<array<string, mixed>> দিন-শেষ: এক খরচের ভাউচার */
    public static function dayEndExpense(array $r): array
    {
        $items = [RowMenu::head((string) $r['no'], '')];
        if (Route::has('accounts.voucher.show')) {
            $url = route('accounts.voucher.show', ['voucher' => $r['id']]);
            $items[] = RowMenu::group('look');
            $items[] = ['label' => __('core.row_menu.view'), 'icon' => 'eye', 'url' => $url, 'peek' => false, 'opens' => true];
            $items[] = ['label' => __('core.row_menu.preview'), 'icon' => 'search', 'url' => $url];
        }

        return $items;
    }

    /** @return list<array<string, mixed>> দিন-শেষ: এক কর্মীর কমিশনের দায় */
    public static function dayEndCommission(array $r, string $period): array
    {
        $items = [RowMenu::head((string) $r['professional'], '')];
        if (($r['professional_id'] ?? null) && auth()->user()?->can('beauty.commission.view')) {
            $items[] = RowMenu::group('look');
            $items[] = ['label' => __('beauty::rowmenu.statement'), 'icon' => 'eye', 'peek' => false, 'opens' => true,
                'url' => route('beauty.commission.statement', ['professional' => $r['professional_id'], 'period' => $period])];
        }

        return $items;
    }

    /** @return list<array<string, mixed>> দিন-শেষ: আসেননি / বাতিল বুকিং */
    public static function dayEndMissed(array $r): array
    {
        $items = [RowMenu::head(trim($r['time'].' · '.$r['customer']), __('beauty::dayend.states.'.$r['state']))];
        $items[] = RowMenu::group('look');
        if (($r['appointment'] ?? null) !== null) {
            $items[] = ['label' => __('core.row_menu.view'), 'icon' => 'eye', 'url' => route('beauty.journey.show', ['appointment' => $r['appointment']]), 'peek' => false, 'opens' => true];
        }
        if (($r['customer_id'] ?? null) && Route::has('customer.show')) {
            $items[] = ['label' => __('beauty::rowmenu.customer'), 'icon' => 'person', 'url' => route('customer.show', $r['customer_id']), 'peek' => false];
        }

        return $items;
    }

    /** @return list<array<string, mixed>> গ্রুপের পাতা — এক কোম্পানি (যোগফলের সারি); দেখা = সেই কোম্পানির নামের অডিট ইতিহাস */
    public static function groupCompany(array $c): array
    {
        return [RowMenu::head((string) $c['name'], __('beauty::group.bills').': '.$c['bills']), ...self::look(null, (string) $c['name'])];
    }

    /** @return list<array<string, mixed>> দিন-শেষ — এক নগদ ড্রয়ার; টিলের পাতায় জের আর হস্তান্তর */
    public static function dayEndTill(array $r): array
    {
        $items = [RowMenu::head((string) $r['till'], '')];
        $items[] = RowMenu::group('look');
        $has = Route::has('accounts.till.show') && ($r['key'] ?? '') !== '';
        $items[] = ['label' => __('core.row_menu.view'), 'icon' => 'eye', 'url' => $has ? route('accounts.till.show', $r['key']) : '#', 'peek' => false, 'opens' => true,
            'off' => $has && auth()->user()?->can('accounts.view') ? null : __('core.row_menu.why_no_key')];

        return $items;
    }

    /** @return list<array<string, mixed>> দিন-শেষ — এক ধরনের আগাম বিক্রি (প্যাকেজ, সদস্যপদ…) */
    public static function dayEndPrepaid(array $r): array
    {
        $items = [RowMenu::head(__('beauty::dayend.kinds.'.$r['kind']), (string) $r['n'])];
        $items[] = RowMenu::group('look');
        $plans = in_array($r['kind'], ['package', 'membership'], true) && Route::has('beauty.prepaid.plans');
        $items[] = ['label' => __('beauty::rowmenu.plans'), 'icon' => 'list', 'url' => $plans ? route('beauty.prepaid.plans') : '#', 'peek' => false,
            'off' => ! $plans ? __('beauty::rowmenu.why_off') : (auth()->user()?->can('beauty.price.manage') ? null : __('core.row_menu.why_no_key'))];

        return $items;
    }

    /** @return list<array<string, mixed>> রিপোর্ট, কর্মী ধরে — সেই মাসের কমিশনের বিবরণী */
    public static function reportStaff(array $r, string $period): array
    {
        $items = [RowMenu::head((string) $r['name'], $period), ...self::look(null, (string) $r['name'])];
        $known = (int) $r['id'] > 0;
        $items[] = ['label' => __('beauty::rowmenu.statement'), 'icon' => 'receipt', 'peek' => false,
            'url' => $known ? route('beauty.commission.statement', ['professional' => $r['id'], 'period' => $period]) : '#',
            'off' => $known ? null : __('beauty::rowmenu.why_off')];

        return $items;
    }

    /** @return list<array<string, mixed>> রিপোর্ট, সেবা ধরে — সেবার পাতা */
    public static function reportService(array $r): array
    {
        $items = [RowMenu::head((string) $r['name'], (string) $r['done']), ...self::look(null, (string) $r['name'])];
        $has = ($r['key'] ?? null) !== null && Route::has('beauty.service.edit');
        $items[] = ['label' => __('core.row_menu.edit'), 'icon' => 'edit', 'peek' => false, 'url' => $has ? route('beauty.service.edit', ['service' => $r['key']]) : '#',
            'off' => ! $has ? __('beauty::rowmenu.why_off') : (auth()->user()?->can('beauty.service.view') ? null : __('core.row_menu.why_no_key'))];

        return $items;
    }

    /** @return list<array<string, mixed>> রিপোর্ট, আগাম বিক্রির ধরন — প্যাকেজ/সদস্যপদের ছক */
    public static function reportPrepaid(array $r): array
    {
        return self::dayEndPrepaid(['kind' => $r['kind'], 'n' => $r['holdings']]);
    }

    /** @return list<array<string, mixed>> রিপোর্ট, শাখার দায় — সেই শাখার দিন-শেষ আর মেয়াদের তালিকা */
    public static function reportLiability(array $r, string $day): array
    {
        $items = [RowMenu::head((string) $r['branch'], $day)];
        $items[] = RowMenu::group('look');
        $items[] = ['label' => __('beauty::dayend.title'), 'icon' => 'calendar', 'peek' => false,
            'url' => route('beauty.report.day_end', ['branch' => $r['branch_id'], 'day' => $day]),
            'off' => auth()->user()?->can('beauty.report.day_end') ? null : __('core.row_menu.why_no_key')];
        $items[] = ['label' => __('beauty::report.tab.expiry'), 'icon' => 'clock', 'peek' => false,
            'url' => route('beauty.report.index', ['tab' => 'expiry', 'branch' => $r['branch_id'], 'to' => $day])];

        return $items;
    }

    /** @return list<array<string, mixed>> রিপোর্ট — এক অতিথির সারি (মেয়াদ, জীবনভর মূল্য): অতিথি খুলুন, আবার বিক্রি */
    public static function reportGuest(array $r, string $sub = ''): array
    {
        $key = $r['customer_key'] ?? null;
        $items = [RowMenu::head((string) $r['customer'], $sub)];
        $items[] = RowMenu::group('look');
        $items[] = ['label' => __('beauty::rowmenu.customer'), 'icon' => 'person', 'peek' => false, 'opens' => true,
            'url' => $key !== null ? route('beauty.customer.show', $key) : '#', 'off' => $key !== null ? null : __('beauty::rowmenu.why_off')];
        $items[] = RowMenu::group('work');
        $sell = $key !== null && Route::has('beauty.prepaid.sell');
        $items[] = ['label' => __('beauty::rowmenu.sell_prepaid'), 'icon' => 'wallet', 'peek' => false,
            'url' => $sell ? route('beauty.prepaid.sell', $key) : '#', 'off' => $sell ? null : __('beauty::rowmenu.why_off')];

        return $items;
    }

    /** @return list<array<string, mixed>> রিপোর্ট, তাগিদের ধরন — যাঁরা আসছেন না তাঁদের তালিকা */
    public static function reportNudge(array $r): array
    {
        $items = [RowMenu::head(__('beauty::retention.kind.'.$r['kind']), (string) $r['sent'])];
        $items[] = RowMenu::group('look');
        $has = Route::has('beauty.lapsed.index');
        $items[] = ['label' => __('beauty::rowmenu.lapsed'), 'icon' => 'list', 'peek' => false, 'url' => $has ? route('beauty.lapsed.index') : '#',
            'off' => ! $has ? __('beauty::rowmenu.why_off') : (auth()->user()?->can('beauty.retention.manage') ? null : __('core.row_menu.why_no_key'))];

        return $items;
    }

    /** @return list<array<string, mixed>> চুক্তির পাতার মাথার "⋯" — তালিকা, শেষ মাসের রয়্যালটির বিবরণী (ছাপা), রিডেম্পশন, পরিদর্শন, ইতিহাস */
    public static function agreementMore(object $a, ?object $lastRun): array
    {
        $items = [['label' => __('beauty::franchise.title'), 'icon' => 'list', 'url' => route('beauty.franchise.index'), 'peek' => false]];
        $items[] = ['label' => __('beauty::franchise.rs.print'), 'icon' => 'printer', 'blank' => true,
            'url' => $lastRun ? route('beauty.franchise.royalty.statement', ['agreement' => $a->id, 'run' => $lastRun->id]) : '#',
            'off' => $lastRun ? null : __('beauty::rowmenu.why_off')];
        $items[] = ['label' => __('beauty::franchise.xr.title'), 'icon' => 'swap', 'url' => route('beauty.franchise.redemptions'), 'peek' => false];
        $items[] = ['label' => __('beauty::franchise.insp.title'), 'icon' => 'check', 'url' => route('beauty.franchise.inspections'), 'peek' => false];

        return [...$items, ...self::look(null, (string) $a->document_no)];
    }

    /**
     * রিপোর্ট সেন্টারের এক সারি — সারির নিজের "চাপলে উৎস" ঠিকানাগুলো ([[ReportColumn::drillHref()]]), সাথে শাখার দিন-শেষ
     *
     * @param  array<string, mixed>  $row  @param  iterable<\App\Core\Engines\Report\ReportColumn>  $columns  @param  array<string, mixed>  $filters
     * @return list<array<string, mixed>>
     */
    public static function reportCenterRow(array $row, iterable $columns, array $filters): array
    {
        $first = null;
        $items = [];
        $seen = [];
        foreach ($columns as $column) {
            $first ??= (string) ($row[$column->key] ?? '');
            $href = $column->hasDrill() ? $column->drillHref($row, $filters) : null;
            if ($href !== null && ! isset($seen[$href])) {
                $seen[$href] = true;
                $items[] = ['label' => __($column->label), 'icon' => 'eye', 'url' => $href, 'peek' => false];
            }
        }
        $head = [RowMenu::head($first ?? '', '')];
        if (isset($row['branch_id']) && (int) $row['branch_id'] > 0 && Route::has('beauty.report.day_end')) {
            $items[] = ['label' => __('beauty::dayend.title'), 'icon' => 'calendar', 'peek' => false,
                'url' => route('beauty.report.day_end', ['branch' => (int) $row['branch_id']]),
                'off' => auth()->user()?->can('beauty.report.day_end') ? null : __('core.row_menu.why_no_key')];
        }
        if ($items === []) {
            $items[] = ['label' => __('core.row_menu.view'), 'icon' => 'eye', 'url' => '#', 'off' => __('beauty::rowmenu.why_off')];
        }

        return [...$head, RowMenu::group('look'), ...$items];
    }

    /**
     * ক্যালেন্ডারের বুকিং কার্ড — পরের ধাপগুলো (বাতিল/না-আসায় নিশ্চিত করা), আর "কারণসহ" পাশের ড্রয়ারে (ডেমো অডিট, CO ২০ ডিসেম্বর ২০২৬:
     * কার্ডের ভেতরে ফর্ম বসে কার্ড কেটে যেত)
     *
     * @param  array<string, mixed>  $card
     * @return list<array<string, mixed>>
     */
    public static function calendarCard(array $card, bool $canMove, bool $canCancel): array
    {
        $items = [RowMenu::head((string) $card['customer'], (string) $card['time'])];
        if (Route::has('beauty.journey.show')) {
            $items[] = RowMenu::group('look');
            $items[] = ['label' => __('core.row_menu.view'), 'icon' => 'eye', 'url' => route('beauty.journey.show', ['appointment' => $card['id']]), 'peek' => false];
        }
        $items[] = RowMenu::group('work');
        foreach ((array) $card['next'] as $to) {
            $stop = in_array($to, ['cancelled', 'no_show'], true);
            $items[] = self::post(__('beauty::calendar.state.'.$to), $stop ? 'x' : 'play', route('beauty.appointment.move', ['appointment' => $card['id']]),
                ! $canMove || ($stop && ! $canCancel) ? __('core.row_menu.why_no_key') : null, $stop ? __('beauty::rowmenu.sure') : null, $stop ? 'danger' : null, ['to' => $to]);
        }
        $items[] = ['label' => __('beauty::calendar.with_reason'), 'icon' => 'edit', 'url' => '#move-'.$card['id'], 'peek' => false,
            'off' => $canMove && $card['next'] !== [] ? null : __('beauty::rowmenu.why_state')];

        return $items;
    }

    /**
     * রিসেপশনের আজকের এক বুকিং — মূল বোতামের বাইরের সব কাজ (ডেমো অডিট, CO ২০ ডিসেম্বর ২০২৬: সারিতে ৬–৭টা ঘর খোলা পড়ে থাকত);
     * লেখার ঘর লাগে যেগুলোয় (দেরি, পে-লিংক, কারণসহ বাতিল) সেগুলো পাশের ড্রয়ারে
     *
     * @return list<array<string, mixed>>
     */
    public static function today(object $a, ?string $primary, bool $canCheckout, bool $payLink): array
    {
        $state = (string) $a->state;
        $move = route('beauty.today.move', $a->id);
        $items = [RowMenu::head((string) ($a->customer?->name() ?? '—'), __('beauty::foh.today.state_is.'.$state))];
        if (Route::has('beauty.journey.show')) {
            $items[] = RowMenu::group('look');
            $items[] = ['label' => __('core.row_menu.view'), 'icon' => 'eye', 'url' => route('beauty.journey.show', ['appointment' => $a->public_id]), 'peek' => false];
        }
        $items[] = RowMenu::group('work');
        foreach (['arrive' => 'confirmed', 'start' => 'arrived'] as $go => $from) {
            if ($primary !== $go) {
                $items[] = self::post(__('beauty::foh.today.'.$go), 'play', $move, $state === $from ? null : __('beauty::rowmenu.why_state'), null, null, ['action' => $go]);
            }
        }
        $billable = $state === 'in_service' || ($state === 'completed' && ! $a->sales_invoice_id);
        if ($primary !== 'bill') {
            $items[] = ['label' => __('beauty::foh.today.bill'), 'icon' => 'receipt', 'url' => route('beauty.checkout.booking', $a->public_id), 'peek' => false,
                'off' => ! $billable ? __('beauty::rowmenu.why_state') : ($canCheckout ? null : __('core.row_menu.why_no_key'))];
        }
        $items[] = ['label' => __('beauty::foh.today.late'), 'icon' => 'clock', 'url' => '#late-'.$a->id, 'peek' => false,
            'off' => in_array($state, ['arrived', 'in_service'], true) ? null : __('beauty::rowmenu.why_state')];
        $items[] = ['label' => __('beauty::foh.pay_link.send'), 'icon' => 'cash', 'url' => '#pay-'.$a->id, 'peek' => false,
            'off' => ! in_array($state, ['requested', 'confirmed', 'arrived', 'in_service'], true) ? __('beauty::rowmenu.why_state') : ($payLink ? null : __('core.row_menu.why_no_key'))];
        $open = in_array($state, ['confirmed', 'requested', 'arrived'], true);
        $items[] = self::post(__('beauty::foh.today.no_show'), 'clock', $move, $state === 'confirmed' ? null : __('beauty::rowmenu.why_state'), __('beauty::rowmenu.sure'), 'danger', ['action' => 'no_show']);
        $items[] = self::post(__('beauty::foh.today.cancel'), 'x', $move, $open ? null : __('beauty::rowmenu.why_state'), __('beauty::rowmenu.sure'), 'danger', ['action' => 'cancel']);
        $items[] = ['label' => __('beauty::foh.today.cancel_reason'), 'icon' => 'edit', 'url' => '#cancel-'.$a->id, 'peek' => false, 'off' => $open ? null : __('beauty::rowmenu.why_state')];

        return $items;
    }

    /**
     * প্যাকেজ বা সদস্যপদের এক সারি (বিক্রির সময়ের ছবি) — সেবা হলে সেবার তালিকায় সেই নাম, পণ্য হলে পণ্যের পাতা
     *
     * @param  array<string, mixed>  $row
     * @return list<array<string, mixed>>
     */
    public static function planRow(array $row, string $type, string $name): array
    {
        $items = [RowMenu::head($name, __('beauty::plan.types.'.$type)), RowMenu::group('look')];
        if ($type === 'product') {
            $has = Route::has('inventory.product.show');
            $items[] = ['label' => __('core.row_menu.view'), 'icon' => 'eye', 'url' => $has ? route('inventory.product.show', (int) $row['id']) : '#', 'peek' => false,
                'off' => $has ? null : __('beauty::rowmenu.why_off')];
        } else {
            $items[] = ['label' => __('core.row_menu.view'), 'icon' => 'eye', 'url' => route('beauty.service.index', ['q' => $name]), 'peek' => false,
                'off' => auth()->user()?->can('beauty.service.view') ? null : __('core.row_menu.why_no_key')];
        }

        return $items;
    }

    /** @return list<array<string, mixed>> দেখা ভাগ — দেখুন, প্রিভিউ, ইতিহাস (নাম/নম্বর দিয়ে খোঁজা অডিট) */
    /** @return list<array<string, mixed>> রুমে যাওয়া একটা চার্জ (হোটেলের স্পা, সারি 95; [[\App\Modules\Beauty\Pms\RoomCharges]]) */
    public static function roomCharge(object $c, ?string $billNo): array
    {
        $can = (bool) auth()->user()?->can('beauty.pms.manage');
        $open = route('beauty.pms.charge', ['charge' => $c->public_id]);
        $items = [RowMenu::head(__('beauty::pms.room').' '.$c->room_no.' · '.$c->guest_name, __('beauty::pms.states.'.$c->state)),
            ...self::look($open, (string) ($billNo ?? $c->idem_key))];
        if ($billNo !== null && \Illuminate\Support\Facades\Route::has('sales.invoice.show')) {
            $items[] = ['label' => __('beauty::pms.open_bill', ['no' => $billNo]), 'icon' => 'receipt', 'url' => route('sales.invoice.show', $c->sales_invoice_id), 'peek' => false];
        }
        $items[] = RowMenu::group('work');
        $items[] = self::post(__('beauty::pms.retry'), 'refresh', route('beauty.pms.retry', ['charge' => $c->public_id]),
            ! $can ? __('core.row_menu.why_no_key') : (in_array($c->state, ['failed', 'retrying'], true) ? null : __('beauty::rowmenu.why_state')));
        $items[] = ['label' => __('beauty::pms.match'), 'icon' => 'check', 'url' => $open, 'peek' => false,
            'off' => ! $can ? __('core.row_menu.why_no_key') : ($c->state === 'accepted' ? __('beauty::rowmenu.why_state') : null)];

        return $items;
    }

    private static function look(?string $url, string $historyQ): array
    {
        return RowMenu::look($url, $historyQ, 'beauty');
    }

    /** @return array<string, mixed> POST-এর কাজ */
    private static function post(string $label, string $icon, string $url, ?string $off, ?string $confirm = null, ?string $tone = null, array $fields = []): array
    {
        return array_filter(['label' => $label, 'icon' => $icon, 'url' => $url, 'method' => 'post', 'off' => $off,
            'confirm' => $confirm, 'tone' => $tone, 'fields' => $fields === [] ? null : $fields], fn ($v) => $v !== null);
    }
}
