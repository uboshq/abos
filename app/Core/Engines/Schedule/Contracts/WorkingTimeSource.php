<?php

declare(strict_types=1);

namespace App\Core\Engines\Schedule\Contracts;

use Carbon\CarbonImmutable;

/**
 * ⭐ সময়সূচি ইঞ্জিনের ডাটা-দরজা — শাখা কখন খোলা, কর্মী কখন কাজে। মডিউল দেয় (বিউটি: bw_branch_profiles, bw_branch_closures,
 * bw_shifts; ছুটি HR থেকে)।
 *
 * ⓘ সব জানালা UTC-তে, [শুরু, শেষ) — শেষটা খোলা।
 */
interface WorkingTimeSource
{
    /** শাখার খোলা সময় সেই দিনে (ছুটির দিনে খালি; রমজান/ঈদের আলাদা সময় এখানেই)। @return list<array{0:CarbonImmutable,1:CarbonImmutable}> */
    public function branchOpen(int $branchId, CarbonImmutable $day): array;

    /** কর্মীর কাজের সময় সেই দিনে সেই শাখায় — শিফট থেকে বিরতি, জুম্মা আর HR-এর ছুটি বাদ। @return list<array{0:CarbonImmutable,1:CarbonImmutable}> */
    public function professionalWindows(int $professionalId, int $branchId, CarbonImmutable $day): array;
}
