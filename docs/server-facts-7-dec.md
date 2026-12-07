# Server facts: 7 Dec 2026 (read-only)

These are the real facts behind the server dashboard. The sample's numbers were only illustrations.

Sources:
- the NEXUS coordinator's read of the Mac mini (7 Dec, 18:45);
- this branch's read-only checks, 18:43–18:50:
  - EBN as `univerbd`: commands run in the home folder and `~/demo` only; nothing was listed inside `~/abos`;
  - Mac mini: `ssh ubos-office`, read-only;
- the ABOS repo (`infra/`, `config/abos.php`, `BackupService`).

Nothing was written, restarted or changed anywhere.

---

## 1. Servers

| Server | What it is | Hardware | Runs |
|---|---|---|---|
| **EBN `bdix14.ebnserver.com`** (115.187.19.50, ssh 57813, user `univerbd`) | Shared cPanel + CloudLinux (LVE, CageFS, jailshell). No root, no Docker. | Host: Intel Xeon E5-2695 v4, 72 threads, 251 GB RAM, `/` 5.4 TB (36% used), up 12 days, load 17–18. **These are the host's numbers, shared with every account on it. They are not ours.** | ABOS **live** `erp.adi.com.bd` (`~/abos`); ABOS **demo** `demo.adi.com.bd` (`~/demo`); other sites: adi.com.bd, os.adi.com.bd, erp.univer.com.bd, univer.com.bd, ubosbd.com |
| **Mac mini** (office, `ubos-office`) | NEXUS production server (Docker) and the ABOS backup puller | Apple M4, 10 cores, 16 GB RAM, macOS 27.0.1, up 5 days | NEXUS stacks and services (§2.2); a local ABOS install (§2.3); the ABOS offsite pulls (§3.2) |

### 1.1 Our share on EBN: CloudLinux LVE limits

This is the real "size of our server", from `uapi ResourceUsage get_usages`. It counts the whole cPanel account, live and demo together.

| id | Now | Limit |
|---|---|---|
| lvecpu (CPU) | 8 % | 100 % (= 1 core) |
| lvememphy (physical RAM) | 0.2 GB | 6 GB |
| lveep (entry processes) | 1 | 150 |
| lvenproc (processes) | 11 | 200 |
| lveio (I/O) | 0 | 50 MB/s |
| lveiops | 0 | 2048 |
| lveinodes | 66,750 | 700,000 |
| disk_usage | 12.6 GB | 50 GB |
| cachedmysqldiskusage | 1.0 GB | 42 GB |
| bandwidth (this month) | 1.4 GB | no limit |
| mysql_databases | 7 | no limit |

`uapi Quota get_quota_info` agrees: 12,056 MB used of 51,200 MB.

### 1.2 Mac mini disks

| Volume | Size | Used | Holds |
|---|---|---|---|
| internal, Data volume (`/System/Volumes/Data`) | 228 GB | **87 %, already over the 85 % line** | system, Docker, NEXUS Postgres, the local ABOS, `~/abos-backups`, `~/nexus/infra/backups` |
| `/Volumes/External` | 1.8 TB exFAT | 10–11 % | `NEXUS-BACKUP/{nexus,manager,univer}`, `ABOS-BACKUP/abos` |
| `/Volumes/ABOS-BACKUP` | 223 GB APFS | 1 % | `abos` (live pulls), `univer-signing-key` |

---

## 2. Services

### 2.1 EBN

- **PHP**:
  - 8.5.13 (`ea-php85`) for demo; live uses `/usr/local/bin/php` (the selector).
  - The web runs `lsphp`.
  - `proc_open` and `shell_exec` are disabled by default.
  - The cron lines pass `-d disable_functions=`, so the **scheduler can run shell commands; web requests cannot**.
- **Database**:
  - MariaDB 11.4.14, **one server shared by all accounts**: `Threads_connected` 123, `max_connections` 500, `Slow_queries` 6,287 are host-wide.
  - Our user has `USAGE` plus its own databases only; no `PROCESS`.
  - Demo DB `univerbd_abosdemo`: 78.4 MB (information_schema).
- **Cron** (`crontab -l`):
  - `* * * * *` live `schedule:run`, logged to `~/abos/storage/logs/schedule.log`;
  - `0 2 * * *` `~/backup-abos.sh`, logged to `~/abos/storage/logs/backup.log`;
  - `* * * * *` demo `schedule:run` (ea-php85), logged to `~/demo/storage/logs/schedule.log`;
  - `30 2 * * *` `~/backup-demo.sh`, logged to `~/demo/storage/logs/backup.log`.
- **SSL**, read through `uapi SSL installed_hosts`, with the expiry date of each:

  | Domain | SSL until | Days left on 7 Dec |
  |---|---|---|
  | erp.adi.com.bd | 2026-12-14 | **7** |
  | adi.com.bd | 2026-12-14 | **7** |
  | os.adi.com.bd | 2026-12-11 | **4** |
  | demo.adi.com.bd | 2026-12-29 | 22 |
  | univerbd.net | 2027-02-12 | — |
  | erp.univer.com.bd | 2027-02-17 | — |
  | univer.com.bd | 2027-01-09 | — |
  | ubosbd.com | 2027-02-26 | — |

  Expiries within 7 days are normal for AutoSSL, which renews in the last days. The dashboard must still show the days left and raise the ≤14-day alert if a renewal does not happen.

### 2.2 Mac mini

- **Docker containers**:
  - per stack: `infra-*`, `manager-*`, `univer-*` (backend, frontend, postgres:17, redis, whatsapp-bridge);
  - `edge-nginx`; 4 × `nexus-shops-*`; `univer-site`; `univer-demo-sites`;
  - `ava-app` + `ava-postgres:18`.
- **Host launchd services**: `bd.univer.ai-gateway`, whisper, tts, `bd.univer.abos-livekit` (ABOS calls), `sh.brew.ollama`.
  - Ollama is loaded, but `/api/ps` answered with `{"models":[]}` at 18:45 (no model in memory); the NEXUS coordinator saw it not answering.
- **launchd jobs**:
  - `com.univer.{ubos,manager,univer,ava,abos}.backup`;
  - `com.univer.abos.offsite`, `com.univer.abos.scheduler`;
  - `com.univer.ubos.restoretest`, `com.univer.ubos.certrenew`, `docker.autostart`.
- **Monitoring**: **no Prometheus and no node_exporter today** (`:9090` and `:9100` do not answer). NEXUS will run one shared Prometheus later.
- **Domains** (Cloudflare tunnel): nexus.univer.com.bd, erp.univerbd.net, manager.univer.com.bd, app.ubosbd.com, univer.com.bd, univer.bd, ubosbd.com.
  - `certrenew` fails for manager.univer.com.bd and ubos.adi.com.bd.

### 2.3 Mac mini: the local ABOS install (not live)

- `~/abos`, `APP_URL=http://192.168.68.56`, MySQL 8.4 database `abos`, at main `ae03a14fd`.
- `com.univer.abos.scheduler` runs `schedule:run` every 60 s with PHP 8.3.
- `.env` sets:
  - `ABOS_BACKUP_PATH=/Users/mac/abos-backups`, so its own `abos:backup` (01:30) writes into the **same folder** the live pull uses;
  - `ABOS_BACKUP_KEEP_DAYS=30`.
- `~/abos-backups/mirror.log`: **mirror copy failing every day**, e.g. "কপি হয়েছে 0 টা, ব্যর্থ 32 টা" on 7 Dec 08:11, and the same every day back to at least 3 Dec.

---

## 3. Backups: what, where, when, retention, offsite, status file

### 3.1 On EBN

| What | Writer | When | Where | Retention | Check | Status / log |
|---|---|---|---|---|---|---|
| **Live** DB dump | `~/backup-abos.sh` (cron) | 02:00 daily | `~/abos/backups/abos-YYYYMMDD-HHMMSS.sql.gz` | 30 days (`-mtime +30`) | `gunzip -t` and ≥100 `CREATE TABLE` | `~/abos/storage/logs/backup.log` (one line per run: "ঠিক আছে — file, n টেবিল") |
| Live, Laravel path | `abos:backup-due` (scheduler, hourly; runs `abos:backup` at `ABOS_BACKUP_AT`, default 01:30; PdoDumper when `proc_open` is off) | daily | `config abos.backup.path` | `ABOS_BACKUP_KEEP_DAYS` (default 30) | `BackupService::verify()` | `backup_runs` table, `storage/logs/backup.log` |
| **Demo** DB dump | `~/backup-demo.sh` (cron) | 02:30 daily | `~/demo/backups/abos-YYYYMMDD-HHMMSS.sql.gz` (last 7 Dec 02:30, 1.9 MB) | 30 days | `gunzip -t` and ≥100 tables | `~/demo/storage/logs/backup.log` |
| Offsite receipt | written to live by the Mac (§3.2) | after each good pull | `~/abos/storage/app/backup-offsite.json` `{"at","where"}`, read by `BackupService::offsiteAt()` | — | — | — |
| Pull receipt (uncommitted) | `abos:backup-pulled` + `BackupService::rememberPull()` | — | `storage/app/backup-pulled.json` | — | — | Exists only uncommitted in `E:\ABOS\abos` (someone's work in progress); not on main. |

Notes:
- ⚠ The repo copy `infra/backup-abos.sh` is **not** what runs. It writes `$HOME/backups`, keeps 14 days and checks for ≥1 table. The deployed `~/backup-abos.sh` writes `~/abos/backups`, keeps 30 days and checks for ≥100 tables.
- `~/backups` on EBN is empty except an empty `data/`.
- ⚠ **Demo has no offsite copy.** Both Mac pull scripts list only `~/abos/backups`.
- The demo dump fell from 7.5 MB (5 Dec) to 1.8 MB (6 Dec). That is consistent with the demo data being reset that day.

### 3.2 Offsite copies of live (pulled by the Mac mini; EBN never pushes)

| # | Job | When | Pulls to | Retention | Status file / log | State on 7 Dec |
|---|---|---|---|---|---|---|
| A | cron `15 3 * * *`: `ssh localhost run`, which runs `~/abos-backup-pull.sh` through an authorized_keys forced command | 03:15 | **SSD** `/Volumes/ABOS-BACKUP/abos/{db,files}` and **HDD** `/Volumes/External/ABOS-BACKUP/abos/{db,files}`; `files-YYYYMMDD.tar.gz` = live `~/abos/storage/app` | SSD: 7 days. HDD: 30 days daily, Sundays for 84 days, the 1st of each month for 2 years. | `~/abos-backup-pull.status` (one line: `ok\|fail <time> <summary>`); `~/abos-backup-pull.log`; on success writes the receipt to live `backup-offsite.json` | **ok 2026-12-07 03:16:52**, 83 new. SSD: 27 dbs, 8 file bundles, 1.2 GB. HDD: 106 dbs, 20 file bundles, 4.4 GB. |
| B | launchd `com.univer.abos.offsite`, `~/pull-abos-backup.sh` | 03:15 and 15:15 | `~/abos-backups` (internal disk, the disk that is 87 % full); then `rclone copy` to **Google Drive** `gdrive:abos-backups` | 90 days local; Drive: files up to 100 days old are copied | `~/abos-offsite.log` | Local pull OK. **⛔ Google Drive copy failing since 26 Nov**: "storageQuotaExceeded"; Drive 15 GiB, 14.91 GiB used, 17.9 MiB free; 54 files not copied on 7 Dec 15:19. rclone also warns that its shared client_id stops working during 2026. |

### 3.3 Mac mini backups (NEXUS stacks + the local ABOS)

| What | Writer | Where | Retention | Log | State on 7 Dec |
|---|---|---|---|---|---|
| nexus, manager, univer, ava, abos (local Mac ABOS) DBs | `~/nexus/infra/backup-hourly.sh <stack>` (launchd `com.univer.<stack>.backup`, hourly) | `$UBOS_BACKUP_ROOT/<stack>/hourly`, which is `/Volumes/External/NEXUS-BACKUP/<stack>/…`; when that is unset, `~/nexus/infra/backups/{hourly,daily,monthly}`. The abos plist does not set it, so the Mac ABOS dumps are in `~/nexus/infra/backups/hourly`: 73 hourly and 31 daily, newest `abos-20261207-1820.sql.gz` (208 K). | 73 hourly / 31 daily / 5 monthly | `~/ubos-backup.log` (univer: `~/univer-backup.log`), one line per run: `ok: <file> (<size>), kept …` or `FAILED …` | **⛔ nexus and manager FAILED since 23 Nov; univer since 2 Dec** ("Operation not permitted" on exFAT). abos and ava OK. |
| Offsite of NEXUS stacks | — | — | — | logs "NO OFFSITE" | ⛔ none; only ABOS live has offsite |
| Restore drill | launchd `com.univer.ubos.restoretest`, `~/nexus/infra/restore-test.sh` | monthly, day 1, 04:40 | — | `~/ubos-restore-test.log` | **⛔ last run 1 Dec 04:40 FAILED**: "No backups found under /Users/mac/nexus/infra/backups. Has backup-hourly.sh ever run?" No passing drill is on record. |

### 3.4 What the dashboard must do with this

- Read the **line per run** (ok/FAILED, age, size, kept), not whether a job exists.
- Show a missing offsite as red, and show the age of the last restore drill.

---

## 4. What the ABOS collector can and cannot read

### 4.1 On EBN (driver `cpanel`, ABOS's own)

| Metric | Available? | How / why not |
|---|---|---|
| Our CPU % (of our 1-core limit) | ✓ | `uapi ResourceUsage get_usages` → lvecpu. Scheduler only, because the web has no `proc_open`. |
| Our RAM (of 6 GB) | ✓ | lvememphy, same way. |
| Host CPU model / cores / RAM | ✓ but **misleading** | `/proc/cpuinfo` and `/proc/meminfo` are readable. They show the whole shared host (72 threads, 251 GB), so they are shown only as "host", never as ours. |
| Load average | ✓ host-wide | `sys_getloadavg()` (17–18 on 72 threads) |
| CPU temperature | ✗ | No `/sys/class/thermal` inside CageFS. "এই সার্ভার এটা দেয় না". |
| Disk: our quota | ✓ | `uapi Quota get_quota_info` / ResourceUsage disk_usage (50 GB). One "disk" row = the account quota. |
| Disk: host filesystem | ✓ | `disk_total_space` / `disk_free_space` (5.4 TB, 36 %). Host-wide, so it is not used for our alert. |
| Disk read/write | ✗ (only LVE I/O) | `/proc/diskstats` is "Operation not permitted". LVE `lveio` / `lveiops` are given as a share of the limit. |
| Network | ✗ (only monthly bandwidth) | `/proc/net/dev` inside CageFS shows only `lo` and zero NICs. Monthly bandwidth comes from ResourceUsage. |
| Uptime | ✓ host | `/proc/uptime` (12 days) |
| Containers | ✗ | No Docker on shared hosting. Shown as "প্রযোজ্য নয়". |
| Processes | ✓ | lvenproc / lveep |
| Database: our size | ✓ | information_schema |
| Database: connections / cache hit / slow queries | ✓ host-wide only | `SHOW GLOBAL STATUS` is the shared MariaDB, so it is labelled as host. Our own threads come from `SHOW PROCESSLIST`, which lists only our threads without `PROCESS`. |
| Database: locks | ✓ host-wide | `Innodb_row_lock_current_waits` |
| Migration match | ✓ | Laravel migrator (ran vs files) |
| SSL days left | ✓ | `uapi SSL installed_hosts` or a TLS handshake from PHP |
| Backups | ✓ | `~/abos/backups` listing, `backup.log` lines, `backup_runs`, `backup-offsite.json` |
| Scheduled jobs | ✓ | the Laravel schedule plus `schedule.log` |
| Failed logins / blocked | ✓ | the existing `login_attempts` / LoginLock tables |
| Open ports, ssh sessions, OS updates, SMART | ✗ | No root; it is the host company's job. "এই সার্ভার এটা দেয় না". |

### 4.2 On the Mac mini (driver `prometheus`, later)

- **Today: nothing**, because no Prometheus runs. Every host metric shows "এখনো পাওয়া যায় না — Prometheus বসানো হয়নি".
- ABOS does **not** put its own collector on the Mac (NEXUS rule, 7 Dec).
- The one exception is read-only facts that ABOS's existing channel already brings over:
  - the offsite receipt `backup-offsite.json` that the pull writes to live;
  - the pull's status line, if the pull is later extended to copy it to live.

---

## 5. Who sees what (owner, 7 Dec; final)

- **Only the super admin or the owner** ever sees this screen.
- **Platform admin**: every host.
  - In ABOS this is the person who is super admin in every company of the install ([[WholeDatabaseAccess]], the same rule as for downloading a backup or making a company).
- **Customer super admin**: their own server only.
  - On by default; the platform admin can switch it off per company (a settings row).
- **Customer company's owner role ("মালিক")**: only if the super admin turns on "মালিককে দেখতে দিন", and read-only.
  - ⚠ ABOS has **no separate "owner" role**. The role that used to be called `owner` was renamed to `super_admin` on 13 Sep 2026 (migration `the_word_owner_meant_two_different_things`).
  - The business owner exists only as an identity: `ABOS_OWNER_EMAILS`, read by [[Ownership::isGroupOwner()]], fail-closed.
  - So "মালিক" here means that identity. No permission rests on it except this one read-only view, and only while the super admin's switch is on.
- **Every view is logged.**
- **Shared tenants**: only their own usage against the package, uptime/service level, last backup and their own AI usage.
- **Alert recipients**: none configured yet.
  - It is a settings row, empty by default, and the screen shows "কাউকে জানানো হয় না" in red.
