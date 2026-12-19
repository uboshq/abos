<?php

declare(strict_types=1);

/*
 * বিক্রয়ের কাগজের নিজের কথা — মালিকের নমুনা, ২২ সেপ্টেম্বর ২০২৬।
 *
 * ⓘ শব্দগুলো ছোট, কারণ এগুলো কাগজের ডান পাশের সরু কলামে বসে।
 * ⚠️ আর "পাওনা" ও "বকেয়া" আলাদা শব্দ, ইচ্ছাকৃতভাবে: একটা এই বিলের,
 * অন্যটা সব মিলিয়ে — এক শব্দে দুইটা বোঝালে গ্রাহক ভুল অঙ্ক নিয়ে
 * বাড়ি যেতেন।
 */
return [
    'total_item' => 'মোট আইটেম',
    'delivery_qty' => 'মোট পরিমাণ',
    'paid' => 'পরিশোধিত',
    'invoice_due' => 'এই বিলের বকেয়া',
    'bill_discount' => 'বিলের ছাড়',
    'discount_reason' => 'ছাড়ের কারণ',
    'previous_due' => 'আগের বকেয়া',
    'previous_advance' => 'আগের অগ্রিম',
    'outstanding' => 'সব মিলিয়ে পাওনা',

    // ⭐ বিলের নিচে আদায়ের ছক — মালিকের নমুনা, ২২ সেপ্টেম্বর ২০২৬।
    'payments_title' => 'যা পরিশোধ হয়েছে',
    'txn_no' => 'লেনদেন নম্বর',
    'method' => 'কোন পথে',

    // ⭐ ক্লাসিক টেবিল ইনভয়েস — ২৮ সেপ্টেম্বর ২০২৬
    // ⓘ "Set Invoice Information"-এর নমুনা বিলের বানানো তথ্য — ছাঁচের মতো সবসময় `en` থেকে পড়া
    'sample' => [
        'customer' => 'Sample Traders',
        'point' => 'Sample Bazar · Head Office',
        'address' => 'House 1, Road 1, Dhaka',
        'carrier' => 'Sample Transport',
        'creator' => 'Sample Staff',
        'item_one' => 'Sample Product One',
        'item_two' => 'Sample Product Two',
        'method' => 'Cash',
        'words' => 'Fourteen Thousand Five Hundred (BDT)',
    ],

    'classic' => [
        'heading' => 'ইনভয়েস',
        'bill_to' => 'বিল যার নামে',
        'ms' => 'মেসার্স',
        'transport' => 'পরিবহন',
        'bill' => 'বিলের তথ্য',
        'name' => 'নাম',
        // ⭐ পয়েন্টের ঘরে গ্রাহকের শাখাও (মালিক, ১৯ অক্টোবর ২০২৬, স্থায়ী নিয়ম; [[PaperPlace::of()]])
        'point' => 'পয়েন্ট · শাখা',
        'phone' => 'ফোন',
        'address' => 'ঠিকানা',
        'email' => 'ইমেইল',
        'phone_head' => 'ফোন',
        'carrier' => 'পরিবহন সংস্থা',
        'driver_phone' => 'চালকের মোবাইল',
        'vehicle' => 'গাড়ি',
        'delivery_date' => 'ডেলিভারির তারিখ',
        'bill_date' => 'বিলের তারিখ',
        'bill_no' => 'বিল নম্বর',
        'order_no' => 'অর্ডার নম্বর',
        'type' => 'ধরন',
        'created_by' => 'তৈরি করেছেন',
        'deliver_to' => 'বাসায় পৌঁছানো:',
        'sale_kind' => 'বিক্রির ধরন:',
        'wholesale_sale' => 'পাইকারি বিক্রি',
        'cash' => 'নগদ',
        'credit' => 'বাকি',
        'sl' => 'ক্রম',
        'product' => 'পণ্য',
        'qty' => 'পরিমাণ (একক)',
        'free' => 'ফ্রি',
        'total_qty' => 'মোট পরিমাণ',
        'rate' => 'দর',
        'total' => 'মোট',
        'total_items' => 'মোট আইটেম',
        'total_delivery' => 'মোট ডেলিভারি পরিমাণ',
        'in_words' => 'কথায় (টাকা)',
        'grand_total' => 'সর্বমোট',
        'discount' => 'ছাড়',
        'vat' => 'ভ্যাট',
        'vat_included' => 'ভ্যাট (দামের ভিতরে)',
        'freight' => 'ভাড়া',
        'rounding' => 'পয়সা সমন্বয়',
        'net_payable' => 'নিট প্রদেয়',
        'paid' => 'পরিশোধিত',
        'invoice_due' => 'এই বিলের বকেয়া',
        'previous_due' => 'আগের বকেয়া',
        'previous_owed' => 'আগের বকেয়া',
        'previous_advance' => 'আগের অগ্রিম',
        'total_due' => 'মোট বকেয়া',
        'total_advance' => 'মোট অগ্রিম',
        'total_owed' => 'মোট বকেয়া',
        'payments_title' => 'যা পরিশোধ হয়েছে',
        'txn_id' => 'লেনদেন নম্বর',
        'txn_date' => 'লেনদেনের তারিখ',
        'movement_sales_invoice' => 'বিক্রয় বিল',
        'movement_sales_return' => 'বিক্রয় ফেরত',
        'movement_receipt' => 'টাকা জমা',
        'movement_payment' => 'টাকা প্রদান',
        'movement_credit_note' => 'ক্রেডিট নোট',
        'movement_debit_note' => 'ডেবিট নোট',
        'movement_journal' => 'সমন্বয়',
        'movement_reversal' => 'উল্টো এন্ট্রি',
        'movement_opening' => 'খোলার জের',
        'month_opening' => 'মাসের শুরুর জের',
        'method' => 'কোন পথে',
        'narration' => 'বিবরণ',
        'amount' => 'টাকা',
        // ⓘ নম্বরসহ লেখা ("DUPLICATE — Print No. 3") [[InvoicePaperView::duplicateIn()]] বানায়; এটা কেবল ফেরত-লেখা
        'duplicate' => 'DUPLICATE',
        'received_by' => 'গ্রহণকারী/পরিবহক',
        'prepared_by' => 'প্রস্তুতকারী',
        'bin' => 'BIN:',
        'scan_hint' => 'স্ক্যান করুন: ডেলিভারি ও হিসাব',
        'tin' => 'TIN:',
        'approved_by' => 'অনুমোদনকারী',
        'printed_at' => 'ছাপার সময়',
        // ⭐ মালিক, ৩ অক্টোবর ২০২৬ — A4/A5-এ তিন দফা, থার্মালে এক লাইন; ব্যবহারকারী বদলাতে পারেন (বিলের তথ্যের পাতা)
        // ⓘ অঙ্ক ইংরেজিতে — বাংলা কাগজেও টাকা আর সংখ্যা ইংরেজি অঙ্কে (মালিক, ২৪ অক্টোবর ২০২৬, "ok"; ১০ অক্টোবরের বাংলা-অঙ্ক নিয়ম বদলায়)
        'footnote' => "গ্রাহকের প্রতি নির্দেশনা:\n1. চালক আপনার পয়েন্টে থাকাকালীন চালান অনুযায়ী সব পণ্য গুনে বুঝে নিন।\n2. কোনো ঘাটতি বা সমস্যা হলে তখনই ডিপো ম্যানেজার বা কোম্পানির প্রতিনিধির সঙ্গে যোগাযোগ করে নিশ্চয়তা নিন, তারপর চালককে ছাড়ুন।\n3. চালক চলে যাওয়ার পর কোনো অভিযোগ গ্রহণ করা হবে না।",
        'footnote_thermal' => 'চালক থাকাকালীন চালান অনুযায়ী পণ্য বুঝে নিন; সমস্যা হলে তখনই ডিপো ম্যানেজার বা কোম্পানির প্রতিনিধির সঙ্গে যোগাযোগ করুন। চালক চলে যাওয়ার পর কোনো অভিযোগ গ্রহণযোগ্য নয়।',
    ],
    // ⭐ চালান ছাপার দুই বোতাম (মালিক, ২ অক্টোবর ২০২৬)
    'challan_with_amounts' => 'চালান — টাকাসহ',
    'challan_without_amounts' => 'চালান — টাকা ছাড়া',
    // ⓘ হিসাবসহ নকশার লেখা — আগে ইংরেজিতে বসানো ছিল (পুনঃঅডিট ৯ অক্টোবর ২০২৬, ছাপা ১৯)
    'closing_balance' => 'সমাপনী জের',
    'this_invoice' => 'এই বিল',
    'previous_short' => 'আগের',
    'bill_short' => 'বিল',
    'previous_balance' => 'আগের জের',
    'received_today' => 'আজ জমা',
    'received_short' => 'জমা',
    'closing_short' => 'সমাপনী',
    'owed_by_customer' => 'গ্রাহকের দেনা',
    'paid_by_customer' => 'গ্রাহকের জমা',
    // ⓘ গেট পাসে মাল বেরোনোর পথে ফ্রি মালের নিজের লাইন (মালিক, ১০ অক্টোবর ২০২৬)
    'free_line' => ':name — ফ্রি',
];
