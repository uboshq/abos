<?php

declare(strict_types=1);

namespace App\Modules\Commerce\Services;

use App\Core\Contracts\CustomerConsent;
use App\Core\Support\Money;
use App\Core\Services\SmsOutboxService;
use App\Core\Support\CompanyContext;
use App\Modules\Commerce\Jobs\RunFlow;
use App\Modules\Commerce\Models\Flow;
use App\Modules\Commerce\Models\FlowRun;
use App\Modules\Commerce\Models\OnlineOrder;
use App\Modules\Commerce\Notifications\FlowMail;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Notification;
use Throwable;

/**
 * ⭐ D6 Flow (29 Dec 2026) — "এটা হলে, এই শর্তে, এটা করো"।
 *
 * ⓘ ঘটনা আসে অর্ডার/পার্সেলের নিজের খবর থেকে ([[Webhooks::tell()]]) — নতুন কোনো ধাপ বা হুক নেই।
 * ⓘ কাজ সারিতে, লেনদেন শেষ হলে ([[RunFlow]]); একটা ঘটনায় একটা flow একবারই (commerce_flow_runs-এর unique)।
 * ⛔ কাজগুলো কেবল খবর দেওয়া আর ট্যাগ — দাম, মজুদ, বিল, টাকা, অর্ডারের ধাপ কিছুই বদলায় না।
 * ⛔ ক্রেতাকে SMS কেবল সে "না" না বললে ([[CustomerConsent]] sms); ফোন/মেইল লগে যায় না।
 */
final class Flows
{
    public const MAX_TEXT = 320;

    /** ⓘ শর্তের সংখ্যা — কেবল দশমিক (abos-64-র পড়া) */
    public const NUMBER = '/^-?\d+(\.\d+)?$/';

    public function __construct(private readonly SmsOutboxService $sms, private readonly CustomerConsent $consent) {}

    /** ⓘ ঘটনার খবর — মেলা flow সারিতে; ভুল হলে অর্ডার আটকায় না */
    public function fire(OnlineOrder $order, string $event): void
    {
        if (! in_array($event, Flow::TRIGGERS, true)) {
            return;
        }

        try {
            Flow::acrossAllCompanies()->where('company_id', $order->company_id)->where('trigger', $event)->where('is_active', true)
                ->where(fn ($q) => $q->whereNull('storefront_id')->orWhere('storefront_id', $order->storefront_id))
                ->pluck('id')
                ->each(fn ($id) => RunFlow::dispatch((int) $order->company_id, (int) $id, (int) $order->id, $event)->afterCommit());
        } catch (Throwable $e) {
            report($e);
        }
    }

    /** ⓘ সারি থেকে — একবারই; শর্ত না মিললে skipped, কাজ ভাঙলে failed (কারণসহ) */
    public function run(Flow $flow, OnlineOrder $order, string $event): ?FlowRun
    {
        try {
            $run = FlowRun::query()->create(['company_id' => CompanyContext::id(), 'flow_id' => $flow->id, 'online_order_id' => $order->id,
                'event' => $event, 'status' => 'running']);
        } catch (QueryException) {
            return null; // ⓘ আগেই চলেছে
        }

        // ⓘ শর্ত পড়তে ভুল হলে সারির কাজ ভাঙে না — এই চলা failed, কারণসহ
        try {
            $matches = $this->matches($flow, $order);
        } catch (Throwable $e) {
            report($e);
            $run->update(['status' => 'failed', 'note' => 'conditions: '.class_basename($e)]);

            return $run;
        }

        if (! $matches) {
            $run->update(['status' => 'skipped']);

            return $run;
        }

        $notes = [];

        foreach ($flow->actions as $action) {
            try {
                $notes[] = $this->act($action, $order, $flow);
            } catch (Throwable $e) {
                report($e);
                $notes[] = ($action['type'] ?? '?').': '.class_basename($e);
                $run->status = 'failed';
            }
        }

        $run->update(['status' => $run->status === 'failed' ? 'failed' : 'done', 'note' => mb_substr(implode('; ', array_filter($notes)), 0, 255)]);
        // ⓘ একসাথে দুই সারিকর্মী চালালেও গোনা ঠিক থাকে
        Flow::query()->whereKey($flow->id)->increment('runs', 1, ['last_run_at' => now()]);

        return $run;
    }

    public function matches(Flow $flow, OnlineOrder $order): bool
    {
        $order->loadMissing('salesOrder');

        foreach ($flow->conditions as $c) {
            // ⛔ সারি নয় এমন শর্ত পড়া যায় না — চুপ করে "মিলল না" (skipped) নয়, চলা failed হোক ([[run()]]; abos-64, rt22b)
            if (! is_array($c)) {
                throw new \UnexpectedValueException('A flow condition is not a row: '.get_debug_type($c));
            }
            $field = (string) ($c['field'] ?? '');
            $value = (string) ($c['value'] ?? '');
            $list = array_values(array_filter(array_map(fn ($v) => mb_strtolower(trim($v)), explode(',', $value)), fn ($v) => $v !== ''));

            $ok = match ($field) {
                'total' => $this->compare((string) ($order->salesOrder?->total ?? '0'), (string) ($c['op'] ?? ''), $value),
                'risk_score' => $this->compare((string) (int) $order->risk_score, (string) ($c['op'] ?? ''), $value),
                'pay_mode' => in_array(mb_strtolower((string) $order->pay_mode), $list, true),
                'source' => in_array(mb_strtolower((string) ($order->source ?? $order->channel)), $list, true),
                'fulfilment' => in_array($order->fulfilment->value, $list, true),
                'area' => in_array(mb_strtolower(trim((string) $order->ship_area)), $list, true),
                'first_order' => $this->isFirst($order) === ($value === '1'),
                default => false,
            };

            if (! $ok) {
                return false;
            }
        }

        return true;
    }

    /** ⓘ লেখায় {order} {shop} {total} {name} {area} {status} {pay_link} */
    public function render(string $text, OnlineOrder $order): string
    {
        $order->loadMissing('salesOrder', 'storefront', 'customer');
        $map = [
            '{order}' => (string) $order->salesOrder?->document_no,
            '{shop}' => (string) ($order->storefront?->name_bn ?: $order->storefront?->name_en),
            '{total}' => Money::format(($order->salesOrder?->total ?? 0), 2),
            '{name}' => (string) ($order->ship_name ?: $order->customer?->name()),
            '{area}' => (string) $order->ship_area,
            '{status}' => __('commerce::order.status.'.$order->status->value),
            '{pay_link}' => str_contains($text, '{pay_link}') ? app(OnlineOrders::class)->payLink($order) : '',
        ];

        return mb_substr(strtr($text, $map), 0, self::MAX_TEXT);
    }

    /** @param array{type?: string, to?: string, text?: string} $action */
    private function act(array $action, OnlineOrder $order, Flow $flow): string
    {
        $type = (string) ($action['type'] ?? '');
        $text = $this->render((string) ($action['text'] ?? ''), $order);

        switch ($type) {
            case 'sms_buyer':
                $phone = (string) ($order->ship_phone ?: $order->customer?->phone);

                if ($phone === '' || $this->consent->allows((int) $order->customer_id, 'sms') === false) {
                    return 'sms_buyer: skipped';
                }

                $this->sms->queue($phone, $text, 'commerce_flow', (int) $order->id);

                return 'sms_buyer';
            case 'sms_staff':
                foreach ($this->list((string) ($action['to'] ?? '')) as $phone) {
                    $this->sms->queue($phone, $text, 'commerce_flow', (int) $order->id);
                }

                return 'sms_staff';
            case 'email_staff':
                foreach ($this->list((string) ($action['to'] ?? '')) as $mail) {
                    Notification::route('mail', $mail)->notify(new FlowMail($flow->name, $text, route('commerce.order.show', $order)));
                }

                return 'email_staff';
            case 'tag':
                // ⓘ রিভিউ (abos-64) — কর্মীর ট্যাগের একই নিয়মে আর তালায় ([[OrderTags::add()]])
                app(OrderTags::class)->add($order, (string) ($action['text'] ?? ''));

                return 'tag';
            default:
                return '';
        }
    }

    /**
     * ⓘ প্রথম অর্ডার কি না: গ্রাহক থাকলে তার আগের অর্ডার, না থাকলে (অতিথি) একই ফোনের আগের অর্ডার;
     *    ফোনও না থাকলে প্রথম ধরা (abos-64: আগে customer_id null হলে সব অতিথির অর্ডার মিলে যেত)।
     */
    private function isFirst(OnlineOrder $order): bool
    {
        $phone = trim((string) $order->ship_phone);

        if ($order->customer_id === null && $phone === '') {
            return true;
        }

        return OnlineOrder::query()->where('id', '<', $order->id)
            ->where(function ($q) use ($order, $phone) {
                if ($order->customer_id !== null) {
                    $q->where('customer_id', $order->customer_id);
                }

                if ($phone !== '') {
                    $q->orWhere('ship_phone', $phone);
                }
            })->doesntExist();
    }

    private function compare(string $have, string $op, string $want): bool
    {
        if (preg_match(self::NUMBER, $want) !== 1 || preg_match(self::NUMBER, $have) !== 1) {
            return false;
        }

        $cmp = bccomp($have, (string) $want, 4);

        return match ($op) {
            'gte' => $cmp >= 0,
            'lte' => $cmp <= 0,
            default => false,
        };
    }

    /** @return list<string> */
    private function list(string $raw): array
    {
        return array_slice(array_values(array_filter(array_map('trim', explode(',', $raw)), fn ($v) => $v !== '')), 0, 5);
    }
}
