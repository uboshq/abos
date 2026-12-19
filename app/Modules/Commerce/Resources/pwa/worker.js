/*
 * ABOS Commerce - the shop's app worker (D1 PWA; [[ShopAppController::worker()]]). Served at /store/<shop>/sw.js with the
 * scope /store/<shop>, so it only sees that shop's pages. Network first, always: the only thing kept is the offline page,
 * shown when a page cannot be reached. Nothing personal (orders, codes, addresses, carts, bills) is ever stored on the phone:
 * the account, login and checkout pages are never answered from here, and POSTs pass through.
 * Caches are shared by the whole site, so a worker drops only the older caches of its own shop (shop-pwa-<n>-<shop>).
 */
'use strict';

var CACHE = '__VERSION__';
var OFFLINE = '__OFFLINE__';
var SHOP = '__SHOP__';
var BASE = '__BASE__';
var NEVER = /\/(account|login|checkout|logout)(\/|$)/;

self.addEventListener('install', function (event) {
    event.waitUntil(caches.open(CACHE).then(function (cache) {
        return cache.add(new Request(OFFLINE, { credentials: 'same-origin' }));
    }).then(function () {
        return self.skipWaiting();
    }));
});

self.addEventListener('activate', function (event) {
    event.waitUntil(caches.keys().then(function (keys) {
        return Promise.all(keys.filter(function (key) {
            return key !== CACHE && key.indexOf('shop-pwa-') === 0 && key.replace(/^shop-pwa-\d+-/, '') === SHOP;
        }).map(function (key) {
            return caches.delete(key);
        }));
    }).then(function () {
        return self.clients.claim();
    }));
});

self.addEventListener('fetch', function (event) {
    var request = event.request;
    if (request.method !== 'GET' || request.mode !== 'navigate') {
        return;
    }
    var path = new URL(request.url).pathname;
    if (path.indexOf(BASE) !== 0 || NEVER.test(path.slice(BASE.length))) {
        return;
    }
    event.respondWith(fetch(request).catch(function () {
        return caches.open(CACHE).then(function (cache) {
            return cache.match(OFFLINE);
        }).then(function (page) {
            return page || new Response('Offline', { status: 503, headers: { 'Content-Type': 'text/plain; charset=utf-8' } });
        });
    }));
});
