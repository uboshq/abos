<?php

declare(strict_types=1);

// ⭐ shop pages (small CMS) ([[ContentPageController]])
return [
    'list_title' => 'Shop pages',
    'none' => 'No pages yet.',
    'new_title' => 'New page',
    'edit_title' => 'Edit: :name',
    'edit' => 'Edit',
    'save' => 'Save page',
    'delete' => 'Delete page',
    'saved' => 'Page saved.',
    'deleted' => 'Page deleted.',
    'published' => 'Published',
    'draft' => 'Draft',
    'in_footer' => 'Link in the shop footer',
    'footer' => 'Shop pages',
    'products' => 'Products on this page',
    'col' => ['title' => 'Title', 'shop' => 'Shop', 'address' => 'Address', 'state' => 'State'],
    'field' => [
        'slug' => 'Address (slug)',
        'slug_hint' => 'Small letters, digits and dashes, e.g. eid-offer or about-us.',
        'sort' => 'Order',
        'title_en' => 'Title (English)',
        'title_bn' => 'Title (Bangla)',
        'seo' => 'Search description',
        'body_en' => 'Text (English)',
        'body_bn' => 'Text (Bangla)',
        'body_hint' => 'Markdown: # heading, **bold**, - list, [link](https://…). HTML is removed.',
        'products' => 'Products to show (code per line)',
        'products_hint' => 'Only products published in this shop; at most :max.',
    ],
    'refuse' => [
        'products' => 'Not published in this shop, or more than :max: :codes',
    ],
];
