<?php

declare(strict_types=1);

namespace App\Modules\Service\Models;

use App\Core\Concerns\BelongsToCompany;
use App\Core\Concerns\HasPublicId;
use App\Core\Concerns\IsAudited;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/** ⭐ ফাঁক ১৪৮ — দোকানের একটা যন্ত্রপাতি; যার কাছে আছে = খোলা ধার ([[ToolLoan]])। */
class Tool extends Model
{
    use BelongsToCompany;
    use HasPublicId;
    use IsAudited;

    protected $table = 'svc_tools';

    protected $fillable = ['company_id', 'code', 'name', 'note', 'is_active', 'created_by'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }

    public function loans(): HasMany
    {
        return $this->hasMany(ToolLoan::class);
    }

    public function openLoan(): HasOne
    {
        return $this->hasOne(ToolLoan::class)->whereNull('back_at')->latestOfMany();
    }
}
