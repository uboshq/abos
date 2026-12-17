/*
 * ABOS CRM — ওয়েবসাইটে বসানোর চ্যাট-বোতাম (দ্বিতীয় ফাঁক ৩; [[LiveChat]])।
 *
 *   <script src="https://<abos>/crm-chat-widget.js" data-abos-chat="<৪০ অক্ষরের টোকেন>" async></script>
 *
 * ⓘ দর্শকের চাবি এই সাইটের localStorage-এ (একই ব্রাউজারে ফিরে এলে একই কথোপকথন); চ্যাট খোলে ABOS-এর iframe-এ,
 *   আর ABOS সেই iframe কেবল উইজেটে লেখা সাইটগুলোতেই খুলতে দেয়।
 */
(function () {
    'use strict';

    var script = document.currentScript || document.querySelector('script[data-abos-chat]');
    if (!script || window.__abosChat) {
        return;
    }
    window.__abosChat = true;

    var token = script.getAttribute('data-abos-chat') || '';
    if (!/^[A-Za-z0-9]{40}$/.test(token)) {
        return;
    }
    var origin = new URL(script.src, window.location.href).origin;
    var store = 'abosChat:' + token.slice(0, 8);

    function visitorKey() {
        var key = null;
        try { key = window.localStorage.getItem(store); } catch (e) {}
        if (!key || !/^[A-Za-z0-9]{32,64}$/.test(key)) {
            var bytes = new Uint8Array(24);
            window.crypto.getRandomValues(bytes);
            key = Array.prototype.map.call(bytes, function (b) { return ('0' + b.toString(16)).slice(-2); }).join('');
            try { window.localStorage.setItem(store, key); } catch (e) {}
        }
        return key;
    }

    var button = document.createElement('button');
    button.type = 'button';
    button.setAttribute('aria-label', 'Chat');
    button.textContent = '\uD83D\uDCAC';
    button.style.cssText = 'position:fixed;right:20px;bottom:20px;width:56px;height:56px;border-radius:50%;border:0;'
        + 'font-size:24px;cursor:pointer;box-shadow:0 4px 14px rgba(0,0,0,.25);z-index:2147483646;background:rgb(15,118,110);color:white';

    var frame = null;
    button.addEventListener('click', function () {
        if (!frame) {
            frame = document.createElement('iframe');
            frame.title = 'Chat';
            frame.src = origin + '/crm/chat/' + token + '?v=' + visitorKey();
            frame.style.cssText = 'position:fixed;right:20px;bottom:88px;width:340px;max-width:calc(100vw - 40px);height:480px;'
                + 'max-height:calc(100vh - 120px);border:1px solid rgba(0,0,0,.15);border-radius:12px;'
                + 'box-shadow:0 8px 28px rgba(0,0,0,.25);z-index:2147483647;background:white';
            document.body.appendChild(frame);
            return;
        }
        frame.style.display = frame.style.display === 'none' ? 'block' : 'none';
    });

    if (document.body) {
        document.body.appendChild(button);
    } else {
        document.addEventListener('DOMContentLoaded', function () { document.body.appendChild(button); });
    }
})();
