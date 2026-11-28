# Înscrieri la ateliere: arhitectură

Reguli: **maximum 6 locuri** pe dată, atelierul **are loc de la 4 participanți**.
Găzduire: **Hetzner Webhosting** (Apache + PHP + MariaDB, servere în Germania).
Plata: **Stripe Checkout**, opțional (`payments.provider` în `server/config.php`).
Pașii de punere online sunt în [hetzner-lansare.md](hetzner-lansare.md).

## Componente

```
Browser (workshops.html, kontakt.html)
   │  GET  /api/courses             → api/courses.php
   │  POST /api/registrations       → api/registrations.php
   │  POST /api/contact             → api/contact.php
   ▼
PHP (server/src) ──► MariaDB (courses, registrations, stripe_events, rate_limits)
   │                     ▲
   ├──► Stripe Checkout ─┘  POST /api/stripe-webhook → api/stripe-webhook.php
   └──► E-mailuri prin SMTP (căsuța kontakt@ de la IONOS)
   ▲
   └── cron orar: server/cron/daily.php (expirări, decizia „are loc / se anulează”, rambursări, ștergere date)

/admin/ → admin/index.php: Oana adaugă/editează date, vede înscrierile, confirmă/anulează, rambursează
```

| Folder / fișier | Rol |
|---|---|
| `api/` | Endpointurile publice (fișiere mici care apelează `server/src`). `.htaccess` face URL-urile fără `.php` |
| `admin/index.php` | Pagina de administrare (germană), protejată cu parolă, sesiune + CSRF |
| `server/src/` | Logica: `Registrations`, `Courses`, `CourseDecisions`, `StripeWebhook`, `Mails`, `Payments` |
| `server/sql/schema.sql` | Schema bazei de date |
| `server/cron/daily.php` | Jobul periodic |
| `server/config.sample.php` | Șablonul configurației (`config.php` cu parolele nu intră în Git) |
| `server/tests/run.php` | Teste automate (60 de verificări) pe o bază de date de test |
| `server/.htaccess` | `Require all denied`: nimic din `server/` nu e accesibil din web |
| `js/booking.js`, `js/main.js` | Frontendul. Modul se alege automat: GitHub Pages → `static` (ca înainte), orice alt server → `api` |
| `js/courses-data.js` | Folosit doar pe GitHub Pages (modul `static`) |

## Contractul API

### `GET /api/courses`
Termenele de ieri încolo, cu **aceleași câmpuri ca `js/courses-data.js`**, fără date personale:
```json
[{ "id": "archetypen-2027-01-23", "workshop": "archetypen", "start": "2027-01-23T10:00", "end": "2027-01-23T16:00",
   "location": { "de": "Online (Zoom)", "ro": "Online (Zoom)" }, "priceEur": 120, "maxSeats": 6, "minSeats": 4,
   "booked": 2, "registrationDeadline": "2027-01-16", "status": "open" }]
```
`booked` = înscrieri `confirmed` + `pending` care încă țin locul (plată în curs).

### `POST /api/registrations`
Corp: `{ courseId, name, email, phone, message, lang }`

| Răspuns | Când |
|---|---|
| `200 { "status": "confirmed" }` | fără plată online (Stripe oprit sau termen fără preț) |
| `200 { "status": "pending", "checkoutUrl": "…" }` | cu Stripe → frontendul redirecționează la plată |
| `409 { "error": "full" }` | nu mai sunt locuri |
| `422 { "error": "duplicate" }` | adresa de e-mail e deja înscrisă la data respectivă |
| `422 { "error": "closed" }` | termen de înscriere trecut sau atelier anulat |
| `422 { "error": "invalid", "field": "…" }` | date lipsă/greșite |
| `429` | prea multe cereri (10 / oră / IP) |
| `502 { "error": "payment_unavailable" }` | Stripe nu răspunde (locul nu rămâne blocat) |

Întoarcerea de la Stripe: `workshops.html?anmeldung=ok` / `?anmeldung=abgebrochen` (și `ro/workshops.html`).

### `POST /api/contact`
Corp: `{ name, email, message, lang }` → e-mail către Oana (Reply-To = vizitatorul). `200 { "ok": true }`.
Limită 5 / oră / IP. Înlocuiește FormSubmit (GitHub Pages folosește în continuare FormSubmit).

### `POST /api/stripe-webhook`
Evenimente: `checkout.session.completed`, `checkout.session.async_payment_succeeded`,
`checkout.session.async_payment_failed`, `checkout.session.expired`. Semnătura se verifică cu `webhook_secret`.

## Modelul de date
Vezi [`server/sql/schema.sql`](../server/sql/schema.sql). Pe scurt:
- **courses**: `id`, `workshop`, `start_at`, `end_at`, `location_de/ro`, `price_eur` (NULL = preț la cerere),
  `max_seats`, `min_seats`, `registration_deadline`, `status` (`open` | `confirmed` | `cancelled`), `decided_at`.
- **registrations**: date personale, `lang`, `status` (`pending` | `confirmed` | `cancelled` | `refunded`),
  `source` (`web` | `admin`), `expires_at`, `amount_eur`, `stripe_session_id`, `stripe_payment_intent`, `stripe_refund_id`, `anonymized_at`.
- **stripe_events**: evenimentele deja procesate (fiecare o singură dată).
- **rate_limits**: hash HMAC din acțiune + IP (nu IP-ul în clar), șters după 2 zile.

## Reguli de business (implementate)

1. **Fără supra-rezervare:** înscrierea blochează rândul cursului (`SELECT … FOR UPDATE`) și numără în aceeași
   tranzacție `confirmed` + `pending` active. Plin → `409`.
2. **Fără Stripe** (`provider = 'none'`) sau termen fără preț: înscrierea e direct `confirmed`; plata prin factură.
3. **Cu Stripe:** `pending` cu `expires_at = acum + 35 min`; sesiunea Stripe expiră cu 1 minut înainte
   (Stripe cere minimum 30 min). Apelul către Stripe se face **după** tranzacție, ca blocarea să nu aștepte rețeaua.
   - `completed` + plătit → `confirmed` + e-mailuri; `completed` neplătit (SEPA) → locul rămâne ținut fără expirare
     până la `async_payment_succeeded` / `failed`.
   - `expired` sau cron → `cancelled`, locul se eliberează.
   - **Plată întârziată** (a venit după expirare): dacă mai e loc → `confirmed`; altfel **rambursare automată** + e-mail.
   - Aceeași persoană reîncearcă (a abandonat plata): rezervarea veche se anulează, sesiunea veche se închide.
   - Webhookuri idempotente: tabela `stripe_events` + tranziții condiționate. La eroare evenimentul se șterge → Stripe reîncearcă.
4. **Minimum 4 participanți:** cronul decide în **ziua de după** `registration_deadline`
   (dacă mai sunt plăți în curs, așteaptă rularea următoare):
   - ≥ `min_seats` `confirmed` → curs `confirmed`, e-mail „atelierul are loc” către toți + rezumat pentru Oana;
   - altfel → curs `cancelled`, e-mail către toți, **rambursare automată** prin Stripe Refund.
     O rambursare eșuată se reîncearcă la fiecare rulare a cronului, iar Oana primește o avertizare.
5. **Momentul plății:** plată imediată + rambursare la anulare (nu „manual capture”, care ține doar ~7 zile).
6. **Admin:** adăugare/editare termene, înscriere manuală (telefonică), anulare înscriere (cu rambursare),
   confirmare sau anulare manuală a atelierului. Ștergerea unui termen e posibilă doar fără înscrieri.
7. **Protecția datelor:** la `retention_days` (90) după atelier, numele, e-mailul, telefonul și mesajul se șterg;
   suma și ID-urile Stripe rămân pentru contabilitate. Fără date de sănătate.

Regula de afișare (`courseState()` în `js/booking.js`) și `Courses::state()` în PHP sunt aceeași logică.

## Dezvoltare locală

Necesită doar **Docker Desktop** (PHP, MariaDB și Composer rulează în containere).

```powershell
docker run --rm -v "${PWD}\server:/app" -w /app composer:2 install   # o singură dată
docker compose up -d
```
- Site: http://localhost:8080 · Admin: http://localhost:8080/admin/ (parola locală: `admin-lokal-123`)
- E-mailurile trimise apar în Mailpit: http://localhost:8025
- Teste: `docker compose exec web php server/tests/run.php`
- Cron de mână: `docker compose exec web php server/cron/daily.php`
- Baza de date de la zero: `docker compose down -v; docker compose up -d`

**Test cu Stripe (mod test, fără bani reali):** creează un cont Stripe, ia cheia `sk_test_…` și pune într-un fișier `.env`
(în rădăcină, ignorat de Git):
```
STRIPE_SECRET_KEY=sk_test_...
```
Pornește `docker compose --profile stripe up -d`, apoi `docker compose logs stripe` afișează `whsec_…`.
Adaugă `STRIPE_WEBHOOK_SECRET=whsec_...` în `.env` și repornește: `docker compose --profile stripe up -d`.
Card de test: `4242 4242 4242 4242`, orice dată din viitor, orice CVC.

## Decizii încă deschise
- Listă de așteptare: da / nu (frontendul știe deja `status: "waitlist"`, backendul nu o implementează încă).
- AGB / condiții de participare: anulare de către participant, Widerrufsrecht (online vs. prezență fizică) – verificare juridică.
- Datenschutz: textele noi (secțiunile 4–5) trebuie verificate juridic; durata jurnalelor de server la Hetzner.
