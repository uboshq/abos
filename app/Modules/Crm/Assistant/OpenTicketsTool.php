<?php

declare(strict_types=1);

namespace App\Modules\Crm\Assistant;

use App\Core\Engines\Assistant\AssistantTool;
use App\Core\Support\CompanyContext;
use App\Models\User;
use App\Modules\Crm\Models\Ticket;
use Carbon\CarbonImmutable;

/**
 * ⭐ কোপাইলটের দরজা — "কয়টা অভিযোগ খোলা, কোনগুলো দেরিতে?"।
 * ⛔ অভিযোগের নিজের দেয়াল (শাখা আর ডিলার) আর দেখার শাখা; কেবল পড়া।
 */
final class OpenTicketsTool implements AssistantTool
{
    public static function name(): string
    {
        return 'crm.open_tickets';
    }

    public static function permission(): string
    {
        return 'crm.ticket.view';
    }

    public static function describe(): array
    {
        return [
            'description' => ['bn' => 'খোলা অভিযোগ — কয়টা, কোনগুলো সময় পেরিয়েছে, কার হাতে নেই', 'en' => 'Open complaints — how many, which are past their time, which nobody holds'],
            'parameters' => [],
            'keywords' => ['অভিযোগ', 'টিকিট', 'দেরি', 'complaint', 'ticket', 'oviyog', 'late tickets', 'sla', 'unassigned'],
        ];
    }

    public function run(User $user, array $args): array
    {
        $now = CarbonImmutable::now();
        $open = Ticket::query()->whereIn('status', ['open', 'in_progress'])
            ->when(CompanyContext::branchId() !== null, fn ($q) => $q->where('branch_id', CompanyContext::branchId()));
        $late = (clone $open)->whereNotNull('resolve_due')->where('resolve_due', '<', $now);

        return [
            'rows' => (clone $late)->orderBy('resolve_due')->limit(10)->get()->map(fn (Ticket $t) => [
                'ticket' => $t->ticket_no.' · '.$t->subject,
                'due' => (string) $t->resolve_due?->format('d M, H:i'),
            ])->all(),
            'columns' => ['ticket', 'due'],
            'summary' => (string) __('crm::assistant.tickets', ['open' => (clone $open)->count(), 'late' => (clone $late)->count(),
                'nobody' => (clone $open)->whereNull('assignee_user_id')->count()]),
            'sources' => [['label' => (string) __('crm::desk.tickets'), 'href' => route('crm.ticket.index')]],
        ];
    }
}
