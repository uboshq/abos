<?php

declare(strict_types=1);

namespace App\Modules\Crm\Models;

use App\Core\Concerns\BelongsToCompany;
use App\Core\Concerns\HasPublicId;
use App\Core\Concerns\IsAudited;
use Illuminate\Database\Eloquent\Model;

/** প্লেবুক — ধাপ অনুযায়ী প্রশ্ন, উত্তর ডিলে ([[Playbooks]], দ্বিতীয় ফাঁক ৫)। */
class PlaybookQuestion extends Model
{
    use BelongsToCompany;
    use HasPublicId;
    use IsAudited;

    protected $table = 'crm_playbook_questions';

    protected $fillable = ['company_id', 'playbook_id', 'sort_order', 'question', 'kind', 'choices', 'is_required'];

    protected $casts = ['is_required' => 'boolean', 'sort_order' => 'integer'];

    /** @return list<string> */
    public function choiceList(): array
    {
        return array_keys($this->choiceMap());
    }

    /**
     * ⭐ অপশনের পয়েন্ট — অপশনে "লেখা=পয়েন্ট" (যেমন "খাতা=8|Excel=6|সফটওয়্যার=2"); না লিখলে নম্বর নেই
     * (দোকান যাচাইয়ের নম্বর, পরিকল্পনা ৫; [[ShopVisits]])।
     *
     * @return array<string, int>
     */
    public function choicePoints(): array
    {
        return array_filter($this->choiceMap(), fn ($p) => $p !== null);
    }

    /** @return array<string, int|null> */
    private function choiceMap(): array
    {
        $map = [];
        foreach (array_filter(array_map('trim', explode('|', (string) $this->choices)), fn ($c) => $c !== '') as $c) {
            if (preg_match('/^(.*?)\s*=\s*(\d{1,2})$/u', $c, $m) === 1 && trim($m[1]) !== '') {
                $map[trim($m[1])] = min(10, (int) $m[2]);
            } else {
                $map[$c] = null;
            }
        }

        return $map;
    }
}
