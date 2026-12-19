/*
 * ABOS Commerce - registers the shop's app worker (D1 PWA). Loaded by the shop's page shell with data-sw (the worker's
 * address) and data-scope (the shop's pages); no inline script (CSP).
 */
(function () {
    'use strict';

    var script = document.currentScript;
    if (!script || !('serviceWorker' in navigator)) {
        return;
    }
    var sw = script.getAttribute('data-sw') || '';
    var scope = script.getAttribute('data-scope') || '';
    var shop = /^\/store\/([0-9a-f-]{36})$/i.exec(scope);
    if (!shop || sw !== scope + '/sw.js') {
        return;
    }
    window.addEventListener('load', function () {
        navigator.serviceWorker.register(sw, { scope: scope }).catch(function () {});
    });
})();
