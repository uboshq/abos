<?php

declare(strict_types=1);

namespace App\Core\Platform\Catalog;

/**
 * ⭐ মোবাইল/ট্যাবলেট/গ্যাজেটের ভেরিয়েন্ট — RAM/স্টোরেজ (যেমন 8GB/128GB, 8GB/256GB, 12GB/256GB) — মালিক, ১৬ ডিসেম্বর ২০২৬:
 *   "যত ধরনের মোবাইলের মডেল এবং ভেরিয়েন্ট আছে সবগুলাই রাখো … এক্সচেঞ্জের জন্য"। তাই নতুনের সাথে ২০১৯ থেকে চলা পুরনো মডেলও।
 *
 * সারির ছক: `ব্র্যান্ড|শ্রেণি|মডেল|ভেরিয়েন্ট` — শ্রেণি S = Smartphone, T = Tablet, F = Feature Phone, নাহলে পুরো নাম;
 *   ভেরিয়েন্ট কমা দিয়ে: `8/128` = 8GB RAM / 128GB, `128` = কেবল স্টোরেজ (iPhone), `1T` = 1TB, অন্য লেখা হুবহু (যেমন `41mm`)।
 * ⓘ বসায় `platform:catalog-seed` ([[PlatformCatalogSeed]]); আবার চালালে যা আছে তা ছোঁয় না। ⚠️ দাম নেই — প্ল্যাটফর্ম দল বসায়;
 *   বাজারভেদে ভেরিয়েন্ট আলাদা হতে পারে, প্ল্যাটফর্মের "ক্যাটালগ" পর্দায় ঠিক করা যায়।
 */
final class StartingVariants
{
    public const CATEGORY_CODES = ['S' => 'Smartphone', 'T' => 'Tablet', 'F' => 'Feature Phone'];

    public const ROWS = <<<'TXT'
Samsung|S|Galaxy A01|2/16
Samsung|S|Galaxy A02|2/32,3/32
Samsung|S|Galaxy A02s|3/32,4/64
Samsung|S|Galaxy A03|3/32,4/64,4/128
Samsung|S|Galaxy A03s|3/32,4/64
Samsung|S|Galaxy A03 Core|2/32
Samsung|S|Galaxy A04|3/32,4/64,4/128
Samsung|S|Galaxy A04s|3/32,4/64,4/128
Samsung|S|Galaxy A04e|3/32,3/64
Samsung|S|Galaxy A05|4/64,4/128,6/128
Samsung|S|Galaxy A05s|4/64,4/128,6/128
Samsung|S|Galaxy A06|4/64,4/128,6/128
Samsung|S|Galaxy A07|4/64,4/128,6/128
Samsung|S|Galaxy A10|2/32
Samsung|S|Galaxy A10s|2/32
Samsung|S|Galaxy A11|2/32,3/32
Samsung|S|Galaxy A12|4/64,4/128,6/128
Samsung|S|Galaxy A13|4/64,4/128,6/128
Samsung|S|Galaxy A14|4/64,4/128,6/128
Samsung|S|Galaxy A14 5G|4/64,4/128,6/128
Samsung|S|Galaxy A15|4/128,6/128,8/256
Samsung|S|Galaxy A15 5G|4/128,6/128,8/256
Samsung|S|Galaxy A16|4/128,6/128,8/256
Samsung|S|Galaxy A17|4/128,6/128,8/256
Samsung|S|Galaxy A20|3/32
Samsung|S|Galaxy A20s|3/32,4/64
Samsung|S|Galaxy A21s|4/64,6/128
Samsung|S|Galaxy A22|4/64,6/128
Samsung|S|Galaxy A23|4/64,6/128,8/128
Samsung|S|Galaxy A24|6/128,8/128
Samsung|S|Galaxy A25|6/128,8/128,8/256
Samsung|S|Galaxy A26|6/128,8/128,8/256
Samsung|S|Galaxy A30s|4/64,4/128
Samsung|S|Galaxy A31|4/128,6/128
Samsung|S|Galaxy A32|6/128,8/128
Samsung|S|Galaxy A33 5G|6/128,8/128
Samsung|S|Galaxy A34 5G|6/128,8/128,8/256
Samsung|S|Galaxy A35|6/128,8/128,8/256
Samsung|S|Galaxy A36|6/128,8/128,8/256,12/256
Samsung|S|Galaxy A50|4/64,6/128
Samsung|S|Galaxy A50s|4/128,6/128
Samsung|S|Galaxy A51|4/128,6/128,8/128
Samsung|S|Galaxy A52|6/128,8/128,8/256
Samsung|S|Galaxy A52s 5G|6/128,8/128,8/256
Samsung|S|Galaxy A53 5G|6/128,8/128,8/256
Samsung|S|Galaxy A54 5G|6/128,8/128,8/256
Samsung|S|Galaxy A55|8/128,8/256,12/256
Samsung|S|Galaxy A56|8/128,8/256,12/256
Samsung|S|Galaxy A70|6/128,8/128
Samsung|S|Galaxy A71|6/128,8/128
Samsung|S|Galaxy A72|6/128,8/128,8/256
Samsung|S|Galaxy A73 5G|6/128,8/128,8/256
Samsung|S|Galaxy M01|3/32
Samsung|S|Galaxy M11|3/32,4/64
Samsung|S|Galaxy M12|4/64,6/128
Samsung|S|Galaxy M13|4/64,6/128
Samsung|S|Galaxy M14|4/64,4/128,6/128
Samsung|S|Galaxy M15|4/128,6/128,8/128
Samsung|S|Galaxy M21|4/64,6/128
Samsung|S|Galaxy M31|6/64,6/128,8/128
Samsung|S|Galaxy M32|4/64,6/128
Samsung|S|Galaxy M33 5G|6/128,8/128
Samsung|S|Galaxy M34 5G|6/128,8/128
Samsung|S|Galaxy M35|6/128,8/128,8/256
Samsung|S|Galaxy M51|6/128,8/128
Samsung|S|Galaxy M52 5G|6/128,8/128
Samsung|S|Galaxy M53 5G|6/128,8/128
Samsung|S|Galaxy M55|8/128,8/256,12/256
Samsung|S|Galaxy F06|4/128,6/128
Samsung|S|Galaxy F15|4/128,6/128,8/128
Samsung|S|Galaxy F54|8/256
Samsung|S|Galaxy S10|8/128,8/512
Samsung|S|Galaxy S10e|6/128,8/256
Samsung|S|Galaxy S10+|8/128,8/512,12/1T
Samsung|S|Galaxy S10 Lite|8/128
Samsung|S|Galaxy Note10|8/256
Samsung|S|Galaxy Note10+|12/256,12/512
Samsung|S|Galaxy Note10 Lite|6/128,8/128
Samsung|S|Galaxy S20|8/128,12/128
Samsung|S|Galaxy S20+|8/128,12/128,12/512
Samsung|S|Galaxy S20 Ultra|12/128,16/512
Samsung|S|Galaxy S20 FE|6/128,8/128,8/256
Samsung|S|Galaxy Note20|8/256
Samsung|S|Galaxy Note20 Ultra|12/256,12/512
Samsung|S|Galaxy S21|8/128,8/256
Samsung|S|Galaxy S21+|8/128,8/256
Samsung|S|Galaxy S21 Ultra|12/128,12/256,16/512
Samsung|S|Galaxy S21 FE|6/128,8/128,8/256
Samsung|S|Galaxy S22|8/128,8/256
Samsung|S|Galaxy S22+|8/128,8/256
Samsung|S|Galaxy S22 Ultra|8/128,12/256,12/512,12/1T
Samsung|S|Galaxy S23|8/128,8/256,8/512
Samsung|S|Galaxy S23+|8/256,8/512
Samsung|S|Galaxy S23 Ultra|8/256,12/256,12/512,12/1T
Samsung|S|Galaxy S23 FE|8/128,8/256
Samsung|S|Galaxy S24|8/128,8/256,8/512
Samsung|S|Galaxy S24+|12/256,12/512
Samsung|S|Galaxy S24 Ultra|12/256,12/512,12/1T
Samsung|S|Galaxy S24 FE|8/128,8/256,8/512
Samsung|S|Galaxy S25|12/128,12/256,12/512
Samsung|S|Galaxy S25+|12/256,12/512
Samsung|S|Galaxy S25 Ultra|12/256,12/512,16/1T
Samsung|S|Galaxy S25 Edge|12/256,12/512
Samsung|S|Galaxy S25 FE|8/128,8/256,8/512
Samsung|S|Galaxy Z Flip3|8/128,8/256
Samsung|S|Galaxy Z Fold3|12/256,12/512
Samsung|S|Galaxy Z Flip4|8/128,8/256,8/512
Samsung|S|Galaxy Z Fold4|12/256,12/512,12/1T
Samsung|S|Galaxy Z Flip5|8/256,8/512
Samsung|S|Galaxy Z Fold5|12/256,12/512,12/1T
Samsung|S|Galaxy Z Flip6|12/256,12/512
Samsung|S|Galaxy Z Fold6|12/256,12/512,12/1T
Samsung|S|Galaxy Z Flip7|12/256,12/512
Samsung|S|Galaxy Z Flip7 FE|8/128,8/256
Samsung|S|Galaxy Z Fold7|12/256,12/512,16/1T
Samsung|T|Galaxy Tab A7 Lite|3/32,4/64
Samsung|T|Galaxy Tab A7|3/32,3/64
Samsung|T|Galaxy Tab A8|3/32,4/64,4/128
Samsung|T|Galaxy Tab A9|4/64,8/128
Samsung|T|Galaxy Tab A9+|4/64,8/128
Samsung|T|Galaxy Tab S6 Lite|4/64,4/128
Samsung|T|Galaxy Tab S9 FE|6/128,8/256
Samsung|T|Galaxy Tab S10 FE|8/128,12/256
Samsung|T|Galaxy Tab S9|8/128,12/256
Samsung|T|Galaxy Tab S10+|12/256,12/512
Samsung|T|Galaxy Tab S10 Ultra|12/256,12/512,16/1T
Redmi|S|Redmi 9|3/32,4/64
Redmi|S|Redmi 9A|2/32,3/32
Redmi|S|Redmi 9C|2/32,3/64,4/128
Redmi|S|Redmi 9T|4/64,4/128,6/128
Redmi|S|Redmi 9 Power|4/64,4/128,6/128
Redmi|S|Redmi 10|4/64,4/128,6/128
Redmi|S|Redmi 10A|2/32,3/64,4/128
Redmi|S|Redmi 10C|3/64,4/64,4/128
Redmi|S|Redmi 10 2022|4/64,4/128,6/128
Redmi|S|Redmi 12|4/128,6/128,8/128,8/256
Redmi|S|Redmi 12C|3/32,4/64,4/128,6/128
Redmi|S|Redmi 13|6/128,8/128,8/256
Redmi|S|Redmi 13C|4/128,6/128,8/256
Redmi|S|Redmi 14C|4/128,6/128,8/256
Redmi|S|Redmi 15|6/128,8/256
Redmi|S|Redmi 15C|4/128,6/128,8/256
Redmi|S|Redmi A1|2/32
Redmi|S|Redmi A1+|2/32,3/32
Redmi|S|Redmi A2|2/32,2/64,3/64
Redmi|S|Redmi A2+|2/32,2/64
Redmi|S|Redmi A3|3/64,4/128
Redmi|S|Redmi A3x|3/64,4/128
Redmi|S|Redmi A5|3/64,4/128
Redmi|S|Redmi Note 8|3/32,4/64,6/128
Redmi|S|Redmi Note 8 Pro|6/64,6/128,8/128
Redmi|S|Redmi Note 9|3/64,4/128
Redmi|S|Redmi Note 9S|4/64,6/128
Redmi|S|Redmi Note 9 Pro|6/64,6/128
Redmi|S|Redmi Note 10|4/64,4/128,6/128
Redmi|S|Redmi Note 10S|6/64,6/128,8/128
Redmi|S|Redmi Note 10 Pro|6/64,6/128,8/128
Redmi|S|Redmi Note 11|4/64,4/128,6/128
Redmi|S|Redmi Note 11S|6/64,6/128,8/128
Redmi|S|Redmi Note 11 Pro|6/64,6/128,8/128
Redmi|S|Redmi Note 11 Pro+ 5G|6/128,8/128,8/256
Redmi|S|Redmi Note 12|4/64,4/128,6/128,8/128
Redmi|S|Redmi Note 12S|6/128,8/128,8/256
Redmi|S|Redmi Note 12 Pro|6/128,8/128,8/256
Redmi|S|Redmi Note 12 Pro+ 5G|8/256,12/256
Redmi|S|Redmi Note 13|6/128,8/128,8/256
Redmi|S|Redmi Note 13 5G|6/128,8/256
Redmi|S|Redmi Note 13 Pro|8/128,8/256,12/512
Redmi|S|Redmi Note 13 Pro 5G|8/256,12/256,12/512
Redmi|S|Redmi Note 13 Pro+ 5G|8/256,12/256,12/512
Redmi|S|Redmi Note 14|6/128,8/128,8/256
Redmi|S|Redmi Note 14 5G|6/128,8/256
Redmi|S|Redmi Note 14 Pro|8/256,12/256,12/512
Redmi|S|Redmi Note 14 Pro 5G|8/256,12/256,12/512
Redmi|S|Redmi Note 14 Pro+|8/256,12/256,12/512
Redmi|S|Redmi Note 14S|8/256
Redmi|S|Redmi Note 15|6/128,8/256
Redmi|S|Redmi Note 15 Pro|8/256,12/256,12/512
Redmi|S|Redmi Note 15 Pro+|8/256,12/256,12/512
Xiaomi|S|Xiaomi 11T|8/128,8/256
Xiaomi|S|Xiaomi 11T Pro|8/128,8/256,12/256
Xiaomi|S|Xiaomi 11 Lite 5G NE|6/128,8/128,8/256
Xiaomi|S|Xiaomi 12|8/128,8/256,12/256
Xiaomi|S|Xiaomi 12 Lite|6/128,8/128,8/256
Xiaomi|S|Xiaomi 12T|8/128,8/256
Xiaomi|S|Xiaomi 12T Pro|8/256,12/256
Xiaomi|S|Xiaomi 13|8/256,12/256
Xiaomi|S|Xiaomi 13 Lite|8/128,8/256
Xiaomi|S|Xiaomi 13T|8/256,12/256
Xiaomi|S|Xiaomi 13T Pro|12/256,12/512,16/1T
Xiaomi|S|Xiaomi 14|12/256,12/512
Xiaomi|S|Xiaomi 14 Ultra|16/512
Xiaomi|S|Xiaomi 14T|12/256,12/512
Xiaomi|S|Xiaomi 14T Pro|12/256,12/512,12/1T
Xiaomi|S|Xiaomi 15|12/256,12/512
Xiaomi|S|Xiaomi 15 Ultra|16/512,16/1T
Xiaomi|S|Xiaomi 15T|12/256,12/512
Xiaomi|S|Xiaomi 15T Pro|12/256,12/512,12/1T
Xiaomi|T|Redmi Pad|3/64,4/128,6/128
Xiaomi|T|Redmi Pad SE|4/128,6/128,8/256
Xiaomi|T|Redmi Pad SE 8.7|4/64,4/128,6/128
Xiaomi|T|Redmi Pad Pro|6/128,8/128,8/256
Xiaomi|T|Redmi Pad 2|4/128,6/128,8/256
Xiaomi|T|Xiaomi Pad 6|6/128,8/128,8/256
Xiaomi|T|Xiaomi Pad 7|8/128,8/256,12/256
POCO|S|POCO C3|3/32,4/64
POCO|S|POCO C31|3/32,4/64
POCO|S|POCO C40|3/32,4/64
POCO|S|POCO C51|4/64,6/128
POCO|S|POCO C55|4/64,6/128
POCO|S|POCO C61|3/64,4/64,6/128
POCO|S|POCO C65|6/128,8/256
POCO|S|POCO C75|6/128,8/256
POCO|S|POCO M3|4/64,4/128
POCO|S|POCO M3 Pro 5G|4/64,6/128
POCO|S|POCO M4 Pro|6/128,8/256
POCO|S|POCO M5|4/64,4/128,6/128
POCO|S|POCO M5s|4/64,4/128,6/128
POCO|S|POCO M6|6/128,8/256
POCO|S|POCO M6 Pro|8/256,12/512
POCO|S|POCO M7|6/128,8/256
POCO|S|POCO M7 Pro|8/256,12/256
POCO|S|POCO X3 NFC|6/64,6/128
POCO|S|POCO X3 Pro|6/128,8/256
POCO|S|POCO X4 Pro 5G|6/128,8/256
POCO|S|POCO X5 5G|6/128,8/256
POCO|S|POCO X5 Pro|6/128,8/256
POCO|S|POCO X6|8/256,12/256,12/512
POCO|S|POCO X6 Pro|8/256,12/512
POCO|S|POCO X7|8/256,12/512
POCO|S|POCO X7 Pro|8/256,12/256,12/512
POCO|S|POCO F3|6/128,8/256
POCO|S|POCO F4|6/128,8/256
POCO|S|POCO F5|8/256,12/256
POCO|S|POCO F5 Pro|8/256,12/256,12/512
POCO|S|POCO F6|8/256,12/512
POCO|S|POCO F6 Pro|12/256,12/512,16/1T
POCO|S|POCO F7|12/256,12/512
POCO|S|POCO F7 Pro|12/256,12/512
POCO|S|POCO F7 Ultra|12/256,16/512
realme|S|realme C11|2/32
realme|S|realme C11 2021|2/32,4/64
realme|S|realme C15|3/32,4/64,4/128
realme|S|realme C17|6/128
realme|S|realme C20|2/32
realme|S|realme C21|3/32,4/64
realme|S|realme C21Y|3/32,4/64
realme|S|realme C25|4/64,4/128
realme|S|realme C25s|4/64,4/128
realme|S|realme C25Y|4/64,4/128
realme|S|realme C30|2/32,3/32,4/64
realme|S|realme C30s|2/32,3/64,4/64
realme|S|realme C31|3/32,4/64
realme|S|realme C33|3/32,4/64,4/128
realme|S|realme C35|4/64,4/128
realme|S|realme C51|4/64,4/128,6/128
realme|S|realme C53|4/128,6/128,8/256
realme|S|realme C55|6/128,8/256
realme|S|realme C61|4/64,4/128,6/128,8/128
realme|S|realme C63|4/128,6/128,8/128,8/256
realme|S|realme C65|6/128,8/128,8/256
realme|S|realme C67|6/128,8/128,8/256
realme|S|realme C71|4/64,4/128,6/128,8/256
realme|S|realme C75|6/128,8/128,8/256
realme|S|realme Note 50|3/64,4/128
realme|S|realme Note 60|4/64,4/128,6/128
realme|S|realme Note 60x|3/64,4/64
realme|S|realme 5|3/32,4/64,4/128
realme|S|realme 5i|3/32,4/64
realme|S|realme 5 Pro|4/64,6/64,8/128
realme|S|realme 6|4/64,6/128,8/128
realme|S|realme 6i|4/64,6/128
realme|S|realme 6 Pro|6/64,6/128,8/128
realme|S|realme 7|6/64,8/128
realme|S|realme 7i|4/64,4/128,8/128
realme|S|realme 7 Pro|6/128,8/128
realme|S|realme 8|4/128,6/128,8/128
realme|S|realme 8i|4/64,6/128
realme|S|realme 8 Pro|6/128,8/128
realme|S|realme 9|6/128,8/128
realme|S|realme 9i|4/64,4/128,6/128
realme|S|realme 9 Pro|6/128,8/128
realme|S|realme 9 Pro+|6/128,8/128,8/256
realme|S|realme 10|4/64,8/128,8/256
realme|S|realme 10 Pro|6/128,8/128,8/256
realme|S|realme 10 Pro+|6/128,8/128,8/256,12/256
realme|S|realme 11|8/128,8/256
realme|S|realme 11 Pro|8/128,8/256,12/256
realme|S|realme 11 Pro+|8/256,12/256
realme|S|realme 11x 5G|6/128,8/128
realme|S|realme 12|8/128,8/256
realme|S|realme 12+|8/128,8/256
realme|S|realme 12 Pro|8/128,8/256
realme|S|realme 12 Pro+|8/256,12/256,12/512
realme|S|realme 13|8/128,8/256,12/256
realme|S|realme 13+|8/256,12/256
realme|S|realme 13 Pro|8/128,8/256,12/512
realme|S|realme 13 Pro+|8/256,12/256,12/512
realme|S|realme 14|8/256,12/256
realme|S|realme 14x|6/128,8/128,8/256
realme|S|realme 14 Pro|8/128,8/256,12/256
realme|S|realme 14 Pro+|8/128,8/256,12/256,12/512
realme|S|realme 15|8/128,8/256,12/256
realme|S|realme 15 Pro|8/128,8/256,12/256,12/512
realme|S|realme 15T|8/128,8/256
realme|S|realme Narzo 50i|2/32,4/64
realme|S|realme Narzo 50A|4/64,4/128
realme|S|realme Narzo 50|4/64,6/128
realme|S|realme GT Master Edition|6/128,8/128,8/256
realme|S|realme GT 2|8/128,12/256
realme|S|realme GT 2 Pro|8/128,12/256
realme|S|realme GT 6|8/256,12/256,16/512
realme|S|realme GT 7|12/256,12/512
realme|S|realme GT 7 Pro|12/256,16/512
realme|T|realme Pad|3/32,4/64,6/128
realme|T|realme Pad Mini|3/32,4/64
realme|T|realme Pad 2|6/128,8/256
OPPO|S|OPPO A1k|2/32
OPPO|S|OPPO A5s|2/32,3/32,4/64
OPPO|S|OPPO A5 2020|3/64,4/128
OPPO|S|OPPO A9 2020|4/128,8/128
OPPO|S|OPPO A11k|2/32
OPPO|S|OPPO A12|3/32,4/64
OPPO|S|OPPO A15|2/32,3/32
OPPO|S|OPPO A15s|4/64
OPPO|S|OPPO A16|3/32,4/64
OPPO|S|OPPO A16e|3/32,4/64
OPPO|S|OPPO A16k|3/32,4/64
OPPO|S|OPPO A17|4/64
OPPO|S|OPPO A17k|3/64
OPPO|S|OPPO A18|4/64,4/128
OPPO|S|OPPO A31|4/64,6/128
OPPO|S|OPPO A33|3/32,4/64
OPPO|S|OPPO A38|4/128,6/128
OPPO|S|OPPO A53|4/64,4/128,6/128
OPPO|S|OPPO A54|4/64,4/128,6/128
OPPO|S|OPPO A55|4/64,4/128,6/128
OPPO|S|OPPO A57|3/64,4/64,4/128
OPPO|S|OPPO A58|6/128,8/128
OPPO|S|OPPO A59 5G|4/128,6/128
OPPO|S|OPPO A60|4/128,6/128,8/128,8/256
OPPO|S|OPPO A74|4/128,6/128
OPPO|S|OPPO A76|4/128,6/128
OPPO|S|OPPO A77|4/64,4/128
OPPO|S|OPPO A77s|8/128
OPPO|S|OPPO A78|8/128,8/256
OPPO|S|OPPO A79 5G|8/128,8/256
OPPO|S|OPPO A95|8/128
OPPO|S|OPPO A96|6/128,8/128
OPPO|S|OPPO A98 5G|8/256
OPPO|S|OPPO A3|4/128,6/128,8/256
OPPO|S|OPPO A3x|4/64,4/128
OPPO|S|OPPO A3 Pro|8/128,8/256
OPPO|S|OPPO A5|4/128,6/128,8/256
OPPO|S|OPPO A5x|4/64,4/128
OPPO|S|OPPO A5 Pro|8/128,8/256,12/256
OPPO|S|OPPO A6 Pro|8/256,12/256
OPPO|S|OPPO F11|4/64,6/128
OPPO|S|OPPO F11 Pro|6/64,6/128
OPPO|S|OPPO F17|6/128,8/128
OPPO|S|OPPO F17 Pro|8/128
OPPO|S|OPPO F19|6/128
OPPO|S|OPPO F19 Pro|8/128,8/256
OPPO|S|OPPO F21 Pro|8/128
OPPO|S|OPPO F25 Pro|8/128,8/256
OPPO|S|OPPO Reno2 F|6/128,8/128
OPPO|S|OPPO Reno3|8/128
OPPO|S|OPPO Reno4|8/128
OPPO|S|OPPO Reno5|8/128
OPPO|S|OPPO Reno6|8/128
OPPO|S|OPPO Reno7|8/128
OPPO|S|OPPO Reno7 Z 5G|8/128
OPPO|S|OPPO Reno8 T|8/128,8/256
OPPO|S|OPPO Reno8|8/128,8/256
OPPO|S|OPPO Reno10 5G|8/256
OPPO|S|OPPO Reno10 Pro 5G|12/256
OPPO|S|OPPO Reno11 F 5G|8/256
OPPO|S|OPPO Reno11 5G|8/256,12/256
OPPO|S|OPPO Reno12 F|8/256,12/256
OPPO|S|OPPO Reno12 F 5G|8/256,12/256
OPPO|S|OPPO Reno12 5G|12/256,12/512
OPPO|S|OPPO Reno12 Pro 5G|12/256,12/512
OPPO|S|OPPO Reno13 F|8/256,12/256
OPPO|S|OPPO Reno13|8/256,12/256,12/512
OPPO|S|OPPO Reno13 Pro|12/256,12/512
OPPO|S|OPPO Reno14 F|8/256,12/256
OPPO|S|OPPO Reno14|12/256,12/512
OPPO|S|OPPO Reno14 Pro|12/256,12/512
OPPO|S|OPPO Find X8|12/256,16/512
OPPO|S|OPPO Find X8 Pro|16/512
OPPO|S|OPPO Find N3 Flip|12/256
OPPO|T|OPPO Pad Air|4/64,4/128
OPPO|T|OPPO Pad Neo|6/128,8/128
vivo|S|vivo Y01|2/32,3/32
vivo|S|vivo Y02|2/32,3/32
vivo|S|vivo Y02s|3/32,3/64
vivo|S|vivo Y03|3/64,4/64,4/128
vivo|S|vivo Y04|4/64,4/128
vivo|S|vivo Y11|3/32
vivo|S|vivo Y12|3/32,3/64
vivo|S|vivo Y12s|3/32
vivo|S|vivo Y15s|3/32
vivo|S|vivo Y16|3/32,4/64,4/128
vivo|S|vivo Y17s|4/64,4/128,6/128
vivo|S|vivo Y18|4/64,4/128,6/128
vivo|S|vivo Y19s|4/64,4/128,6/128
vivo|S|vivo Y20|3/64,4/64
vivo|S|vivo Y20s|4/128
vivo|S|vivo Y21|4/64,4/128
vivo|S|vivo Y21T|4/64,4/128
vivo|S|vivo Y22|4/64,4/128,6/128
vivo|S|vivo Y27|6/128
vivo|S|vivo Y28|4/128,6/128,8/128,8/256
vivo|S|vivo Y29|4/128,6/128,8/128,8/256
vivo|S|vivo Y30|4/64,4/128
vivo|S|vivo Y33s|8/128
vivo|S|vivo Y35|8/128
vivo|S|vivo Y36|8/128,8/256
vivo|S|vivo Y39|8/128,8/256
vivo|S|vivo Y51|4/128,8/128
vivo|S|vivo Y53s|8/128
vivo|S|vivo Y100|8/128,8/256
vivo|S|vivo Y200|8/128,8/256
vivo|S|vivo Y300|8/128,8/256
vivo|S|vivo V15|6/64,8/128
vivo|S|vivo V17|8/128
vivo|S|vivo V19|8/128
vivo|S|vivo V20|8/128
vivo|S|vivo V21|8/128
vivo|S|vivo V23|8/128,12/256
vivo|S|vivo V23e|8/128
vivo|S|vivo V25|8/128,8/256
vivo|S|vivo V25e|8/128
vivo|S|vivo V27|8/256,12/256
vivo|S|vivo V27e|8/256
vivo|S|vivo V29|8/256,12/256,12/512
vivo|S|vivo V29e|8/256
vivo|S|vivo V30|8/256,12/256,12/512
vivo|S|vivo V30e|8/256,12/256
vivo|S|vivo V40|8/256,12/256,12/512
vivo|S|vivo V40 Lite|8/256,12/256
vivo|S|vivo V40e|8/128,8/256
vivo|S|vivo V50|8/256,12/256,12/512
vivo|S|vivo V50 Lite|8/256,12/256
vivo|S|vivo V50e|8/128,8/256
vivo|S|vivo V60|8/256,12/256,12/512
vivo|S|vivo V60 Lite|8/256,12/256
vivo|S|vivo X60 Pro|12/256
vivo|S|vivo X70 Pro|8/128,12/256
vivo|S|vivo X80|8/128,12/256
vivo|S|vivo X90|8/256,12/256
vivo|S|vivo X100|12/256,16/512
vivo|S|vivo X200|12/256,16/512
vivo|S|vivo X200 Pro|16/512
vivo|S|vivo X Fold3 Pro|16/512
vivo|T|vivo Pad 2|8/128,12/256
iQOO|S|iQOO Z6|4/128,6/128,8/128
iQOO|S|iQOO Z7|6/128,8/128
iQOO|S|iQOO Z9|8/128,8/256,12/256
iQOO|S|iQOO Z9x|4/128,6/128,8/128
iQOO|S|iQOO Z10|8/128,8/256,12/256
iQOO|S|iQOO Neo 9 Pro|8/256,12/256
iQOO|S|iQOO 12|12/256,16/512
iQOO|S|iQOO 13|12/256,16/512
Infinix|S|Infinix Smart 5|2/32,3/64
Infinix|S|Infinix Smart 6|2/32,3/64
Infinix|S|Infinix Smart 6 HD|2/32
Infinix|S|Infinix Smart 6 Plus|3/64
Infinix|S|Infinix Smart 7|3/64,4/64,4/128
Infinix|S|Infinix Smart 7 HD|2/64
Infinix|S|Infinix Smart 8|3/64,4/64,4/128
Infinix|S|Infinix Smart 8 HD|3/64
Infinix|S|Infinix Smart 8 Plus|4/128
Infinix|S|Infinix Smart 9|3/64,4/128
Infinix|S|Infinix Smart 9 HD|3/64
Infinix|S|Infinix Smart 10|3/64,4/128
Infinix|S|Infinix Hot 10|4/64,6/128
Infinix|S|Infinix Hot 10 Play|2/32,4/64
Infinix|S|Infinix Hot 10S|4/64,6/128
Infinix|S|Infinix Hot 11|4/64,4/128
Infinix|S|Infinix Hot 11 Play|4/64
Infinix|S|Infinix Hot 11S|4/64,6/128
Infinix|S|Infinix Hot 12|4/64,6/128
Infinix|S|Infinix Hot 12 Play|4/64,6/128
Infinix|S|Infinix Hot 12i|4/64
Infinix|S|Infinix Hot 20|4/64,6/128
Infinix|S|Infinix Hot 20i|4/64,4/128
Infinix|S|Infinix Hot 20 Play|4/64
Infinix|S|Infinix Hot 30|4/128,8/128,8/256
Infinix|S|Infinix Hot 30i|4/64,4/128,8/128
Infinix|S|Infinix Hot 30 Play|4/64,8/128
Infinix|S|Infinix Hot 40|8/128,8/256
Infinix|S|Infinix Hot 40i|4/128,8/128,8/256
Infinix|S|Infinix Hot 40 Pro|8/256
Infinix|S|Infinix Hot 50|6/128,8/128,8/256
Infinix|S|Infinix Hot 50i|4/128,6/128,8/256
Infinix|S|Infinix Hot 50 Pro|8/128,8/256
Infinix|S|Infinix Hot 50 Pro+|8/256
Infinix|S|Infinix Hot 60|8/128,8/256
Infinix|S|Infinix Hot 60i|4/128,6/128,8/128,8/256
Infinix|S|Infinix Note 10|4/64,6/128
Infinix|S|Infinix Note 10 Pro|6/128,8/128
Infinix|S|Infinix Note 11|4/64,6/128
Infinix|S|Infinix Note 11 Pro|8/128
Infinix|S|Infinix Note 12|4/64,6/128,8/128
Infinix|S|Infinix Note 12 G96|8/128
Infinix|S|Infinix Note 12 Pro|8/256
Infinix|S|Infinix Note 30|8/128,8/256
Infinix|S|Infinix Note 30 Pro|8/256
Infinix|S|Infinix Note 40|8/256
Infinix|S|Infinix Note 40 Pro|8/256,12/256
Infinix|S|Infinix Note 50|8/256
Infinix|S|Infinix Note 50 Pro|8/256,12/256
Infinix|S|Infinix Note 50s|8/128,8/256
Infinix|S|Infinix Zero 30|8/256,12/256
Infinix|S|Infinix Zero 40|12/256,12/512
Infinix|S|Infinix GT 20 Pro|8/256,12/256
Infinix|S|Infinix GT 30 Pro|8/256,12/256,12/512
Infinix|T|Infinix XPad|4/128,8/128,8/256
Tecno|S|Tecno Spark 6 Go|2/32,3/64
Tecno|S|Tecno Spark 7|2/32,3/64,4/64
Tecno|S|Tecno Spark 8|2/32,3/64
Tecno|S|Tecno Spark 8C|2/32,3/64,4/64
Tecno|S|Tecno Spark 9|4/64,4/128
Tecno|S|Tecno Spark 10|4/128,8/128
Tecno|S|Tecno Spark 10C|4/64,4/128,8/128
Tecno|S|Tecno Spark 10 Pro|8/128,8/256
Tecno|S|Tecno Spark 20|8/128,8/256
Tecno|S|Tecno Spark 20C|4/128,8/128
Tecno|S|Tecno Spark 20 Pro|8/256
Tecno|S|Tecno Spark 20 Pro+|8/256
Tecno|S|Tecno Spark Go 2022|2/32
Tecno|S|Tecno Spark Go 2023|3/32,3/64,4/64
Tecno|S|Tecno Spark Go 2024|3/64,4/64,4/128
Tecno|S|Tecno Spark Go 1|3/64,4/64,4/128
Tecno|S|Tecno Spark Go 2|3/64,4/64,4/128
Tecno|S|Tecno Spark 30C|4/128,8/128,8/256
Tecno|S|Tecno Spark 30|8/128,8/256
Tecno|S|Tecno Spark 30 Pro|8/128,8/256
Tecno|S|Tecno Spark 40|4/128,8/128,8/256
Tecno|S|Tecno Spark 40 Pro|8/128,8/256
Tecno|S|Tecno Pop 5|2/32
Tecno|S|Tecno Pop 7|2/32,2/64,3/64
Tecno|S|Tecno Pop 8|3/64,4/64,4/128
Tecno|S|Tecno Pop 9|3/64,4/128
Tecno|S|Tecno Pova 2|4/64,6/128
Tecno|S|Tecno Pova 4|8/128
Tecno|S|Tecno Pova 5|8/128,8/256
Tecno|S|Tecno Pova 6 Pro|8/256,12/256
Tecno|S|Tecno Pova 7|8/128,8/256
Tecno|S|Tecno Camon 17|6/128
Tecno|S|Tecno Camon 18|6/128,8/128
Tecno|S|Tecno Camon 19|6/128,8/128
Tecno|S|Tecno Camon 20|8/256
Tecno|S|Tecno Camon 20 Pro|8/256
Tecno|S|Tecno Camon 30|8/256,12/256
Tecno|S|Tecno Camon 30 Pro|12/256,12/512
Tecno|S|Tecno Camon 40|8/256
Tecno|S|Tecno Camon 40 Pro|8/256,12/256
itel|S|itel A23 Pro|1/8,2/32
itel|S|itel A26|2/32
itel|S|itel A27|2/32
itel|S|itel A49|2/32
itel|S|itel A05s|2/32,4/64
itel|S|itel A50|2/64,3/64,4/128
itel|S|itel A70|3/64,3/128,4/128,4/256
itel|S|itel A80|3/64,4/128
itel|S|itel A90|4/64,4/128
itel|S|itel A95|4/128,6/128
itel|S|itel P40|2/32,4/64,4/128
itel|S|itel P55|4/64,8/128,8/256
itel|S|itel P65|4/128,8/128
itel|S|itel S23|4/64,8/128
itel|S|itel S24|8/128,8/256
itel|S|itel S25|4/128,8/128,8/256
itel|S|itel Vision 3|2/32,3/64
Apple|S|iPhone 11|64,128,256
Apple|S|iPhone 11 Pro|64,256,512
Apple|S|iPhone 11 Pro Max|64,256,512
Apple|S|iPhone SE (2020)|64,128,256
Apple|S|iPhone 12 mini|64,128,256
Apple|S|iPhone 12|64,128,256
Apple|S|iPhone 12 Pro|128,256,512
Apple|S|iPhone 12 Pro Max|128,256,512
Apple|S|iPhone 13 mini|128,256,512
Apple|S|iPhone 13|128,256,512
Apple|S|iPhone 13 Pro|128,256,512,1T
Apple|S|iPhone 13 Pro Max|128,256,512,1T
Apple|S|iPhone SE (2022)|64,128,256
Apple|S|iPhone 14|128,256,512
Apple|S|iPhone 14 Plus|128,256,512
Apple|S|iPhone 14 Pro|128,256,512,1T
Apple|S|iPhone 14 Pro Max|128,256,512,1T
Apple|S|iPhone 15|128,256,512
Apple|S|iPhone 15 Plus|128,256,512
Apple|S|iPhone 15 Pro|128,256,512,1T
Apple|S|iPhone 15 Pro Max|256,512,1T
Apple|S|iPhone 16|128,256,512
Apple|S|iPhone 16 Plus|128,256,512
Apple|S|iPhone 16 Pro|128,256,512,1T
Apple|S|iPhone 16 Pro Max|256,512,1T
Apple|S|iPhone 16e|128,256,512
Apple|S|iPhone 17|256,512
Apple|S|iPhone Air|256,512,1T
Apple|S|iPhone 17 Pro|256,512,1T
Apple|S|iPhone 17 Pro Max|256,512,1T,2T
Apple|T|iPad (9th Gen)|64,256
Apple|T|iPad (10th Gen)|64,256
Apple|T|iPad (A16)|128,256,512
Apple|T|iPad mini (6th Gen)|64,256
Apple|T|iPad mini (A17 Pro)|128,256,512
Apple|T|iPad Air (M2)|128,256,512,1T
Apple|T|iPad Air (M3)|128,256,512,1T
Apple|T|iPad Pro 11 (M4)|256,512,1T,2T
Apple|T|iPad Pro 13 (M4)|256,512,1T,2T
Honor|S|Honor X5|2/32
Honor|S|Honor X5 Plus|4/64
Honor|S|Honor X5b|4/64,4/128
Honor|S|Honor X6|4/64,4/128
Honor|S|Honor X6a|4/128,6/128
Honor|S|Honor X6b|4/128,6/128,6/256
Honor|S|Honor X6c|4/128,6/128
Honor|S|Honor X7|4/128
Honor|S|Honor X7a|4/128,6/128
Honor|S|Honor X7b|6/128,8/128,8/256
Honor|S|Honor X7c|6/128,8/256
Honor|S|Honor X8|6/128,8/128
Honor|S|Honor X8a|6/128,8/128
Honor|S|Honor X8b|8/128,8/256
Honor|S|Honor X8c|8/256
Honor|S|Honor X9a|8/256
Honor|S|Honor X9b|8/256,12/256
Honor|S|Honor X9c|8/256,12/256
Honor|S|Honor 90|8/256,12/512
Honor|S|Honor 90 Lite|8/256
Honor|S|Honor 200|8/256,12/512
Honor|S|Honor 200 Lite|8/256
Honor|S|Honor 400|8/256,12/512
Honor|S|Honor 400 Lite|8/256
Honor|S|Honor Magic6 Pro|12/512
Honor|T|Honor Pad X8a|4/64,4/128
Honor|T|Honor Pad X9|4/128,7/128
OnePlus|S|OnePlus 7T|8/128,8/256
OnePlus|S|OnePlus 8|8/128,12/256
OnePlus|S|OnePlus 8T|8/128,12/256
OnePlus|S|OnePlus 9|8/128,12/256
OnePlus|S|OnePlus 9 Pro|8/128,12/256
OnePlus|S|OnePlus 10 Pro|8/128,12/256
OnePlus|S|OnePlus 10R|8/128,12/256
OnePlus|S|OnePlus 11|8/128,16/256
OnePlus|S|OnePlus 11R|8/128,16/256
OnePlus|S|OnePlus 12|12/256,16/512
OnePlus|S|OnePlus 12R|8/128,16/256
OnePlus|S|OnePlus 13|12/256,16/512
OnePlus|S|OnePlus 13R|12/256,16/512
OnePlus|S|OnePlus 13s|12/256,12/512
OnePlus|S|OnePlus Nord 2|8/128,12/256
OnePlus|S|OnePlus Nord CE 2|6/128,8/128
OnePlus|S|OnePlus Nord CE 3|8/128,12/256
OnePlus|S|OnePlus Nord CE 3 Lite|8/128,8/256
OnePlus|S|OnePlus Nord CE 4|8/128,8/256
OnePlus|S|OnePlus Nord CE 4 Lite|8/128,8/256
OnePlus|S|OnePlus Nord CE 5|8/128,8/256,12/256
OnePlus|S|OnePlus Nord 3|8/128,16/256
OnePlus|S|OnePlus Nord 4|8/128,8/256,12/256
OnePlus|S|OnePlus Nord 5|8/256,12/256,12/512
OnePlus|T|OnePlus Pad|8/128,12/256
OnePlus|T|OnePlus Pad Go|8/128,8/256
Motorola|S|moto e13|2/64,4/64
Motorola|S|moto e14|2/64,4/64
Motorola|S|moto e20|2/32
Motorola|S|moto e22|3/32,4/64
Motorola|S|moto e32|4/64
Motorola|S|moto e40|4/64
Motorola|S|moto g04|4/64,8/128
Motorola|S|moto g05|4/64,4/128,8/128
Motorola|S|moto g13|4/64,4/128
Motorola|S|moto g14|4/128,8/128
Motorola|S|moto g15|4/128,8/256
Motorola|S|moto g22|4/64,4/128
Motorola|S|moto g24|4/128,8/128
Motorola|S|moto g32|4/64,6/128,8/128
Motorola|S|moto g34|4/64,8/128
Motorola|S|moto g35|4/128,8/128
Motorola|S|moto g45|4/128,8/128
Motorola|S|moto g54|8/128,12/256
Motorola|S|moto g64|8/128,12/256
Motorola|S|moto g84|12/256
Motorola|S|moto g85|8/128,12/256
Motorola|S|moto edge 40|8/256
Motorola|S|moto edge 40 neo|8/128,12/256
Motorola|S|moto edge 50|8/256
Motorola|S|moto edge 50 fusion|8/128,12/256
Motorola|S|moto edge 50 pro|8/256,12/256
Motorola|S|moto edge 60|8/256,12/256
Google|S|Pixel 6|8/128,8/256
Google|S|Pixel 6 Pro|12/128,12/256,12/512
Google|S|Pixel 6a|6/128
Google|S|Pixel 7|8/128,8/256
Google|S|Pixel 7 Pro|12/128,12/256,12/512
Google|S|Pixel 7a|8/128
Google|S|Pixel 8|8/128,8/256
Google|S|Pixel 8 Pro|12/128,12/256,12/512,12/1T
Google|S|Pixel 8a|8/128,8/256
Google|S|Pixel 9|12/128,12/256
Google|S|Pixel 9 Pro|16/128,16/256,16/512,16/1T
Google|S|Pixel 9 Pro XL|16/128,16/256,16/512,16/1T
Google|S|Pixel 9 Pro Fold|16/256,16/512
Google|S|Pixel 9a|8/128,8/256
Google|S|Pixel 10|12/128,12/256
Google|S|Pixel 10 Pro|16/128,16/256,16/512,16/1T
Google|S|Pixel 10 Pro XL|16/256,16/512,16/1T
Nokia|S|Nokia C12|2/64,3/64
Nokia|S|Nokia C21 Plus|2/32,3/32
Nokia|S|Nokia C22|2/64,3/64,4/64
Nokia|S|Nokia C30|2/32,3/32
Nokia|S|Nokia C31|3/32,4/64,4/128
Nokia|S|Nokia C32|3/64,4/64,4/128
Nokia|S|Nokia G11|3/32,4/64
Nokia|S|Nokia G20|4/64,4/128
Nokia|S|Nokia G21|4/64,4/128,6/128
Nokia|S|Nokia G42|4/128,6/128,8/256
HMD|S|HMD Pulse|4/64,4/128,6/128
HMD|S|HMD Pulse+|4/128,6/128
HMD|S|HMD Pulse Pro|6/128,8/256
HMD|S|HMD Arc|4/64
Huawei|S|Huawei nova Y61|4/64,4/128,6/64
Huawei|S|Huawei nova Y70|4/64,4/128
Huawei|S|Huawei nova Y72|8/128,8/256
Huawei|S|Huawei nova Y90|6/128,8/128
Huawei|S|Huawei nova 11i|8/128
Huawei|S|Huawei nova 12i|8/128
Huawei|S|Huawei nova 12 SE|8/256
Huawei|S|Huawei nova 13|12/256,12/512
Huawei|S|Huawei Y9 Prime 2019|4/64,4/128
Huawei|S|Huawei Y7 Prime 2019|3/32,3/64
Huawei|T|Huawei MatePad SE|3/32,4/64,4/128
Walton|S|Walton Primo HM5|2/16
Walton|S|Walton Primo H9|2/32
Walton|S|Walton Primo H10|3/32
Walton|S|Walton Primo S8|4/64
Walton|S|Walton Primo R8|4/64
Walton|S|Walton Primo N5|4/128
Walton|S|Walton Orbit Y21|3/32
Walton|S|Walton Orbit Y30|4/64
Walton|S|Walton NEXG N6|4/64,6/128
Walton|S|Walton NEXG N7|6/128
Walton|S|Walton NEXG N8|8/128
Walton|S|Walton NEXG N9|8/256
Walton|S|Walton NEXG N25|4/64
Walton|S|Walton NEXG N26|4/64,4/128
Walton|S|Walton XANON X20|8/128
Walton|S|Walton XANON X90|8/256
Symphony|S|Symphony Z30|3/32
Symphony|S|Symphony Z35|3/32
Symphony|S|Symphony Z40|4/64
Symphony|S|Symphony Z45|4/64,4/128
Symphony|S|Symphony Z50|4/64,6/128
Symphony|S|Symphony Z60|4/64,4/128
Symphony|S|Symphony Z60 Plus|6/128
Symphony|S|Symphony Z70|8/128
Symphony|S|Symphony Innova 20|4/64
Symphony|S|Symphony Innova 30|4/128
Symphony|S|Symphony Atom 3|2/32
Symphony|S|Symphony Atom 4|3/32
Symphony|S|Symphony i98|1/16
Symphony|S|Symphony i99|2/32
Symphony|F|Symphony B10|-
Symphony|F|Symphony B12|-
Symphony|F|Symphony B25|-
Symphony|F|Symphony L240|-
Walton|F|Walton Olvio L26|-
Walton|F|Walton Olvio MM24|-
Nokia|F|Nokia 105 4G|-
Nokia|F|Nokia 106 4G|-
Nokia|F|Nokia 110 4G|-
Nokia|F|Nokia 150|-
Nokia|F|Nokia 2660 Flip|-
Nokia|F|Nokia 3210 4G|-
Nokia|F|Nokia 5310|-
Nokia|F|Nokia 8210 4G|-
HMD|F|HMD 105|-
HMD|F|HMD 110|-
itel|F|itel it2175|-
itel|F|itel it5626|-
itel|F|itel Magic 3|-
Samsung|F|Samsung Guru Music 2|-
Samsung|Smartwatch|Galaxy Watch7|40mm,44mm
Samsung|Smartwatch|Galaxy Watch8|40mm,44mm
Samsung|Smartwatch|Galaxy Watch FE|40mm
Samsung|Smartwatch|Galaxy Watch Ultra|47mm
Apple|Smartwatch|Apple Watch Series 10|42mm,46mm
Apple|Smartwatch|Apple Watch Series 11|42mm,46mm
Apple|Smartwatch|Apple Watch SE (2nd Gen)|40mm,44mm
Apple|Smartwatch|Apple Watch SE 3|40mm,44mm
Apple|Smartwatch|Apple Watch Ultra 2|49mm
Huawei|Smartwatch|Huawei Watch GT 5|41mm,46mm
Samsung|Memory Card|Samsung EVO Plus 64GB|64GB
Samsung|Memory Card|Samsung EVO Plus 128GB|128GB
SanDisk|Memory Card|SanDisk Ultra 64GB|64GB
SanDisk|Memory Card|SanDisk Ultra 128GB|128GB
SanDisk|Memory Card|SanDisk Ultra microSD|32GB,64GB,128GB,256GB,512GB
Samsung|Memory Card|Samsung PRO Plus microSD|64GB,128GB,256GB,512GB
Kingston|Memory Card|Kingston Canvas Select Plus|32GB,64GB,128GB,256GB
Transcend|Memory Card|Transcend 300S microSD|32GB,64GB,128GB
Netac|Memory Card|Netac P500 microSD|32GB,64GB,128GB
SanDisk|Pen Drive|SanDisk Ultra Flair|32GB,64GB,128GB,256GB
SanDisk|Pen Drive|SanDisk Ultra Dual Drive Go Type-C|64GB,128GB,256GB
Kingston|Pen Drive|Kingston DataTraveler Exodia|32GB,64GB,128GB
Transcend|Pen Drive|Transcend JetFlash 790|32GB,64GB,128GB
Netac|Pen Drive|Netac U278|32GB,64GB,128GB
Anker|Power Bank|Anker PowerCore Slim|10000mAh,20000mAh
Xiaomi|Power Bank|Xiaomi Redmi Power Bank|10000mAh,20000mAh
Baseus|Power Bank|Baseus Bipow Digital Display|10000mAh,20000mAh,30000mAh
Oraimo|Power Bank|Oraimo Traveler|10000mAh,20000mAh,27000mAh
TXT;

    /**
     * @return list<array{brand: string, category: string, model: string, variants: list<string>}>
     */
    public static function rows(): array
    {
        $rows = [];
        foreach (preg_split('/\R/', trim(self::ROWS)) ?: [] as $line) {
            [$brand, $cat, $model, $variants] = array_map('trim', explode('|', $line)) + [3 => '-'];
            $rows[] = [
                'brand' => $brand,
                'category' => self::CATEGORY_CODES[$cat] ?? $cat,
                'model' => $model,
                'variants' => $variants === '-' ? [] : array_map(self::label(...), array_map('trim', explode(',', $variants))),
            ];
        }

        return $rows;
    }

    /** `8/128` → `8GB/128GB`; `1T` → `1TB`; `256` → `256GB`; অন্য লেখা হুবহু। */
    public static function label(string $v): string
    {
        $size = fn (string $s) => preg_match('/^\d+T$/', $s) === 1 ? substr($s, 0, -1).'TB' : (ctype_digit($s) ? $s.'GB' : $s);

        if (preg_match('#^(\d+)/(\d+T?)$#', $v, $m) === 1) {
            return $m[1].'GB/'.$size($m[2]);
        }

        return $size($v);
    }

    /** ফোন/ট্যাবলেট/ঘড়ি — IMEI বা সিরিয়াল ধরা */
    public static function tracksSerial(string $category): bool
    {
        return in_array($category, ['Smartphone', 'Tablet', 'Feature Phone', 'Smartwatch'], true);
    }
}
