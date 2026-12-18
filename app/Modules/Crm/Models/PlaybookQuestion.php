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
        return array_values(array_filter(array_map('trim', explode('|', (string) $this->choices)), fn ($c) => $c !== ''));
    }
}
