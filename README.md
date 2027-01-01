# Affiliate Hub

Stage 1 of the international affiliate system: one place that lists every affiliate network, tracks where you stand with each, connects to them, and brings your earnings into one report in one currency.

Plan: *Affiliate network directory: spec and plan* (Claude doc, tabs "Tab 1" and "Full international plan").

## What Stage 1 includes

| Module | Where in the admin | What it does |
| --- | --- | --- |
| Network Directory | Directory > Networks | Profile, countries, categories, payout facts, how each network connects, rate limits, category mapping. 10 networks seeded (8 researched, 2 left to fill in). CSV export. |
| Applications | Directory > Applications | Your status with each network (not applied, applied, approved, rejected, closed), account ID, dates, reminder. Applying stays manual. |
| Connections | Connections > Connections | Connect a network (Awin, impact.com, CJ, or CSV for Daraz and networks with no API). Test button, Sync now, Import CSV. |
| API Key Management | A connection > Keys and tokens | Keys are encrypted with AES-256-GCM using keys kept outside the database; only the last 4 characters are ever shown. Rotate-by dates, revoke, key rotation command. |
| Scheduled Synchronization | A connection > Scheduled sync | Cron schedule per job, look-back window, resume cursor after failures, Run now. |
| API Rate Limit Management | A network > API rate limits | Per-network limits from their docs (Awin 20/min, Impact 500/h for actions, CJ 25/min REST, 200/5 min GraphQL). Honours `RateLimit-*` headers and 429 `Retry-After`. |
| Integration Health Status | Dashboard and Connections list | Green, amber, red or grey with a reason (expired key, repeated errors, stale sync, key to rotate). |
| Error Logs | Connections > Error logs | Searchable, tokens and keys stripped before saving, kept 30 days, Run again button. |
| Unified reporting | Reports > Earnings | Every network's commissions in one list: original amount and currency, converted amount, status, sub-ID. Totals, filters, CSV export. |
| Exchange rates | Reports > Exchange rates | ECB daily rates fetched automatically; add rates for currencies the ECB does not publish (such as BDT) by hand. |
| Alerts | Connections > Alerts | Email and Telegram alert when a connection turns red (once, not on every run). |
| Webhook receiver | `/hooks/{token}` | Stores postbacks for later processing (processing comes in Stage 3). |

## Run it on your computer

Needs PHP 8.3 with `pdo_sqlite` (or `pdo_pgsql`) and Composer. Node is not needed.

```bash
git clone git@github.com:dev-nayanray/affiliate-hub.git
cd affiliate-hub
composer install
cp .env.example .env
php artisan key:generate
php artisan hub:make-key          # copy the printed HUB_CREDENTIAL_KEYS line into .env
touch database/database.sqlite
php artisan migrate --seed
php artisan make:filament-user    # your admin login
php artisan serve                 # open http://127.0.0.1:8000/admin
```

Keep `HUB_CREDENTIAL_KEYS` somewhere safe (a password manager). If it is lost, every saved network key has to be entered again.

## Background work

Syncs run on queues, one per network, so a slow network never blocks the others.

```bash
php artisan queue:work --queue=sync-awin,sync-impact,sync-cj,default
```

And one cron line on the server for the scheduler:

```
* * * * * cd /path/to/affiliate-hub && php artisan schedule:run >> /dev/null 2>&1
```

The scheduler runs: `hub:sync-due` every 5 minutes, `hub:health` hourly, `hub:fx-fetch` daily after the ECB publishes, `hub:prune` daily.

Useful commands:

| Command | What it does |
| --- | --- |
| `php artisan hub:sync-due --now` | Run every due sync in this terminal |
| `php artisan hub:import-csv {connection id} report.csv` | Dry run of a CSV import; add `--commit` to write |
| `php artisan hub:fx-fetch` | Fetch ECB rates and convert rows that had no rate |
| `php artisan hub:health` | Recalculate every connection's health |
| `php artisan hub:make-key --version-number=2` then `hub:rotate-keys` | Rotate the credential key |

## Production (one small server)

- Use PostgreSQL: set `DB_CONNECTION=pgsql` and the `DB_*` values.
- Set `APP_ENV=production`, `APP_DEBUG=false`, `HUB_ADMIN_EMAILS=you@example.com` (only these emails can open the admin).
- Run the queue worker under Supervisor or systemd, and the cron line above.
- Serve over HTTPS only.

## Connecting each network

| Network | What you need | Notes |
| --- | --- | --- |
| Awin (and ShareASale, now on Awin) | API token from the Awin dashboard, publisher ID | Transactions read in 31-day windows |
| impact.com | Account SID and Auth Token | Create a token with read-only scopes |
| CJ Affiliate | Personal access token (CJ Developer Portal), CID | Amounts come in USD from CJ |
| Daraz and other no-API networks | Nothing | Connections > Import CSV; columns are detected from the header row, or name them yourself. Add a BDT rate under Exchange rates for conversion. |

The adapters follow each network's published API and are tested against recorded sample responses, not yet against live accounts. The first live sync per network may need small field-name fixes.

## Tests

```bash
php artisan test
```

20 tests cover encryption and key rotation, log scrubbing, each adapter (paging, auth, 429, 401), idempotent sync, window splitting, resume cursors, red alerts, CSV dry run and import, currency conversion, the admin pages and the webhook receiver.

## Not in Stage 1 yet

- Two-factor sign-in for the admin panel (planned before any hosting on the internet).
- Amazon Creators API adapter (needs qualified sales first), Rakuten and Admitad adapters, product feeds and the product catalog, link manager, workspaces and billing: Stages 2 and 3 of the plan.
