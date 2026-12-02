# Kittel & Kessel – Website

Static pages (HTML, CSS, a little JS) plus a small PHP backend for workshop registrations,
the contact form and Stripe payments. Production hosting: **Hetzner Webhosting**.
GitHub Pages still works as a static preview (no backend there).

- `css/styles.css` – all styles; colours and fonts are variables at the top
- `js/main.js` – mobile menu, scroll fade-in, contact form (texts in German and Romanian)
- `js/booking.js` – workshop dates, free seats and registration form (`workshops.html`)
- `js/courses-data.js` – example dates, used **only on GitHub Pages**
- `fonts/`, `images/` – self-hosted fonts and logo
- `api/`, `admin/`, `server/` – backend (PHP 8.1+, MariaDB), see below

**Cache:** every page loads CSS/JS as `styles.css?v=2`, `main.js?v=3` etc. After changing a CSS
or JS file, raise that number in all HTML files (`ro/` too) so visitors get the new version right away.

## Languages (DE / RO)
- German pages live in the root, Romanian translations in `ro/` with the **same file names**
  (e.g. `kontakt.html` ↔ `ro/kontakt.html`).
- The **DE | RO** switcher in the header of every page links to the same page in the other language.
- When you change text on a German page, update the matching page in `ro/` too.
- The Romanian Impressum and Datenschutz are marked as informative translations; the German
  versions remain the legally binding ones.

## Backend
The frontend picks its mode by itself: on `*.github.io` (or a file opened locally) it uses the
static data and FormSubmit as before; on any other host it talks to `/api/…`.

- Workshop registration (max. 6 seats, takes place from 4), automatic seat counting, Stripe Checkout,
  automatic decision and refunds after the registration deadline, data deletion after 90 days
- Contact form → e-mail via SMTP (the `kontakt@` mailbox at IONOS)
- `/admin/` – Oana manages dates and registrations (German UI)

Docs (Romanian):
- [`docs/inscriere-arhitectura.md`](docs/inscriere-arhitectura.md) – architecture, API contract, business rules, local development
- [`docs/hetzner-lansare.md`](docs/hetzner-lansare.md) – for the host: local run, step-by-step go-live on Hetzner + Stripe, troubleshooting
- [`docs/ghid-oana.md`](docs/ghid-oana.md) – for Oana: what the site does automatically, the admin page, Stripe, launch checklist

Local development needs only Docker Desktop:
```powershell
docker run --rm -v "${PWD}\server:/app" -w /app composer:2 install
docker compose up -d                                  # http://localhost:8080, mails: http://localhost:8025
docker compose exec web php server/tests/run.php      # tests
```
Release zip for Hetzner: `powershell -ExecutionPolicy Bypass -File deploy\package.ps1`.

## Before going live
- Create the real workshop dates in `/admin/` (the server database starts empty).
- `datenschutz.html` and `ro/datenschutz.html`: server log retention placeholder; have sections 4–5
  (registration, Stripe) checked legally.
- Participation terms (AGB): cancellation, minimum of 4 participants, right of withdrawal.
