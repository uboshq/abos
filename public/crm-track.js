/*
 * ABOS CRM — ওয়েবসাইটের পাতা-দেখা, কেবল দর্শকের সম্মতিতে (তৃতীয় ফাঁক ১৮; [[SiteTracker]])।
 *
 *   <script src="https://<abos>/crm-track.js" data-abos-track="<৪০ অক্ষরের টোকেন>" async></script>
 *
 * ⛔ সম্মতির আগে কিছুই পাঠায় না — একটা ছোট পট্টি জিজ্ঞেস করে; "না" বললে আর কখনো জিজ্ঞেসও করে না, পাঠায়ও না।
 * ⓘ দর্শকের চাবি চ্যাটের চাবিই (একই localStorage) — চ্যাট করলে এজেন্ট দেখেন তিনি কী কী পাতা দেখছিলেন।
 * ⓘ পাঠায় কেবল path (query নয়), পাতার নাম আর আগের সাইটের নাম। `window.abosTrackForget()` ডাকলে সব মোছে আর থামে।
 * ⭐ সম্মতি ফিরিয়ে নেওয়া (CO, ২১ ডিসেম্বর ২০২৬): "হ্যাঁ" বলার পরে কোণে একটা ছোট "ট্র্যাকিং বন্ধ" বোতাম থাকে — চাপলে সব মোছে আর থামে।
 *   সাইট নিজের পাতায় (যেমন গোপনীয়তার পাতা) বোতাম রাখলে `data-stop-button="off"` দিয়ে এটা লুকানো যায়; তখন সেখানে `abosTrackForget()` ডাকতে হয়।
 */
(function () {
    'use strict';

    var script = document.currentScript || document.querySelector('script[data-abos-track]');
    if (!script || window.__abosTrack) {
        return;
    }
    window.__abosTrack = true;

    var token = script.getAttribute('data-abos-track') || '';
    if (!/^[A-Za-z0-9]{40}$/.test(token)) {
        return;
    }
    var origin = new URL(script.src, window.location.href).origin;
    /* ⓘ ঠিকানা ABOS নিজে স্নিপেটে লেখে; কেবল স্ক্রিপ্টের নিজের সার্ভারেই */
    var endpoint = script.getAttribute('data-endpoint') || '';
    if (endpoint.indexOf(origin + '/') !== 0) {
        return;
    }
    var keyStore = 'abosChat:' + token.slice(0, 8);
    var choiceStore = 'abosTrack:' + token.slice(0, 8);

    function get(name) {
        try { return window.localStorage.getItem(name); } catch (e) { return null; }
    }

    function put(name, value) {
        try { window.localStorage.setItem(name, value); } catch (e) {}
    }

    function visitorKey() {
        var key = get(keyStore);
        if (!key || !/^[A-Za-z0-9]{32,64}$/.test(key)) {
            var bytes = new Uint8Array(24);
            window.crypto.getRandomValues(bytes);
            key = Array.prototype.map.call(bytes, function (b) { return ('0' + b.toString(16)).slice(-2); }).join('');
            put(keyStore, key);
        }
        return key;
    }

    function send(path, body) {
        var url = endpoint + path;
        var data = JSON.stringify(body);
        if (navigator.sendBeacon) {
            navigator.sendBeacon(url, new Blob([data], { type: 'text/plain' }));
        } else {
            fetch(url, { method: 'POST', body: data, mode: 'no-cors', keepalive: true, credentials: 'omit' });
        }
    }

    function beat() {
        send('', {
            key: visitorKey(),
            consent: true,
            path: window.location.pathname,
            title: document.title ? document.title.slice(0, 200) : null,
            referrer: document.referrer || null
        });
    }

    var stopButton = null;

    window.abosTrackForget = function () {
        var key = get(keyStore);
        put(choiceStore, 'no');
        if (key) {
            send('/forget', { key: key });
        }
        if (stopButton) {
            stopButton.remove();
            stopButton = null;
        }
    };

    function offerStop() {
        if (stopButton || script.getAttribute('data-stop-button') === 'off') {
            return;
        }
        stopButton = document.createElement('button');
        stopButton.type = 'button';
        stopButton.textContent = script.getAttribute('data-stop') || 'Stop page tracking';
        stopButton.style.cssText = 'position:fixed;left:12px;bottom:12px;padding:4px 10px;border:1px solid rgba(0,0,0,.2);border-radius:6px;'
            + 'background:white;color:#111;font:12px/1.3 system-ui,sans-serif;opacity:.85;cursor:pointer;z-index:2147483644';
        stopButton.addEventListener('click', function () { window.abosTrackForget(); });
        document.body.appendChild(stopButton);
    }

    function ask() {
        var bar = document.createElement('div');
        bar.setAttribute('role', 'dialog');
        bar.setAttribute('aria-label', 'Privacy');
        bar.style.cssText = 'position:fixed;left:16px;right:16px;bottom:16px;max-width:520px;margin:0 auto;padding:12px 14px;'
            + 'background:white;color:#111;border:1px solid rgba(0,0,0,.15);border-radius:10px;box-shadow:0 6px 24px rgba(0,0,0,.2);'
            + 'font:14px/1.4 system-ui,sans-serif;z-index:2147483645';
        var text = document.createElement('p');
        text.style.cssText = 'margin:0 0 8px';
        text.textContent = script.getAttribute('data-consent-text')
            || 'May we note which pages you visit here, to help you better? Nothing is noted unless you agree.';
        var yes = document.createElement('button');
        yes.type = 'button';
        yes.textContent = script.getAttribute('data-yes') || 'Yes';
        yes.style.cssText = 'margin-right:8px;padding:6px 14px;border:0;border-radius:6px;background:rgb(15,118,110);color:white;cursor:pointer';
        var no = document.createElement('button');
        no.type = 'button';
        no.textContent = script.getAttribute('data-no') || 'No';
        no.style.cssText = 'padding:6px 14px;border:1px solid rgba(0,0,0,.2);border-radius:6px;background:white;cursor:pointer';
        yes.addEventListener('click', function () { put(choiceStore, 'yes'); bar.remove(); beat(); offerStop(); });
        no.addEventListener('click', function () { put(choiceStore, 'no'); bar.remove(); });
        bar.appendChild(text);
        bar.appendChild(yes);
        bar.appendChild(no);
        document.body.appendChild(bar);
    }

    function start() {
        var choice = get(choiceStore);
        if (choice === 'yes') {
            beat();
            offerStop();
        } else if (choice !== 'no') {
            ask();
        }
    }

    if (document.body) {
        start();
    } else {
        document.addEventListener('DOMContentLoaded', start);
    }
})();
