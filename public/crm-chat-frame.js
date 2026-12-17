/*
 * ABOS CRM — ওয়েবসাইটের চ্যাটের ছোট পাতার কাজ (দ্বিতীয় ফাঁক ৩; [[LiveChat]], [[ChatPublicController]])।
 * ⓘ বার্তা বসে textContent দিয়ে — দর্শক বা কর্মীর লেখা কখনো HTML হয়ে চলে না।
 * ⓘ পাঁচ সেকেন্ড পরপর নতুন বার্তা আনে; ট্যাব লুকানো থাকলে থামে।
 */
(function () {
    'use strict';

    var root = document.querySelector('[data-abos-chat-frame]');
    if (!root) {
        return;
    }

    var listUrl = root.getAttribute('data-list-url');
    var sendUrl = root.getAttribute('data-send-url');
    var key = root.getAttribute('data-key');
    var failed = root.getAttribute('data-failed') || 'Not sent';
    var list = root.querySelector('[data-chat-list]');
    var form = root.querySelector('[data-chat-form]');
    var body = root.querySelector('[data-chat-body]');
    var name = root.querySelector('[data-chat-name]');
    var error = root.querySelector('[data-chat-error]');
    var lastId = 0;
    var busy = false;

    var mine = root.querySelector('template[data-chat-me]');
    var ours = root.querySelector('template[data-chat-us]');

    function add(message) {
        var item = (message.from === 'me' ? mine : ours).content.firstElementChild.cloneNode(true);
        item.querySelector('[data-text]').textContent = message.body;
        item.querySelector('[data-at]').textContent = message.at;
        list.appendChild(item);
        lastId = Math.max(lastId, message.id);
        list.scrollTop = list.scrollHeight;
    }

    function load() {
        if (busy || document.hidden) {
            return;
        }
        busy = true;
        fetch(listUrl + '?v=' + encodeURIComponent(key) + '&after=' + lastId, { headers: { Accept: 'application/json' } })
            .then(function (r) { return r.ok ? r.json() : { messages: [] }; })
            .then(function (data) { (data.messages || []).forEach(add); })
            .catch(function () {})
            .then(function () { busy = false; });
    }

    form.addEventListener('submit', function (event) {
        event.preventDefault();
        var text = body.value.trim();
        if (text === '') {
            return;
        }
        error.classList.add('hidden');
        fetch(sendUrl, {
            method: 'POST',
            headers: { Accept: 'application/json', 'Content-Type': 'application/json' },
            body: JSON.stringify({ v: key, body: text, name: name.value.trim() || null }),
        })
            .then(function (r) { return r.json().then(function (data) { return { ok: r.ok, data: data }; }); })
            .then(function (res) {
                if (!res.ok) {
                    error.textContent = (res.data && res.data.message) || failed;
                    error.classList.remove('hidden');
                    return;
                }
                body.value = '';
                load();
            })
            .catch(function () {
                error.textContent = failed;
                error.classList.remove('hidden');
            });
    });

    load();
    setInterval(load, 5000);
})();
