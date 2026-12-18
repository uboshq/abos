/*
 * ABOS Beauty - the "Book now" button for a salon's own website (Beauty digital D6; [[BookNowLinks]]).
 *
 *   <script src="https://<abos>/beauty-book-widget.js" data-abos-book="<brand booking slug>" async></script>
 *
 * Optional on the same tag: data-label="Book now" (the button's words), data-place="left" (bottom-left instead of right),
 * data-button="none" (no floating button - only the site's own links/buttons marked data-abos-book-open open the booking).
 *
 * The booking opens on the brand's own pages in a window of their own (not a frame: the hold, the phone code and the
 * payment need ABOS's own session, which a frame on another site would not carry). A blocked popup opens a new tab.
 * Bookings made this way are counted under "widget" on the owner's Book Now page.
 */
(function () {
    'use strict';

    var script = document.currentScript || document.querySelector('script[data-abos-book]');
    if (!script || window.__abosBook) {
        return;
    }
    window.__abosBook = true;

    var slug = script.getAttribute('data-abos-book') || '';
    if (!/^[a-z0-9][a-z0-9-]{1,78}[a-z0-9]$/.test(slug)) {
        return;
    }
    var url = new URL(script.src, window.location.href).origin + '/book/' + slug + '?src=widget';

    function open(event) {
        if (event) {
            event.preventDefault();
        }
        var width = Math.min(520, window.screen.availWidth || 520);
        var height = Math.min(820, (window.screen.availHeight || 820) - 40);
        var left = Math.max(0, ((window.screen.availWidth || width) - width) / 2);
        var win = window.open(url, 'abosBook', 'popup=yes,width=' + width + ',height=' + height + ',left=' + left + ',top=20,noopener=no');
        if (!win) {
            var a = document.createElement('a');
            a.href = url;
            a.target = '_blank';
            a.rel = 'noopener';
            document.body.appendChild(a);
            a.click();
            a.remove();
            return;
        }
        try { win.opener = null; } catch (e) {}
        win.focus();
    }

    function wire() {
        var marked = document.querySelectorAll('[data-abos-book-open]');
        Array.prototype.forEach.call(marked, function (el) {
            el.addEventListener('click', open);
        });

        if (script.getAttribute('data-button') === 'none') {
            return;
        }

        var button = document.createElement('button');
        button.type = 'button';
        button.textContent = (script.getAttribute('data-label') || 'Book now').slice(0, 40);
        var side = script.getAttribute('data-place') === 'left' ? 'left' : 'right';
        button.style.cssText = 'position:fixed;' + side + ':20px;bottom:20px;padding:14px 22px;border-radius:999px;border:0;'
            + 'font:600 15px/1 system-ui,-apple-system,"Segoe UI",sans-serif;cursor:pointer;box-shadow:0 4px 14px rgba(0,0,0,.25);'
            + 'z-index:2147483646;background:rgb(190,24,93);color:white';
        button.addEventListener('click', open);
        document.body.appendChild(button);
    }

    if (document.body) {
        wire();
    } else {
        document.addEventListener('DOMContentLoaded', wire);
    }
})();
