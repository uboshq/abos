<?php

declare(strict_types=1);

// Gap 10 - products and product pages into shops from one CSV
return [
    'title' => 'Bulk upload to shops (CSV)',
    'note' => 'Give the shop code and the product code in a CSV file; optionally published and the product page text. At most :max rows per file. Columns:',
    'rule_required' => 'shop_code and product_code are required - the shop must be in the header branch, the product in the company.',
    'rule_published' => 'published: 1 or 0; empty means a new product is published and an existing one stays as it was.',
    'rule_page' => 'slug and title_en write or change the product page; a changed address forwards to the new one. Prices and stock are not set here.',
    'rule_all_or_nothing' => 'If any row is wrong nothing changes - the errors are shown with their row numbers.',
    'download' => 'Download the current list (same columns)',
    'file' => 'CSV file',
    'run' => 'Upload',
    'done' => 'Done - :listed newly listed, :changed published state changed, :pages pages written.',
    'bad_shop' => 'Row :line: shop ":code" is not in the header branch.',
    'bad_product' => 'Row :line: product ":code" not found.',
    'twice' => 'Row :line: this product is already in this shop on row :first.',
    'bad_published' => 'Row :line: published must be 1 or 0.',
    'bad_page' => 'Row :line: a page needs a slug (lowercase letters, digits, hyphens) and title_en.',
    'slug_taken' => 'Row :line: the address ":slug" belongs to another product.',
    'too_long' => 'Row :line: :field is at most :max characters.',
    'too_many' => 'At most :max rows per file.',
    'empty' => 'The file has no rows.',
    'bad_head' => 'The first row must name the columns - at least shop_code and product_code.',
    'unreadable' => 'The file could not be read.',
    'more' => ':n more errors.',
];
