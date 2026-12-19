<?php

declare(strict_types=1);

namespace App\Modules\Commerce\Http\Controllers;

use App\Core\Support\CompanyContext;
use App\Http\Controllers\Controller;
use App\Modules\Commerce\Models\CourierAccount;
use App\Modules\Commerce\Models\OnlineOrder;
use App\Modules\Commerce\Services\Shipments;
use App\Modules\Sales\Models\SalesOrder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * ⭐ গ্যাপ ৭৫ — কুরিয়ারের পোর্টালে একসাথে বুক করা পার্সেলের ট্র্যাকিং CSV তুলে অনেক অর্ডার একসাথে "পাঠানো"।
 * ⓘ সারি: অর্ডার নম্বর, ট্র্যাকিং নম্বর, (ইচ্ছে হলে) কনসাইনমেন্ট নম্বর। প্রথম সারি শিরোনাম হলে বাদ।
 * ⛔ প্রতিটা সারি নিজে যাচাই ([[Shipments::recordBooked()]]); না-হওয়া সারি কারণসহ তালিকায় — চুপচাপ বাদ নয়।
 *    অর্ডার কেবল দেখা শাখার; কুরিয়ারের হিসাব কেবল এই কোম্পানির; ফাইলে একই নম্বর দুবার নয়।
 */
final class OrderTrackingImportController extends Controller implements HasMiddleware
{
    public const MAX_ROWS = 200;

    public function __construct(private readonly Shipments $shipments) {}

    public static function middleware(): array
    {
        return [
            new Middleware('can:commerce.view'),
            new Middleware('can:commerce.order.manage'),
        ];
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'courier_id' => ['required', 'integer', Rule::exists('commerce_couriers', 'id')->where('company_id', CompanyContext::id())],
            'file' => ['required', 'file', 'max:512', 'mimetypes:text/plain,text/csv,application/csv,application/vnd.ms-excel'],
        ]);

        $account = CourierAccount::query()->findOrFail($data['courier_id']);
        $rows = $this->rows((string) file_get_contents($request->file('file')->getRealPath()));
        $done = 0;
        $failed = [];
        $seen = [];

        foreach ($rows as $n => [$no, $tracking, $consignment]) {
            $where = __('commerce::order_queue.row', ['n' => $n]).' '.$no.' — ';

            if (isset($seen[$tracking])) {
                $failed[] = $where.__('commerce::order_queue.tracking_twice');

                continue;
            }
            $seen[$tracking] = true;

            $soId = SalesOrder::acrossBranches()->where('document_no', $no)->value('id');
            $order = $soId === null ? null : OnlineOrder::query()->inViewedBranch()->where('sales_order_id', $soId)->first();

            if ($order === null) {
                $failed[] = $where.__('commerce::order_queue.no_order');

                continue;
            }

            try {
                $this->shipments->recordBooked($order, $account, $tracking, $consignment);
                $done++;
            } catch (ValidationException $e) {
                $failed[] = $where.collect($e->errors())->flatten()->first();
            }
        }

        return back()
            ->with('saved', __('commerce::order_queue.imported', ['count' => $done]))
            ->with('bulk_failed', $failed);
    }

    /**
     * @return array<int, array{0:string,1:string,2:?string}> সারির নম্বর => [অর্ডার, ট্র্যাকিং, কনসাইনমেন্ট]
     */
    private function rows(string $csv): array
    {
        $csv = preg_replace('/^\xEF\xBB\xBF/', '', $csv) ?? '';
        $lines = preg_split('/\r\n|\r|\n/', trim($csv)) ?: [];

        if (count($lines) > self::MAX_ROWS + 1) {
            throw ValidationException::withMessages(['file' => __('commerce::order_queue.too_many', ['max' => self::MAX_ROWS])]);
        }

        $rows = [];
        foreach ($lines as $i => $line) {
            $cells = array_map(fn ($c) => trim((string) $c), str_getcsv($line, ',', '"', ''));
            [$no, $tracking, $consignment] = [$cells[0] ?? '', $cells[1] ?? '', ($cells[2] ?? '') ?: null];

            if ($i === 0 && preg_match('/[A-Za-z0-9]/', $no) === 1 && preg_match('/order|অর্ডার/iu', $no) === 1) {
                continue;
            }
            if ($no === '' && $tracking === '') {
                continue;
            }
            if (preg_match('/^[A-Za-z0-9\-\/]{1,40}$/', $no) !== 1 || preg_match('/^[A-Za-z0-9\-_]{3,60}$/', $tracking) !== 1
                || ($consignment !== null && preg_match('/^[A-Za-z0-9\-_]{1,60}$/', $consignment) !== 1)) {
                throw ValidationException::withMessages(['file' => __('commerce::order_queue.bad_row', ['n' => $i + 1])]);
            }
            $rows[$i + 1] = [$no, $tracking, $consignment];
        }

        if ($rows === []) {
            throw ValidationException::withMessages(['file' => __('commerce::order_queue.empty')]);
        }

        return $rows;
    }
}
