# Majstorović Auto Servis

Web aplikacija za vođenje auto servisa (mušterije, vozila, radni nalozi, slike uz naloge).
Front je jedan fajl (`index.html`), a podaci se čuvaju u MySQL/MariaDB bazi preko malog PHP API-ja (`api/`).

## Struktura

| Fajl / folder | Šta je |
|---|---|
| `index.html` | cela aplikacija (front) |
| `api/` | PHP endpointi: prijava, učitavanje i snimanje podataka, upload i prikaz slika |
| `schema.sql` | tabele baze (može i ručno kroz phpMyAdmin → Import) |
| `install.php` | jednokratna instalacija: tabele + uvoz starih podataka + nalog za prijavu |
| `config.example.php` | primer podešavanja; na serveru se kopira u `config.php` |
| `uploads/` | slike (ne idu na GitHub, ne mogu se otvoriti direktno, samo preko aplikacije) |

`config.php`, `uploads/` i `servis-podaci.json` su u `.gitignore` i nikad ne idu na GitHub.

Potrebno: PHP 8.1+ (preporuka 8.2+) sa ekstenzijama `pdo_mysql`, `gd`, `zip` i MySQL 5.7+ ili MariaDB 10.3+.

## Postavljanje na cPanel (EuHost)

1. **Baza**: cPanel → *MySQL Databases*: napravi bazu, dodaj postojećeg korisnika u nju (*Add User To Database*, ALL PRIVILEGES).
2. **Fajlovi** (jedno od dva):
   - *Git Version Control* u cPanel-u → *Create* → Clone URL repozitorijuma, putanja npr. `public_html/servis`. Kasnije izmene: *Manage → Pull or Deploy → Update from Remote*.
   - ili *File Manager* → upload ZIP-a repozitorijuma u `public_html/servis` → *Extract*.
3. U tom folderu kopiraj `config.example.php` u `config.php` (File Manager → Copy) i upiši ime baze, korisnika i šifru.
4. cPanel → *Select PHP Version*: PHP 8.2+, uključi `gd`, `pdo_mysql`, `zip`.
5. Otvori `https://tvoj-domen/servis/install.php`:
   upiši email i šifru za prijavu i izaberi podatke za uvoz:
   - ZIP foldera starog programa **ServisA** (ili fajlove `Nalozi.dbf`, `Nalozi.dbt`, `Proizvodjaci.dbf`, `ServisAutomobila.ini`), ili
   - `servis-podaci.json` iz ranije verzije web aplikacije.
6. Posle instalacije `install.php` se sam briše (ako ne uspe, obriši ga ručno).
7. Kad AutoSSL izda sertifikat, u `.htaccess` otkomentariši preusmeravanje na HTTPS.

## Lokalno testiranje (Windows, XAMPP)

1. Instaliraj [XAMPP](https://www.apachefriends.org/) (PHP 8.2), pokreni **Apache** i **MySQL** iz XAMPP Control Panel-a.
2. Kopiraj ovaj folder u `C:\xampp\htdocs\servis` (ili napravi link: `mklink /J C:\xampp\htdocs\servis C:\PROJECTS\CarCentarMajstorovic`).
3. `http://localhost/phpmyadmin` → *New* → baza `servis` (utf8mb4_unicode_ci).
4. Napravi `config.php` iz `config.example.php`: `db_name` = `servis`, `db_user` = `root`, `db_pass` = `''`.
5. U `C:\xampp\php\php.ini` proveri da su uključeni `extension=gd` i `extension=zip`, pa restartuj Apache.
6. Otvori `http://localhost/servis/install.php`, pa `http://localhost/servis/`.

Za ponovnu instalaciju: u phpMyAdmin-u obriši tabele (ili celu bazu) i vrati `install.php` (`git checkout install.php`).

## Rezervna kopija

- Podaci: cPanel → *Backup* ili phpMyAdmin → *Export*. U aplikaciji: Podešavanja → *Preuzmi rezervnu kopiju podataka (JSON)*.
- Slike: folder `uploads/` (putanje u bazi su relativne, pa se folder može prebaciti ili sinhronizovati na S3).

## Bezbednost

- Prijava je na serveru (PHP sesija, `password_hash`), posle 10 pogrešnih pokušaja IP se blokira 15 minuta.
- Šifra i email se menjaju u Podešavanjima.
- Slike se pri uploadu smanjuju na najviše 1600 px i ponovo kodiraju u JPEG; folder `uploads/` nije direktno dostupan sa weba.
