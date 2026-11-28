# Punerea online pe Hetzner – pas cu pas

Varianta aleasă: **Hetzner Webhosting** (nu Cloud Server). Hetzner se ocupă de server, PHP, actualizări și SSL.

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
   → creează `dist\kittel-und-kessel.zip` (cu `server/vendor` inclus).
2. Urcă conținutul arhivei în `public_html` prin SFTP (de ex. WinSCP/FileZilla; datele de acces sunt în konsoleH).
   Verifică să fi urcat și fișierele `.htaccess` (sunt ascunse în unele programe).
3. Pe server, copiază `server/config.sample.php` în `server/config.php` și completează:
   - `site_url` → `https://www.kittelundkessel.de`
   - `secret` → un șir aleator lung
   - `db` → datele de la pasul 2.3
   - `mail` → SMTP IONOS: `smtp.ionos.de`, port `587`, `tls`, utilizator `kontakt@kittelundkessel.de` și parola căsuței
   - `admin.password_hash` → rulează local `docker compose exec web php server/tools/hash-password.php "PAROLA"` și copiază rezultatul
   - `payments.provider` → la început `'none'`, apoi `'stripe'` (pasul 5)

   `config.php` nu se urcă din Git, ci se creează doar pe server. La actualizări ulterioare nu îl suprascrie.

## 4. Cron
konsoleH → *Cronjobs* → job nou, **o dată pe oră**:
```
php /usr/home/<utilizator>/public_html/server/cron/daily.php
```
(calea exactă și comanda PHP sunt afișate de konsoleH; uneori e `php82` sau o cale completă).

## 5. Stripe
1. Cont Stripe → completează datele firmei, contul bancar și verificarea identității.
2. **Întâi în modul test:** în *Developers → API keys* ia `sk_test_…`.
   În *Developers → Webhooks* adaugă endpointul `https://www.kittelundkessel.de/api/stripe-webhook` cu evenimentele:
   `checkout.session.completed`, `checkout.session.async_payment_succeeded`,
   `checkout.session.async_payment_failed`, `checkout.session.expired` → copiază *Signing secret* (`whsec_…`).
3. În `config.php`: `provider => 'stripe'`, `stripe_secret`, `webhook_secret`.
4. Fă o înscriere de test cu cardul `4242 4242 4242 4242` și verifică:
   - plata apare în Stripe;
   - înscrierea apare în `/admin/`;
   - au venit e-mailurile.
5. Când totul merge: repetă pasul 2 în **modul live** (`sk_live_…`, webhook live nou) și înlocuiește cheile.
6. Opțional: în Stripe *Settings → Payment methods* alege metodele (card, PayPal, Klarna, SEPA…).
   SEPA e acceptat: locul rămâne ținut până confirmă banca.

## 6. Verificare finală
- `https://www.kittelundkessel.de/api/courses` → răspunde cu JSON
- `https://www.kittelundkessel.de/server/config.php` → **403** (nu trebuie să se vadă!)
- `/admin/` → login, adaugă **datele reale** ale atelierelor (cele de exemplu nu există pe server)
- Formularul de contact → e-mailul ajunge în căsuța `kontakt@`
- Datenschutz: durata jurnalelor de server (TODO în `datenschutz.html`) și verificare juridică pentru secțiunile 4–5
- **Backup:** Hetzner face backup, dar exportă din când în când baza de date din phpMyAdmin

## Actualizări ulterioare
Rulează din nou `deploy\package.ps1` și urcă fișierele modificate. `server/config.php` de pe server nu se suprascrie.
Dacă se schimbă `server/sql/schema.sql`, modificarea trebuie aplicată în phpMyAdmin.
