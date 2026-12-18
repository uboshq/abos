<?php

declare(strict_types=1);

namespace App\Modules\Crm\Models;

use App\Core\Concerns\BelongsToCompany;
use App\Core\Concerns\HasPublicId;
use App\Core\Concerns\IsAudited;
use Illuminate\Database\Eloquent\Model;

/** কোম্পানির নিজের ধরনের রেকর্ড — ঘর থাকে ABOS-এর নিজস্ব ঘরের ইঞ্জিনে ([[CustomObjects]]) */
class CustomObject extends Model
{
    use BelongsToCompany;
    use IsAudited;
    use HasPublicId;

    public const LINKS = ['none', 'customer', 'lead'];

    protected $table = 'crm_custom_objects';

    protected $fillable = ['company_id', 'code', 'name_en', 'name_bn', 'links_to', 'is_active', 'created_by'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }

    /** ⓘ নিজস্ব ঘরের ইঞ্জিনে এই ধরনের নাম — custom_fields.entity (৬৪ অক্ষরের মধ্যে) */
    public function entity(): string
    {
        return 'crm_obj_'.$this->id;
    }

    public function name(): string
    {
        return app()->getLocale() === 'bn' && filled($this->name_bn) ? (string) $this->name_bn : (string) $this->name_en;
    }
}
