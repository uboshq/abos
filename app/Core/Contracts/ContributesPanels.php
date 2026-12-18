<?php

declare(strict_types=1);

namespace App\Core\Contracts;

use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Model;

/**
 * অন্য মডিউলের রেকর্ডের পাতায় একটা পুরো অংশ ([[PanelRegistry]]) — `ContributesFacts`-এর বড় ভাই।
 *
 * ⓘ পাতা মডিউলের নাম জানে না: কেবল `<x-ui.record-panels entity="sales_lead" :record="$lead">` ডাকে।
 */
interface ContributesPanels
{
    /**
     * @param  string  $entity  পাতার নাম দেওয়া জিনিস — 'sales_lead'
     * @return list<View> চেনা না হলে খালি তালিকা
     */
    public static function panelsFor(string $entity, Model $record): array;
}
