<?php

declare(strict_types=1);

/* ⭐ সার্ভিসের ফাঁক ৫ — SLA-র খবর ([[SlaWatch]]) */
return [
    'sla_warned' => ':no (:device) — ":stage" ধাপের সময় শেষ হচ্ছে :due-এ',
    'sla_breached' => ':no (:device) — ":stage" ধাপের সময় পেরিয়েছে (:due)',
    'sla_escalated' => 'ওপরে: :no (:device) ":stage" ধাপে অনেকক্ষণ পেরিয়ে আছে (:due থেকে)',
    'csat_low' => 'অখুশি গ্রাহক: :no-এ :score তারা — :name, :phone। ফোন করে খোঁজ নিন।',
    'parts_short' => 'মজুদে কম: :no-এর জন্য :list — কেনার ব্যবস্থা করুন',
    'job_assigned' => 'আপনার নতুন কাজ: :no (:device)',
    'job_go_ahead' => 'গ্রাহক হ্যাঁ বলেছেন — মেরামত শুরু করুন: :no (:device)',
    'booking_moved' => 'গ্রাহক নিজে অনুরোধের দিন বদলেছেন: :name → :date :slot',
    'booking_cancelled' => 'গ্রাহক নিজে অনুরোধ বাতিল করেছেন: :name (:date :slot)',
    'booking_walk_in' => 'দোকানে দাঁড়িয়ে QR থেকে জমার ফর্ম ভরেছেন: :name',
    'technician_leave' => ':name :date পর্যন্ত ছুটিতে, অথচ হাতে :jobsটি খোলা কাজ আর :visitsটি ভিজিট — আবার ভাগ করুন',
    'job_note' => ':who আপনাকে জব :no-এর নোটে উল্লেখ করেছেন',
    'job_watched' => 'নজরে রাখা জব :no এখন: :state', // ⭐ ফাঁক ১৮৯
    'hold_resumed' => 'আটকের দিন শেষ — কাজ আবার চলবে: :no (:device)', // ⭐ ফাঁক ১৯৫
    // ⭐ ফাঁক ২৩৭
    'equipment_due_title' => ':nটা যন্ত্রের সার্ভিস বাকি',
    'equipment_due_body' => ':d দিনের মধ্যে :nটা গ্রাহকের যন্ত্রের সার্ভিস; এর মধ্যে :lateটার দিন পেরিয়েছে।',
    // ⭐ ফাঁক ২৫৭
    'aging_title' => ':nটা পুরনো খোলা কাজ',
    'aging_body' => ':d দিনের বেশি খোলা কাজ :nটা (সব শাখা) — বয়সের রিপোর্টে দেখুন।',
    // ⭐ ফাঁক ২৫৮ — গ্রাহকের SMS
    'on_way_sms' => ':company: জব :no — টেকনিশিয়ান :tech আপনার কাছে রওনা হয়েছেন।',
    'on_way_sms_eta' => ':company: জব :no — টেকনিশিয়ান :tech রওনা হয়েছেন, আনুমানিক :eta মিনিটে পৌঁছাবেন।',
    // ⭐ ফাঁক ২৬৮
    'skills_title' => ':nজন টেকনিশিয়ানের সনদ শেষ হচ্ছে',
    'skills_body' => ':nজনের কোনো দক্ষতার সনদ ৩০ দিনের মধ্যে শেষ বা সদ্য শেষ — দক্ষতার ছকে দেখুন।',
    'equipment_remind_sms' => ':company: আপনার :equipment-এর সার্ভিসের দিন :date। সময় ঠিক করতে আমাদের ফোন করুন।', // ⭐ ফাঁক ২৭৩
    'day_handover' => ':date তারিখের :nটি ভিজিট এখন আপনার হাতে',
    'day_plan_title' => 'আজ আপনার :nটি ভিজিট, প্রথমটা :time-এ',
    'equipment_warranty_sms' => ':company: আপনার :equipment-এর ওয়ারেন্টি :date-এ শেষ। নিশ্চিন্ত সার্ভিসের চুক্তির জন্য আমাদের ফোন করুন।',
    'visit_remind_sms' => ':company: কাল :date, :time-এ আমাদের টেকনিশিয়ান আপনার কাছে আসবেন। সময় বদলাতে আমাদের ফোন করুন।',
    'tool_calibration_title' => ':nটা যন্ত্রের ক্যালিব্রেশন বাকি', // ⭐ ফাঁক ৩২২
    'tool_calibration_body' => ':nটা যন্ত্রের ক্যালিব্রেশন ৩০ দিনের মধ্যে, :lateটা ইতিমধ্যে পেরিয়ে গেছে — যন্ত্রের তালিকায় দেখুন।',
    'equipment_down_title' => 'যন্ত্র বন্ধ: :tag :name (:customer)', // ⭐ ফাঁক ৩৪২
    'low_rating_title' => 'ভিজিটে কম রেটিং :rating/৫ — :job (:tech)', // ⭐ ফাঁক ৩৪৭
    'recommendations_open_title' => ':nটা পরামর্শ এখনো বিক্রি হয়নি', // ⭐ ফাঁক ৩৬১
    'recommendations_open_body' => ':nটা পরামর্শ এক সপ্তাহের বেশি খোলা, আনুমানিক :amount।',
];
