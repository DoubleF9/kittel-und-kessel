# Ghid pentru Oana: înscrieri, plăți și pagina de administrare

Ghidul acesta explică ce face site-ul singur, ce faci tu în pagina de administrare
și ce trebuie pregătit înainte ca înscrierile cu plată să pornească.
Partea tehnică (server, bază de date, chei) o face cine găzduiește site-ul,
după [hetzner-lansare.md](hetzner-lansare.md).

## Pe scurt: ce face site-ul singur

1. Pe pagina **Workshops** vizitatorii văd datele atelierelor, prețul și câte locuri mai sunt.
2. Cineva se înscrie: nume, e-mail, telefon (opțional), mesaj (opțional).
   - **Dacă atelierul are preț:** este trimis la pagina de plată Stripe (card, PayPal etc.).
     Locul îi rămâne rezervat 35 de minute cât timp plătește. Dacă nu plătește, locul se eliberează singur.
   - **Dacă atelierul nu are preț** („Preis auf Anfrage”): înscrierea e confirmată direct, iar plata o rezolvi tu (factură).
3. După înscriere (sau după plată), **participantul primește un e-mail de confirmare**, iar **tu primești un e-mail** cu datele lui.
4. **Maximum 6 locuri:** când se umple, atelierul apare „ausgebucht / complet” și nu se mai poate înscrie nimeni.
5. **Minimum 4 participanți:** în **ziua de după termenul de înscriere**, site-ul decide singur:
   - 4 sau mai mulți confirmați → atelierul **are loc**: toți primesc e-mail „atelierul are loc”, tu primești lista;
   - mai puțin de 4 → atelierul **se anulează**: toți primesc e-mail, iar **banii se returnează automat** prin Stripe.
6. **Formularul de contact** trimite mesajul direct în căsuța `kontakt@kittelundkessel.de`.
   Dai „Reply” și răspunzi direct persoanei.
7. **Protecția datelor:** la 90 de zile după atelier, numele, e-mailul, telefonul și mesajul participanților se șterg singure.
   Rămân doar suma plătită și numărul plății Stripe, pentru contabilitate.

Site-ul are versiune în germană și în română. Participantul primește e-mailurile în limba în care s-a înscris.

## Pagina de administrare

**Adresa:** `https://www.kittelundkessel.de/admin/`

**Parola:** o stabilești împreună cu cine găzduiește site-ul (minimum 12 caractere). Parola nu se poate schimba
din pagina de administrare; pentru o parolă nouă, îi ceri lui să o schimbe pe server.
- Rămâi logată 8 ore (sau până închizi browserul). Apoi trebuie să te loghezi din nou.
- După 10 încercări greșite, login-ul se blochează 15 minute.
- Nu da parola mai departe și apasă **Abmelden** (sus în dreapta) pe calculatoare străine.

Pagina de administrare e în germană. Cuvintele de pe ea:

| Pe ecran | Înseamnă |
|---|---|
| Termin / Termine | data unui atelier |
| Anmeldung / Anmeldungen | înscriere / înscrieri |
| Anmeldeschluss | ultima zi de înscriere |
| belegt | locuri ocupate |
| **offen** | atelierul e deschis, încă nu s-a decis dacă are loc |
| **bestätigt** | atelier: are loc sigur · înscriere: confirmată (plătită sau fără plată online) |
| **Zahlung läuft** | persoana e chiar acum pe pagina de plată (locul e rezervat) sau plătește prin transfer SEPA și banca n-a confirmat încă |
| **abgesagt** | anulat |
| **erstattet** | anulat și banii au fost returnați |
| Stornieren (+ erstatten) | anulează înscrierea (și returnează banii) |
| von Hand | înscriere adăugată de tine în admin |

### Lista atelierelor (pagina principală)
- **Kommende Termine:** atelierele viitoare, cu loc, preț, locuri ocupate (ex. `3 / 6`), termen de înscriere și status.
  Bifa **✓** lângă număr înseamnă că minimul de 4 e atins.
- **Vergangene Termine:** atelierele trecute (se deschid cu un clic).
- Clic pe **dată** → pagina atelierului cu toate înscrierile.

### Adaugi un atelier nou: „+ Neuer Termin”
| Câmp | Ce pui |
|---|---|
| Workshop | „Archetypen” sau „Symptomaufstellungen” |
| Datum, Beginn, Ende | ziua, ora de început și de sfârșit |
| Ort (Deutsch) | locul, ex. `Online (Zoom)` sau `Maxstraße 24, Donaustauf` |
| Ort (Rumänisch) | locul în română. Gol = la fel ca în germană |
| Preis in € | prețul, ex. `120`. **Gol = „Preis auf Anfrage”: fără plată online**, înscrierea se confirmă direct |
| Anmeldeschluss | ultima zi de înscriere. Se completează singur cu 7 zile înainte de atelier, dar îl poți schimba. **A doua zi site-ul decide dacă atelierul are loc** |
| Max. Plätze | câte locuri sunt în total (de obicei 6) |
| Findet statt ab | de la câți participanți are loc (de obicei 4) |

Apeși **Speichern**, iar atelierul apare imediat pe site.

### Pagina unui atelier
Sus vezi câte locuri sunt ocupate, statusul și cât s-a plătit online. Butoanele:
- **Bearbeiten:** modifici datele atelierului. Numărul de locuri nu poate fi mai mic decât înscrierile existente.
  Dacă schimbi prețul, cei care au plătit deja nu sunt afectați.
- **Findet statt bestätigen:** confirmi atelierul **înainte** de termen, de exemplu dacă vrei să-l ții și cu 3 participanți.
  Toți înscrișii primesc e-mail „atelierul are loc”. Altfel, site-ul face asta singur după termen, dacă sunt minimum 4.
- **Termin absagen:** anulezi atelierul (de exemplu dacă ești bolnavă). **Toți primesc e-mail și toate plățile se returnează automat.**
  Câmpul „Grund” e doar o notiță pentru tine; participanții nu o văd.
- **Löschen:** ștergi un atelier, dar doar dacă nu are nicio înscriere (de exemplu, o greșeală de introducere).
  Dacă are înscrieri, folosești „Termin absagen”.

**Tabelul de înscrieri** arată numele, limba (DE/RO), e-mailul, telefonul, mesajul, statusul, suma plătită și data înscrierii.
- **Stornieren / Stornieren + erstatten:** anulezi o singură înscriere (de exemplu, persoana te-a anunțat că nu mai vine).
  Dacă a plătit online, **banii se returnează automat**. Cu bifa **E-Mail** persoana primește și un e-mail de anulare.

**Anmeldung von Hand eintragen:** pentru cine se înscrie la telefon sau prin mesaj.
Înscrierea e confirmată direct, **fără plată online**, deci plata o rezolvi tu (factură, transfer).
Cu bifa „Bestätigung per E-Mail senden” persoana primește confirmarea pe e-mail.
Merge și după termenul de înscriere, cât timp mai sunt locuri.

### Important: returnările de bani se fac doar din admin
Dacă returnezi o plată **direct din Stripe**, site-ul nu află, deci persoana rămâne „bestätigt” și locul rămâne ocupat.
Anulează întotdeauna din admin (**Stornieren + erstatten**): returnează banii **și** eliberează locul.

## E-mailurile

**Tu primești** (la `kontakt@`):
- fiecare înscriere nouă, cu datele persoanei și câte locuri sunt ocupate;
- lista participanților când atelierul are loc;
- mesajele din formularul de contact;
- avertizări automate, de exemplu dacă o returnare de bani nu a reușit (site-ul o reîncearcă din oră în oră)
  sau dacă o plată a venit prea târziu și a fost returnată automat.

**Participanții primesc:**
- confirmarea înscrierii;
- „atelierul are loc” sau „atelierul s-a anulat” (cu returnarea banilor);
- anularea înscrierii, dacă o anulezi tu;
- „plata nu a reușit” (de exemplu, un transfer SEPA respins).

Textele e-mailurilor se pot schimba doar din cod; pentru modificări îl întrebi pe cel care se ocupă de site.

## Stripe: ce faci tu
Stripe e firma prin care se încasează plățile online. Banii ajung din Stripe în contul tău bancar.
1. **Activezi contul:** pe https://dashboard.stripe.com completezi datele firmei, contul bancar și verificarea identității.
   Poate dura câteva zile, așa că e bine să începi devreme. Stripe verifică și site-ul (Impressum, prețuri, condiții).
2. **Metodele de plată:** în *Settings → Payment methods* alegi ce acceptă site-ul: card, **PayPal**, Klarna,
   SEPA etc. Ce activezi acolo apare automat pe pagina de plată; nu trebuie schimbat nimic pe site.
   Nu ai nevoie de un cont PayPal separat: banii vin tot prin Stripe.
3. **Taxe:** Stripe reține un comision pentru fiecare plată (diferit pe metodă de plată: card, PayPal…). Lista e pe stripe.com/de/pricing.
   La o returnare, comisionul inițial de obicei nu se mai primește înapoi.
4. **Plățile și returnările** le vezi în Stripe la *Payments*. Pentru anulări folosești însă **adminul**, nu Stripe (vezi mai sus).
5. Cheile tehnice (`sk_live_…`, webhook) le dai celui care găzduiește site-ul. **Nu le trimite pe chat sau e-mail necriptat**
   dacă se poate evita.

## Ce trebuie pregătit înainte de lansare (de tine)
- [ ] **Contul Stripe activat** (punctul de mai sus) și metodele de plată alese.
- [ ] **Datele reale ale atelierelor** introduse în admin, cu prețuri. Pe server nu există date de exemplu.
- [ ] **Condiții de participare (AGB):** ce se întâmplă dacă un participant anulează (până când primește banii înapoi?),
      regula „minimum 4 participanți”, dreptul de retragere (*Widerrufsrecht*). Ideal verificate de un avocat.
- [ ] **Protecția datelor (Datenschutz):** secțiunile noi despre înscriere și Stripe trebuie verificate juridic.
- [ ] **Parola pentru admin** (minimum 12 caractere), stabilită cu cel care găzduiește site-ul.
- [ ] **Decizie: listă de așteptare** când un atelier e plin, da sau nu? Acum nu există (cine vine după 6 nu se mai poate înscrie).
      Dacă o vrei, trebuie programată.
- [ ] După lansare: **o înscriere de probă** făcută de tine, ca să vezi tot drumul (site → plată → e-mailuri → admin).

## Întrebări frecvente
- **Cineva s-a înscris, dar în admin apare „Zahlung läuft”.** E pe pagina de plată sau plătește prin SEPA.
  Dacă nu plătește în 35 de minute, înscrierea devine „abgesagt” singură. La SEPA durează câteva zile până confirmă banca.
- **Vreau să țin atelierul și cu 3 oameni.** Înainte de termen, apeși „Findet statt bestätigen”.
- **Vreau să prelungesc termenul de înscriere.** „Bearbeiten” → schimbi „Anmeldeschluss”, cât timp atelierul e încă „offen”.
- **Vreau 7 locuri în loc de 6.** „Bearbeiten” → „Max. Plätze”.
- **Cineva vrea să vină, dar e plin.** Poți mări locurile (vezi mai sus) sau îi spui să urmărească site-ul;
  dacă cineva anulează, locul apare imediat liber.
- **Nu primesc e-mailuri.** Uită-te în Spam, apoi anunță-l pe cel care găzduiește site-ul (setările de e-mail sunt pe server).
