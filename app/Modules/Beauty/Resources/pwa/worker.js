/*
 * ABOS Beauty - the brand's app worker (Beauty digital D8; [[PwaController::worker()]]). Served under /book/<brand>/ so
 * it only sees that brand's pages. Network first, always: the only thing kept is the offline page, shown when a page
 * cannot be reached. Nothing personal (bookings, codes, balances, payments) is ever stored on the phone; POSTs pass through.
 * Plan row 36 - the same worker serves the staff app ("My day", /beauty/my-day/). Caches are shared by the whole site, so
 * a worker drops only the older caches of its own family (bw-pwa-<n>-<family>), never another brand's or the staff app's.
 */
'use strict';

var CACHE = '__VERSION__';
var OFFLINE = '__OFFLINE__';
var FAMILY = '__FAMILY__';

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
            return key !== CACHE && key.indexOf('bw-pwa-') === 0 && key.replace(/^bw-pwa-\d+-/, '') === FAMILY;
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
    event.respondWith(fetch(request).catch(function () {
        return caches.open(CACHE).then(function (cache) {
            return cache.match(OFFLINE);
        }).then(function (page) {
            return page || new Response('Offline', { status: 503, headers: { 'Content-Type': 'text/plain; charset=utf-8' } });
        });
    }));
});
