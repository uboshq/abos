<?php

declare(strict_types=1);

namespace App\Providers;

use App\Core\Platform\Models\CompanyWebhook;
use App\Core\Platform\PlatformRole;
use App\Jobs\SendCompanyWebhook;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Event;
use Throwable;

/**
 * ⭐ কোম্পানির ঘটনা → তার webhook-গুলো (১৬ ডিসেম্বর ২০২৬)।
 * ⓘ লেনদেন সফল হওয়ার পরেই পাঠায় (`afterCommit`) — ফিরে যাওয়া বিলের খবর বাইরে যায় না।
 * ⛔ পাঠানো ব্যর্থ হলেও আসল কাজ থামে না।
 */
final class CompanyHooks
{
    /**
     * ⓘ টেবিল → ঘটনা আর বাইরে যাওয়া ঘর। ⛔ মডিউলের ক্লাসের নাম নয়, টেবিলের নাম — কোর কোনো মডিউলের নাম জানে না
     * (BoundariesTest); মডিউল বন্ধ বা সরানো থাকলে তার টেবিলে কিছু তৈরিই হয় না, তাই এখানে কিছু ভাঙে না।
     *
     * @var array<string, array{0: string, 1: list<string>}>
     */
    public const SOURCES = [
        'customers' => ['customer.created', ['id', 'code', 'name_en', 'name_bn', 'phone', 'email', 'created_at']],
        'inv_products' => ['product.created', ['id', 'code', 'name_en', 'name_bn', 'barcode', 'created_at']],
        'sal_invoices' => ['sales_invoice.created', ['id', 'document_no', 'branch_id', 'total', 'status', 'created_at']],
        /* ⓘ CRM C7 (১৭ ডিসেম্বর ২০২৬): নতুন লিড, অভিযোগ, জেতা চুক্তি, নতুন কথোপকথন, জরিপের উত্তর নয় (সেটা বদল, তৈরি নয়) */
        'sal_leads' => ['lead.created', ['id', 'public_id', 'document_no', 'name', 'phone', 'email', 'source', 'status', 'created_at']],
        'crm_tickets' => ['ticket.created', ['id', 'public_id', 'ticket_no', 'branch_id', 'customer_id', 'subject', 'channel', 'priority', 'status', 'created_at']],
        'crm_won_deals' => ['deal.won', ['id', 'public_id', 'branch_id', 'customer_id', 'quotation_id', 'won_on', 'total', 'status', 'created_at']],
        'crm_conversations' => ['conversation.started', ['id', 'public_id', 'branch_id', 'channel', 'customer_id', 'status', 'created_at']],
    ];

    public static function listen(): void
    {
        if (! PlatformRole::enabled()) {
            return;
        }

        Event::listen('eloquent.created: *', static function (string $name, array $payload): void {
            $row = $payload[0] ?? null;

            if (! $row instanceof Model || ! isset(self::SOURCES[$row->getTable()])) {
                return;
            }

            [$event, $fields] = self::SOURCES[$row->getTable()];
            self::fire((int) $row->getAttribute('company_id'), $event, $row->only($fields));
        });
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
