<?php

declare(strict_types=1);

/**
 * অনুমতির মানুষের-পড়ার-মতো নাম — রোলের পর্দার জন্য।
 *
 * ── ⛔ কেন এই ফাইলটা লাগল, ১৯ সেপ্টেম্বর ২০২৬ ────────────────────────
 * রোলের পর্দা এতদিন অনুমতির **কাঁচা নাম** দেখাত — `accounts.voucher.update`,
 * `inventory.stock.opening`। ⓘ মালিক দুইটা নকশা পাঠিয়ে বললেন পর্দাটা
 * এমন হোক যেখানে প্রতিটা জিনিসের পাশে দেখা · তৈরি · সম্পাদনা · মোছা।
 *
 * ⚠️ কাঁচা নামে টিক দেওয়া মানে না বুঝে অধিকার দেওয়া — আর রোলের পর্দায়
 * ভুল টিক মানে ভুল মানুষের হাতে টাকার দরজা।
 *
 * ── ⓘ চাবির গঠন ──────────────────────────────────────────────────────
 * `subjects` — অনুমতির নামের শেষ অংশ বাদে বাকিটা (`accounts.voucher`)।
 * `verbs`    — শেষ অংশ (`update`)।
 * ⚠️ এখানে নেই এমন চাবি পর্দায় কাঁচা নাম থেকে বানানো লেখায় দেখায় — নতুন
 * অনুমতি যোগ হলে পর্দা ভাঙে না, কেবল নামটা এখানে বসাতে হয়।
 */
return [
    'subjects' => [
        // ⓘ কোপাইলট (১১ নভেম্বর ২০২৬)
        'assistant' => 'কোপাইলট',
        'accounts' => 'পুরো হিসাব মডিউল',
        'accounts.asset' => 'স্থায়ী সম্পদ',
        'accounts.backdate' => 'পুরনো তারিখে লেখা',
        'accounts.cheque' => 'চেক',
        'accounts.coa' => 'হিসাবের ছক',
        'accounts.count' => 'নগদ গণনা',
        'accounts.day_close' => 'দিন শেষের হিসাব', // ⓘ দেখা, দিন বন্ধ, আবার খোলা (১৮ নভেম্বর ২০২৬)
        'accounts.loan' => 'ঋণ',
        'accounts.obligation' => 'করণীয় (কোষাগারে জমা, মূসক-6.6)',
        'accounts.period' => 'মাসের তালা',
        'accounts.reconciliation' => 'ব্যাংক মিলকরণ',
        'accounts.report' => 'হিসাবের রিপোর্ট',
        'accounts.till' => 'ক্যাশ টিল',
        'accounts.transfer' => 'টাকা হস্তান্তর',
        'accounts.voucher' => 'ভাউচার',

        'approval' => 'পুরো অনুমোদন মডিউল',
        'approval.flow' => 'অনুমোদনের ছক',

        'backup' => 'ব্যাকআপ',

        'customer' => 'গ্রাহক',
        'customer.conduct' => 'গ্রাহকের আচরণ',
        'customer.credit_limit' => 'বাকির সীমা',
        'credit_control' => 'বাকি নিয়ন্ত্রণ',

        'executive' => 'মালিকের কেন্দ্র',
        'executive.links' => 'মালিকের কেন্দ্রের লিংক',

        'finance.bank_facility' => 'ব্যাংক ঋণ',
        'finance.capital' => 'মূলধন ও বিনিয়োগ',
        'finance.deposit' => 'আমানত',
        'finance.expense' => 'খাতভিত্তিক খরচ',
        'finance.hand_loan' => 'হাতধার',
        'finance.income' => 'আয়',
        'finance.plan' => 'ফিন্যান্স মানচিত্র',
        'finance.rental' => 'ভাড়ার চুক্তি',
        'finance.working_capital' => 'চলতি মূলধন',
        'finance.withdrawal' => 'মালিকের উত্তোলন',

        'governance.audit' => 'অডিট লগ',
        'governance.error' => 'ত্রুটির খাতা',
        'governance.export' => 'রপ্তানির খাতা',
        'governance.login' => 'লগইনের খাতা',

        'hr.attendance' => 'হাজিরা',
        'hr.employee' => 'কর্মী',
        'hr.identity' => 'পরিচয়পত্র (NID)',
        'hr.leave' => 'ছুটি',
        'hr.payroll' => 'বেতনের রান',
        'hr.salary' => 'বেতন কাঠামো',

        'inventory' => 'পুরো মজুদ মডিউল',
        'inventory.batch' => 'লট',
        'inventory.cost' => 'ক্রয়মূল্য দেখা',
        'inventory.product' => 'পণ্য',
        'inventory.stock' => 'মজুদ',
        'inventory.transfer' => 'গুদাম বদল',
        'inventory.warehouse' => 'গুদাম',

        'master_data' => 'মাস্টার ডাটা',

        'purchase' => 'পুরো ক্রয় মডিউল',
        'purchase.bill' => 'ক্রয় বিল',
        'purchase.order' => 'ক্রয় আদেশ',
        'purchase.payment' => 'সরবরাহকারীকে পরিশোধ',
        'purchase.receipt' => 'মাল বুঝে নেওয়া',
        'purchase.return' => 'ক্রয় ফেরত',
        'purchase.settlement' => 'হিসাব মেটানো',
        'purchase.cost' => 'ক্রয়ের খরচ (আনা-নামানো)',

        'pos' => 'পুরো POS কাউন্টার মডিউল',
        'restaurant' => 'পুরো রেস্টুরেন্ট মডিউল',
        'restaurant.kitchen' => 'রান্নাঘর',
        'restaurant.production' => 'রান্না',
        'restaurant.recipe' => 'রেসিপি',
        'service' => 'পুরো সার্ভিস ম্যানেজমেন্ট মডিউল',
        'service.job' => 'জব কার্ড',
        'service.technician' => 'টেকনিশিয়ান',
        'service.price' => 'সেবার দামের তালিকা',
        'service.report' => 'সার্ভিসের রিপোর্ট',
        'service.settings' => 'সার্ভিসের সেটিংস',
        'service.logistics' => 'লোনার ও আনা-নেওয়া',
        'service.contract' => 'সেবা চুক্তি',
        'service.field' => 'মাঠের সেবা',

        'sales' => 'পুরো বিক্রয় মডিউল',
        'sales.challan' => 'ডেলিভারি চালান',
        'sales.claim' => 'কোম্পানির কাছে দাবি',
        'sales.collection' => 'আদায়',
        'sales.commission' => 'কমিশন',
        'sales.cost' => 'ক্রয়মূল্য দেখা',
        'sales.discount' => 'ছাড়',
        'sales.invoice' => 'বিক্রয় বিল',
        'sales.lead' => 'লিড',
        'sales.opportunity' => 'সুযোগ',
        'sales.quotation' => 'বিক্রয় উদ্ধৃতি',
        'sales.order' => 'বিক্রয় আদেশ',
        'sales.reprint' => 'আবার ছাপা',
        'sales.return' => 'বিক্রয় ফেরত',
        'sales.route' => 'রুটের খাতা',
        'sales.scheme' => 'স্কিম',
        'sales.shipment' => 'চালান পাঠানো',
        'sales.target' => 'লক্ষ্যমাত্রা',

        'supplier' => 'সরবরাহকারী',
        'supplier.bank' => 'সরবরাহকারীর ব্যাংক তথ্য',

        'system_admin.audit' => 'অডিট',
        'system_admin.backup' => 'ব্যাকআপের সেটিং',
        'system_admin.company' => 'কোম্পানি',
        'system_admin.import' => 'আমদানি',
        'system_admin.look' => 'চেহারা ও থিম',
        'system_admin.ownership' => 'মালিকানা হস্তান্তর',
        'system_admin.reports' => 'রিপোর্টের সময়সূচি',
        'system_admin.list' => 'তালিকা ও রিপোর্ট নামানো (Excel, CSV, PDF, প্রিন্ট)',
        'system_admin.role' => 'রোল',
        'system_admin.settings' => 'সেটিংস',
        'system_admin.user' => 'ব্যবহারকারী',

        /* ⭐ যেগুলোর নাম ছিল না — সিস্টেম পর্দার নকশা, ১০ অক্টোবর ২০২৬ ([[RoleController::subjectLabel()]]) */
        'accounts.note' => 'ডেবিট ও ক্রেডিট নোট',
        'accounts.year' => 'বছর শেষ',
        'customer.dealers' => 'কোন গ্রাহক দেখা যায়',
        'customer.binding' => 'গ্রাহকের বাঁধন',
        'documents' => 'পুরো ডকুমেন্ট মডিউল',
        'notification' => 'পুরো বিজ্ঞপ্তি মডিউল',
        'sales_intel' => 'পুরো সেলস ইন্টেলিজেন্স মডিউল',
        'sales_intel.master' => 'এলাকা, দল, ডিস্ট্রিবিউটর ও দোকান',
        'sales_intel.entry' => 'সেলস ইন্টেলিজেন্সের এন্ট্রি',
        'sales_intel.settings' => 'সেলস ইন্টেলিজেন্সের সেটিংস',
        'sales_intel.collection' => 'আদায় ব্যাংকের সাথে মেলানো',
        'sales_intel.target' => 'টার্গেট',
        'sales_intel.incentive' => 'ইনসেনটিভ',
        // ⓘ বার্তা ও কল (মালিক "ok", ২১ নভেম্বর ২০২৬)
        'messaging' => 'বার্তা ও কল',
        'messaging.group' => 'বার্তার দল',
        'mail' => 'পুরো মেইল মডিউল',
        'mail.personal' => 'ব্যক্তিগত মেইলের অনুরোধ',
        'mail.addresses' => 'মেইল ঠিকানা',
        'notification.templates' => 'বিজ্ঞপ্তির ছাঁচ',
        'notification.archive' => 'বিজ্ঞপ্তির আর্কাইভ',
        'notification.reports' => 'বিজ্ঞপ্তির রিপোর্ট',
        'inventory.count' => 'মাল গোনা',
        'inventory.qc' => 'গুণমান পরিদর্শন',
        'inventory.serial' => 'সিরিয়াল নম্বর',
        'sales.do' => 'ডেলিভারি অর্ডার (DO)',
        'sales.delivery' => 'ডেলিভারি',
        'sales.gate_pass' => 'গেট পাস',
        'sales.customer_target' => 'গ্রাহকের মাসিক লক্ষ্য',
        // ⓘ কাউন্টারের শিফট — sales.shift.supervise / open_alone (POS ধাপ ২, ৪ ডিসেম্বর ২০২৬)
        'sales.shift' => 'কাউন্টারের শিফট',
        'sales.doctor' => 'ফার্মেসির ডাক্তারের তালিকা',
        'pos.settings' => 'POS-এর সেটিং (প্রিন্টার, রসিদ, ড্রয়ার, লেবেল, ক্রেতার ডিসপ্লে)',
        'sales.margin' => 'মার্জিন',
        // ⓘ ডেলিভারি খরচের রিপোর্ট — sales.delivery_cost.report (২১ নভেম্বর ২০২৬)
        'sales.delivery_cost' => 'ডেলিভারি খরচ',
        'sales.price_list' => 'দামের তালিকা',
        // ⓘ দাম বদলের কাগজ (PCH) — দেখা আর তোলা; দাম বসে কেবল অনুমোদনে (১২ ডিসেম্বর ২০২৬)
        'sales.price_change' => 'দাম বদল',
        'purchase.requisition' => 'ক্রয়ের চাহিদা',
        'purchase.contract' => 'ক্রয় চুক্তি',
        'purchase.rfq' => 'দরপত্রের অনুরোধ',
        'purchase.quotation' => 'সরবরাহকারীর দর',
        'finance.budget' => 'বাজেট',
        'finance.forecast' => 'নগদের পূর্বাভাস',
        'finance.deposit_kind' => 'আমানতের ধরন',
        'finance.institution' => 'আর্থিক প্রতিষ্ঠান',
        'finance.insurance' => 'বীমা',
        'governance.sync' => 'ফোনের সিঙ্কের গোলমাল',
        'hr.claim' => 'খরচের দাবি ও অগ্রিম',
        // ⭐ নিজের বেতনের স্লিপ, ফোনে (১৩ অক্টোবর ২০২৬)
        // ⭐ CRM-এর চাবির নাম (CO ষষ্ঠ তালিকা ৪১, ২০২৬)
        'crm' => 'পুরো CRM মডিউল',
        'crm.export' => 'CRM তালিকা নামানোর খাতা',
        'crm.timeline' => 'গ্রাহকের সময়রেখা',
        'crm.ticket' => 'অভিযোগের টিকিট',
        'crm.desk' => 'অভিযোগ-ডেস্কের নিয়ম',
        'crm.activity' => 'কাজ ও সাক্ষাৎ',
        'crm.object' => 'নিজের ধরনের রেকর্ড',
        'crm.workflow' => 'স্বয়ংক্রিয় নিয়ম',
        'crm.consent' => 'বার্তার সম্মতি',
        'crm.social' => 'সামাজিক মাধ্যম',
        'crm.event' => 'অনুষ্ঠান',
        'crm.booking' => 'সাক্ষাতের বুকিং',
        'crm.contract' => 'সেবা-চুক্তি',
        'crm.inbox' => 'এক ইনবক্স',
        'crm.forecast' => 'বিক্রির পূর্বাভাস',
        'crm.win_loss' => 'জেতা-হারার কারণ',
        'crm.stage_rule' => 'ডিলের ধাপের নিয়ম',
        'crm.chat' => 'ওয়েবসাইটের চ্যাট',
        'crm.email' => 'রেকর্ড থেকে মেইল',
        'crm.email_template' => 'মেইলের ছাঁচ',
        'crm.playbook' => 'বিক্রির প্লেবুক',
        'crm.report' => 'নিজে বানানো রিপোর্ট',
        'crm.doc' => 'কাগজ ভাগ করা',
        'crm.card' => 'ভিজিটিং কার্ড স্ক্যান',
        'crm.team' => 'ডিল ও গ্রাহকের দল',
        'crm.contact' => 'যোগাযোগের মানুষ',
        'crm.health' => 'গ্রাহকের স্বাস্থ্য',
        'crm.goal' => 'কাজের লক্ষ্য',
        'crm.crosssell' => 'ক্রস-সেলের প্রস্তাব',
        'crm.handover' => 'লিড ও সুযোগ হস্তান্তর',
        'crm.revenue' => 'আয়ের সূচি',
        'crm.visits' => 'ওয়েবসাইট দেখা',
        'crm.rules' => 'রেকর্ডের নিয়ম',
        'crm.partners' => 'পার্টনার',
        'crm.pipeline' => 'পাইপলাইন পরিদর্শন',
        'crm.speed' => 'লিডে সাড়ার গতি',
        'crm.today' => 'আজকের কাজ',
        'crm.repurchase' => 'আবার কেনার মনে করানো',
        'crm.outlet' => 'দোকান ও আউটলেট',
        'crm.cohort' => 'কোহর্ট',
        'crm.morning' => 'সকালের পাতা',
        'crm.sharing' => 'শেয়ারিং নিয়ম',
        'crm.assignment' => 'লিড বণ্টনের নিয়ম',
        'crm.winback' => 'হারানো ডিল ফেরানো',
        'crm.bulk' => 'একসাথে অনেক বদল',
        'crm.quality' => 'ডেটার মান',
        'crm.fields' => 'ঘরের সুরক্ষা',
        'crm.duplicates' => 'সম্ভাব্য দুইবার',
        'crm.campaign' => 'প্রচারণা',
        'crm.quote' => 'কোটেশনের লিংক',
        'crm.credit' => 'ডিলের কৃতিত্ব ভাগ',
        'crm.kb' => 'জ্ঞানভান্ডার',
        'crm.survey' => 'সন্তুষ্টি জরিপ',
        'crm.privacy' => 'গ্রাহকের তথ্যের অনুরোধ',
        'hr.payslip' => 'বেতনের স্লিপ',
        'hr.wppf' => 'শ্রমিকের মুনাফার তহবিল',
        'hr.final_settlement' => 'চূড়ান্ত পাওনা',
        'promotion' => 'পুরো অফার মডিউল',
        'system_admin.notice' => 'নোটিশ',
        // ⓘ fc22 লাল — নতুন মডিউলের চাবির নাম (কমার্স, POS, রেস্টুরেন্ট, সার্ভিস; ১৮ ডিসেম্বর ২০২৬)
        'commerce' => 'পুরো ডিজিটাল কমার্স মডিউল',
        'commerce.shop' => 'অনলাইন দোকান',
        'commerce.listing' => 'অনলাইনে পণ্যের তালিকা',
        'commerce.order' => 'অনলাইন অর্ডার',
        'pos.membership' => 'সদস্যপদ',
        'pos.efd' => 'ইএফডি (ভ্যাট যন্ত্র)',
        'restaurant.equipment' => 'রান্নাঘরের যন্ত্রপাতি',
        'restaurant.hygiene' => 'পরিচ্ছন্নতার খাতা',
        'restaurant.guest' => 'অতিথি',
        'restaurant.online' => 'অনলাইন অর্ডার (রেস্টুরেন্ট)',
        'restaurant.settings' => 'রেস্টুরেন্টের সেটিংস',
        'restaurant.order' => 'রেস্টুরেন্টের অর্ডার',
        'restaurant.table' => 'টেবিল',
        'restaurant.card' => 'টেবিলের কার্ড',
        'restaurant.reservation' => 'টেবিল বুকিং',
        'restaurant.delivery' => 'ডেলিভারি',
        'restaurant.wastage' => 'নষ্ট খাবার',
    ],

    'verbs' => [
        // ⭐ CRM-এর ক্রিয়ার নাম (CO ষষ্ঠ তালিকা ৪১)
        'write' => 'লেখা',
        'design' => 'নকশা',
        'sms' => 'SMS পাঠানো',
        'connect' => 'জোড়া',
        'send' => 'পাঠানো',
        'build' => 'বানানো',
        'scan' => 'স্ক্যান',
        'inspect' => 'পরিদর্শন',
        'change' => 'বদলানো',
        'contact' => 'যোগাযোগের ঘর',
        'value' => 'অঙ্কের ঘর',
        'log' => 'খাতা',
        'credit_loss' => 'সম্ভাব্য ক্ষতি ও অনাদায়ীর খসড়া',
        // ⓘ চেক ছাপা, পার্টির বার্তা, SMS ফোন, কোপাইলট (১০–১২ নভেম্বর ২০২৬)
        // ⓘ রিটেইল ক্রয় কাউন্টার — pos.purchase (১২ ডিসেম্বর ২০২৬)
        'purchase' => 'ক্রয় কাউন্টারে কেনা',
        'print_free' => 'শুধু চেক ছাপা',
        'layout' => 'চেকের নকশা ও বই',
        'party_templates' => 'পার্টির বার্তার ছাঁচ',
        'party_messages' => 'পার্টিকে বার্তা পাঠানো',
        'party_roads' => 'পার্টির বার্তার পথ সাজানো',
        'party_auto' => 'পার্টিকে নিজে থেকে পাঠানো সাজানো',
        'sms_gateway' => 'অফিসের SMS ফোন',
        'use' => 'ব্যবহার',
        'supervise' => 'তত্ত্বাবধান (অন্যের শিফটে ড্রয়ারের টাকা দেওয়া)',
        'open_alone' => 'নিজে নিজের পিনে খোলা',
        'view' => 'দেখা',
        'create' => 'তৈরি',
        'update' => 'সম্পাদনা',
        'delete' => 'মোছা',
        'cancel' => 'বাতিল',
        'manage' => 'পরিচালনা',
        'report' => 'রিপোর্ট',
        'approve' => 'অনুমোদন দেওয়া',
        'override' => 'নিয়ম পেরোনো',
        'close' => 'বন্ধ করা',
        'request_limit' => 'সীমা বাড়ানোর অনুরোধ',
        'reopen' => 'আবার খোলা',
        'confirm' => 'নিশ্চিত করা',
        'decide' => 'সিদ্ধান্ত',
        // ⓘ ব্যাংক স্টেটমেন্টের সাথে জমার খবর মেলানো — sales.claim.match (১৮ নভেম্বর ২০২৬)
        'match' => 'স্টেটমেন্টের সাথে মেলানো',
        'post' => 'পোস্ট করা',
        // ⓘ ব্যাংক ফাইল (BEFTN) নামানোর নিজের চাবি — accounts.voucher.bank_file (fe, ২৬ অক্টোবর ২০২৬)
        'bank_file' => 'ব্যাংক ফাইল নামানো',
        'move' => 'টাকা সরানো',
        'cap' => 'মাসিক সীমা',
        'final' => 'চূড়ান্ত রিপোর্ট',
        // ⓘ মাস শেষের হিসাব — accounts.report.month_close (১৭ নভেম্বর ২০২৬)
        'month_close' => 'মাস শেষের হিসাব',
        'portal' => 'পোর্টাল',
        'self' => 'নিজের',
        'adjust' => 'সমন্বয়',
        'hold' => 'আটকানো',
        'opening' => 'খোলা মজুদ',
        'place' => 'গুদামে বসানো',
        'receive' => 'গ্রহণ',
        'reprice' => 'দাম বদল',
        'pos' => 'POS',
        'configure' => 'কনফিগার',
        'download' => 'ডাউনলোড',
        'failover' => 'বিকল্প সার্ভার',
        'restore' => 'পুনরুদ্ধার',
        'run' => 'চালানো',
        'schedule' => 'সময়সূচি',
        'convert' => 'আদেশে রূপান্তর',
        'transfer' => 'হস্তান্তর',

        /* ⭐ যেগুলোর নাম ছিল না — সিস্টেম পর্দার নকশা, ১০ অক্টোবর ২০২৬ ([[RoleController::subjectLabel()]]) */
        'group' => 'গ্রুপের রিপোর্ট',
        'inter_company' => 'আন্তঃকোম্পানি',
        'opening_balance' => 'শুরুর বাকি',
        'own' => 'কেবল নিজের',
        'all' => 'সবার',
        'lot' => 'লট',
        'cancellation' => 'বাতিলকরণ',
        'activate' => 'চালু করা',
        'resolve' => 'মীমাংসা',
        'submit' => 'জমা দেওয়া',
        'pause' => 'থামানো',
        'apply' => 'প্রয়োগ',
        'budget' => 'বাজেট',
        'gift' => 'উপহার',
        'coupon' => 'কুপন',
        'loyalty' => 'লয়্যালটি',
        'loyalty_adjust' => 'পয়েন্ট বদল',
        'recall' => 'প্রত্যাহার',
        'analytics' => 'পরিসংখ্যান',
        'import' => 'আমদানি',
        'verify' => 'সরেজমিন যাচাই',

        /* ⭐ ডকুমেন্টের ক্রিয়া — documents রিভিউ ⛔৮, ১১ অক্টোবর ২০২৬ (TheRoleScreenSaidCoaAndTillTest) */
        'upload' => 'তোলা',
        'edit' => 'বদল',
        'print' => 'ছাপা',
        'archive' => 'আর্কাইভ',
        'purge' => 'চিরতরে মোছা',
        'permissions' => 'অধিকার দেওয়া',
        'admin' => 'প্রশাসন',
        'publish' => 'প্রকাশ',
        'share' => 'শেয়ার',
        'signature_request' => 'স্বাক্ষর চাওয়া',
        'audit' => 'অডিট দেখা',
        'templates' => 'ছাঁচ',
        'confidential' => 'গোপনীয় দেখা',
        'highly_confidential' => 'অতি গোপনীয় দেখা',
        'restricted' => 'সংরক্ষিত দেখা',

        /* ⭐ বিজ্ঞপ্তির ক্রিয়া — fe-র Mac রান, ad1ac9f3, ১১ অক্টোবর ২০২৬ (TheRoleScreenSaidCoaAndTillTest) */
        'center' => 'বিজ্ঞপ্তি কেন্দ্র',
        'channels' => 'পাঠানোর মাধ্যম',
        'deliveries' => 'পাঠানোর খাতা',
        'retry' => 'আবার পাঠানো',
        'rules' => 'নিয়ম',
        'recipients' => 'প্রাপকের দল',
        'schedules' => 'সময়সূচি',
        'preferences' => 'সবার পছন্দ',
        'dashboard' => 'ড্যাশবোর্ড',
        'escalations' => 'উপরে পাঠানো',
        'export' => 'নামানো',
        'reports' => 'রিপোর্ট',
        // ⓘ fc22 লাল — নতুন মডিউলের চাবির নাম (কমার্স, POS, রেস্টুরেন্ট, সার্ভিস; ১৮ ডিসেম্বর ২০২৬)
        'record' => 'লেখা',
        'void' => 'বাতিল',
        'passcode' => 'যন্ত্রের পাসকোড দেখা',
        'assign' => 'দায়িত্ব দেওয়া',
        'diagnose' => 'ত্রুটি নির্ণয়',
        'consent' => 'গ্রাহকের সম্মতি',
        'rma' => 'সরবরাহকারীর কাছে ফেরত (RMA)',
        'bill' => 'বিল',
    ],

    // ── পর্দার লেখা ──────────────────────────────────────────────────────
    'granted_only' => 'কেবল দেওয়াগুলো',
    'column_subject' => 'জিনিস',
    'column_view' => 'দেখা',
    'column_create' => 'তৈরি',
    'column_update' => 'সম্পাদনা',
    'column_delete' => 'মোছা / বাতিল',
    'column_special' => 'বিশেষ',
    'manage_spans' => 'পরিচালনা — তৈরি · সম্পাদনা · মোছা একসাথে',
    'roles' => 'রোলের তালিকা',

    /* মাথার সারাংশ — মালিকের স্পেকের Overview Cards */
    'card_users' => 'ব্যবহারকারী',
    'card_roles' => 'রোল',
    'card_permissions' => 'অনুমতি',
    'card_unassigned' => 'যে রোলে কেউ নেই',
    'search_roles' => 'রোল খুঁজুন',
    'users_in_role' => 'এই রোলে যাঁরা আছেন',
    'search_users' => 'নাম খুঁজুন',
    'no_users' => 'এই রোলে এখনো কেউ নেই।',
    'owner_locked' => 'মালিকের রোল — সব পারে, বদলানো যায় না',
    'granted' => ':on / :all',
    'select_all' => 'সব',

    /*
     * ⭐ অনুমতির পর্দার ভাগ — মালিকের নমুনা, ২২ সেপ্টেম্বর ২০২৬।
     *
     * ⓘ নামগুলো মেনুর ভাগের সাথে এক, ইচ্ছাকৃতভাবে: মানুষ মেনুতে
     * জিনিসটা যে ভাগে দেখেন, এখানেও সেই ভাগেই খুঁজবেন।
     */
    'sections' => [
        'master' => 'তথ্যভান্ডার',
        'transactions' => 'লেনদেন',
        'reports' => 'রিপোর্ট',
        'settings' => 'সেটিংস',
        'dashboard' => 'ড্যাশবোর্ড',
        'other' => 'অন্যান্য অধিকার',
    ],
    'select_all_module' => 'গোটা মডিউল একসাথে',

    /*
     * ⭐ বাঁ কলামের তিন ভাগ — মালিকের স্পেক §২.৩, ২৪ সেপ্টেম্বর ২০২৬।
     *
     * ⓘ ভাগটা কোথা থেকে আসে, তা [[RoleController::grouped()]]-এ।
     */
    'group_system' => 'সিস্টেম রোল',
    'group_business' => 'ব্যবসায়িক রোল',
    'group_custom' => 'নিজের বানানো রোল',

    /* ── ছক বাছার সরঞ্জাম — স্পেক §২.৫ ───────────────────────────── */
    'search_permissions' => 'মডিউল, পর্দা বা অনুমতি খুঁজুন',
    'select_everything' => 'সব বাছুন',
    'clear_everything' => 'সব মুছুন',
    'read_only_preset' => 'শুধু দেখা',
    'nothing_matched' => 'এই খোঁজায় কিছু মেলেনি।',

    /*
     * ⭐ কি-বোর্ড — স্পেক §২.৯, ২৪ সেপ্টেম্বর ২০২৬।
     *
     * ⛔ না লিখলে শর্টকাটগুলো থাকত আর কেউ জানত না — আর না-জানা
     * শর্টকাট আর না-থাকা শর্টকাট একই জিনিস।
     *
     * ⓘ স্পেকের `↑ ↓` আর `Space` এখানে নেই: সারি এখনো ফোকাসযোগ্য নয়,
     * আর কারণটা [[actions.js]]-এ লেখা।
     */
    'shortcuts' => 'Ctrl+K রোল খুঁজুন · Ctrl+F অনুমতি খুঁজুন · Ctrl+S সংরক্ষণ · Esc খোঁজা মুছুন',

    /*
     * ⭐ ঘরের অবস্থার ব্যাখ্যা — স্পেক §৩, ২৪ সেপ্টেম্বর ২০২৬।
     *
     * ── ⛔ কেন কেবল **তিনটা**, ছয়টা নয় ──────────────────────────
     * ⚠️ স্পেকে ছয় রকম ঘর: ✓ ✕ — 🔒 ⏱ ∅। ⓘ এর মধ্যে *"সীমিত"*
     * (🔒), *"অস্থায়ী"* (⏱) আর *"উত্তরাধিকারে পাওয়া"* (—) — তিনটার
     * পিছনেই এখনো কোনো ব্যবস্থা নেই: রোল-স্তরের স্কোপ, মেয়াদসহ
     * অনুমতি বা রোলের উত্তরাধিকার, একটাও তৈরি হয়নি।
     *
     * ⛔ চিহ্নগুলো এখনই আঁকলে পর্দাটা নকশার মতো দেখাত, আর তিনটা
     * চিহ্ন হত **সাজসজ্জা** — যা একদিন কেউ বিশ্বাস করে অনুমতি
     * দিতেন। ⭐ ব্যবস্থাগুলো এলে বাকি তিনটা এখানেই বসবে।
     */
    'state_granted' => 'দেওয়া আছে',
    'state_denied' => 'দেওয়া নেই',
    'state_absent' => 'এই পর্দায় এই কাজটাই নেই',
    'legend' => 'ঘরের অবস্থা',

    /*
     * ⭐ অনুমোদনের ক্ষমতা — স্পেক §২.৬, ২৪ সেপ্টেম্বর ২০২৬।
     *
     * ⓘ সারিগুলো [[ApprovalFlowStep]] থেকে মাপা, স্পেকের নমুনার
     * সংখ্যা বসিয়ে নয়।
     */
    /* ── রোলের মাথা — স্পেক §২.৪ ──────────────────────────────────── */
    'people_count' => ':count জন',
    'made_on' => 'তৈরি :date',
    'changed_on' => 'শেষ বদল :date',

    'approval_power' => 'অনুমোদনের ক্ষমতা',
    'approval_level' => ':level নম্বর ধাপ',
    'approval_always' => 'সব কাগজেই',

    /*
     * ⭐ আসল ক্ষমতা — স্পেক §৮, ২৪ সেপ্টেম্বর ২০২৬।
     *
     * ⓘ স্পেকের দাগানো কথা: *"প্রতিটা সারির পাশে 'কোথা থেকে এল'
     * লিখতেই হবে — কেবল ✓/✕ দেখালে প্রশ্নটার উত্তর মেলে না।"*
     */
    'effective_access' => 'আসল ক্ষমতা',
    'effective_access_note' => 'এই ব্যবহারকারী আজ সত্যিই কী কী পারেন, আর সেটা কোন রোল থেকে এসেছে।',
    'from_roles' => ':roles থেকে',
    'from_nowhere' => 'কিছুই নয়',
    'granted_directly' => 'সরাসরি দেওয়া',

    /* ── কোনো রোল বাছা হয়নি ──────────────────────────────────────── */
    'pick_a_role' => 'বাঁ দিক থেকে একটা রোল বাছুন',
    'pick_a_role_note' => 'রোলটা বাছলে তার প্রতিটা অনুমতি এখানে ছক হয়ে আসবে — অথবা নতুন একটা রোল বানান।',

    /* ⭐ কন্ট্রোল প্যানেলের পরিকল্পনা, দফা ১০ — মাথার দুই কার্ড, কপি, তুলনা, মডিউলে যাওয়া */
    'card_members' => 'এই রোলে যাঁরা আছেন',
    'card_last_change' => 'শেষ বদল',
    'pick_for_members' => 'একটা রোল বাছুন',
    'changed_by' => ':name বদলেছেন',
    'copy_role' => 'এর মতো নতুন রোল',
    'copy_name' => ':name (কপি)',
    'compare_roles' => 'দুই রোল পাশাপাশি',
    'compare_note' => 'কেবল যেখানে দুইটা আলাদা, মডিউল ধরে। বদলাতে হলে রোলের নিজের পাতায়।',
    'compare_pick' => 'দুইটা রোল বাছুন',
    'compare_show' => 'তুলনা করুন',
    'compare_same' => 'এগুলো ছাড়া দুইটারই একই :count টা অনুমতি আছে।',
    'compare_no_difference' => 'এই দুই রোলের অনুমতি হুবহু এক।',
    'jump_to_module' => 'মডিউলে যান',
    'shown_as' => 'পর্দায় দেখায়: :name',
    'compare_has' => 'আছে',
    'compare_hasnt' => 'নেই',
    /* ⭐ রোলের পাতার নতুন চেহারা — মালিকের অনুমোদিত নমুনা, ২০ নভেম্বর ২০২৬ ("ok") */
    'column_approve' => 'অনুমোদন',
    'column_post' => 'পোস্ট',
    'column_export' => 'রপ্তানি',
    'column_print' => 'ছাপা',
    'column_module' => 'মডিউল',
    'whole_column' => 'পুরো কলাম',
    'pill_roles' => 'রোল',
    'pill_users' => 'ব্যবহারকারী',
    'print' => 'ছাপুন',
    'card_clash' => 'দায়িত্বের সংঘাত',
    'filter_empty' => 'কেবল যে রোলে কেউ নেই',
    'filter_clash' => 'কেবল দায়িত্বের সংঘাত',
    'legend_people_permissions' => 'জন · অনুমতি',
    'legend_composite' => 'কয়েকটা রোল মিলিয়ে',
    'group_composite' => 'যৌথ রোল',
    'roles_inside' => ':count রোল',
    'new_composite' => 'নতুন যৌথ রোল',
    'inner_name' => 'নাম: :name',
    'rename' => 'নাম বদলান',
    'sod_none' => 'দায়িত্বের সংঘাত নেই',
    'sod_some' => ':count টা সংঘাত',
    'sod_hint' => 'একই কাগজে লেখা আর অনুমোদন বা পোস্ট — দুইটা একই রোলে থাকলে লেখক নিজেই নিজের কাগজ অনুমোদন বা পোস্ট করতে পারেন।',
    'tab_permissions' => 'অনুমতি',
    'tab_includes' => 'এতে যে রোল আছে (:count)',
    'tab_approval' => 'অনুমোদনের ক্ষমতা (:count)',
    'tab_members' => 'সদস্য (:count)',
    'tab_effective' => 'কে আসলে কী পারে',
    'tab_history' => 'বদলের ইতিহাস',
    'dirty' => '● :count টা ঘর বদলেছে',
    'dirty_note' => 'সংরক্ষণের আগে কোনগুলো বদলাল তার সারাংশ দেখাবে; কারণ লিখতে হবে, ইতিহাসে থাকবে।',
    'reason_title' => 'এই বদলগুলো সংরক্ষণ হবে',
    'reason_label' => 'বদলের কারণ',
    'reason_required' => 'কিছু বদলেছে — কারণটা লিখুন, ইতিহাসে থাকবে।',
    'change_added' => 'দেওয়া হলো',
    'change_removed' => 'তুলে নেওয়া হলো',
    'change_renamed' => 'নাম বদল',
    'approval_paper' => 'কাগজ',
    'approval_step' => 'ধাপ',
    'approval_from_amount' => 'কত টাকা থেকে',
    'member_name' => 'নাম',
    'member_via' => 'রোল এসেছে',
    'member_from' => 'থেকে',
    'member_until' => 'পর্যন্ত',
    'member_state' => 'অবস্থা',
    'member_direct' => 'সরাসরি',
    'member_via_composite' => ':role-এর ভেতর দিয়ে',
    'term_permanent' => 'স্থায়ী',
    'term_change' => 'সময় বদলান',
    'term_note' => 'কেন (যেমন ছুটির বদলি)',
    'term_hint' => 'দুইটাই খালি = স্থায়ী। শুরুর দিন ভবিষ্যতে হলে রোলটা সেদিন নিজে বসবে।',
    'term_footnote' => 'সময় শেষ হলে অনুমতি নিজে বন্ধ — কারও মনে রাখতে হয় না; শেষের আগের দিন মালিক আর ঐ মানুষ খবর পান।',
    'term_state_on' => 'চালু',
    'term_state_ending' => ':days দিন পরে শেষ',
    'term_state_pending' => 'শুরুর অপেক্ষায়',
    'term_state_ended' => 'শেষ',
    'term_saved' => ':name-এর মেয়াদ সংরক্ষণ হলো।',
    'term_owner_fixed' => 'মালিকের রোলে মেয়াদ বসে না — কোম্পানি মালিকহীন হত।',
    'term_until_past' => 'শেষের দিন আজ বা পরে হতে হবে।',
    'term_until_before_from' => 'শেষের দিন শুরুর দিনের আগে হতে পারে না।',
    'term_ending_title' => ':name-এর ":role" রোল :date-এ শেষ হচ্ছে',
    'term_ending_body' => 'মেয়াদ শেষ হলে রোলটা নিজে উঠে যাবে। আরও দিন লাগলে রোলের পাতার "সদস্য" ট্যাবে সময় বদলান।',
    'effective_pick' => 'ব্যবহারকারী বাছুন',
    'composite_note' => 'যৌথ রোলের অনুমতি = ভেতরের রোলগুলোর অনুমতির যোগফল। রোল যোগ বা সরালে সব সদস্যের অনুমতি একসাথে বদলায়।',
    'composite_matrix_note' => 'এটা যৌথ রোল — অনুমতি ভেতরের রোলগুলো থেকে আসে, তাই ছকটা কেবল দেখার। বদলাতে "এতে যে রোল আছে" ট্যাবে।',
    'composite_needs_roles' => 'যৌথ রোলে অন্তত একটা রোল বাছুন।',
    'composite_unknown_role' => 'বাছা রোলগুলোর একটা এই কোম্পানির নয়।',
    'composite_no_owner_inside' => 'মালিকের রোল কোনো যৌথ রোলের ভেতরে বসে না।',
    'composite_owner_fixed' => 'মালিকের রোল যৌথ হয় না — ওটা সংজ্ঞায় সব পারে।',
    'composite_cycle' => 'চক্র হবে — বাছা রোলের ভেতরে এই রোলটাই আছে।',
    'composite_cycle_short' => 'এর ভেতরে এই রোলটাই আছে',
    'composite_followed' => 'ভেতরের রোল বদলেছে, যৌথ রোল সাথে সাথে বদলাল',
    'matrix_title' => ':name — অনুমতির ছক',
    'matrix_legend' => '✓ দেওয়া · ফাঁকা = দেওয়া নেই · – এই পর্দায় কাজটা নেই',
    'back_to_role' => 'রোলে ফিরুন',
    'history_reason' => 'কারণ: :reason',
    'history_field' => [
        'permissions_added' => 'দেওয়া হলো',
        'permissions_removed' => 'তুলে নেওয়া হলো',
        'roles_added' => 'ভেতরে যোগ',
        'roles_removed' => 'ভেতর থেকে সরানো',
        'member' => 'সদস্য',
        'valid_from' => 'থেকে',
        'valid_until' => 'পর্যন্ত',
    ],
];
