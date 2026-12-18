<?php

declare(strict_types=1);

namespace App\Core\Contracts;

use Illuminate\Http\Request;

/**
 * ⭐ একটা মডিউলের তালিকা-রপ্তানির নিজের নিয়ম — আলাদা চাবি আর সারির সীমা (CRM চতুর্থ ফাঁক ৩০; [[ExportListing]])।
 *
 * ⓘ সাধারণ চাবি (`system_admin.list.export`) আর খাতা ([[ExportJournal]]) আগের মতোই সবার; এটা তার ওপরে বাড়তি পাহারা।
 * ⓘ রপ্তানির ইঞ্জিন একটাই — মডিউল কেবল নিয়ম বলে, ফাইল বানায় না। কোনো নিয়ম না থাকলে [[NoExportRules]]।
 */
interface ExportRules
{
    /** @return array{permission: string, max_rows: int}|null এই অনুরোধের রপ্তানির বাড়তি নিয়ম, বা null */
    public function for(Request $request): ?array;
}
