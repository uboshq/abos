<?php

declare(strict_types=1);

namespace App\Core\Licence;

/**
 * ⭐ লাইসেন্সে এই মডিউল আছে কি না — মেনু, ওয়েবের দরজা আর ফোন তিনজনই এখানে জিজ্ঞেস করে
 * (সেলস ইন্টেলিজেন্সের পরিকল্পনা §১১ ধাপ ১, "শুধু সেলস ইন্টেলিজেন্স" সংস্করণ; মালিক, ২৮ নভেম্বর ২০২৬)।
 *
 * ⓘ এক উত্তর, এক জায়গায় — [[MenuSwitches::moduleIsOn()]]-এর একই কারণ: মেনু আর দরজার উত্তর আলাদা হলে একদিন
 *   মেনুতে নেই অথচ ঠিকানায় খোলে।
 * ⓘ তালা ঘুমিয়ে থাকলে (`abos.licence.enforced = false`, মালিকের নিজের সার্ভার) সব খোলা — আগের মতোই।
 * ⓘ কাগজ নেই বা অবৈধ হলে এখানে "হ্যাঁ": সেই ক্ষেত্রে গোটা ব্যবস্থাই লাইসেন্সের পাতায় যায়
 *   ([[RefuseWorkWithoutALicence]]) — দুই জায়গায় একই তালা দিলে বার্তা হত ভুল ("এই পর্দা বন্ধ" বনাম "লাইসেন্স নেই")।
 * ⛔ অপরিহার্য মডিউল সব সংস্করণে খোলা — প্রশাসন বন্ধ হলে লাইসেন্স বদলানোর পথও বন্ধ হত।
 */
final class LicensedModules
{
    public function __construct(private readonly LicenceReader $reader) {}

    public function covers(string $module, bool $essential = false): bool
    {
        if ($essential || ! (bool) config('abos.licence.enforced', false)) {
            return true;
        }

        // ⓘ মেয়াদ ফুরানো কাগজেও সংস্করণ খাটে — খাতা বের করার পথ খোলা থাকে, কিন্তু কেনা হয়নি এমন মডিউল খোলে না
        $licence = $this->reader->read()->licence;

        return $licence === null || $licence->covers($module);
    }
}
