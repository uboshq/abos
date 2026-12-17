<?php

declare(strict_types=1);

namespace App\Modules\Crm\Panels;

use App\Core\Contracts\ContributesPanels;
use App\Modules\Sales\Models\Lead;
use Illuminate\Database\Eloquent\Model;

/**
 * অন্যের পাতায় CRM-এর অংশ: লিডের পাতায় স্কোর আর একই লিড ([[PanelRegistry]] — বিক্রির পাতা CRM-এর নাম জানে না)।
 */
final class CrmPanels implements ContributesPanels
{
    public static function panelsFor(string $entity, Model $record): array
    {
        if ($entity === 'sales_lead' && $record instanceof Lead) {
            return [view('crm::lead.panel', ['lead' => $record])];
        }

        return [];
    }
}
