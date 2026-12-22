<div align="center">

# 📸 SnapMark — Screenshot Editor & Annotator

**Annotate, redact, crop, and export screenshots — a fast guest editor in the browser, with saved projects and share links for accounts.**

[![PHP](https://img.shields.io/badge/PHP-8.3%2B-777BB4?logo=php&logoColor=white)](https://www.php.net/)
[![MySQL](https://img.shields.io/badge/MySQL-8-4479A1?logo=mysql&logoColor=white)](https://www.mysql.com/)
[![Live Demo](https://img.shields.io/badge/Live%20Demo-Open%20in%20browser-14b8a6)](https://shubhamgautambagde.github.io/screenshot-editor-and-annotator/demo/)

### 🚀 [Live Demo →](https://shubhamgautambagde.github.io/screenshot-editor-and-annotator/demo/)

*Interactive browser demo — every tool works client-side with clearly labeled sample data and honest simulations where a server is required. The full app is Core PHP + MySQL for your own hosting.*

</div>

---


## ✨ Features

- **Guest editor, nothing uploaded** — upload, drag & drop, paste (Ctrl+V), or start from blank-canvas presets (800×600 / 1280×720 / 1920×1080 / 1080×1080)
- **12 tools** — crop, arrow, line, rectangle, ellipse, freehand pen, translucent highlighter, text (size/color/background pill), blur redaction, pixelate redaction, numbered step markers, select/move
- **Real redaction** — blur and pixelate do genuine pixel math during render, so the flattened export truly obscures the region
- **Vector annotations** — undo/redo history, select/move/delete, clear-all, zoom in/out + fit, color palette + custom color, stroke width
- **Export** — PNG/JPEG download and copy-image-to-clipboard where the browser supports it (clear fallback message otherwise)
- **Accounts** — saved projects (flattened image + base image + annotation JSON, so re-editing restores editable annotations), rename/delete, optional auto-expiry via cron, plan project limits
- **Share links** — unguessable token (SHA-256 hash stored, raw shown once), expiry, revoke, view count, public view/download page
- **Admin** — users (active/admin/plan), project moderation (metadata only; disabling revokes share links), plans, audit log

### 🛡️ Platform (all apps in this series)
- **Auth** — register/login/logout with `password_hash`, session rotation, login rate limiting; the first registered user becomes admin
- **Admin panel** — user management, moderation, plans, and an audit log
- Landing / features / pricing (sample) / FAQ pages; privacy and terms are placeholders marked for owner review
- **No framework, no Composer, no CDN** — Core PHP, PDO prepared statements, CSRF on all POSTs, output escaping, vanilla CSS/JS

## 🛠 Tech Stack

| Layer | Technology |
|---|---|
| Backend | Core PHP 8.3 (8.1+ works), no framework, no Composer |
| Database | MySQL 8 via PDO prepared statements (InnoDB / utf8mb4) |
| Demo fallback | Labeled SQLite demo when `config/config.php` is absent |
| Frontend | Vanilla HTML/CSS/JS (no CDN) |
| Hosting | cPanel / shared hosting friendly |

## 💰 Pricing (sample — owner-editable)

| Plan | Price | Includes |
|---|---:|---|
| Free (sample) | ₹0/month | Full guest editor · 20 saved projects |
| Pro (sample) | ₹199/month | 500 saved projects · share links with expiry |
| Team (sample) | ₹599/month | 5,000 saved projects · admin moderation |

> Sample pricing only. **No payment gateway is connected** — nothing can be purchased online in this build; an admin assigns plans manually until the owner connects a gateway and sets real prices.

## 📦 Installation

### Quick demo (no MySQL needed)

```bash
php -S localhost:1831 -t public
```

Without `config/config.php` the app runs a clearly bannered **SQLite demo** with sample data. Register the first account to become admin.

### Production (cPanel / shared hosting)

1. Select **PHP 8.3+** with `pdo_mysql`, `openssl`, `mbstring`, `fileinfo` (plus `zip` where noted below). Create a MySQL database and a least-privilege user.
2. Upload the project; point the domain/subdomain document root at `public/` if possible (the root `.htaccess` is a shared-hosting fallback).
3. Open `public/install.php`, enter the database details, then **delete `public/install.php` afterwards**. Manual alternative: import `database/schema.sql` and copy `config/config.example.php` to `config/config.php` with real credentials (tables also auto-create on boot).
4. Enable HTTPS, register the first account (admin), and replace the sample pricing and privacy/terms placeholders before launch.
5. GD/Imagick are **not** required — all image work happens on the browser canvas.

## 🧪 Demo vs Full App — Honest Limits

| | Browser demo (`demo/`) | Full PHP app |
|---|---|---|
| Editing | Fully working client-side (sample image included) | Same editor; guest mode uploads nothing |
| Saved projects / share links | Simulated in browser storage | Stored privately on the server with ownership checks |
| Email / payments | Not connected | Not connected — sample pricing; an admin assigns plans |
| OCR / AI / batch / screen capture | Not available | Not available in this build |

The MySQL path uses the same portable PDO code as the tested SQLite demo; it was not live-tested against a MySQL server in the build environment.

## 📁 Project Structure

```text
.gitignore
.htaccess
README.md
app/bootstrap.php
config/.htaccess
config/config.example.php
database/schema.sql
demo/index.html
public/assets/app.js
public/assets/editor-core.js
public/assets/editor.js
public/assets/style.css
public/index.php
public/install.php
scripts/cron.php
storage/.htaccess
storage/logs/.gitkeep
storage/private/.gitkeep
tests/editor-core.test.js
tests/run.php
```

## 🔐 Security

- PDO prepared statements, CSRF on all POSTs, output escaping, ownership checks on every project/link operation
- Hashed share/reset tokens, image content validation (`getimagesizefromstring` + fileinfo), private storage outside `public/`
- Safe download headers (nosniff, CSP sandbox), login rate limiting, secure session cookie flags on HTTPS
- No live `config.php` or secrets in this repo; `.gitignore` blocks config, SQLite demo DB, private storage, and logs

## 🧪 Tests

`php tests/run.php` — PHP suite (validation, ownership, share expiry/revoke, plan limit, cron expiry) plus the Node suite `tests/editor-core.test.js` (crop math, arrow geometry, history, pixelate/blur, step numbering, hit-testing). Run them before deploying changes; both suites exit non-zero on failure.

## 🗺 Roadmap / Owner Setup

- [ ] Set real pricing and connect a payment gateway with verified webhooks
- [ ] Connect an SMTP sender for password-reset and notification email
- [ ] Replace placeholder brand, privacy, and terms with reviewed text
- [ ] Serve over HTTPS and delete `public/install.php` after installing

---

<div align="center">

**Built by Shubham Bagde** · Pixelio, Nagpur

</div>
