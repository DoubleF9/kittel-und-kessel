# Punerea online pe Hetzner, pas cu pas

Ghid pentru cine găzduiește site-ul. Ghidul pentru Oana (pagina de administrare, Stripe, ce are de pregătit)
este în [ghid-oana.md](ghid-oana.md). Detaliile tehnice (API, reguli, baza de date) sunt în
[inscriere-arhitectura.md](inscriere-arhitectura.md).

Varianta aleasă: **Hetzner Webhosting** (nu Cloud Server). Hetzner se ocupă de server, PHP, actualizări și SSL.

## Ce e site-ul, pe scurt
- Pagini statice HTML/CSS/JS (germană în rădăcină, română în `ro/`).
- Backend **PHP 8.1+** în `api/` (endpointuri), `admin/` (pagina de administrare) și `server/` (logica, nu e accesibil din web).
- Baza de date **MariaDB/MySQL**, cu 4 tabele: `courses`, `registrations`, `stripe_events`, `rate_limits`.
- E-mailuri prin **SMTP** (căsuța `kontakt@` de la IONOS).
- Plăți prin **Stripe Checkout** (card, PayPal, SEPA etc., după ce se activează în Stripe).
- Un **cron orar** (`server/cron/daily.php`): eliberează rezervările expirate, decide după termenul de înscriere
  dacă atelierul are loc (minimum 4), returnează banii la anulare și șterge datele personale după 90 de zile.

## 0. Pe calculatorul tău: rulare și test local
Ai nevoie doar de **Docker Desktop**. PHP, MariaDB, Composer și serverul de e-mail de test rulează în containere.
```powershell
docker run --rm -v "${PWD}\server:/app" -w /app composer:2 install   # o singură dată
docker compose up -d
docker compose exec web php server/tests/run.php                      # testele automate (60), trebuie să treacă toate
```
- Site: http://localhost:8080 · Admin: http://localhost:8080/admin/ (parola locală `admin-lokal-123`)
- E-mailurile trimise: http://localhost:8025 (Mailpit, nu pleacă nimic în realitate)
- Baza de date: `localhost:3307`, utilizator/parolă `kittel`/`kittel`. Se umple singură cu date de test.
- Cron de mână: `docker compose exec web php server/cron/daily.php`
- Bază de date de la zero: `docker compose down -v; docker compose up -d`
- Plăți Stripe în modul test: vezi [inscriere-arhitectura.md, secțiunea „Dezvoltare locală”](inscriere-arhitectura.md#dezvoltare-locală)
  (fișier `.env` cu `sk_test_…`, apoi `docker compose --profile stripe up -d`).

**Ordinea recomandată:**
1. Testezi local.
2. Pui site-ul online cu plata **oprită**.
3. Pornești Stripe în **modul test** pe server.
4. Treci pe **live** după ce Oana are contul Stripe activat și textele juridice gata.

## 1. Comanda
1. Pe hetzner.com → *Webhosting* → un pachet care are: **PHP 8.1+**, **cel puțin o bază de date MariaDB/MySQL**,
   **cronjobs** și **SSH/SFTP**. Verifică în tabelul de pachete. Pachetele mici pot avea limite la baze de date sau cron.
2. La comandă alegi domeniul: dacă `kittelundkessel.de` e la IONOS, fie îl **transferi** la Hetzner,
   fie îl **lași la IONOS** și schimbi doar înregistrările DNS (A/AAAA pentru `@` și `www`) spre IP-ul primit de la Hetzner.
   **Înregistrările MX (e-mailul) rămân la IONOS**, ca să nu se piardă căsuța `kontakt@`.
3. În konsoleH: *Einstellungen → Auftragsverarbeitung*: încheie **contractul de prelucrare a datelor (AVV)**. E necesar pentru Datenschutz.

## 2. Pregătiri în konsoleH
1. **SSL:** activează certificatul Let's Encrypt gratuit pentru domeniu și `www`.
2. **PHP:** setează versiunea la 8.2 sau mai nouă.
3. **Baza de date:** creează o bază MariaDB. Notează host, nume, utilizator și parolă.
4. **Importă schema:** phpMyAdmin (din konsoleH) → baza nouă → *Import* → fișierul `server/sql/schema.sql`.
   *Nu* importa `seed-dev.sql`, acela are doar date de test.

## 3. Fișierele
1. Pe calculator: `powershell -ExecutionPolicy Bypass -File deploy\package.ps1`
   → creează `dist\kittel-und-kessel.zip` (cu `server/vendor` inclus). Are nevoie de Docker Desktop pornit.
2. Urcă conținutul arhivei în `public_html` prin SFTP (de ex. WinSCP/FileZilla; datele de acces sunt în konsoleH).
   Verifică să fi urcat și fișierele `.htaccess` (sunt ascunse în unele programe).
3. Pe server, copiază `server/config.sample.php` în `server/config.php` și completează:
   - `site_url` → `https://www.kittelundkessel.de`
   - `secret` → un șir aleator lung (de ex. `docker run --rm php:8.3-cli php -r "echo bin2hex(random_bytes(32));"`)
   - `db` → datele de la pasul 2.3
   - `mail` → SMTP IONOS: `smtp.ionos.de`, port `587`, `tls`, utilizator `kontakt@kittelundkessel.de` și parola căsuței
   - `admin.password_hash` → vezi pasul 3.4
   - `payments.provider` → la început `'none'`, apoi `'stripe'` (pasul 5)
4. **Parola de admin pentru Oana** (minimum 12 caractere). Se stabilește cu ea. În config se pune doar *hash*-ul:
   ```powershell
   docker run --rm -v "${PWD}\server:/app" php:8.3-cli php /app/tools/hash-password.php "PAROLA-OANEI"
   ```
   Copiază rezultatul (`$2y$10$…`) în `config.php` **între ghilimele simple** (`'…'`), pentru că hash-ul conține `$`.
   Parola în clar i-o dai Oanei pe un canal sigur și nu o salvezi nicăieri altundeva.
   Pentru o parolă nouă repeți pasul și înlocuiești hash-ul. Adminul nu are buton de schimbare a parolei.

   `config.php` nu se urcă din Git, ci se creează doar pe server. La actualizări ulterioare nu îl suprascrie.

## 4. Cron
konsoleH → *Cronjobs* → job nou, **o dată pe oră**:
```
php /usr/home/<utilizator>/public_html/server/cron/daily.php
```
(calea exactă și comanda PHP sunt afișate de konsoleH; uneori e `php82` sau o cale completă).
Fără cron, rezervările expirate nu se eliberează dacă webhookul Stripe nu ajunge, atelierele nu se confirmă
sau anulează automat, iar datele personale nu se șterg.

## 5. Stripe
Contul Stripe e al Oanei (vezi [ghid-oana.md](ghid-oana.md#stripe-ce-faci-tu)); de la ea primești cheile.
1. **Întâi în modul test:** în *Developers → API keys* ia `sk_test_…`.
   În *Developers → Webhooks* adaugă endpointul `https://www.kittelundkessel.de/api/stripe-webhook` cu evenimentele:
   `checkout.session.completed`, `checkout.session.async_payment_succeeded`,
   `checkout.session.async_payment_failed`, `checkout.session.expired` → copiază *Signing secret* (`whsec_…`).
2. În `config.php`: `provider => 'stripe'`, `stripe_secret`, `webhook_secret`.
3. Fă o înscriere de test cu cardul `4242 4242 4242 4242` (orice dată din viitor, orice CVC) și verifică:
   - plata apare în Stripe (*Payments*), iar la webhook (*Developers → Webhooks*) răspunsurile sunt `200`;
   - înscrierea apare în `/admin/` ca „bestätigt”, cu suma;
   - au venit e-mailurile (participant + `kontakt@`);
   - în `/admin/`: **Stornieren + erstatten** pe acea înscriere → returnarea apare în Stripe.
4. Când totul merge și contul Oanei e activat: repetă pasul 1 în **modul live** (`sk_live_…`, webhook live nou, alt `whsec_…`)
   și înlocuiește cheile în `config.php`.
5. **Metodele de plată** (card, PayPal, Klarna, SEPA…) se aleg în Stripe la *Settings → Payment methods*, separat
   pentru test și live. Nu e nevoie de modificări în cod: `payment_method_types` rămâne gol în `config.php`.
   SEPA e acceptat: locul rămâne ținut până confirmă banca.

## 6. Verificare finală
- `https://www.kittelundkessel.de/api/courses` → răspunde cu JSON
- `https://www.kittelundkessel.de/server/config.php` → **403/404** (nu trebuie să se vadă!)
- `http://…` redirecționează spre `https://…`
- `/admin/` → login cu parola Oanei
- Formularul de contact → e-mailul ajunge în căsuța `kontakt@`
- Cronul rulează (konsoleH arată ultima rulare / jurnalul)
- **Backup:** Hetzner face backup, dar exportă din când în când baza de date din phpMyAdmin

## 7. Predarea către Oana
- Adresa `/admin/` și parola (pe un canal sigur).
- [ghid-oana.md](ghid-oana.md): explică pagina de administrare și ce mai are ea de pregătit
  (date reale ale atelierelor, AGB, Datenschutz, listă de așteptare da/nu).
- Înainte de modul live: o înscriere de probă făcută de ea.

## Actualizări ulterioare
Rulează din nou `deploy\package.ps1` și urcă fișierele modificate. `server/config.php` de pe server nu se suprascrie.
Dacă se schimbă `server/sql/schema.sql`, modificarea trebuie aplicată în phpMyAdmin.
Dacă se schimbă CSS sau JS, crește numărul de versiune (`styles.css?v=…`) în toate paginile HTML (vezi README).

## Când ceva nu merge
- **Eroare 500 pe `/api/…` sau `/admin/`:** jurnalul de erori PHP din konsoleH. Mesajele aplicației încep cu `[kk]`.
  Lipsește `server/vendor/` → arhiva n-a fost urcată complet. Lipsește `server/config.php` → pasul 3.3.
- **Înscrierea rămâne „Zahlung läuft” după plată:** webhookul nu ajunge. În Stripe, *Developers → Webhooks* → endpoint →
  vezi răspunsurile. `400` = `webhook_secret` greșit (test vs. live), `301/404` = adresă greșită.
- **Nu pleacă e-mailurile:** datele SMTP din `config.php` (`mail`). Pentru test, `transport => 'log'` scrie e-mailurile
  în jurnalul de erori în loc să le trimită.
