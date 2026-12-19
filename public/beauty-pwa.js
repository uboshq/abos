/*
 * ABOS Beauty - registers the brand's app worker (Beauty digital D8). Loaded by the brand's page shell with
 * data-sw (the worker's address) and data-scope (the brand's pages); no inline script (CSP).
 */
(function () {
    'use strict';

    var script = document.currentScript;
    if (!script || !('serviceWorker' in navigator)) {
        return;
    }
    var sw = script.getAttribute('data-sw') || '';
    var scope = script.getAttribute('data-scope') || '';
    if (!/^\/book\/[a-z0-9-]+\/sw\.js$/.test(sw) || !/^\/book\/[a-z0-9-]+\/$/.test(scope)) {
        return;
    }
    window.addEventListener('load', function () {
        navigator.serviceWorker.register(sw, { scope: scope }).catch(function () {});
    });
})();
