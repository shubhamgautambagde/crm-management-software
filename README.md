<div align="center">

# 🤝 PipelineCRM

### Every lead, deal, and follow-up — moving toward close.

**CRM management software in core PHP + MySQL** — contacts, companies, a configurable
sales pipeline, tasks and reminders, CSV import with duplicate review, and pipeline
analytics, in a self-hosted CRM your team actually owns.

[![PHP 8.1+](https://img.shields.io/badge/PHP-8.1%2B%20(8.3%20recommended)-777BB4?logo=php&logoColor=white)](#-installation)
[![MySQL 8](https://img.shields.io/badge/MySQL-8-4479A1?logo=mysql&logoColor=white)](#-installation)
[![Live Demo](https://img.shields.io/badge/Live%20Demo-Try%20it%20now-2ea44f)](https://shubhamgautambagde.github.io/crm-management-software/demo/)
[![Self-hosted](https://img.shields.io/badge/Self--hosted-Your%20server%2C%20your%20data-1f6feb)](#-installation)

</div>

---

## 🚀 Live Demo

### 👉 [**Try the PipelineCRM interactive demo**](https://shubhamgautambagde.github.io/crm-management-software/demo/)

This is a **working interactive demo — try the tools in your browser**. Drag leads
across the pipeline board and watch the numbers move, add and convert leads, manage
contacts and companies, add tasks and activities, explore live analytics and the
weighted forecast, and import/export CSV with duplicate review. Your changes are saved
in your browser only (localStorage); nothing is sent to a server.

> The demo is a static browser page with fictional sample leads. The full PHP/MySQL app
> needs your own PHP hosting — it does not run on GitHub Pages. Source:
> [github.com/shubhamgautambagde/crm-management-software](https://github.com/shubhamgautambagde/crm-management-software)

---

## ✨ Features

Everything below is implemented in the code in this repository — no roadmap items
dressed up as features.

### 🗂 Pipeline & deals
- Kanban board with drag-and-drop (plus a dropdown fallback)
- Stages editable in Settings: name, order, probability, Won/Lost
- Every stage move updates the deal, `deal_stage_history`, and the audit log atomically
  in one transaction; Won/Lost closes the deal
- Archive/restore (archived deals cannot move)

### 🎯 Leads, contacts & companies
- Leads with status, score, and source; convert a lead → contact (+ company) + optional
  deal in one transaction, with history retained
- Contacts and companies: CRUD, archive/restore, owner assignment, tags, linked
  deals/contacts, search + owner filter + pagination, CSV export
- Notes, calls, meetings, and email-log entries on every record

### ✅ Follow-ups that surface
- Tasks and reminders per record and globally, with assignee, due date, and priority
- Overdue work surfaces on the dashboard; in-app notifications plus an hourly cron for
  overdue notifications (deduplicated per task/day)

### 📥 CSV import/export
- Import leads/contacts with a **duplicate-review preview**: existing and in-file
  duplicates and invalid rows are flagged, only new rows are imported, and nothing is
  overwritten (500 rows / 2 MB cap)
- Export contacts, leads, deals, and companies with spreadsheet formula-injection
  protection

### 📊 Analytics
- Pipeline value and weighted forecast by stage, win rate, per-owner open/won value,
  and leads by source — computed from your real records

### 👥 Workspaces, roles & admin
- Registering creates a workspace, an owner account, and a default pipeline
- Workspace isolation on every query (IDOR-safe); owner / admin / member / viewer roles
  (viewer is read-only); team add/role/remove; multi-workspace switching
- Sample seat limits enforced server-side
- Admin: record counts, paginated audit log, workspace settings
  (name/currency/timezone), integration status
- Public site: home, sample pricing, FAQ, help, privacy/terms placeholders
  (owner must review)

---

## 🛠 Tech Stack

| Layer | Technology |
|---|---|
| Backend | Core PHP 8.1+ (8.3 recommended) — no framework |
| Database | MySQL 8 (InnoDB, utf8mb4, 15 tables) via PDO prepared statements |
| Demo mode | Labeled zero-config SQLite fallback (`storage/demo.sqlite`) |
| Frontend | Vanilla CSS + JavaScript (kanban drag-and-drop) |
| Money | `DECIMAL(14,2)` + currency code; timestamps stored in UTC |
| Hosting | Ordinary cPanel / shared hosting; document root points at `public/` |

---

## 💰 Pricing

Sample monthly pricing in rupees, shown for layout and plan-limit demonstration:

| Plan | Price | Seats |
|---|---|---|
| **Free** (sample) | **₹0/month** | 3 |
| **Starter** (sample) ⭐ | **₹999/month** | 10 |
| **Growth** (sample) | **₹2,499/month** | 50 |

**No payment gateway is connected** — there is no checkout, nothing can be purchased in
this build, and nothing pretends a payment succeeded. Set your real prices and connect
an authorized gateway with verified webhooks before selling.

---

## 📦 Installation

### Quick local demo (SQLite, zero-config)

```bash
php -S localhost:8000 -t public
# Open http://localhost:8000 → Register (tick “sample data” to explore)
```

With no `config.php`, the app runs on a labeled SQLite demo database
(`storage/demo.sqlite`) and shows a DEMO MODE banner. Do not use demo mode for real
customer data. Delete `storage/demo.sqlite` to reset.

### Production install (MySQL, cPanel-friendly)

1. Use **PHP 8.3 (8.1+ works)** with `pdo_mysql`, `mbstring`, `json`. Create a MySQL
   database and user in cPanel.
2. Upload the project and set the domain/subdomain **document root to `public/`**.
   (If you cannot, the root `.htaccess` blocks `config.php`, `app/`, `database/`,
   `storage/`, `scripts/`, and `tests/` — Apache only; verify it works on your host.)
3. Visit `https://your-domain/install.php`, choose MySQL, and enter the DB details, the
   first admin (you choose the password), and a workspace name. The installer imports
   `database/schema.sql` (`CREATE TABLE IF NOT EXISTS` — it never wipes data), creates
   the admin/workspace, writes `config.php` (0640), then locks itself.
4. **Delete `public/install.php`.** Log in and configure pipeline stages, currency, and
   team in Settings/Team.
5. Optional cron (overdue reminders, hourly):

   ```cron
   0 * * * * php /path/to/crm/scripts/cron/reminders.php
   ```

6. Serve over HTTPS. Back up the MySQL database + `config.php` regularly;
   restore = re-import the SQL + restore the config.

**Manual alternative:** copy `config.example.php` → `config.php`, fill in the DB
details, import `database/schema.sql` in phpMyAdmin, then register the first workspace
at `?r=register`.

### Tests

```bash
php tests/run.php        # 32 assertions: stage-move atomicity/history/audit,
                         # cross-workspace IDOR blocks, archive/restore rules,
                         # import duplicate review, CSV formula guard, scoped
                         # search, overdue + notification dedupe, seat limits,
                         # escaping/money
find . -name '*.php' -exec php -l {} \;
```

---

## 🧪 Demo vs. Full App — Honest Limits

- **Email sending is not connected** (invites, password-reset delivery, reminders).
  Reset tokens are created; in demo mode the reset link is shown on screen for testing
  only. Team members are added directly or with a temporary password set by the admin.
  Configure SMTP or a provider API before production.
- **WhatsApp / SMS and calendar sync are not connected.** Meetings are logged in-app;
  reminders appear in-app and via the cron script.
- **Payments/subscriptions are not connected.** The pricing page and plan seat limits
  are sample values; no checkout exists. Connect an authorized gateway with verified
  webhooks before selling.
- Sample data (optional checkbox / dashboard button) is fictional and labeled “sample.”
  The browser demo stores its sample leads in localStorage and sends nothing anywhere.
- Timestamps are stored and shown in UTC; the workspace timezone is stored for display
  configuration. Hard deletion is intentionally not offered — archive is a soft delete
  that retains history. Privacy and Terms pages are placeholders the owner must review.
- Not production-hardened until you add HTTPS, real email, backups, and your own
  security/legal review.

---

## 📁 Project Structure

```text
public/index.php        Front controller (?r=route)
public/install.php      Installer (delete after use)
public/assets/          CSS + vanilla JS (kanban drag-and-drop)
app/bootstrap.php       Config, PDO, auth/session/CSRF, workspace/role checks,
                        stage-move transaction, import parsing, CSV guard,
                        SQLite schema (demo)
app/actions.php         All POST handlers + CSV export + JSON move-deal API
app/pages.php           Public + app pages
app/layout.php          Shared layout/forms/pagination
database/schema.sql     MySQL 8 InnoDB utf8mb4 schema (15 tables)
scripts/cron/reminders.php   Overdue-task notifications (CLI only)
config.example.php      Copy to config.php (never ship/commit config.php)
demo/index.html         Interactive browser demo (static, fictional data)
tests/run.php           CLI test suite
```

Routes are `?r=<name>`: home, pricing, faq, contact, privacy, terms, register, login,
forgot, reset, dashboard, pipeline, deals/deal, leads/lead, contacts/contact,
companies/company, tasks, analytics, import, export, notifications, team, settings,
admin, api/move-deal (POST JSON, CSRF header).

---

## 🔐 Security Notes

- `password_hash` / `password_verify` (with rehashing), session regeneration,
  HttpOnly/SameSite cookies, security headers
- CSRF protection on every state change, login rate limiting (10 fails / 15 min),
  output escaping
- Every business row carries `workspace_id`; record ownership via `owner_id`;
  workspace isolation on every query (IDOR-safe)
- CSV exports include spreadsheet formula-injection protection; CSV import is
  extension/size checked, parsed in memory, and never stored or executed

---

## 🗺 Owner Setup Checklist / Roadmap

- [ ] Install on PHP/MySQL hosting with `public/` as document root, delete the
      installer, and serve over HTTPS
- [ ] Configure SMTP or an email provider API for invites, resets, and reminders
- [ ] Set real prices and connect an authorized payment gateway (with verified
      webhooks) before selling plans
- [ ] Review and replace the placeholder Privacy/Terms pages; set up regular backups
- [ ] Future work: per-stage required fields, custom fields, email-to-lead capture,
      saved list views, display-timezone conversion, WhatsApp/calendar integrations

---

<div align="center">

Built by **Shubham Bagde** · PipelineCRM — CRM Management Software

[🚀 Live Demo](https://shubhamgautambagde.github.io/crm-management-software/demo/) ·
[💻 Source Code](https://github.com/shubhamgautambagde/crm-management-software)

</div>
