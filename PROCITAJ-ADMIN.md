# Admin panel (PWA) + kontakt forma – rapicdev.rs

## 0. VAŽNO – .htaccess
U zip-u je vraćen ORIGINALNI `.htaccess` (red sa `${...}` je napisao SuperHosting panel i on je ispravan).
Moja ranija „ispravka“ tog reda je isključila PHP – zato je server prikazivao kod.
Ako i dalje vidiš PHP kod umesto stranice: SuperHosting panel → PHP podešavanja → ponovo izaberi PHP 8.5.

## 1. Prebacivanje
Prebaci SVE iz zip-a na server preko postojećih fajlova (zadrži `img/`).
U zip-u je i folder `icons/` – na serveru je nedostajao (zato greška 404 za icon-192.png).
Folder `podaci/` mora da postoji na serveru (sa svojim `.htaccess`).

## 2. Provera servera (prvo ovo!)
Otvori **https://rapicdev.rs/admin/provera.php**
- sve stavke treba da budu zelene ✓
- klikni „Pošalji probnu formu“ i „Pošalji probni mejl“
- ako je nešto crveno, tu piše tačno šta da se popravi

## 3. Mejl (zašto nije stizao)
PHP `mail()` na deljenom hostingu često ne radi ili mejl ode u Spam.
Pouzdano rešenje je SMTP:
1. U SuperHosting panelu → Email → napravi sanduče **noreply@rapicdev.rs** (zapamti lozinku).
2. Otvori `admin/podesavanja.php` i upiši tu lozinku u `SMTP_LOZINKA`.
3. Ponovo „Pošalji probni mejl“ na provera.php.
Ako ne prođe sa 465/ssl, probaj `SMTP_PORT = 587` i `SMTP_SIFROVANJE = 'tls'`.
Poruke sa sajta se u svakom slučaju čuvaju u admin panelu, i kad mejl ne prođe.

## 4. Admin
Otvori **https://rapicdev.rs/admin/** i odmah postavi lozinku (bar 10 znakova).
Posle toga dobijaš **kod za oporavak** – zapiši ga (prikazuje se samo tada).

- **Ostani prijavljen** – uključeno: 30 dana (produžava se kad koristiš app);
  isključeno: do zatvaranja pregledača, najviše 12 sati.
- **Zaboravljena lozinka** – „Zaboravili ste lozinku?“ na prijavi:
  - *Pošalji link na email* – stiže na rapic.021@gmail.com, važi 30 min, jednom (radi kad mejl radi)
  - *Imam kod za oporavak* – radi i bez mejla; posle upotrebe dobijaš novi kod
  - krajnja opcija: preko FTP-a obriši `podaci/admin.php` i ponovo postavi lozinku
- Promena lozinke odjavljuje ostale uređaje. Novi kod za oporavak: meni ⋮.

## 5. Instalacija aplikacije
Android (Chrome): /admin/ → ⋮ → „Instaliraj aplikaciju“.
iPhone (Safari): /admin/ → Deli → „Dodaj na početni ekran“.

## Bezbednost
Lozinka i kod se čuvaju samo kao hash. 5 pogrešnih pokušaja = blokada 15 min.
Fajlovi u `podaci/` se ne mogu otvoriti preko interneta.
`admin/provera.php` ne prikazuje lozinke ni poruke; možeš da ga obrišeš kad sve proradi.
