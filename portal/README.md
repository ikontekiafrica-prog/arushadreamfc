# Arusha Dream Football Centre — Admin Portal (PHP + MySQL)

This `portal/` folder provides a complete PHP 8 + MySQL (PDO) administration panel and JSON API for managing dynamic data on the Arusha Dream Football Centre website.

## Quick Setup (Laragon / XAMPP / cPanel)

1. Start **Apache/Nginx** and **MySQL** (e.g., in Laragon).
2. Check database credentials in `portal/config/database.php` (defaults to `127.0.0.1`, database `arushadreamfc`, user `root`, empty password — ready for Laragon/XAMPP out of the box).
3. Open `http://arushadreamfc.test/portal/install.php` (or `http://localhost/arushadreamfc/portal/install.php`) in your browser.
4. Enter your Super Admin name, username, email, and password, then click **Create Database & Super Admin**.
   - Alternatively, import `portal/database/arushadreamfc.sql` manually in phpMyAdmin / HeidiSQL.
5. Sign in at `portal/login.php`.

## Modules Included

- `index.php` — Executive Dashboard with KPI cards, unread alerts, recent registrations, messages, and upcoming fixtures.
- `news.php` — Create, edit, publish/draft, and delete news articles with image upload.
- `players.php` — Manage Key Players & Highlight Video URLs (`u20`, `u5-15`, `women`).
- `matches.php` — Manage Friendly Matches, results, venues, and upcoming fixtures.
- `gallery.php` — Upload and categorize gallery photos (`cat-grassroots`, `cat-youth`, `cat-elite`, `cat-womens`, `cat-community`).
- `sponsors.php` — Manage Official Sponsors and review incoming Sponsorship Pledges.
- `equipment.php` — Manage Equipment Owned, Missing Needs, and Travelling Uniforms.
- `team.php` — Manage Leadership, Technical Bench, Coaches, and Volunteers.
- `registrations.php` — Manage Free Player Registrations (`join.html`) with status updates, one-click WhatsApp reply, and CSV export.
- `messages.php` — Manage Contact Form Inquiries (`contact.html`).
- `settings.php` — Manage dynamic site settings and portal admin users/passwords.

## Public API Endpoints

- **Read dynamic content (JSON):**
  - `GET portal/api/public.php?resource=news|players|matches|gallery|sponsors|equipment|team|settings|summary`
- **Receive public website form submissions:**
  - `POST portal/api/submit.php` with `action=contact|join|sponsor` (automatically wired into `js/custom.js` with WhatsApp fallback).
