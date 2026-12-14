<?php
// Kopiraj ovaj fajl u config.php (na serveru) i upiši podatke baze iz cPanel-a.
// config.php se NE šalje na GitHub (nalazi se u .gitignore).
return [
    'db_host'     => 'localhost',
    'db_name'     => 'cpanelkorisnik_servis',   // puno ime baze iz cPanel-a (sa prefiksom)
    'db_user'     => 'cpanelkorisnik_servis',   // korisnik baze (sa prefiksom)
    'db_pass'     => '',                        // šifra korisnika baze
    'uploads_dir' => __DIR__ . '/uploads',      // gde se čuvaju slike
    'image_max'   => 1600,                      // najveća dimenzija slike u px
    'image_quality' => 82,                      // JPEG kvalitet (0-100)
    'storage_limit_gb' => 10,                   // prostor za slike (prikazuje se u Podešavanjima)
    'debug'       => false,                     // true prikazuje detalje grešaka (samo za testiranje)
];
