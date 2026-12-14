<?php
declare(strict_types=1);

/*
 * Uvoz iz starog programa "ServisAutomobila" (dBase/Clipper fajlovi iz foldera ServisA):
 *   Nalozi.dbf (+ Nalozi.dbt za opis kvara), Proizvodjaci.dbf, ServisAutomobila.ini (opciono)
 * Rezultat je u istom obliku kao servis-podaci.json, pa ga install.php uvozi na isti način.
 */

const CP1250_HIGH = '€?‚?„…†‡?‰Š‹ŚŤŽŹ?‘’“”•–—?™š›śťžź ˇ˘Ł¤Ą¦§¨©Ş«¬­®Ż°±˛ł´µ¶·¸ąş»Ľ˝ľżŔÁÂĂÄĹĆÇČÉĘËĚÍÎĎĐŃŇÓÔŐÖ×ŘŮÚŰÜÝŢßŕáâăäĺćçčéęëěíîďđńňóôőö÷řůúűüýţ˙';

function cp1250_to_utf8(string $s): string {
    if (!preg_match('/[\x80-\xff]/', $s)) return $s;
    static $map = null;
    $map ??= mb_str_split(CP1250_HIGH);
    $out = '';
    $n = strlen($s);
    for ($i = 0; $i < $n; $i++) { $o = ord($s[$i]); $out .= $o < 128 ? $s[$i] : $map[$o - 128]; }
    return $out;
}

/** Čita .dbf (dBase III) i vraća niz zapisa [polje => vrednost]. $dbt je sadržaj .dbt fajla (memo). */
function dbf_read(string $dbf, ?string $dbt = null): array {
    if (strlen($dbf) < 32) throw new RuntimeException('DBF fajl je prazan ili oštećen.');
    $h = unpack('Cver/C3date/Vcount/vheader/vreclen', $dbf);
    $fields = [];
    for ($p = 32; $p + 32 <= $h['header'] && $dbf[$p] !== "\r"; $p += 32) {
        $fields[] = [
            'name' => trim(strstr(substr($dbf, $p, 11) . "\0", "\0", true)),
            'type' => $dbf[$p + 11],
            'len'  => ord($dbf[$p + 16]),
        ];
    }
    $rows = [];
    for ($r = 0; $r < $h['count']; $r++) {
        $off = $h['header'] + $r * $h['reclen'];
        if ($off + $h['reclen'] > strlen($dbf)) break;
        if ($dbf[$off] === '*') continue; // obrisan zapis
        $pos = $off + 1; $row = [];
        foreach ($fields as $f) {
            $raw = substr($dbf, $pos, $f['len']); $pos += $f['len'];
            switch ($f['type']) {
                case 'N': case 'F': $t = trim($raw); $v = $t === '' ? null : (float)$t; break;
                case 'L': $v = in_array(strtoupper(trim($raw)), ['T', 'Y'], true); break;
                case 'D': $v = preg_match('/^(\d{4})(\d{2})(\d{2})$/', trim($raw), $m) ? "$m[1]-$m[2]-$m[3]" : null; break;
                case 'M':
                    $block = (int)trim($raw); $v = null;
                    if ($block > 0 && $dbt !== null) {
                        $start = $block * 512;
                        $end = strpos($dbt, "\x1A", $start);
                        $v = cp1250_to_utf8(substr($dbt, $start, ($end === false ? strlen($dbt) : $end) - $start));
                    }
                    break;
                default: $v = cp1250_to_utf8(rtrim($raw, "\0 "));
            }
            $row[$f['name']] = $v;
        }
        $rows[] = $row;
    }
    return $rows;
}

/**
 * $files: ['Nalozi.dbf' => sadržaj, 'Nalozi.dbt' => ..., 'Proizvodjaci.dbf' => ..., 'ServisAutomobila.ini' => ...]
 * (imena bez obzira na velika/mala slova)
 */
function legacy_to_data(array $files): array {
    $f = array_change_key_case($files, CASE_LOWER);
    if (!isset($f['nalozi.dbf'])) throw new RuntimeException('Nedostaje Nalozi.dbf.');
    $orders = dbf_read($f['nalozi.dbf'], $f['nalozi.dbt'] ?? null);
    $t = '2000-01-01T00:00:00Z';
    $clean = fn(?string $s) => ($s = trim(str_replace("\r\n", "\n", (string)$s))) === '' ? null : $s;
    $key = fn(?string $s) => preg_replace('/[^A-Z0-9]/', '', strtoupper(strtr((string)$s, ['Š'=>'S','Đ'=>'DJ','Č'=>'C','Ć'=>'C','Ž'=>'Z','š'=>'S','đ'=>'DJ','č'=>'C','ć'=>'C','ž'=>'Z'])));

    // proizvođači
    $makes = []; $makeId = [];
    $addMake = function (?string $name) use (&$makes, &$makeId, $key, $t) {
        $name = trim((string)$name);
        if ($name === '' || $name === 'Proizvodjac') return null;
        $k = $key($name);
        if (!isset($makeId[$k])) { $id = count($makes) + 1; $makes[] = ['id' => $id, 'name' => $name, 'created_at' => $t]; $makeId[$k] = $id; }
        return $makeId[$k];
    };
    if (isset($f['proizvodjaci.dbf'])) foreach (dbf_read($f['proizvodjaci.dbf']) as $r) $addMake($r['NAZIV'] ?? '');

    usort($orders, fn($a, $b) => strcmp((string)$a['BRNAL'], (string)$b['BRNAL']));
    $customers = []; $custId = []; $vehicles = []; $vehId = []; $wo = [];
    foreach ($orders as $r) {
        $date = ($r['DATNAL'] ?? null) ? $r['DATNAL'] . 'T00:00:00Z' : $t;
        // mušterija: ime + telefon
        $name = trim((string)($r['KORISNIK'] ?? '')); $phone = trim((string)($r['KONTAKT'] ?? ''));
        $ck = $key($name) . '|' . preg_replace('/\D/', '', $phone);
        if (!isset($custId[$ck])) {
            $parts = preg_split('/\s+/', $name, 2);
            $id = count($customers) + 1; $custId[$ck] = $id;
            $customers[] = ['id' => $id, 'first_name' => $parts[0] ?? '', 'last_name' => $parts[1] ?? '', 'phone' => $phone ?: null,
                'email' => null, 'address' => null, 'pib' => null, 'notes' => null, 'created_at' => $date, 'updated_at' => $date];
        }
        $cid = $custId[$ck];
        // vozilo: VIN, pa tablice, pa mušterija + model
        $vin = $key($r['SASIJABR'] ?? ''); $reg = $key($r['REGBR'] ?? '');
        $vk = $vin !== '' ? "V:$vin" : ($reg !== '' ? "R:$reg" : "C:$cid:" . $key($r['MODEL'] ?? ''));
        $mk = $addMake($r['PROIZVODJA'] ?? '');
        $km = ($r['KMSAT'] ?? 0) > 0 ? (int)$r['KMSAT'] : null;
        $vehData = ['customer_id' => $cid, 'manufacturer_id' => $mk, 'model' => $clean($r['MODEL'] ?? ''),
            'registration' => $clean(strtoupper((string)($r['REGBR'] ?? ''))), 'vin' => $clean(strtoupper((string)($r['SASIJABR'] ?? ''))),
            'engine_number' => $clean($r['MOTORBR'] ?? ''), 'engine_code' => $clean($r['MOTORKOD'] ?? ''),
            'fuel_type' => $clean($r['GORIVO'] ?? ''), 'current_mileage' => $km,
            'service_book' => $clean($r['SERVISNAK'] ?? '') ?? false, 'updated_at' => $date];
        if (!isset($vehId[$vk])) {
            $id = count($vehicles) + 1; $vehId[$vk] = $id;
            $vehicles[$id - 1] = ['id' => $id, 'year' => null, 'equipment' => null, 'notes' => null, 'created_at' => $date] + $vehData;
        } else {
            // noviji nalog osvežava podatke o vozilu (prazna polja ne brišu stara)
            $v = &$vehicles[$vehId[$vk] - 1];
            foreach ($vehData as $k => $val) if ($val !== null && $val !== false && $val !== '') $v[$k] = $val;
            unset($v);
        }
        $status = !empty($r['ZAVRSEN']) ? 'PAID' : (!empty($r['U_OBRADI']) ? 'IN_PROGRESS' : 'WAITING');
        $notes = implode("\n", array_filter(array_map($clean, [$r['VOZILO_N'] ?? '', $r['SERVIS_N'] ?? '', $r['OPREMAOST'] ?? ''])));
        $ep = (float)($r['OKVCENADEO'] ?? 0); $el = (float)($r['OKVCENAUSL'] ?? 0); $tot = (float)($r['KONCENA'] ?? 0);
        $wo[] = ['id' => count($wo) + 1, 'order_number' => trim((string)$r['BRNAL']), 'vehicle_id' => $vehId[$vk], 'customer_id' => $cid,
            'mileage' => $km, 'reported_problem' => $clean($r['OPIS_KVARA'] ?? ''), 'service_notes' => $notes === '' ? null : $notes,
            'status' => $status, 'estimated_parts_price' => $ep, 'estimated_labour_price' => $el, 'estimated_total' => ($ep + $el) ?: null,
            'parts_total' => 0, 'labour_total' => $tot, 'total' => $tot,
            'next_service_mileage' => ($r['SLEDSERVIS'] ?? 0) > 0 ? (int)$r['SLEDSERVIS'] : null, 'next_service_date' => null,
            'user_name' => null, 'created_at' => $date, 'updated_at' => $date];
    }

    $workshop = [];
    if (isset($f['servisautomobila.ini'])) {
        $ini = @parse_ini_string(cp1250_to_utf8($f['servisautomobila.ini']), true, INI_SCANNER_RAW) ?: [];
        $z = $ini['Zaglavlje'] ?? [];
        foreach ([$z['Treci red'] ?? '', $z['Cetvrti red'] ?? '', $z['Drugi red'] ?? ''] as $line) {
            $line = trim((string)$line);
            if ($line === '') continue;
            if (filter_var($line, FILTER_VALIDATE_EMAIL)) $workshop['email'] ??= $line;
            elseif (preg_match('/\d{2}/', $line)) $workshop['address'] ??= $line;
        }
    }

    return ['meta' => ['format' => 'autoservis-web-mock', 'version' => 1, 'source' => 'ServisAutomobila'],
        'workshop' => $workshop, 'customers' => $customers, 'manufacturers' => $makes, 'vehicles' => array_values($vehicles),
        'work_orders' => $wo, 'work_order_items' => [], 'work_order_images' => []];
}
