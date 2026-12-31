<?php

declare(strict_types=1);

/* ⭐ Shop sales reports — [[ShopSalesReports]], [[CustomerInsightReports]] RFM (owner, 31 December 2026) */
return [
    'category_title' => 'Sales by category',
    'hour_title' => 'Sales by hour',
    'weekday_title' => 'Weekday × hour',
    'bill_title' => 'Sales and profit by bill',
    'cashier_title' => 'Sales and profit by cashier',
    'price_title' => 'Effect of price changes',
    'exchange_title' => 'Exchange and buy-back',
    'rfm_title' => 'RFM analysis (how often, how much)',

    'category' => 'Category',
    'hour' => 'Time',
    'bills' => 'Bills',
    'sold' => 'Sales (excluding VAT)',
    'cashier' => 'Cashier',
    'day_d7' => 'Sat',
    'day_d1' => 'Sun',
    'day_d2' => 'Mon',
    'day_d3' => 'Tue',
    'day_d4' => 'Wed',
    'day_d5' => 'Thu',
    'day_d6' => 'Fri',

    'changed_on' => 'Changed on',
    'old_price' => 'Old price',
    'new_price' => 'New price',
    'price_change' => 'Price change %',
    'days_after' => 'Days counted after',
    'qty_before' => 'Quantity a day before',
    'qty_after' => 'Quantity a day after',
    'qty_change' => 'Quantity change %',
    'sales_before' => 'Net sales a day before',
    'sales_after' => 'Net sales a day after',
    'profit_before' => 'Profit a day before',
    'profit_after' => 'Profit a day after',

    'kind_trade_in' => 'Exchange (taken off a bill)',
    'kind_buy_back' => 'Buy-back (bought for money)',
    'model' => 'Model',
    'serial' => 'IMEI / serial',
    'grade' => 'Grade',
    'on_bill' => 'On bill',
    'trade_price' => 'Price paid',

    'recency' => 'Days since last purchase',
    'score' => 'RFM score',
    'segment' => 'Group',
    'segment_champion' => 'Best customers',
    'segment_loyal' => 'Regular',
    'segment_new' => 'New or promising',
    'segment_risk' => 'At risk of leaving',
    'segment_lost' => 'Nearly lost',
    'segment_middle' => 'Needs attention',

    'drill_bills' => ':amount — open the bills',
    'drill_products' => ':amount — open by product',
];
