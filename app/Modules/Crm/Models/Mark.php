<?php

declare(strict_types=1);

namespace App\Modules\Crm\Models;

use App\Core\Concerns\BelongsToCompany;
use App\Core\Concerns\HasPublicId;
use App\Core\Concerns\IsAudited;
use App\Modules\Crm\Support\Tone;
use Illuminate\Database\Eloquent\Model;

/**
 * কোম্পানির নিজের চিহ্নের তালিকার একটা চিহ্ন — "VIP", "দেরিতে দেন", যা এই ব্যবসা নিজে ডাকে।
 *
 * @property string $code
 * @property string $name_en
 * @property string|null $name_bn
 * @property bool $is_active
 */
class Mark extends Model
{
    use BelongsToCompany;
    use HasPublicId;
    use IsAudited;

    protected $table = 'crm_marks';

    protected $fillable = ['company_id', 'code', 'name_en', 'name_bn', 'tone', 'is_active'];

    /** ⓘ খাতার ডিফল্টের সাথে মিল — নতুন বানানো চিহ্ন হাতে "বন্ধ" দেখাত, দেওয়াই যেত না (crmr3: OneCustomerOneBranchOneStoryTest) */
    protected $attributes = ['is_active' => true];

    protected function casts(): array
    {
        return ['tone' => Tone::class, 'is_active' => 'boolean'];
    }

    public function name(): string
    {
        return app()->getLocale() === 'bn' && filled($this->name_bn) ? (string) $this->name_bn : $this->name_en;
    }
}
