<?php

declare(strict_types=1);

namespace App\Modules\Crm\Services;

use App\Core\Contracts\ExportRules;
use Illuminate\Http\Request;

/**
 * ⭐ CRM চতুর্থ ফাঁক ৩০ — CRM-এর তালিকা নামাতে আলাদা চাবি `crm.export`, আর এক ফাইলে সর্বোচ্চ MAX_ROWS সারি
 * (Salesforce-এর "Export Reports" অনুমতি / HubSpot-এর export permission-এর মতো)। খাতা আর পাতা: [[CrmExportLogController]]।
 */
final class CrmExportRules implements ExportRules
{
    public const PERMISSION = 'crm.export';

    public const MAX_ROWS = 2000;

    public function for(Request $request): ?array
    {
        $route = (string) ($request->route()?->getName() ?? '');

        return str_starts_with($route, 'crm.') ? ['permission' => self::PERMISSION, 'max_rows' => self::MAX_ROWS] : null;
    }
}
