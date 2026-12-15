<?php

declare(strict_types=1);

namespace App\Providers;

use App\Core\Platform\Models\CompanyWebhook;
use App\Core\Platform\PlatformRole;
use App\Jobs\SendCompanyWebhook;
use Illuminate\Database\Eloquent\Model;
use Throwable;

/**
 * ⭐ কোম্পানির ঘটনা → তার webhook-গুলো (১৬ ডিসেম্বর ২০২৬)।
 * ⓘ লেনদেন সফল হওয়ার পরেই পাঠায় (`afterCommit`) — ফিরে যাওয়া বিলের খবর বাইরে যায় না।
 * ⛔ পাঠানো ব্যর্থ হলেও আসল কাজ থামে না।
 */
final class CompanyHooks
{
    /** @var array<string, array{0: class-string<Model>, 1: list<string>}> */
    public const SOURCES = [
        'customer.created' => [\App\Modules\Customer\Models\Customer::class, ['id', 'code', 'name_en', 'name_bn', 'phone', 'email', 'created_at']],
        'product.created' => [\App\Modules\Inventory\Models\Product::class, ['id', 'code', 'name_en', 'name_bn', 'barcode', 'created_at']],
        'sales_invoice.created' => [\App\Modules\Sales\Models\SalesInvoice::class, ['id', 'document_no', 'branch_id', 'total', 'status', 'created_at']],
    ];

    public static function listen(): void
    {
        if (! PlatformRole::enabled()) {
            return;
        }

        foreach (self::SOURCES as $event => [$model, $fields]) {
            if (! class_exists($model)) {
                continue;
            }

            $model::created(static function (Model $row) use ($event, $fields): void {
                self::fire((int) $row->getAttribute('company_id'), $event, $row->only($fields));
            });
        }
    }

    /** @param array<string, mixed> $data */
    public static function fire(int $companyId, string $event, array $data): void
    {
        if ($companyId <= 0) {
            return;
        }

        try {
            CompanyWebhook::query()->where('company_id', $companyId)->where('is_active', true)->get()
                ->filter(fn (CompanyWebhook $h): bool => in_array($event, (array) $h->events, true))
                ->each(fn (CompanyWebhook $h) => SendCompanyWebhook::dispatch($h->id, $event, $data)->afterCommit());
        } catch (Throwable $e) {
            report($e);
        }
    }
}
