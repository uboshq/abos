/*
 * ⭐ কাউন্টারের যন্ত্র — Web Serial (Chrome/Edge), কোম্পানির সেটিং ধরে (pos.drawer.port, pos.scale.port; ডিফল্টে বন্ধ)।
 *
 * ড্রয়ার: রসিদ প্রিন্টারের ESC/POS "drawer kick" — ESC p m t1 t2 (27 112 0 25 250)। প্রিন্টারের সাথে লাগানো ড্রয়ার খোলে।
 * ওজন: মেশিনের পাঠানো লেখা ("ST,GS,+  1.250kg", "  1.250 kg", "W:001.250") থেকে প্রথম স্থির দশমিক সংখ্যা।
 *
 * ⓘ প্রথমবার ব্রাউজার একবার পোর্ট বাছতে বলে (requestPort); তারপর getPorts() মনে রাখে।
 * ⓘ যন্ত্র না থাকলে বা Web Serial না চললে কিছুই ভাঙে না — ওজন হাতে লেখা যায়, ড্রয়ার হাতে খোলা।
 */

export const DRAWER_KICK = Object.freeze([27, 112, 0, 25, 250])

/**
 * মেশিনের লেখা থেকে ওজন (কেজি, ৩ ঘর) — না পেলে null।
 * ⛔ "US" (unstable) লেখা থাকলে null: দোলায়মান ওজন বিলে বসে না। গ্রাম ("g") হলে কেজিতে।
 */
export function readWeight(text) {
    const line = String(text ?? '').trim()

    if (line === '' || /\bUS\b/i.test(line)) {
        return null
    }

    const m = line.match(/([0-9]+(?:\.[0-9]+)?)\s*(kg|g)?\b/i)

    if (!m) {
        return null
    }

    let value = Number(m[1])

    if ((m[2] || '').toLowerCase() === 'g') {
        value = value / 1000
    }

    if (!Number.isFinite(value) || value <= 0) {
        return null
    }

    return Math.round(value * 1000) / 1000
}

/** আগে দেওয়া পোর্ট, নাহলে একবার বাছতে বলা */
async function port() {
    if (typeof navigator === 'undefined' || !('serial' in navigator)) {
        throw new Error('no-serial')
    }

    const known = await navigator.serial.getPorts()

    return known[0] ?? navigator.serial.requestPort()
}

/** ড্রয়ার খোলা — প্রিন্টারে পাঁচ বাইট */
export async function kickDrawer(baudRate = 9600) {
    const p = await port()

    await p.open({ baudRate })

    try {
        const writer = p.writable.getWriter()

        await writer.write(new Uint8Array(DRAWER_KICK))
        writer.releaseLock()
    } finally {
        await p.close()
    }
}

/** মেশিন থেকে একবার পড়া — সর্বোচ্চ `ms` মিলিসেকেন্ড, প্রথম স্থির ওজন পেলেই থামে */
export async function weighOnce(baudRate = 9600, ms = 1500) {
    const p = await port()

    await p.open({ baudRate })

    const reader = p.readable.getReader()
    const decoder = new TextDecoder()
    const timer = setTimeout(() => reader.cancel(), ms)
    let buffer = ''

    try {
        for (;;) {
            const { value, done } = await reader.read()

            if (done) {
                break
            }

            buffer += decoder.decode(value, { stream: true })

            const lines = buffer.split(/\r?\n/)
            buffer = lines.pop() ?? ''

            for (const line of lines) {
                const weight = readWeight(line)

                if (weight !== null) {
                    return weight
                }
            }
        }

        return readWeight(buffer)
    } finally {
        clearTimeout(timer)
        reader.releaseLock()
        await p.close()
    }
}
