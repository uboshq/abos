<?php

declare(strict_types=1);

// ⭐ দোকানের নিজের পাতা (ছোট CMS) ([[ContentPageController]])
return [
    'list_title' => 'দোকানের পাতা',
    'none' => 'এখনো কোনো পাতা নেই।',
    'new_title' => 'নতুন পাতা',
    'edit_title' => 'বদলান: :name',
    'edit' => 'বদলান',
    'save' => 'পাতা রাখুন',
    'delete' => 'পাতা মুছুন',
    'saved' => 'পাতা রাখা হলো।',
    'deleted' => 'পাতা মোছা হলো।',
    'published' => 'প্রকাশিত',
    'draft' => 'খসড়া',
    'in_footer' => 'দোকানের নিচে লিংক',
    'footer' => 'দোকানের পাতা',
    'products' => 'এই পাতার পণ্য',
    'col' => ['title' => 'শিরোনাম', 'shop' => 'দোকান', 'address' => 'ঠিকানা', 'state' => 'অবস্থা'],
    'field' => [
        'slug' => 'ঠিকানা (slug)',
        'slug_hint' => 'ছোট হাতের ইংরেজি অক্ষর, অঙ্ক আর ড্যাশ, যেমন eid-offer বা about-us।',
        'sort' => 'ক্রম',
        'title_en' => 'শিরোনাম (ইংরেজি)',
        'title_bn' => 'শিরোনাম (বাংলা)',
        'seo' => 'সার্চের বিবরণ',
        'body_en' => 'লেখা (ইংরেজি)',
        'body_bn' => 'লেখা (বাংলা)',
        'body_hint' => 'Markdown: # শিরোনাম, **মোটা**, - তালিকা, [লিংক](https://…)। HTML কেটে ফেলা হয়।',
        'products' => 'দেখানোর পণ্য (প্রতি লাইনে কোড)',
        'products_hint' => 'কেবল এই দোকানে প্রকাশিত পণ্য; সর্বোচ্চ :maxটা।',
    ],
    'refuse' => [
        'products' => 'এই দোকানে প্রকাশিত নয়, বা :maxটার বেশি: :codes',
    ],
];
