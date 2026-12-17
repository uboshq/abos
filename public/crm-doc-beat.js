/*
 * ABOS CRM — পাঠানো কাগজের পাতা খোলা থাকলে ১৫ সেকেন্ডে একবার "এখনো দেখছি" (দ্বিতীয় ফাঁক ৭; [[DocViews::beat()]])।
 * ⓘ ট্যাব লুকানো থাকলে পাঠায় না — দেখা মানে চোখের সামনে থাকা।
 */
(function () {
    'use strict';

    var el = document.querySelector('[data-doc-beat]');
    if (!el) {
        return;
    }
    var url = el.getAttribute('data-doc-beat');
    var view = el.getAttribute('data-view');
    var token = el.getAttribute('data-csrf');

    setInterval(function () {
        if (document.hidden) {
            return;
        }
        fetch(url, {
            method: 'POST',
            headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': token },
            body: JSON.stringify({ view: view }),
            credentials: 'same-origin',
        }).catch(function () {});
    }, 15000);
})();
