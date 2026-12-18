<?php

declare(strict_types=1);

namespace App\Modules\Crm\Assistant;

use App\Core\Engines\Assistant\AssistantTool;
use App\Models\User;
use App\Modules\Crm\Models\Activity;
use Carbon\CarbonImmutable;

/**
 * ⭐ কোপাইলটের দরজা — "আজ আমার কী কাজ?" ([[ToolRegistry]]; CRM AI skills, ১৯ ডিসেম্বর ২০২৬)।
 * ⛔ কেবল নিজের নামের খোলা কাজ — অন্যের দিন এখানে খোলে না; কেবল পড়া।
 */
final class MyDayTool implements AssistantTool
{
    public static function name(): string
    {
        return 'crm.my_day';
    }

    public static function permission(): string
    {
        return 'crm.activity.view';
    }

    public static function describe(): array
    {
        return [
            'description' => ['bn' => 'আমার আজকের আর পেছনে পড়া কাজ — কল, মিটিং, ভিজিট, করণীয়', 'en' => 'My calls, meetings, visits and to-dos due today or overdue'],
            'parameters' => [],
            'keywords' => ['আমার কাজ', 'আজকের কাজ', 'করণীয়', 'কল', 'মিটিং', 'amar kaj', 'ajker kaj', 'my day', 'my tasks', 'to-do', 'todo', 'follow up'],
        ];
    }

    public function run(User $user, array $args): array
    {
        $end = CarbonImmutable::now()->endOfDay();
        $due = Activity::query()->where('owner_user_id', $user->id)->where('status', 'open')
            ->where('due_at', '<=', $end)->orderBy('due_at')->limit(20)->get();
        $late = $due->filter(fn (Activity $a) => $a->due_at !== null && $a->due_at->lt(CarbonImmutable::now()->startOfDay()))->count();

        return [
            'rows' => $due->map(fn (Activity $a) => [
                'when' => (string) $a->due_at?->format('d M, H:i'),
                'what' => (string) __('crm::assistant.kinds.'.$a->kind).' · '.$a->subject,
            ])->values()->all(),
            'columns' => ['when', 'what'],
            'summary' => (string) __('crm::assistant.my_day', ['n' => $due->count(), 'late' => $late]),
            'sources' => [['label' => (string) __('crm::activity.title'), 'href' => route('crm.activity.index')]],
        ];
    }
}
