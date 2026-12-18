<?php

declare(strict_types=1);

// ⓘ SMS ছোট রাখা — এক বাংলা SMS ৭০ অক্ষর; তিন ভাগের বেশি নয়। ⭐ S5: :link = লগইন ছাড়া অবস্থা দেখার পাতা
return [
    'received' => ':company: আপনার :device জমা নেওয়া হলো। জব নং :no। সম্ভাব্য ফেরত :date। অবস্থা: :link',
    'quote' => ':company: জব :no — :device মেরামতে খরচ ৳:total। হ্যাঁ/না জানান: :link',
    'ready' => ':company: জব :no — আপনার :device প্রস্তুত। নিন :branch শাখা থেকে। স্লিপ বা জব নম্বর সাথে আনুন।',
    'uncollected' => ':company: জব :no — আপনার :device :days দিন ধরে প্রস্তুত পড়ে আছে। দয়া করে নিয়ে যান। :link',
    'thanks' => ':company: জব :no নেওয়ার জন্য ধন্যবাদ। সেবা কেমন লাগল জানান: :link',
    'visit_due' => ':company: চুক্তি :no — আপনার যন্ত্রের নিয়মিত রক্ষণাবেক্ষণ :date তারিখে। সময় ঠিক করতে ফোন করুন।',
    'stage' => ':company: জব :no — আপনার :device এখন: :stage। :link',
    'review_ask' => ':company: ধন্যবাদ :name! আমাদের নিয়ে দুই লাইন লিখলে খুশি হব: :link',
    'whatsapp_status' => ':company: :name, আপনার :device (:no) এখন — :state। বিস্তারিত: :link',
    'booking_tomorrow' => ':company: :name, আগামীকাল :slot আপনার মেরামতের দিন। বদল বা বাতিল: :link',
    'booking_received' => ':company: ধন্যবাদ :name, আপনার মেরামতের অনুরোধ পেয়েছি। শিগগির ফোন করব। দিন বদল বা বাতিল: :link',
    'booking_declined' => ':company: দুঃখিত :name, আপনার অনুরোধ নিতে পারছি না: :reason',
    'batch_received' => ':company: আপনার :count টা যন্ত্র জমা হলো — জব :first থেকে :last। প্রতিটার খবর আলাদা আসবে।',
    'warranty_ending' => ':company: জব :no — আপনার :device-এর মেরামতের ওয়ারেন্টি :date-এ শেষ। সমস্যা থাকলে এর আগে আনুন, বিনা খরচে দেখা হবে। :link',
    'quote_waiting' => ':company: জব :no — আপনার :device-এর মেরামতের খরচ ৳:total, আপনার উত্তরের অপেক্ষায় আছি। হ্যাঁ বা না জানাতে: :link',
    'ready_code' => ':company: জব :no — আপনার :device প্রস্তুত। নিন :branch শাখা থেকে, এই কোড বলুন: :code (কাউকে দেবেন না)।',
    'promise_moved' => ':company: জব :no — আপনার :device দেওয়ার নতুন তারিখ :date। দেরির জন্য দুঃখিত। :link',
    'transferred' => ':company: জব :no — মেরামতের জন্য আপনার :device আমাদের :branch শাখায় গেছে। প্রস্তুত হলে সেখান থেকে নেবেন। :link',
    'storage_notice' => ':company: জব :no — :notice',
    'uncollected_fee' => ':company: জব :no — আপনার :device :days দিন ধরে প্রস্তুত পড়ে আছে। এখন পর্যন্ত রাখার খরচ ৳ :amount। দয়া করে নিয়ে যান। :link',
    'quote_preapproved' => ':company: জব :no — :device মেরামতে খরচ ৳:total, আপনার দেওয়া ৳:limit সীমার মধ্যে, তাই কাজ শুরু হলো। অবস্থা: :link',
    'quote_options' => ':company: জব :no — :device মেরামতের :count রকম উপায়, ৳:total থেকে শুরু। একটা বাছুন: :link',
    'preapproved_told' => 'আপনি ৳:limit পর্যন্ত ফোন না করে সারাতে রাজি হয়েছেন — বদলাতে চাইলে আমাদের জানান।',
    'follow_up' => ':company: আপনার :device মেরামতের :days দিন হলো (জব :no)। যেকোনো দিন এনে বিনা খরচে একবার দেখিয়ে নিন। :link',
    'preapproved_told_each' => 'আপনি প্রতিটা যন্ত্রে ৳:limit পর্যন্ত ফোন না করে সারাতে রাজি হয়েছেন — বদলাতে চাইলে আমাদের জানান।',
    'parts_arrived' => ':company: জব :no — আপনার :device-এর যন্ত্রাংশ এসেছে, মেরামত শুরু হলো।',
    'portal_code' => ':company: আপনার কোড :code — ১০ মিনিট চলবে। কাউকে বলবেন না।',
    'contract_ending' => ':company: আপনার সেবা চুক্তি :no :date-এ শেষ হচ্ছে। নবায়ন করতে আমাদের জানান।',
    'maintenance_due' => ':company: আপনার :device-এর পরিষ্কার আর চেকআপের সময় হয়েছে। সুবিধামতো দোকানে আসুন।',
    'declined_work' => ':company: আপনার :device-এর (:no) যে কাজটা তখন করাননি, চাইলে এখন করিয়ে নিতে পারেন। জানালে নতুন দাম দেব।',
    'digest' => 'সার্ভিস :date — জমা :in, ফেরত :out, আয় :revenue, লাভ :profit; খোলা :open, দেরি :late, তৈরি পড়ে :ready, আবার-ফেরত :back।',
    'running_late' => ':company: জব :no — আপনার :device-এর কাজে কথার চেয়ে দেরি হচ্ছে, দুঃখিত। প্রস্তুত হলেই জানাব। অবস্থা: :link', // ⭐ ফাঁক ১৯৩
];
