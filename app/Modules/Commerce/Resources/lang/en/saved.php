<?php

declare(strict_types=1);

// ⭐ E5 — saved carts and the wishlist share link ([[SavedCarts]], [[WishlistShares]])
return [
    'title' => 'Saved carts',
    'save_hint' => 'Keep the quantities you have now under a name; one click puts them back later. Prices are those of that day.',
    'name' => 'Cart name',
    'save' => 'Save cart',
    'open' => 'Open',
    'rename' => 'Rename',
    'delete' => 'Delete',
    'lines' => ':n products',
    'none' => 'No saved carts. Enter quantities on the shop page and press "Save cart".',
    'saved' => 'Cart ":name" saved.',
    'renamed' => 'Cart renamed.',
    'deleted' => 'Cart deleted.',
    'dropped' => ':n products of the cart are no longer in this shop and were left out.',
    'share_title' => 'Share your wishlist',
    'share_hint' => 'The link shows only product names, prices and availability — not your name or phone.',
    'share_make' => 'Make a link',
    'share_fresh' => 'New link',
    'share_stop' => 'Stop the link',
    'share_made' => 'Share link ready.',
    'share_stopped' => 'Share link stopped.',
    'shared_title' => 'Wishlist',
    'shared_lead' => 'Someone wanted to show you a few products of this shop.',
    'shared_empty' => 'There are no products on this list now.',
    'to_shop' => 'Go to the shop',
    // Gap 14 — gift registry
    'give' => 'Give a gift from this list',
    'giving' => 'You are buying from a gift list — the list\'s products in this order will count as given.',
    'given' => ':n already given',
    'state' => [
        'on_sale' => 'Available',
        'low' => 'Few left',
        'sold_out' => 'Sold out',
    ],
    'refuse' => [
        'name' => 'Give the cart a name (at most 60 letters).',
        'lines' => 'Nothing to keep — enter a quantity for at least one product (at most :n products).',
        'full' => 'At most :n carts in this shop. Delete an old one, or save under the same name.',
        'taken' => 'Another cart already has this name.',
    ],
];
