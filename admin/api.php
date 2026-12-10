<?php
// API za admin panel.
require __DIR__ . '/skladiste.php';
json_start();
header('X-Robots-Tag: noindex, nofollow');

const DUGO  = 2592000; // „Ostani prijavljen“: 30 dana (produžava se pri svakom korišćenju)
const KRATKO = 43200;  // bez toga: do zatvaranja pregledača, najviše 12 sati

// ---------- sesija ----------
$putSesija = PODACI . '/sesije';
if (!is_dir($putSesija)) { mkdir($putSesija, 0755, true); }
$HTTPS = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https') || (($_SERVER['SERVER_PORT'] ?? '') == 443);
$PUTANJA = rtrim(dirname($_SERVER['SCRIPT_NAME']), '/') . '/';
ini_set('session.gc_maxlifetime', (string)DUGO);
ini_set('session.use_strict_mode', '1');
if (is_dir($putSesija) && is_writable($putSesija)) session_save_path($putSesija);
session_name('rd_admin');
session_set_cookie_params(['lifetime' => 0, 'path' => $PUTANJA, 'secure' => $HTTPS, 'httponly' => true, 'samesite' => 'Lax']);
if (!session_start()) json_izlaz(['ok' => false, 'greska' => 'Sesija ne radi na serveru (folder podaci/sesije).'], 500);

function postavi_kolacic($trajanje) {
    global $HTTPS, $PUTANJA;
    setcookie(session_name(), session_id(), ['expires' => $trajanje ? time() + $trajanje : 0, 'path' => $PUTANJA,
        'secure' => $HTTPS, 'httponly' => true, 'samesite' => 'Lax']);
}
function csrf() {
    if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(16));
    return $_SESSION['csrf'];
}
function ulaz() {
    if (!empty($_POST)) return $_POST;
    $d = json_decode(file_get_contents('php://input'), true);
    return is_array($d) ? $d : [];
}
function uloguj(array $admin, $ostani) {
    session_regenerate_id(true);
    $_SESSION = ['admin' => true, 'ver' => $admin['ver'] ?? 1, 'ostani' => (bool)$ostani,
                 'istice' => time() + ($ostani ? DUGO : KRATKO)];
    postavi_kolacic($ostani ? DUGO : 0);
    return csrf();
}
function novi_kod() { // npr. K7QM-2XRP-9WDF-HT4N
    $a = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789'; $k = '';
    for ($i = 0; $i < 16; $i++) { $k .= $a[random_int(0, 31)]; if ($i % 4 === 3 && $i < 15) $k .= '-'; }
    return $k;
}
function normalizuj_kod($k) { return strtoupper(preg_replace('/[^A-Za-z0-9]/', '', (string)$k)); }
function maskiraj($e) { [$u, $d] = explode('@', $e) + ['', '']; return substr($u, 0, 2) . str_repeat('•', max(1, strlen($u) - 2)) . '@' . $d; }

// ograničenje pokušaja: 5 pogrešnih u 15 minuta po IP adresi
function provera_pokusaja($zabelezi = false) {
    $ip = hash('sha256', $_SERVER['REMOTE_ADDR'] ?? '');
    $sada = time(); $blokiran = false;
    izmeni_json('pokusaji', function ($p) use ($ip, $sada, $zabelezi, &$blokiran) {
        foreach ($p as $k => $v) { $p[$k] = array_values(array_filter($v, fn($t) => $t > $sada - 900)); if (!$p[$k]) unset($p[$k]); }
        if ($zabelezi) $p[$ip][] = $sada;
        $blokiran = count($p[$ip] ?? []) >= 5;
        return $p;
    });
    return $blokiran;
}
function pogresno($poruka) { provera_pokusaja(true); usleep(400000); json_izlaz(['ok' => false, 'greska' => $poruka], 401); }
function nova_lozinka_ok($l) { if (duzina($l) < 10) json_izlaz(['ok' => false, 'greska' => 'Lozinka mora imati bar 10 znakova.'], 422); }
function upisi_admin(callable $f) {
    if (!izmeni_json('admin', $f)) json_izlaz(['ok' => false, 'greska' => 'Ne mogu da upišem u folder /podaci. Proverite dozvole (755) i otvorite admin/provera.php.'], 500);
}

$akcija = $_GET['a'] ?? '';
$metod = $_SERVER['REQUEST_METHOD'];
$admin = procitaj_json('admin', []);
$postavljeno = !empty($admin['hash']);

// važi li trenutna prijava?
$prijavljen = !empty($_SESSION['admin']) && ($_SESSION['ver'] ?? 0) === ($admin['ver'] ?? 1) && ($_SESSION['istice'] ?? 0) > time();
if (!$prijavljen && !empty($_SESSION['admin'])) { $_SESSION = []; }
if ($prijavljen && !empty($_SESSION['ostani'])) { $_SESSION['istice'] = time() + DUGO; postavi_kolacic(DUGO); } // produži

$JAVNE = ['stanje', 'postavi', 'prijava', 'zaboravljena', 'reset', 'oporavak'];
if ($metod === 'POST' && !in_array($akcija, $JAVNE, true) && !hash_equals(csrf(), $_SERVER['HTTP_X_CSRF'] ?? '')) {
    json_izlaz(['ok' => false, 'greska' => 'Sesija je istekla. Osvežite stranicu.'], 403);
}
if ($metod !== 'POST' && !in_array($akcija, ['stanje', 'poruke'], true)) json_izlaz(['ok' => false, 'greska' => 'Nedozvoljen zahtev.'], 405);

$d = ulaz();

switch ($akcija) {

case 'stanje':
    json_izlaz(['ok' => true, 'postavljeno' => $postavljeno, 'prijavljen' => $prijavljen, 'csrf' => $prijavljen ? csrf() : null,
        'email' => maskiraj(ADMIN_EMAIL), 'imaKod' => !empty($admin['kod'])]);

case 'postavi': // prvo pokretanje
    if ($postavljeno) json_izlaz(['ok' => false, 'greska' => 'Lozinka je već postavljena.'], 403);
    $l = (string)($d['lozinka'] ?? ''); nova_lozinka_ok($l);
    $kod = novi_kod();
    upisi_admin(function ($a) use ($l, $kod) {
        if (!empty($a['hash'])) return null;
        return ['hash' => password_hash($l, PASSWORD_DEFAULT), 'kod' => password_hash(normalizuj_kod($kod), PASSWORD_DEFAULT), 'ver' => 1];
    });
    $admin = procitaj_json('admin', []);
    if (empty($admin['hash'])) json_izlaz(['ok' => false, 'greska' => 'Lozinka nije sačuvana. Otvorite admin/provera.php.'], 500);
    json_izlaz(['ok' => true, 'csrf' => uloguj($admin, !empty($d['ostani'])), 'kod' => $kod]);

case 'prijava':
    if (provera_pokusaja()) json_izlaz(['ok' => false, 'greska' => 'Previše pokušaja. Probajte ponovo za 15 minuta.'], 429);
    if (!$postavljeno || !password_verify((string)($d['lozinka'] ?? ''), $admin['hash'])) pogresno('Pogrešna lozinka.');
    json_izlaz(['ok' => true, 'csrf' => uloguj($admin, !empty($d['ostani']))]);

case 'zaboravljena': // šalje link za novu lozinku na ADMIN_EMAIL
    if (!$postavljeno) json_izlaz(['ok' => false, 'greska' => 'Lozinka još nije postavljena.'], 400);
    if (($admin['reset_poslat'] ?? 0) > time() - 120) json_izlaz(['ok' => false, 'greska' => 'Link je već poslat. Sačekajte 2 minuta pre novog.'], 429);
    $token = bin2hex(random_bytes(32));
    upisi_admin(function ($a) use ($token) { $a['reset'] = hash('sha256', $token); $a['reset_do'] = time() + 1800; $a['reset_poslat'] = time(); return $a; });
    $link = ($HTTPS ? 'https' : 'http') . '://' . $_SERVER['HTTP_HOST'] . $PUTANJA . '?reset=' . $token;
    [$ok, $razlog] = posalji_mejl(ADMIN_EMAIL, 'Nova lozinka za admin panel',
        "Neko (verovatno vi) je zatražio novu lozinku za admin panel.\n\nOtvorite ovaj link u roku od 30 minuta:\n$link\n\nAko niste vi tražili, samo ignorišite ovaj mejl – lozinka ostaje ista.\n");
    if (!$ok) {
        upisi_admin(function ($a) { unset($a['reset'], $a['reset_do'], $a['reset_poslat']); return $a; });
        json_izlaz(['ok' => false, 'greska' => 'Mejl nije poslat. Upotrebite kod za oporavak.', 'detalji' => $razlog], 500);
    }
    json_izlaz(['ok' => true, 'email' => maskiraj(ADMIN_EMAIL)]);

case 'reset': // nova lozinka preko linka iz mejla
    if (provera_pokusaja()) json_izlaz(['ok' => false, 'greska' => 'Previše pokušaja. Probajte ponovo za 15 minuta.'], 429);
    $t = (string)($d['token'] ?? '');
    if (empty($admin['reset']) || ($admin['reset_do'] ?? 0) < time() || !hash_equals($admin['reset'], hash('sha256', $t))) pogresno('Link je istekao ili je već iskorišćen. Zatražite novi.');
    $l = (string)($d['nova'] ?? ''); nova_lozinka_ok($l);
    upisi_admin(function ($a) use ($l) { $a['hash'] = password_hash($l, PASSWORD_DEFAULT); $a['ver'] = ($a['ver'] ?? 1) + 1; unset($a['reset'], $a['reset_do']); return $a; });
    json_izlaz(['ok' => true, 'csrf' => uloguj(procitaj_json('admin', []), !empty($d['ostani']))]);

case 'oporavak': // nova lozinka preko koda za oporavak
    if (provera_pokusaja()) json_izlaz(['ok' => false, 'greska' => 'Previše pokušaja. Probajte ponovo za 15 minuta.'], 429);
    if (empty($admin['kod']) || !password_verify(normalizuj_kod($d['kod'] ?? ''), $admin['kod'])) pogresno('Kod za oporavak nije tačan.');
    $l = (string)($d['nova'] ?? ''); nova_lozinka_ok($l);
    $kod = novi_kod(); // stari kod se troši
    upisi_admin(function ($a) use ($l, $kod) { $a['hash'] = password_hash($l, PASSWORD_DEFAULT); $a['kod'] = password_hash(normalizuj_kod($kod), PASSWORD_DEFAULT); $a['ver'] = ($a['ver'] ?? 1) + 1; return $a; });
    json_izlaz(['ok' => true, 'csrf' => uloguj(procitaj_json('admin', []), !empty($d['ostani'])), 'kod' => $kod]);
}

if (!$prijavljen) json_izlaz(['ok' => false, 'greska' => 'Niste prijavljeni.'], 401);

switch ($akcija) {

case 'odjava':
    $_SESSION = [];
    setcookie(session_name(), '', ['expires' => time() - 3600, 'path' => $PUTANJA]);
    session_destroy();
    json_izlaz(['ok' => true]);

case 'poruke':
    json_izlaz(['ok' => true, 'poruke' => procitaj_json('poruke', [])]);

case 'procitano':
    $id = (string)($d['id'] ?? ''); $v = !empty($d['vrednost']) && $d['vrednost'] !== '0';
    izmeni_json('poruke', function ($sve) use ($id, $v) { foreach ($sve as &$p) if (($p['id'] ?? '') === $id) $p['procitano'] = $v; return $sve; });
    json_izlaz(['ok' => true]);

case 'sve_procitano':
    izmeni_json('poruke', function ($sve) { foreach ($sve as &$p) $p['procitano'] = true; return $sve; });
    json_izlaz(['ok' => true]);

case 'obrisi':
    $id = (string)($d['id'] ?? '');
    izmeni_json('poruke', fn($sve) => array_values(array_filter($sve, fn($p) => ($p['id'] ?? '') !== $id)));
    json_izlaz(['ok' => true]);

case 'lozinka':
    if (!password_verify((string)($d['stara'] ?? ''), $admin['hash'])) json_izlaz(['ok' => false, 'greska' => 'Trenutna lozinka nije tačna.'], 422);
    $n = (string)($d['nova'] ?? ''); nova_lozinka_ok($n);
    upisi_admin(function ($a) use ($n) { $a['hash'] = password_hash($n, PASSWORD_DEFAULT); $a['ver'] = ($a['ver'] ?? 1) + 1; return $a; });
    // ostani prijavljen na ovom uređaju, ostali uređaji se odjavljuju
    json_izlaz(['ok' => true, 'csrf' => uloguj(procitaj_json('admin', []), !empty($_SESSION['ostani']))]);

case 'novi_kod':
    $kod = novi_kod();
    upisi_admin(function ($a) use ($kod) { $a['kod'] = password_hash(normalizuj_kod($kod), PASSWORD_DEFAULT); return $a; });
    json_izlaz(['ok' => true, 'kod' => $kod]);
}

json_izlaz(['ok' => false, 'greska' => 'Nepoznata akcija.'], 400);
