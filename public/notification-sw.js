/*
 * ⭐ ABOS-এর Web Push — ব্রাউজারের পটভূমিতে খবর দেখানো (বিজ্ঞপ্তি ব্যবস্থাপনা, ধাপ ২)।
 *
 * ⓘ কেবল দুইটা কাজ: পুশ এলে শিরোনাম আর ছোট লেখা দেখানো, আর চাপলে ABOS-এর খবরটা খোলা (খোলার আগে সার্ভার আবার দেখে
 * কাগজটা নাগালে কি না)। কোনো ক্যাশ নেই, কোনো অফলাইন কাজ নেই।
 */
self.addEventListener('push', (event) => {
    let data = {}

    try {
        data = event.data ? event.data.json() : {}
    } catch (e) {
        data = {}
    }

    event.waitUntil(self.registration.showNotification(data.title || 'ABOS', {
        body: data.body || '',
        data: { url: data.url || '/' },
        icon: '/favicon.ico',
    }))
})

self.addEventListener('notificationclick', (event) => {
    event.notification.close()

    const url = (event.notification.data && event.notification.data.url) || '/'

    // ⛔ কেবল নিজের সাইটের ঠিকানা — বাইরের লিংক খোলা নয়
    if (new URL(url, self.location.origin).origin !== self.location.origin) return

    event.waitUntil(self.clients.openWindow(url))
})

/*
 * ⭐ কাউন্টার নেট ছাড়াও খোলে (গভীর অডিট, ২১ ডিসেম্বর ২০২৬; মালিক: "অফলাইন ম্যান্ডেটরি")।
 *
 * ⓘ কেবল যে পাতা নিজে বলে "আমাকে রাখো" (কাউন্টার, [[pos.js]] → `abos-keep-page`) — সেই ঠিকানা আগে নেট থেকে, নেট না থাকলে শেষ
 *   রাখা কপি। বিল তখন ব্রাউজারে জমা থাকে ([[pos-offline.js]]), নেট ফিরলে নিজে যায়। ⓘ `/build/` নামের-হ্যাশ ফাইল একবার আনলে রাখা।
 * ⛔ লগইন/লগআউটের পাতায় গেলেই সব রাখা কপি মোছে — এক কম্পিউটারে অন্য মানুষ আগের জনের কাউন্টার দেখবেন না।
 * ⛔ অন্য কোনো পাতা, POST, বা বাইরের ঠিকানা কখনো ধরা হয় না।
 */
const KEEP = 'abos-counter-v1'

self.addEventListener('message', (event) => {
    const data = event.data || {}
    if (data.type !== 'abos-keep-page' || typeof data.url !== 'string') return
    const url = new URL(data.url, self.location.origin)
    if (url.origin !== self.location.origin) return
    url.hash = ''
    // ⓘ পাতা যে /build/ ফাইলগুলো এখন পরে সেগুলো ছাড়া পুরনো ডিপ্লয়ের ফাইল মোছা — রাখা জায়গা নিজে বাড়ে না
    const now = new Set((Array.isArray(data.assets) ? data.assets : []).map((a) => new URL(a, self.location.origin).href))
    event.waitUntil(caches.open(KEEP).then(async (cache) => {
        await cache.add(new Request(url.href, { credentials: 'same-origin' }))
        if (now.size > 0) {
            for (const r of await cache.keys()) {
                if (new URL(r.url).pathname.startsWith('/build/') && !now.has(r.url)) await cache.delete(r)
            }
        }
    }).catch(() => {}))
})

self.addEventListener('fetch', (event) => {
    const req = event.request
    if (req.method !== 'GET') {
        if (req.mode === 'navigate' && /\/logout\/?$/.test(new URL(req.url).pathname)) {
            event.waitUntil(caches.delete(KEEP))
        }

        return
    }
    const url = new URL(req.url)
    if (url.origin !== self.location.origin) return

    if (req.mode === 'navigate') {
        if (/^\/(login|logout)\/?$/.test(url.pathname)) {
            event.waitUntil(caches.delete(KEEP))

            return
        }
        event.respondWith((async () => {
            const cache = await caches.open(KEEP)
            const kept = await cache.match(req, { ignoreSearch: false })
            try {
                const fresh = await fetch(req)
                // ⓘ কেবল আগে থেকে রাখা পাতা হালনাগাদ — নতুন পাতা নিজে নিজে রাখা হয় না
                if (kept && fresh.ok && !fresh.redirected) {
                    await cache.put(req, fresh.clone())
                }

                return fresh
            } catch (e) {
                if (kept) return kept
                throw e
            }
        })())

        return
    }

    if (url.pathname.startsWith('/build/')) {
        event.respondWith((async () => {
            const cache = await caches.open(KEEP)
            const hit = await cache.match(req)
            if (hit) return hit
            const fresh = await fetch(req)
            if (fresh.ok) await cache.put(req, fresh.clone())

            return fresh
        })())
    }
})
