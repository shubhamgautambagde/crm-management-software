# CRM Management Software

> **Static demo:** open [`demo/index.html`](demo/index.html) for a visual product tour. It is a static page only — the full PHP/MySQL app needs your own PHP hosting and does not run on GitHub Pages.
> Source: https://github.com/shubhamgautambagde/crm-management-software

Core PHP 8.3 + MySQL 8 (PDO prepared statements), no framework, vanilla CSS/JS.
Track leads, deals and customer follow-ups from first contact to close.

## Features (implemented & working)

- **Public site**: home, sample pricing, FAQ, help, privacy/terms placeholders (owner must review).
- **Sample pricing (INR, per month)**: Free ₹0/month (3 seats), Starter ₹999/month (10 seats), Growth ₹2,499/month (50 seats). Sample values only — no payment gateway is connected.
- **Auth**: register (creates workspace + owner + default pipeline), login/logout, password reset tokens,
  `password_hash`/`password_verify`, session regeneration + HttpOnly/SameSite cookies, login rate limiting (10 fails / 15 min), CSRF on every state change, output escaping, security headers.
- **Workspaces & roles**: workspace isolation on every query (IDOR-safe), owner/admin/member/viewer
  (viewer read-only), team add/role/remove, multi-workspace switching, sample seat limits enforced server-side.
- **Contacts & companies**: CRUD, archive/restore, owner assignment, tags, linked deals/contacts, search + owner filter + pagination, CSV export.
- **Leads**: CRUD, status/score/source, convert → contact (+company) + optional deal in one transaction, history retained.
- **Deals & configurable pipeline**: kanban board with drag-and-drop (dropdown fallback), stages editable in
  Settings (name/order/probability/won/lost), stage moves update deal + `deal_stage_history` + audit log
  atomically in one transaction, Won/Lost closes the deal, archive/restore (archived deals can't move).
- **Notes & activities**: notes/calls/meetings/email-log on every record.
- **Tasks & reminders**: per-record and global, assignee, due date, priority, overdue surfacing on dashboard,
  in-app notifications, hourly cron for overdue notifications (deduped per task/day).
- **Import/export**: CSV import for leads/contacts with **duplicate-review preview** (existing + in-file
  duplicates and invalid rows flagged; only new rows imported, nothing overwritten; 500 rows / 2 MB cap).
  CSV export for contacts/leads/deals/companies with spreadsheet formula-injection protection.
- **Analytics**: pipeline value + weighted forecast by stage, win rate, per-owner open/won value, leads by source.
- **Admin**: record counts, audit log (paginated), workspace settings (name/currency/timezone), integration status.

## NOT connected (honestly labeled in the app)

- **Email sending** (invites, password-reset delivery, reminders) — not connected. Reset tokens are created;
  in demo mode the reset link is shown on screen for testing only. Team members are added directly / with a
  temporary password set by the admin. Configure SMTP or a provider API before production.
- **WhatsApp / SMS** — not connected. **Calendar sync** — not connected (meetings logged in-app).
- **Payments/subscriptions** — not connected. Pricing page and plan seat limits are **sample** values;
  no checkout exists and nothing pretends a payment succeeded. Connect an authorized gateway with verified
  webhooks before selling.
- Sample data (optional checkbox / dashboard button) is fictional and labeled “sample”.

## Install — production (MySQL, cPanel-friendly)

1. PHP 8.3 (8.1+ works) with `pdo_mysql`, `mbstring`, `json`. Create a MySQL database + user in cPanel.
2. Upload the project; set the domain/subdomain **document root to `public/`**.
   (If you cannot, the root `.htaccess` blocks `config.php`, `app/`, `database/`, `storage/`, `scripts/`, `tests/` — Apache only; verify it works on your host.)
3. Visit `https://your-domain/install.php`, choose MySQL, enter DB details + first admin (you choose the password) + workspace name.
   The installer imports `database/schema.sql` (CREATE TABLE IF NOT EXISTS — never wipes), creates the admin/workspace, writes `config.php` (0640), then locks itself.
4. **Delete `public/install.php`.** Log in and configure pipeline stages, currency and team in Settings/Team.
5. Optional cron (overdue reminders, hourly):
   `0 * * * * php /path/to/crm/scripts/cron/reminders.php`
6. Serve over HTTPS. Back up the MySQL database + `config.php` regularly; restore = re-import SQL + restore config.

Manual alternative: copy `config.example.php` → `config.php`, fill DB details, import `database/schema.sql`
in phpMyAdmin, then register the first workspace at `?r=register`.

## Demo (SQLite, zero-config)

```bash
php -S localhost:8000 -t public
# open http://localhost:8000  → Register (tick “sample data” to explore)
```

With no `config.php`, the app runs on a labeled SQLite demo database (`storage/demo.sqlite`) and shows a
DEMO MODE banner. Do not use demo mode for real customer data. Delete `storage/demo.sqlite` to reset.

## Tests

```bash
php tests/run.php        # 32 assertions: stage-move atomicity/history/audit, cross-workspace IDOR blocks,
                         # archive/restore rules, import duplicate review, CSV formula guard, scoped search,
                         # overdue + notification dedupe, seat limits, escaping/money
find . -name '*.php' -exec php -l {} \;
```

Verified additionally by HTTP smoke (`php -S`): home → register with sample data → all app pages 200 →
create lead → convert to deal → drag/API move to Won → export CSV → logout/bad-login/good-login → guest
redirect; installer (SQLite) → locked → admin login → CSV import preview/confirm → cron run.

## Structure

```
public/index.php        front controller (?r=route)   public/install.php   installer (delete after use)
public/assets/          CSS + vanilla JS (kanban drag-drop)
app/bootstrap.php       config, PDO, auth/session/CSRF, workspace/role checks, stage-move transaction,
                        import parsing, CSV guard, SQLite schema (demo)
app/actions.php         all POST handlers + CSV export + JSON move-deal API
app/pages.php           public + app pages            app/layout.php  shared layout/forms/pagination
database/schema.sql     MySQL 8 InnoDB utf8mb4 schema (15 tables)
scripts/cron/reminders.php   overdue-task notifications (CLI only)
config.example.php      copy to config.php (never ship/commit config.php)
tests/run.php           CLI test suite
```

Routes are `?r=<name>`: home, pricing, faq, contact, privacy, terms, register, login, forgot, reset,
dashboard, pipeline, deals/deal, leads/lead, contacts/contact, companies/company, tasks, analytics,
import, export, notifications, team, settings, admin, api/move-deal (POST JSON, CSRF header).

## Data & security notes

- Timestamps stored UTC (shown as UTC; workspace timezone is stored for display config). Money is
  `DECIMAL(14,2)` + currency code. Every business row carries `workspace_id`; record ownership via `owner_id`.
- Archive is soft-delete (history retained). Hard deletion is intentionally not offered in the UI.
- Uploads: only CSV import (extension/size checked, parsed in memory, never stored/executed).

## Limitations / roadmap

Email/WhatsApp/calendar/payment integrations (above), per-stage required fields, custom fields,
email-to-lead capture, saved list views, and display-timezone conversion are future work.
Not production-hardened until you add HTTPS, real email, backups, and your own security/legal review.
