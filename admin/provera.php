<?php
// Provera servera za admin panel i kontakt formu. Ne prikazuje lozinke ni poruke.
// Možete je obrisati kad sve proradi.
$DE = (string)ini_get('display_errors');
require __DIR__ . '/skladiste.php';
@ini_set('display_errors', '0');
header('Content-Type: text/html; charset=utf-8');
header('Cache-Control: no-store');
header('X-Robots-Tag: noindex, nofollow');

$r = [];
function stavka(&$r, $ok, $naslov, $opis = '') { $r[] = [$ok, $naslov, $opis]; }

stavka($r, version_compare(PHP_VERSION, '7.4', '>='), 'PHP verzija ' . PHP_VERSION, 'Potrebno 7.4 ili novije.');
stavka($r, true, 'PHP radi', 'Ako ovo vidite, server izvršava PHP fajlove (.htaccess je u redu).');
stavka($r, true, 'Prikaz PHP grešaka', 'display_errors na serveru = ' . ($DE === '' ? 'off' : $DE) . ' (admin i forma ga sami isključuju, pa ne smeta)');

// upis u /podaci
$test = PODACI . '/_test_' . bin2hex(random_bytes(3)) . '.php';
if (!is_dir(PODACI)) @mkdir(PODACI, 0755, true);
$upis = @file_put_contents($test, "<?php exit; ?>\nok") !== false;
if ($upis) @unlink($test);
stavka($r, is_dir(PODACI), 'Folder /podaci postoji', PODACI);
stavka($r, $upis, 'Upis u /podaci', $upis ? 'Poruke i lozinka mogu da se sačuvaju.' : 'NE MOŽE da se upiše! U File Manager-u postavite dozvole foldera podaci na 755 (vlasnik = vaš korisnik).');
stavka($r, is_file(PODACI . '/.htaccess'), 'Zaštita foldera /podaci (.htaccess)', 'Fajl podaci/.htaccess treba da postoji.');
$ses = PODACI . '/sesije';
if (!is_dir($ses)) @mkdir($ses, 0755, true);
stavka($r, is_dir($ses) && is_writable($ses), 'Folder za prijave (podaci/sesije)', is_writable($ses) ? 'U redu.' : 'Nema dozvolu za upis.');
stavka($r, function_exists('password_hash') && function_exists('random_bytes'), 'Šifrovanje lozinke', 'password_hash / random_bytes');
stavka($r, function_exists('mb_strlen'), 'mbstring (nije obavezno)', 'Rad sa ćirilicom/latinicom u dužini teksta.');
$https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
stavka($r, $https, 'HTTPS', $https ? 'Sajt ide preko HTTPS-a.' : 'Otvorite stranicu preko https:// – PWA i bezbedna prijava to traže.');
$admin = procitaj_json('admin', []);
stavka($r, true, 'Lozinka za admin', empty($admin['hash']) ? 'Još nije postavljena – otvorite /admin/ i postavite je.' : 'Postavljena.');

// mejl
$smtp = SMTP_LOZINKA !== '';
$mailOn = function_exists('mail') && stripos((string)ini_get('disable_functions'), 'mail') === false;
stavka($r, $smtp || $mailOn, 'Način slanja mejla', $smtp ? 'SMTP (' . SMTP_SERVER . ':' . SMTP_PORT . ', ' . (SMTP_SIFROVANJE ?: 'bez šifrovanja') . ')' : ($mailOn ? 'PHP mail() – radi, ali Gmail takve mejlove često šalje u Spam. Preporuka: SMTP.' : 'mail() je ISKLJUČEN na serveru – morate podesiti SMTP u admin/podesavanja.php.'));

$mejlRez = null;
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['akcija'] ?? '') === 'mejl') {
    if (($admin['test_mejl'] ?? 0) > time() - 60) { $mejlRez = [false, 'Sačekajte minut između dva testa.']; }
    else {
        izmeni_json('admin', function ($a) { $a['test_mejl'] = time(); return $a; });
        $mejlRez = posalji_mejl(ADMIN_EMAIL, 'Test mejl sa sajta', "Ovo je probni mejl sa " . ($_SERVER['HTTP_HOST'] ?? 'sajta') . ".\nAko ste ga dobili, slanje radi.\n\nVreme: " . date('d.m.Y H:i:s'));
    }
}
$postTest = $_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['akcija'] ?? '') === 'post';
?><!DOCTYPE html>
<html lang="sr"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="robots" content="noindex">
<title>Provera servera</title>
<style>
body{font-family:system-ui,-apple-system,"Segoe UI",sans-serif;background:#f6f4fb;color:#15121f;margin:0;padding:20px;line-height:1.5}
.w{max-width:680px;margin:0 auto}h1{margin:0 0 4px}p.s{color:#6b6580;margin:0 0 18px}
.i{display:flex;gap:12px;background:#fff;border-radius:12px;padding:12px 14px;margin-bottom:8px}
.b{width:26px;height:26px;border-radius:50%;flex:none;display:grid;place-items:center;color:#fff;font-weight:800}
.ok{background:#16a34a}.ne{background:#dc2626}.i b{display:block}.i span{color:#6b6580;font-size:14px;word-break:break-word}
form{margin:0}button{font:inherit;font-weight:700;border:0;border-radius:10px;padding:12px 18px;background:linear-gradient(135deg,#7c3aed,#a855f7);color:#fff;cursor:pointer;width:100%;margin-top:6px}
.box{background:#fff;border-radius:12px;padding:14px;margin:18px 0 8px}.r{margin-top:10px;font-weight:700}.r.ok{color:#16a34a;background:none}.r.ne{color:#dc2626;background:none}
</style></head><body><div class="w">
<h1>Provera servera</h1><p class="s">Admin panel i kontakt forma · <?= htmlspecialchars($_SERVER['HTTP_HOST'] ?? '') ?></p>
<?php foreach ($r as [$ok, $n, $o]): ?>
<div class="i"><div class="b <?= $ok ? 'ok' : 'ne' ?>"><?= $ok ? '✓' : '✗' ?></div><div><b><?= htmlspecialchars($n) ?></b><span><?= htmlspecialchars($o) ?></span></div></div>
<?php endforeach; ?>

<div class="box"><b>Test slanja forme (POST)</b><br><span style="color:#6b6580;font-size:14px">Proverava da li server (npr. zaštitni zid) blokira slanje formi.</span>
<form method="post"><input type="hidden" name="akcija" value="post"><button>Pošalji probnu formu</button></form>
<?php if ($postTest): ?><div class="r ok">✓ POST radi – server prima forme.</div><?php endif; ?></div>

<div class="box"><b>Test mejla</b><br><span style="color:#6b6580;font-size:14px">Šalje probni mejl na <?= htmlspecialchars(ADMIN_EMAIL) ?>.</span>
<form method="post"><input type="hidden" name="akcija" value="mejl"><button>Pošalji probni mejl</button></form>
<?php if ($mejlRez): ?><div class="r <?= $mejlRez[0] ? 'ok' : 'ne' ?>"><?= $mejlRez[0] ? '✓ Server je prihvatio mejl. Proverite inbox i Spam za 1–2 minuta.' : '✗ ' . htmlspecialchars($mejlRez[1]) ?></div><?php endif; ?></div>
</div></body></html>
