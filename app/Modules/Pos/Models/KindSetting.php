<?php

declare(strict_types=1);

namespace App\Modules\Pos\Models;

use App\Core\Concerns\BelongsToCompany;
use App\Core\Concerns\HasPublicId;
use App\Core\Concerns\IsAudited;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * কোথায় কোন ধরন চালু — কোম্পানির সারি (শাখা ও কাউন্টার ফাঁকা), শাখার সারি, বা কাউন্টারের সারি ([[PackEngine::enabledKinds()]])।
 * নিচের স্তর না বদলালে উপরেরটা চলে: কাউন্টার > শাখা > কোম্পানি।
 */
class KindSetting extends Model
{
    use BelongsToCompany;
    use HasPublicId;
    use IsAudited;

    protected $table = 'pos_kind_settings';

    protected $fillable = ['company_id', 'branch_id', 'cash_till_id', 'business_kind_id', 'enabled', 'updated_by'];

    protected function casts(): array
    {
        return ['enabled' => 'boolean'];
    }

    public function kind(): BelongsTo
    {
        return $this->belongsTo(BusinessKind::class, 'business_kind_id');
    }
}
