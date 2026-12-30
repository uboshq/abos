#!/usr/bin/env bash
#
# ⭐ লাইভে তোলার একটাই পথ, cPanel-এ (Adi আর Managio) — আর কিছু ভাঙলে নিজেই আগের অবস্থায় ফেরে (চেকলিস্ট ক §১.১০; মালিক, ৩০ ডিসেম্বর ২০২৬)।
#
# ⛔ আগে দুইটা আলাদা স্ক্রিপ্ট সার্ভারের হোমে ছিল, আর মাঝপথে থামলে সাইট রক্ষণাবেক্ষণের পাতায় পড়ে থাকত, যতক্ষণ না কেউ হাতে তোলে।
#
# ব্যবহার (সার্ভারে):
#   bash infra/cpanel-deploy.sh adi     <পুরো sha> --tested "tb2 tb3 tb4 সবুজ"
#   bash infra/cpanel-deploy.sh managio <পুরো sha> --tested "…"
#   … --check      কিছু না বদলে কেবল পাহারাগুলো দেখে
#
# ধাপ: পাহারা → যাচাই করা ব্যাকআপ → রক্ষণাবেক্ষণ → কোড → নির্ভরতা → মাইগ্রেশন → ক্যাশ → সাইট খোলা → দেখা।
# ব্যর্থ হলে: আগের কোড; মাইগ্রেশন শুরু হয়ে থাকলে ডাটাবেসও ব্যাকআপ থেকে (সাইট তখনো বন্ধ, তাই মাঝে কারও লেখা হারায় না)।
# ⛔ সাইট খোলার পরে ভাঙা ধরা পড়লে ডাটাবেসে হাত দেওয়া হয় না — ততক্ষণে মানুষ লিখেছেন; তখন কেবল কোড ফেরে আর হাতে দেখতে বলে।
set -Eeuo pipefail

SITE=${1:-}; SHA=${2:-}; shift 2 2>/dev/null || true
TESTED=''; CHECK=0
while [ $# -gt 0 ]; do
    case "$1" in
        --tested) TESTED=${2:-}; shift 2 ;;
        --check)  CHECK=1; shift ;;
        *) echo "অচেনা কথা: $1"; exit 2 ;;
    esac
done

REPO=${ABOS_DEPLOY_REPO:-https://github.com/uboshq/abos.git}
BRANCH=${ABOS_DEPLOY_BRANCH:-fe/beauty-int}
KEEP=${ABOS_DEPLOY_BACKUPS:-$HOME/deploy-backups}

case "$SITE" in
    adi)     APP=${ABOS_DEPLOY_APP:-$HOME/abos};                 PAGES='https://erp.adi.com.bd/health https://erp.adi.com.bd/login' ;;
    managio) APP=${ABOS_DEPLOY_APP:-$HOME/managio.ubosbd.com};   PAGES='https://managio.ubosbd.com/health https://managio.ubosbd.com/login' ;;
    *) echo "কোন সাইট? adi বা managio"; exit 2 ;;
esac

say()  { printf '== %s\n' "$*"; }
stop() { printf 'থামল: %s\n' "$*" >&2; exit 1; }
setting() { { grep "^$1=" .env || true; } | head -1 | cut -d= -f2- | tr -d '\r"'; }   # লাইনটা না থাকলে খালি, থামা নয়

# ── ১. পাহারা — এখানে থামলে কিছুই বদলায়নি ─────────────────────────────
[[ "$SHA" =~ ^[0-9a-f]{40}$ ]] || stop "পুরো ৪০ অক্ষরের sha দিন"
[ -n "$TESTED" ] || stop "--tested দিয়ে বলুন কোন পরীক্ষাগুলো সবুজ — লাল বা না-চালানো কোড লাইভে ওঠে না"
cd "$APP"; [ -f artisan ] && [ -f .env ] || stop "$APP-এ ABOS নেই"
if [ "$SITE" = adi ]; then
    [ "$(setting ABOS_LOGIN_BRAND)" = adi ] || stop ".env আদির নয়"
    [ "$(setting ABOS_PLATFORM)" != true ] || stop "আদিতে প্ল্যাটফর্ম চালু"
else
    [ -n "$(setting ABOS_HOST_COMPANIES)" ] || stop "Managio-র কোম্পানির তালা নেই"
fi
git fetch -q "$REPO" "$BRANCH"
[ "$(git rev-parse FETCH_HEAD)" = "$SHA" ] || stop "$BRANCH-এর মাথা এই sha নয়"
BEFORE=$(git rev-parse HEAD)
git merge-base --is-ancestor "$BEFORE" "$SHA" || stop "লাইভের কোড এই sha-র ভেতরে নেই — তুললে লাইভের কাজ হারাত"
# ⛔ সার্ভারে হাতে বদলানো কোনো ফাইল নতুন কোডেও বদলালে কোডের ধাপ মাঝপথে থামত — আগেই ধরা
CLASH=$(comm -12 <(git diff --name-only HEAD | sort) <(git diff --name-only "$BEFORE" "$SHA" | sort))
[ -z "$CLASH" ] || stop "সার্ভারে হাতে বদলানো, আর নতুন কোডেও বদলেছে: $CLASH"
[ "$(df -Pk "$HOME" | awk 'NR==2{print $4}')" -gt 1048576 ] || stop "এক গিগাবাইটের কম জায়গা — ব্যাকআপ ধরবে না"
say "$SITE: $(git rev-parse --short "$BEFORE") → $(git rev-parse --short "$SHA") · পরীক্ষা: $TESTED"
if [ "$CHECK" = 1 ]; then say "কেবল দেখা হলো, কিছু বদলায়নি"; exit 0; fi

# ── ২. ব্যাকআপ — পাসওয়ার্ড কেবল পরিবেশে, কখনো পর্দায় বা প্রক্রিয়ার তালিকায় নয় ─
DB=$(setting DB_DATABASE); DBU=$(setting DB_USERNAME); DBH=$(setting DB_HOST)
sql() { MYSQL_PWD="$(setting DB_PASSWORD)" mysql -h "${DBH:-localhost}" -u "$DBU" "$DB" "$@"; }
mkdir -p "$KEEP"; chmod 700 "$KEEP"
DUMP="$KEEP/pre-deploy-$SITE-$(date +%Y%m%d-%H%M%S).sql.gz"

take_backup() {
    MYSQL_PWD="$(setting DB_PASSWORD)" mysqldump --single-transaction --routines --triggers -h "${DBH:-localhost}" -u "$DBU" "$DB" | gzip > "$DUMP"
    gunzip -t "$DUMP"; chmod 600 "$DUMP"
    # ⛔ মাঝপথে কাটা ডাম্পও gzip হিসেবে ঠিক থাকে — শেষ লাইনটা থাকলেই পুরো
    gunzip -c "$DUMP" | tail -5 | grep -q 'Dump completed' || { echo "ব্যাকআপ অসম্পূর্ণ"; return 1; }
}

caches() { php artisan optimize:clear > /dev/null; php artisan abos:optimise | tail -2; php artisan queue:restart | tail -1; lock_secrets; }
lock_secrets() { chmod 600 .env; if [ -f bootstrap/cache/config.php ]; then chmod 600 bootstrap/cache/config.php; fi; }
libraries() { composer install --no-dev --no-scripts --optimize-autoloader --no-interaction 2>&1 | tail -3; php artisan package:discover | tail -1; }
to_code() { git read-tree -u -m HEAD "$1"; git update-ref refs/heads/main "$1"; git update-ref --no-deref HEAD "$1"; }
answers() { local p; for p in $PAGES; do [ "$(curl -s -o /dev/null -m 30 -w '%{http_code}' "$p")" = 200 ] || { echo "$p খোলেনি"; return 1; }; done; }

STAGE=guard
back() {
    local line=$1; trap - ERR; trap '' INT TERM HUP; set +e
    printf '\nব্যর্থ (ধাপ %s, লাইন %s) — আগের অবস্থায় ফেরানো হচ্ছে\n' "$STAGE" "$line" >&2
    if [ "$STAGE" != open ]; then php artisan down --retry=30 > /dev/null 2>&1; fi
    if [ "$(git rev-parse HEAD)" != "$BEFORE" ]; then to_code "$BEFORE"; fi
    if [ "$LIBS" = 1 ]; then libraries; else composer dump-autoload --no-dev --no-scripts --optimize --no-interaction > /dev/null 2>&1; fi
    if [ "$STAGE" = migrate ]; then
        # ⓘ ডাম্প পুরনো টেবিলগুলো বদলায়, কিন্তু নতুন কোডের বানানো টেবিল রেখে যায় — পরের বার মাইগ্রেশন ওগুলোতেই আটকাত
        sql -N -e "SELECT table_name FROM information_schema.tables WHERE table_schema = DATABASE() AND table_type = 'BASE TABLE'" | sort > "$KEEP/.after"
        comm -13 "$KEEP/.before" "$KEEP/.after" | while read -r t; do sql -e "SET FOREIGN_KEY_CHECKS=0; DROP TABLE \`$t\`"; done
        gunzip -c "$DUMP" | sql || { echo "⛔ ডাটাবেস ফেরানো যায়নি — সাইট বন্ধ রাখা হলো। ব্যাকআপ: $DUMP" >&2; exit 1; }
    fi
    caches; php artisan up
    if answers; then echo "আগের কোডে ফিরেছে, সাইট চলছে: $BEFORE" >&2; else echo "⛔ ফেরার পরেও সাইট ঠিক নেই — এখনই হাতে দেখুন: $BEFORE" >&2; fi
    if [ "$STAGE" = open ]; then echo "ⓘ সাইট খোলার পরে ভেঙেছে, তাই ডাটাবেসে হাত দেওয়া হয়নি। ব্যাকআপ: $DUMP" >&2; fi
    exit 1
}
LIBS=0
take_backup || stop "ব্যাকআপ হয়নি, কিছু বদলানো হয়নি"
say "ব্যাকআপ $(du -h "$DUMP" | cut -f1)"

trap 'back $LINENO' ERR
trap 'back হাতে-থামানো' INT TERM HUP   # ssh ছিঁড়লেও সাইট রক্ষণাবেক্ষণে পড়ে থাকে না

# ── ৩. রক্ষণাবেক্ষণ, তারপর ব্যাকআপটা আবার (একই নামে) ──
STAGE=code
php artisan down --retry=30
sleep 3   # চলতি অনুরোধগুলো শেষ হোক
take_backup   # ⛔ আসল ফেরার বিন্দু: সাইট বন্ধের পরের ডাম্প, তাই ফিরলে কারও শেষ বিক্রিও হারায় না
sql -N -e "SELECT table_name FROM information_schema.tables WHERE table_schema = DATABASE() AND table_type = 'BASE TABLE'" | sort > "$KEEP/.before"

# ── ৪. কোড আর নির্ভরতা ──
if ! git diff --quiet "$BEFORE" "$SHA" -- composer.lock; then LIBS=1; fi
to_code "$SHA"
if [ "$LIBS" = 1 ]; then libraries; else composer dump-autoload --no-dev --no-scripts --optimize --no-interaction 2>&1 | tail -1; fi

# ── ৫. ডাটাবেস ──
STAGE=migrate
php artisan migrate --force | tail -25
php artisan abos:sync-permissions | tail -2

# ── ৬. ক্যাশ, সাইট খোলা, দেখা ──
caches
printf '{"sha":"%s","deployed_at":"%s"}\n' "$SHA" "$(date -u +%Y-%m-%dT%H:%M:%SZ)" > storage/app/release-build.json
php artisan up
STAGE=open
answers
trap - ERR INT TERM HUP

printf '%s %s %s → %s · %s\n' "$(date '+%F %T')" "$SITE" "$BEFORE" "$SHA" "$TESTED" >> "$KEEP/deploys.log"
rm -f "$KEEP/.before" "$KEEP/.after"
say "হয়ে গেছে: $(git log --oneline -1 | cut -c1-70)"
say "আজকের লগে ভুল: $(grep -c '\.ERROR' "storage/logs/laravel-$(date +%F).log" 2>/dev/null || true)"
