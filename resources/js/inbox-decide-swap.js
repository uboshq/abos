/*
 * ⭐ অনুমোদনের সিদ্ধান্ত — পুরো পাতা নতুন করে না এনে কেবল পাতার কাজের অংশ (`main#main`) বদলায়।
 *
 * মালিক, ৮ ডিসেম্বর ২০২৬: "নিশ্চিত বাটন চাপি, তখন পুরা ব্যাকগ্রাউন্ডে যা আছে সম্পূর্ণটা … রিফ্রেশ হয়ে আবার নতুন করে আসে …
 * পুরা স্ক্রিনটা রিলোড হইলে তো আর এক ঝামেলা"।
 *
 * ⓘ কীভাবে:
 *   - সিদ্ধান্তের ফর্ম (অনুমোদন, প্রত্যাখ্যান, ফেরত, ফরোয়ার্ড — `[data-approval-decide-wrap]`-এর ভেতরে) আগের মতোই জমা হয়,
 *     কেবল `fetch` দিয়ে; সার্ভার আগের মতোই ইনবক্সে ফেরত পাঠায় (redirect), আর সেই পাতার `main#main` এই পাতার `main#main`-এ বসে।
 *   - তাই উপরের বার, রেল, মেনু, নিচের ফিতা নড়ে না; তালিকা, মাথার গোনা, "অনুমোদন হয়েছে" বার্তা আর ডানের কাগজ নতুন হয়।
 *   - ⛔ "নিশ্চিত?" প্রশ্ন আগের মতোই ([[actions.js]], capture ধাপে) — এখানে কেবল হ্যাঁ বলার পরের জমাটা আসে।
 *   - ⛔ যা-ই অচেনা লাগে (অন্য উৎস, HTML নয়, ভুলের উত্তর, নেটওয়ার্ক) — পুরনো পথে ফেরে: ফর্মটা সাধারণভাবে জমা হয়,
 *     বা উত্তরের ঠিকানায় যাওয়া হয়। অর্থাৎ সবচেয়ে খারাপ অবস্থাও আগের আচরণ, তার চেয়ে খারাপ নয়।
 */
const DECIDE = '[data-approval-decide-wrap] form'
export const ANNOUNCE_MS = 100

export function inboxDecideSwap (doc = document, win = window, { after = () => {} } = {}) {
    if (typeof win.fetch !== 'function' || typeof win.DOMParser !== 'function') {
        return () => {}
    }

    const onSubmit = (event) => {
        if (event.defaultPrevented) {
            return
        }

        const form = event.target

        if (! (form instanceof win.HTMLFormElement) || ! form.matches(DECIDE)) {
            return
        }

        if ((form.getAttribute('method') || 'get').toLowerCase() !== 'post' || form.hasAttribute('data-no-swap')) {
            return
        }

        const main = doc.querySelector('main#main')

        if (! main || ! main.contains(form)) {
            return
        }

        event.preventDefault()

        const submitter = event.submitter && event.submitter.form === form ? event.submitter : null

        send(doc, win, form, submitter, main, after)
    }

    doc.addEventListener('submit', onSubmit)

    // ⓘ খুলে নেওয়ার পথ — পরীক্ষার জন্য
    return () => doc.removeEventListener('submit', onSubmit)
}

async function send (doc, win, form, submitter, main, after) {
    const body = new win.FormData(form)

    if (submitter && submitter.name) {
        body.append(submitter.name, submitter.value ?? '')
    }

    // ⓘ দুবার চাপা ঠেকাতে — উত্তর না আসা পর্যন্ত ফর্মের বোতামগুলো বন্ধ
    const buttons = [...form.querySelectorAll('button, [type="submit"]')]
    buttons.forEach((button) => { button.disabled = true })
    main.setAttribute('aria-busy', 'true')

    let response

    try {
        response = await win.fetch(form.action, {
            method: 'POST',
            body,
            credentials: 'same-origin',
            headers: { Accept: 'text/html' },
            redirect: 'follow',
        })
    } catch {
        // ⓘ নেটওয়ার্ক — পুরনো পথে জমা (submit() কোনো submit ঘটনা ছোড়ে না, তাই এখানে আর ফেরে না)
        buttons.forEach((button) => { button.disabled = false })
        main.removeAttribute('aria-busy')
        form.submit()

        return
    }

    const to = new URL(response.url || form.action, win.location.href)
    const html = (response.headers.get('content-type') || '').includes('text/html')

    if (! response.ok || to.origin !== win.location.origin || ! html) {
        win.location.assign(to.toString())

        return
    }

    const next = new win.DOMParser().parseFromString(await response.text(), 'text/html')
    const fresh = next.querySelector('main#main')

    if (! fresh) {
        win.location.assign(to.toString())

        return
    }

    const list = main.querySelector('[data-inbox-list]')
    const listTop = list ? list.scrollTop : 0

    main.innerHTML = fresh.innerHTML
    main.removeAttribute('aria-busy')

    if (next.title) {
        doc.title = next.title
    }

    // ⓘ replace, push নয় — ফিরে যাওয়ার বোতাম পুরনো ঠিকানায় গিয়ে পুরনো তালিকা দেখাত না, আগের পাতাতেই যায় (জমার পরের redirect-এর মতো)
    if (to.toString() !== win.location.href) {
        win.history.replaceState(win.history.state, '', to.toString())
    }

    const newList = main.querySelector('[data-inbox-list]')

    if (newList) {
        newList.scrollTop = listTop
    }

    after(main)

    // ⓘ পর্দা-পাঠক আর কী-বোর্ড — বার্তাটা (role=status) পড়া হয়; ফোকাস তালিকার শুরুতে, হারিয়ে যাওয়া বোতামে নয়
    const said = main.querySelector('[role="status"]')
    const land = main.querySelector('[data-inbox-list] a, [data-inbox-list] [tabindex]') || said

    if (land && typeof land.focus === 'function') {
        land.focus({ preventScroll: true })
    }

    // ⓘ নতুন ঢোকা role=status-এর লেখা অনেক পর্দা-পাঠক পড়ে না (জায়গাটা আগে থেকে ছিল না) — তাই খালি করে একটু পরে আবার বসানো,
    //   তখন এটা "বদল" হিসেবে শোনা যায় (WCAG 2.2 §4.1.3)
    if (said) {
        const words = said.textContent
        said.textContent = ''
        setTimeout(() => { said.textContent = words }, ANNOUNCE_MS)
    }
}
