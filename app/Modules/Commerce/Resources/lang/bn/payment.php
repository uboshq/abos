<?php

declare(strict_types=1);

// ⓘ অনলাইন পেমেন্ট — SSLCommerz, bKash (D3, 19 Dec 2026)
return [
    'title' => 'অনলাইনের টাকা',
    'gateways' => 'পেমেন্ট গেটওয়ে',
    'gateways_note' => 'চাবি একবার লিখুন — আর দেখানো হবে না। টাকা বাছাই করা পদ্ধতির ক্লিয়ারিং খাতে বসে; ব্যাংকে আসলে কার্ডের মতোই মিলিয়ে সইয়ে ব্যাংকে যায়।',
    'no_method' => 'আগে একটা কার্ড বা মোবাইল ব্যাংকিং পদ্ধতি বানান, যার টাকা কোন খাতে নামবে তা বলা আছে।',
    'method' => 'টাকা নেওয়ার পদ্ধতি',
    'not_set' => 'বসানো হয়নি',
    'on' => 'চালু',
    'off' => 'বন্ধ',
    'sandbox' => 'পরীক্ষার পরিবেশ (sandbox)',
    'emi' => 'কিস্তি (EMI) দেখান',
    'keep_hint' => 'ফাঁকা রাখলে আগের চাবিই থাকবে।',
    'save' => 'সংরক্ষণ',
    'saved' => 'গেটওয়ে সংরক্ষণ হয়েছে।',
    'pay_now' => 'এখনই অনলাইনে দিন — :amount',
    'or' => 'অথবা',
    'book' => 'খাতায় তুলুন',
    'booked' => 'খাতায় উঠেছে — রসিদ :no।',
    'not_booked' => 'খাতায় ওঠেনি: :why',
    'in_books' => 'খাতায় আছে',
    'narration' => 'অনলাইন অর্ডার :no · :gateway :ref',
    'gateway' => [
        'sslcommerz' => 'কার্ড / ব্যাংক / মোবাইল (SSLCommerz)',
        'bkash' => 'বিকাশ',
        'nagad' => 'নগদ',
    ],
    'field' => [
        'store_id' => 'Store ID',
        'store_password' => 'Store password',
        'username' => 'Username',
        'password' => 'Password',
        'app_key' => 'App key',
        'app_secret' => 'App secret',
        'merchant_id' => 'Merchant ID',
        'merchant_private_key' => 'Merchant private key',
        'nagad_public_key' => 'Nagad public key',
    ],
    'status' => [
        'started' => 'শুরু হয়েছে',
        'paid' => 'পাওয়া গেছে',
        'failed' => 'হয়নি',
        'cancelled' => 'বাতিল',
        'refunded' => 'ফেরত',
    ],
    'refuse' => [
        'gateway_down' => 'গেটওয়ের সাথে এখন যোগাযোগ হচ্ছে না — একটু পরে আবার চেষ্টা করুন।',
        'no_gateway' => 'এই গেটওয়ে চালু নেই।',
        'closed' => 'এই অর্ডারে এখন টাকা নেওয়া যাচ্ছে না।',
        'nothing_due' => 'এই অর্ডারে আর কিছু বাকি নেই।',
        'no_method' => 'গেটওয়ের সাথে টাকা নেওয়ার পদ্ধতি বাঁধা নেই।',
    ],
];
