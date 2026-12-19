/*
 * ABOS Beauty - registers the staff app's worker (plan row 36, "My day" as an app). Loaded by the "My day" page only;
 * fixed addresses, no inline script (CSP). The worker keeps only the offline page; the day's bookings stay on the server.
 */
(function () {
    'use strict';

    if (!('serviceWorker' in navigator)) {
        return;
    }
    window.addEventListener('load', function () {
        navigator.serviceWorker.register('/beauty/my-day/sw.js', { scope: '/beauty/my-day' }).catch(function () {});
    });
})();
