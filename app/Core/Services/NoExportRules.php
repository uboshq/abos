<?php

declare(strict_types=1);

namespace App\Core\Services;

use App\Core\Contracts\ExportRules;
use Illuminate\Http\Request;

/** কোনো মডিউলের বাড়তি রপ্তানি-নিয়ম নেই ([[ExportRules]]) */
final class NoExportRules implements ExportRules
{
    public function for(Request $request): ?array
    {
        return null;
    }
}
