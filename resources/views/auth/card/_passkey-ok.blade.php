{{-- ⓘ ব্রাউজারকে একবার জিজ্ঞেস — কম্পিউটারের নিজের তালা (Windows Hello, Touch ID …) আছে কি না; উত্তর না এলে ০-ই থাকে --}}
<script @nonce>
    (function () {
        var box = document.querySelector('[data-passkey-ok]');
        var pkc = window.PublicKeyCredential;
        if (!box || !pkc || typeof pkc.isUserVerifyingPlatformAuthenticatorAvailable !== 'function') { return; }
        pkc.isUserVerifyingPlatformAuthenticatorAvailable().then(function (yes) { box.value = yes ? '1' : '0'; }, function () {});
    })();
</script>
