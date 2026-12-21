<?php

declare(strict_types=1);

namespace App\Modules\Crm\Services;

use App\Core\Support\CompanyContext;
use App\Models\User;
use App\Modules\Crm\Models\Playbook;
use App\Modules\Crm\Models\PlaybookAnswer;
use App\Modules\Crm\Models\PlaybookQuestion;
use App\Modules\MasterData\Models\OpportunityStage;
use App\Modules\Sales\Models\Opportunity;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * ⭐ CRM দ্বিতীয় ফাঁক ৫ (২০ ডিসেম্বর ২০২৬) — প্লেবুক / গাইডেড সেলিং (HubSpot Playbooks, SF Path guidance)।
 *
 * - প্লেবুক: নাম, পরামর্শের লেখা, কোন ধাপের (না দিলে সব খোলা ধাপের), আর ১–২০টা প্রশ্ন — লেখা, হ্যাঁ/না, বা বাছাই।
 * - বদলাতে চাইলে নতুন বানিয়ে পুরনোটা বাদ — পুরনো উত্তর যেমন ছিল তেমনই থাকে।
 * - উত্তর ডিলে জমা — প্রশ্ন + ডিলে একটাই, আবার দিলে বদলায়; জরুরি প্রশ্ন ফাঁকা রাখা যায় না।
 */
final class Playbooks
{
    // ⭐ multi (কয়েকটা টিক) আর number — দোকান যাচাইয়ের ফর্মের জন্য (মালিক, ২১ ডিসেম্বর ২০২৬; [[ShopVisits]])
    public const KINDS = ['text', 'yes_no', 'choice', 'multi', 'number'];

    public const MAX_QUESTIONS = 20;

    /**
     * @param  array{name: string, guidance?: ?string, stage_id?: ?int,
     *               questions: list<array{question?: ?string, kind?: ?string, choices?: ?string, required?: mixed}>}  $data
     */
    public function create(array $data, User $user): Playbook
    {
        $companyId = (int) CompanyContext::id();
        $purpose = (string) ($data['purpose'] ?? 'deal');
        $this->mustBe(in_array($purpose, Playbook::PURPOSES, true), __('crm::playbook.kind_bad'));
        // ⓘ দোকান যাচাইয়ের প্রশ্নের ধাপ হয় না
        $stageId = $purpose === 'deal' && filled($data['stage_id'] ?? null) ? (int) $data['stage_id'] : null;
        $this->mustBe($stageId === null || OpportunityStage::query()->whereKey($stageId)->exists(), __('crm::playbook.stage_bad'));

        $questions = [];
        foreach ($data['questions'] as $row) {
            $text = trim((string) ($row['question'] ?? ''));
            if ($text === '') {
                continue;
            }
            $kind = (string) ($row['kind'] ?? 'text');
            $this->mustBe(in_array($kind, self::KINDS, true), __('crm::playbook.kind_bad'));
            $choices = in_array($kind, ['choice', 'multi'], true)
                ? array_values(array_unique(array_filter(array_map('trim', explode('|', (string) ($row['choices'] ?? ''))), fn ($c) => $c !== '')))
                : [];
            $this->mustBe(! in_array($kind, ['choice', 'multi'], true) || count($choices) >= 2, __('crm::playbook.choices_needed', ['question' => Str::limit($text, 60)]));
            $questions[] = ['question' => Str::limit($text, 300, ''), 'kind' => $kind,
                'choices' => $choices === [] ? null : Str::limit(implode('|', $choices), 1000, ''), 'is_required' => (bool) ($row['required'] ?? false)];
        }
        $this->mustBe($questions !== [] && count($questions) <= self::MAX_QUESTIONS, __('crm::playbook.questions_needed', ['max' => self::MAX_QUESTIONS]));

        return DB::transaction(function () use ($companyId, $data, $stageId, $questions, $user, $purpose) {
            $playbook = Playbook::create([
                'company_id' => $companyId,
                'name' => Str::limit(trim($data['name']), 120, ''),
                'guidance' => filled($data['guidance'] ?? null) ? Str::limit(trim((string) $data['guidance']), 2000, '') : null,
                'stage_id' => $stageId,
                'purpose' => $purpose,
                'is_active' => true,
                'created_by' => $user->id,
            ]);

            foreach ($questions as $i => $q) {
                PlaybookQuestion::create([...$q, 'company_id' => $companyId, 'playbook_id' => $playbook->id, 'sort_order' => $i + 1]);
            }

            return $playbook;
        });
    }

    /**
     * এই ডিলের এখনকার ধাপের চালু প্লেবুক, প্রশ্ন আর উত্তরসহ।
     *
     * @return Collection<int, array{playbook: Playbook, answers: Collection<int, PlaybookAnswer>, done: int, required_left: int}>
     */
    public function forDeal(Opportunity $deal): Collection
    {
        $books = Playbook::query()->where('company_id', CompanyContext::id())->where('is_active', true)->where('purpose', 'deal')
            ->where(fn ($q) => $q->whereNull('stage_id')->orWhere('stage_id', $deal->stage_id))
            ->with('questions')->orderBy('name')->get();

        $answers = PlaybookAnswer::query()->where('company_id', CompanyContext::id())->where('opportunity_id', $deal->id)
            ->whereIn('playbook_id', $books->pluck('id'))->get()->keyBy('question_id');

        return $books->map(function (Playbook $book) use ($answers) {
            $mine = $answers->only($book->questions->pluck('id')->all());

            return [
                'playbook' => $book,
                'answers' => $mine,
                'done' => $mine->count(),
                'required_left' => $book->questions->filter(fn ($q) => $q->is_required && ! $mine->has($q->id))->count(),
            ];
        });
    }

    /**
     * উত্তর রাখা — প্রশ্নের id => উত্তর; ফাঁকা দিলে (জরুরি না হলে) আগের উত্তর মোছে।
     *
     * @param  array<int|string, mixed>  $given
     */
    public function answer(Opportunity $deal, Playbook $book, array $given, User $user): int
    {
        $this->mustBe($book->is_active && ($book->purpose ?? 'deal') === 'deal' && ($book->stage_id === null || (int) $book->stage_id === (int) $deal->stage_id), __('crm::playbook.not_for_deal'));
        $rows = [];

        foreach ($book->questions as $q) {
            $raw = $given[$q->id] ?? null;
            // ⓘ কয়েকটা টিক — "|" দিয়ে এক লেখায়, প্রতিটা অপশন যাচাই করে
            $value = trim(is_array($raw) ? implode('|', array_map('strval', $raw)) : (string) (is_scalar($raw) ? $raw : ''));
            if ($value === '') {
                $this->mustBe(! $q->is_required, __('crm::playbook.required', ['question' => Str::limit($q->question, 60)]));
                $rows[$q->id] = null;

                continue;
            }
            $ok = match ($q->kind) {
                'yes_no' => in_array($value, ['yes', 'no'], true),
                'choice' => in_array($value, $q->choiceList(), true),
                'multi' => array_diff(explode('|', $value), $q->choiceList()) === [],
                'number' => is_numeric($value),
                default => mb_strlen($value) <= 2000,
            };
            $this->mustBe($ok, __('crm::playbook.answer_bad', ['question' => Str::limit($q->question, 60)]));
            $rows[$q->id] = $value;
        }

        return DB::transaction(function () use ($deal, $book, $rows, $user) {
            $kept = 0;
            foreach ($rows as $questionId => $value) {
                $match = ['question_id' => $questionId, 'opportunity_id' => $deal->id];
                if ($value === null) {
                    PlaybookAnswer::query()->where($match)->get()->each->delete();

                    continue;
                }
                PlaybookAnswer::query()->updateOrCreate($match, [
                    'company_id' => $deal->company_id, 'playbook_id' => $book->id, 'answer' => $value, 'answered_by' => $user->id,
                ]);
                $kept++;
            }

            return $kept;
        });
    }

    private function mustBe(bool $ok, string $message): void
    {
        if (! $ok) {
            throw new InvalidArgumentException($message);
        }
    }
}
