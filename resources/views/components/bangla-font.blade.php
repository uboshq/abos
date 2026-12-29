{{-- ⭐ বাংলা পর্দায় বাংলা অক্ষরের ফন্ট আগেভাগে (অডিট ২৭ সেপ্টেম্বর খ D-02; ৩০ ডিসেম্বর ২০২৬): ঠিকানাটা CSS-এর ভেতরে, তাই ব্রাউজার
     আগে CSS পড়ে তবেই জানত, আর প্রথম আঁকায় লেখা অন্য ফন্টে এসে বদলাত। ⓘ কেবল সাধারণ আর শিরোনামের ওজন; ইংরেজি পর্দায় কিছু নামে না।
     ⛔ ঠিকানা হুবহু app.css-এর `src`-এর মতো — `?v=` বসালে একই ফাইল দুইবার নামত। --}}
@if (app()->getLocale() === 'bn')
    <link rel="preload" href="/fonts/hind-siliguri-400-bengali.woff2" as="font" type="font/woff2" crossorigin>
    <link rel="preload" href="/fonts/hind-siliguri-600-bengali.woff2" as="font" type="font/woff2" crossorigin>
@endif
