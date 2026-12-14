<?php
declare(strict_types=1);
require __DIR__ . '/bootstrap.php';
require __DIR__ . '/tables.php';

// POST upload.php (multipart: file=<slika>, kind=order|logo) -> {path}
// Slika se uvek ponovo kodira u JPEG (smanjena na image_max px), pa se metapodaci i
// eventualni skriveni sadržaj odbacuju. Baza čuva samo relativnu putanju.
require_user();
if ($_SERVER['REQUEST_METHOD'] !== 'POST') json_error('Metod nije dozvoljen.', 405);
if (!extension_loaded('gd')) json_error('Na serveru nije uključena PHP GD ekstenzija (cPanel -> Select PHP Version -> gd).', 500);

$f = $_FILES['file'] ?? null;
if (!$f || ($f['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK || !is_uploaded_file($f['tmp_name'])) {
    $err = $f['error'] ?? UPLOAD_ERR_NO_FILE;
    json_error(in_array($err, [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true) ? 'Slika je prevelika.' : 'Slika nije primljena.');
}
if ($f['size'] > 25 * 1024 * 1024) json_error('Slika je prevelika (najviše 25 MB).');

$info = @getimagesize($f['tmp_name']);
$types = [IMAGETYPE_JPEG => 'jpeg', IMAGETYPE_PNG => 'png', IMAGETYPE_GIF => 'gif', IMAGETYPE_WEBP => 'webp'];
if (!$info || !isset($types[$info[2]])) json_error('Fajl nije podržana slika (JPG, PNG, GIF, WEBP).');
[$w, $h] = $info;
if ($w < 1 || $h < 1 || $w * $h > 50_000_000) json_error('Slika je prevelika.');

@ini_set('memory_limit', '512M');
$src = match ($types[$info[2]]) {
    'jpeg' => @imagecreatefromjpeg($f['tmp_name']),
    'png'  => @imagecreatefrompng($f['tmp_name']),
    'gif'  => @imagecreatefromgif($f['tmp_name']),
    'webp' => function_exists('imagecreatefromwebp') ? @imagecreatefromwebp($f['tmp_name']) : false,
};
if (!$src) json_error('Slika nije čitljiva.');

// ispravi rotaciju sa telefona (EXIF orijentacija)
if ($info[2] === IMAGETYPE_JPEG && function_exists('exif_read_data')) {
    $o = (int)(@exif_read_data($f['tmp_name'])['Orientation'] ?? 1);
    $rot = [3 => 180, 6 => -90, 8 => 90][$o] ?? 0;
    if ($rot) { $r = imagerotate($src, $rot, 0); if ($r) { imagedestroy($src); $src = $r; } }
}

$kind = ($_POST['kind'] ?? 'order') === 'logo' ? 'logo' : 'order';
$max = $kind === 'logo' ? 600 : max(200, (int)config()['image_max']);
$sw = imagesx($src); $sh = imagesy($src);
$k = min(1, $max / max($sw, $sh));
$dw = max(1, (int)round($sw * $k)); $dh = max(1, (int)round($sh * $k));
$dst = imagecreatetruecolor($dw, $dh);
imagefill($dst, 0, 0, imagecolorallocate($dst, 255, 255, 255)); // providna pozadina -> bela
imagecopyresampled($dst, $src, 0, 0, 0, 0, $dw, $dh, $sw, $sh);
imagedestroy($src);

$rel = ($kind === 'logo' ? 'logo' : 'orders/' . gmdate('Y/m')) . '/' . bin2hex(random_bytes(16)) . '.jpg';
$abs = uploads_dir() . '/' . $rel;
if (!is_dir(dirname($abs)) && !mkdir(dirname($abs), 0755, true)) json_error('Folder za slike nije moguće napraviti.', 500);
$q = $kind === 'logo' ? 90 : (int)config()['image_quality'];
if (!imagejpeg($dst, $abs, max(30, min(95, $q)))) json_error('Slika nije snimljena.', 500);
imagedestroy($dst);

json_out(['path' => $rel, 'width' => $dw, 'height' => $dh, 'bytes' => filesize($abs)]);
