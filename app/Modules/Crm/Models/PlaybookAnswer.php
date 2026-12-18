<?php

declare(strict_types=1);

namespace App\Modules\Crm\Models;

use App\Core\Concerns\BelongsToCompany;
use App\Core\Concerns\HasPublicId;
use App\Core\Concerns\IsAudited;
use Illuminate\Database\Eloquent\Model;

/** প্লেবুক — ধাপ অনুযায়ী প্রশ্ন, উত্তর ডিলে ([[Playbooks]], দ্বিতীয় ফাঁক ৫)। */
class PlaybookAnswer extends Model
{
    use BelongsToCompany;
    use HasPublicId;
    use IsAudited;

    protected $table = 'crm_playbook_answers';

    protected $fillable = ['company_id', 'playbook_id', 'question_id', 'opportunity_id', 'answer', 'answered_by'];

    protected $casts = ['question_id' => 'integer'];
}
