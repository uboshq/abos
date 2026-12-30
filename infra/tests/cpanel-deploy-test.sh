#!/usr/bin/env bash
# cpanel-deploy.sh-এর পাহারা আর ফেরার পথ — নকল সার্ভারে, আসল কিছু না ছুঁয়ে। চালানো: bash infra/tests/cpanel-deploy-test.sh
set -u
SCRIPT="$(cd "$(dirname "$0")/.." && pwd)/cpanel-deploy.sh"
W=$(mktemp -d); trap 'rm -rf "$W"' EXIT
BAD=0
ok() { if eval "$2"; then echo "  ঠিক   $1"; else echo "  ভুল   $1"; BAD=1; fi; }

# ── নকল যন্ত্র: প্রতিটা ডাক খাতায় ওঠে, আর FAIL_ON মিললে ভাঙে ──
mkdir "$W/bin"
cat > "$W/bin/php" <<'S'
#!/usr/bin/env bash
echo "php $*" >> "$CALLS"
if [ -n "${FAIL_ON:-}" ] && [[ "$*" == *"$FAIL_ON"* ]] && [ ! -f "$CALLS.failed" ]; then touch "$CALLS.failed"; exit 1; fi
if [[ "$*" == *"artisan migrate"* ]]; then touch "$CALLS.migrated"; fi
exit 0
S
cat > "$W/bin/composer" <<'S'
#!/usr/bin/env bash
echo "composer $*" >> "$CALLS"
S
cat > "$W/bin/mysqldump" <<'S'
#!/usr/bin/env bash
echo "mysqldump" >> "$CALLS"
echo "CREATE TABLE a;"; [ "${FAIL_ON:-}" = cut-dump ] || echo "-- Dump completed"
S
cat > "$W/bin/mysql" <<'S'
#!/usr/bin/env bash
if [[ "$*" == *information_schema* ]]; then echo a; if [ -f "$CALLS.migrated" ]; then echo new_table; fi; exit 0; fi
if [[ "$*" == *"DROP TABLE"* ]]; then echo "drop $*" >> "$CALLS"; exit 0; fi
cat > /dev/null; echo "mysql restore" >> "$CALLS"
S
cat > "$W/bin/curl" <<'S'
#!/usr/bin/env bash
echo curl >> "$CALLS"
if [ "${FAIL_ON:-}" = page ] && [ ! -f "$CALLS.failed" ]; then touch "$CALLS.failed"; printf 500; else printf 200; fi
S
printf '#!/usr/bin/env bash\nexit 0\n' > "$W/bin/sleep"
chmod +x "$W"/bin/*

g() { git -C "$W/src" -c user.name=t -c user.email=t@t "$@" > /dev/null 2>&1; }
git init -q -b fe/beauty-int "$W/src"
printf old > "$W/src/code"; printf x > "$W/src/artisan"; printf '.env\nstorage\nbootstrap\n' > "$W/src/.gitignore"; g add -A; g commit -m one; OLD=$(git -C "$W/src" rev-parse HEAD)
printf new > "$W/src/code"; g add -A; g commit -m two; NEW=$(git -C "$W/src" rev-parse HEAD)

run() { # run <কী ভাঙবে> [বাড়তি …]
    rm -rf "$W/app" "$W/keep" "$W"/calls*; git clone -q "$W/src" "$W/app"; git -C "$W/app" checkout -q -B main "$OLD"
    mkdir -p "$W/app/storage/app" "$W/app/storage/logs" "$W/app/bootstrap/cache"
    printf 'ABOS_LOGIN_BRAND=%s\nDB_DATABASE=d\nDB_USERNAME=u\nDB_PASSWORD=very-secret\n' "${BRAND:-adi}" > "$W/app/.env"
    [ -z "${DIRTY:-}" ] || printf hand > "$W/app/code"
    local f=$1; shift
    OUT=$(CALLS="$W/calls" FAIL_ON="$f" PATH="$W/bin:$PATH" ABOS_DEPLOY_REPO="$W/src" ABOS_DEPLOY_APP="$W/app" ABOS_DEPLOY_BACKUPS="$W/keep" bash "$SCRIPT" "$@" 2>&1); RC=$?
    touch "$W/calls"
}
at() { [ "$(git -C "$W/app" rev-parse HEAD)" = "$1" ] && [ "$(cat "$W/app/code")" = "$2" ]; }
called() { grep -qF -- "$1" "$W/calls"; }

echo "ঠিকঠাক চললে"; run '' adi "$NEW" --tested t
ok "সফল, নতুন কোড"            '[ $RC = 0 ] && at "$NEW" new'
ok "সাইট খোলা, খাতায় লেখা"     'called "artisan up" && grep -q "$NEW" "$W/keep/deploys.log"'
ok "ডাটাবেস ফেরানো হয়নি"        '! called "mysql restore"'
ok "পাসওয়ার্ড পর্দায় নেই"        '! grep -q very-secret <<< "$OUT"'

echo "মাইগ্রেশন ভাঙলে"; run 'artisan migrate' adi "$NEW" --tested t
ok "ব্যর্থ বলে, পুরনো কোড"      '[ $RC = 1 ] && at "$OLD" old'
ok "ডাটাবেস ফেরে, সাইট খোলে"   'called "mysql restore" && [ "$(tail -4 "$W/calls" | grep -c "artisan up")" = 1 ]'

echo "মাইগ্রেশনের পরে ভাঙলে"; run 'sync-permissions' adi "$NEW" --tested t
ok "নতুন টেবিল সরে, তারপর ফেরে" 'at "$OLD" old && called "DROP TABLE \`new_table\`" && called "mysql restore"'

echo "সাইট খোলার পরে ভাঙলে"; run page adi "$NEW" --tested t
ok "কোড ফেরে, ডাটাবেস নয়"      '[ $RC = 1 ] && at "$OLD" old && ! called "mysql restore"'

echo "পাহারা — কিছুই বদলায় না"
run cut-dump adi "$NEW" --tested t;     ok "কাটা ব্যাকআপ"        '[ $RC = 1 ] && at "$OLD" old && ! called "artisan down"'
run '' adi "$NEW";                      ok "পরীক্ষার কথা নেই"     '[ $RC = 1 ] && ! called mysqldump'
run '' adi "$OLD" --tested t;           ok "ব্রাঞ্চের মাথা নয়"     '[ $RC = 1 ] && ! called mysqldump'
BRAND=other run '' adi "$NEW" --tested t; ok "অন্য সাইটের .env"    '[ $RC = 1 ] && ! called mysqldump'
DIRTY=1 run '' adi "$NEW" --tested t;   ok "হাতে বদলানো ফাইল"    '[ $RC = 1 ] && ! called mysqldump && [ "$(cat "$W/app/code")" = hand ]'
run '' adi "$NEW" --tested t --check;   ok "--check কেবল দেখে"    '[ $RC = 0 ] && at "$OLD" old && ! called mysqldump'

[ $BAD = 0 ] && echo "সব ঠিক" || { echo "ভুল আছে"; exit 1; }
