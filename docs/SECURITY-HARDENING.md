# Security hardening and data protection (2026-12-27)

What protects the system, what protects the data if the server is lost, and what the owner must do by hand.

## 1. Defence layers (in the order a request meets them)

| # | Layer | Where | What it stops |
|---|---|---|---|
| 1 | `.htaccess` rules | `public/.htaccess` | Scanner user-agents, `wp-login.php`, `xmlrpc.php`, `phpmyadmin`, `/.env`, `.git`, `/vendor`, downloads of `.sql .log .gz .zip .ndjson` — refused by the web server before PHP starts (no CPU, no database) |
| 2 | Bot defence | `DefendAgainstBots` (first global middleware) | Attack tools and SEO scrapers by User-Agent; probe URLs return 404 and count as strikes; **4 strikes in 10 min ban the IP for 2 h**; POST without a User-Agent; search-engine crawlers get a throw-away session instead of a database row |
| 3 | Request ceiling | `RateLimiter::for('web')` | 90 requests/min per anonymous IP, 600/min per signed-in user. Public catalogue pages 45/min, sitemap 6/min, website form 5/min |
| 4 | Login lock | `Login` | 5 failures/min per email+IP, **20 per 10 min per IP** (credential stuffing), **15 per hour per email from anywhere** (botnet against one account) |
| 5 | Two-factor authentication | `TwoFactorService`, `/dashboard/account/security` | A stolen or guessed password alone does not open the account (see §3) |
| 6 | Headers | `SecurityHeaders` | CSP (no foreign scripts, no data sent to foreign hosts, no framing, no `<base>`/form hijack), HSTS, `nosniff`, COOP, no `X-Powered-By` |
| 7 | Application rules | services, `Gate`, `BranchAccess`, encrypted fields, immutable ledgers | See `ARCHITECTURE.md` §6 and `SECURITY-AUDIT.md` |

Counters for layers 2–4 live in the **file** cache store (`CACHE_LIMITER_STORE=file`), so floods of junk requests cost no database writes. `erp:prune-cache` (03:00) removes stale counter files.

**Fewer requests:** the same changes cut load — scanners never reach PHP, crawlers stop creating `sessions` rows, JS/CSS/fonts are cached for a year (`/build` files are content-hashed), responses are gzip-compressed, `robots.txt` keeps crawlers out of `/dashboard` and `/livewire`.

## 2. Data protection: what exists and what is missing

| Copy | Where | Protects against | Status |
|---|---|---|---|
| Live database | Hostinger MariaDB | — | live |
| Nightly verified backup | `~/erp/storage/app/backups` on the **same server** | a bad deploy, a deleted row, a mistake | needs the cron (see §4) |
| **Encrypted off-site copy** | Telegram bot chat and/or e-mail (`BACKUP_OFFSITE`) | hacked, wiped or suspended hosting account | **needs the owner to configure** (§4) |
| Copy on the owner's PC | `scripts/pull-backups.ps1` | everything above failing | optional but recommended |
| Hostinger's own backups | hPanel → Backups | server failure | check it is on; never rely on it alone |

A database on the same server is **not** a backup of itself. If the hosting account is hacked, suspended, or its disk fails, the live data and the on-server backups go together. That is why at least one copy must live somewhere else.

Off-site files are encrypted on the server with libsodium (Argon2id key from `BACKUP_PASSPHRASE`, XChaCha20-Poly1305 in authenticated 1 MiB chunks). Telegram or a mailbox only ever sees ciphertext. Keep the passphrase **and** `APP_KEY` in a password manager: without `APP_KEY` the encrypted columns (national IDs, prescription notes) cannot be read even from a good backup; without the passphrase the off-site copies cannot be opened.

### Restore

```
php artisan erp:backup-decrypt erp-20261228-013000.ndjson.gz.enc      # asks for BACKUP_PASSPHRASE
php artisan erp:restore erp-20261228-013000.ndjson.gz --verify-only
php artisan erp:backup --files                                          # fresh safety copy first!
php artisan erp:restore erp-20261228-013000.ndjson.gz --force
php artisan erp:integrity
```

**Test a restore once on a copy** (local machine) so the first time is not during an emergency.

## 3. Two-factor authentication

* Any user: *user menu → Account security → Set up two-factor authentication*; scan the QR with Google/Microsoft Authenticator or Authy, enter the code, **save the 8 recovery codes**.
* Codes work once (a replayed code is refused). Five wrong codes lock the step for 5 minutes. The step after the password expires in 5 minutes.
* Lost phone: an administrator opens the user in *Users* and presses **Reset two-factor**. A super-admin can only be reset by a super-admin.
* Enforcement: set `ERP_REQUIRE_2FA=true` **after every admin has enrolled**; from then on admins without it can reach only the setup page.

## 4. What the owner must do (cannot be done from code)

1. **hPanel → Advanced → Cron Jobs**: add `* * * * * /usr/bin/php /home/u214578691/erp/artisan schedule:run >> /dev/null 2>&1`. Until then `ERP_PSEUDO_CRON=true` runs the schedule from web traffic as a fallback. The nightly backup did **not** run before 2026-12-27 because this entry did not exist.
2. **Off-site backup** — choose one or both:
   * *Telegram* (free, 3 minutes): talk to `@BotFather` → `/newbot` → copy the token; open a chat with the new bot and send it any message; open `https://api.telegram.org/bot<TOKEN>/getUpdates` and copy `chat.id`. Put in `.env`: `BACKUP_OFFSITE=telegram`, `BACKUP_TELEGRAM_TOKEN=…`, `BACKUP_TELEGRAM_CHAT=…`, `BACKUP_PASSPHRASE=<20+ random characters>`.
   * *E-mail*: a Hostinger mailbox for SMTP (`MAIL_*`) and `BACKUP_MAIL_TO=you@gmail.com`; files up to 20 MB.
3. **Uptime monitor** (UptimeRobot free): add an HTTP monitor on `https://alnouroptical.store/health/backup/<ERP_HEALTH_TOKEN>` (every 5 min). It turns red when the site is down, the newest backup is older than 30 h, or the off-site copy stopped — so a silently dead cron can never go unnoticed again.
4. **Make the GitHub repository private** (it is public; the code reveals how the system works and the old demo password was published there). Passwords that were ever in the repository must be treated as burnt.
5. Everyone changes their own password at *Account security*; the three live users and the owner enable two-factor.
6. Copy `APP_KEY` and `BACKUP_PASSPHRASE` into a password manager, and rotate the database password that was pasted into a chat (hPanel → Databases, then update `DB_PASSWORD` in `~/erp/.env`).
7. Optional: schedule `scripts/pull-backups.ps1` on the PC (Task Scheduler) for a copy that does not depend on any online service.

## 5. If you suspect a break-in

1. Change the passwords of all users (Users page) and of the hosting account / database; this also ends their sessions.
2. `php artisan erp:backup --files` immediately, then look at *Audit log* (filter by user/IP) and `storage/logs/laravel-*.log` (`Bot defence: IP banned` lines).
3. Rotate `APP_KEY` only with a re-encryption plan (encrypted columns become unreadable otherwise).
4. Restore from the last good backup (§2) if data was changed; `erp:integrity` must pass afterwards.

## 6. Known residual risks

* `openspout/openspout` (XLSX/ODS reader) has an advisory fixed only in versions that need PHP 8.4; the host runs 8.3. Exposure: a crafted spreadsheet uploaded by a user who may import data can exhaust memory (denial of service, no data access). Upgrade the PHP version in hPanel to 8.4 and run `composer update openspout/openspout`.
* The Content-Security-Policy keeps `'unsafe-inline'`/`'unsafe-eval'` for scripts because Livewire/Alpine need them; it still blocks foreign script hosts, data exfiltration to other hosts, framing and base-tag/form hijacking.
* Rate limits are per IP: many people behind one shop router share a budget (generous: 90 anonymous requests/min).
* Forced 2FA enrolment lets whoever logs in first enrol; enable `ERP_REQUIRE_2FA` only after the real admins did.
