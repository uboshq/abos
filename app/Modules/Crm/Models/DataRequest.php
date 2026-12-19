<?php

declare(strict_types=1);

namespace App\Modules\Crm\Models;

use App\Core\Concerns\ScopedToUserDealers;
use App\Core\Concerns\BelongsToCompany;
use App\Core\Concerns\HasPublicId;
use App\Core\Concerns\IsAudited;
use App\Core\Concerns\ScopedToUserBranch;
use App\Core\Contracts\ShowsItselfForSigning;
use App\Modules\Customer\Models\Customer;
use Illuminate\Database\Eloquent\Model;

/**
 * গ্রাহকের ব্যক্তিগত তথ্যের অনুরোধ — দেখানো (export) বা মোছা (erase) ([[PersonalData]])।
 *
 * @property int $id
 * @property int $company_id
 * @property int $customer_id
 * @property string $request_no
 * @property string $kind
 * @property string $status
 * @property array<string, int>|null $result
 */
class DataRequest extends Model implements ShowsItselfForSigning
{
    use ScopedToUserDealers;
    use BelongsToCompany;
    use IsAudited;
    use ScopedToUserBranch;
    use HasPublicId;

    protected $table = 'crm_data_requests';

    protected $fillable = ['company_id', 'branch_id', 'request_no', 'customer_id', 'kind', 'status', 'asked_via', 'note', 'result', 'created_by', 'done_by', 'done_at'];

    protected function casts(): array
    {
        return ['result' => 'array', 'done_at' => 'datetime'];
    }

    public function drillDocumentNo(): string
    {
        return (string) $this->request_no;
    }

    public function drillLabel(): string
    {
        return __('crm::privacy.paper_title');
    }

    public function signingSheet(): array
    {
        $customer = Customer::query()->withoutGlobalScopes()->find($this->customer_id);

        return ['facts' => [
            ['label' => __('crm::privacy.customer'), 'value' => $customer?->drillLabel() ?? (string) $this->customer_id],
            ['label' => __('crm::privacy.kind'), 'value' => (string) __('crm::privacy.kinds.'.$this->kind)],
            ['label' => __('crm::privacy.asked_via'), 'value' => (string) __('crm::privacy.vias.'.$this->asked_via)],
            ['label' => __('crm::privacy.what_goes'), 'value' => (string) __('crm::privacy.erase_scope')],
        ], 'columns' => [], 'rows' => []];
    }
}
