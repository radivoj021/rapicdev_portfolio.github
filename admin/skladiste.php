<?php
// Zajedničke funkcije: čuvanje podataka u /podaci, slanje mejla, bezbedan JSON odgovor.
// Fajlovi u /podaci počinju zaštitnom PHP linijom (exit), pa se ne mogu pročitati ni ako .htaccess zakaže.

if (basename($_SERVER['SCRIPT_FILENAME'] ?? '') === 'skladiste.php') { http_response_code(404); exit; }

require_once __DIR__ . '/podesavanja.php';
date_default_timezone_set('Europe/Belgrade');

define('PODACI', dirname(__DIR__) . '/podaci');
define('ZASTITA', "<?php exit; " . "?" . ">\n");

// ---------- Bezbedan JSON: PHP upozorenja nikad ne kvare odgovor ----------
$GLOBALS['UPOZORENJA'] = [];
function json_start() {
    @ini_set('display_errors', '0');
    error_reporting(E_ALL);
    ob_start();
    set_error_handler(function ($br, $tekst, $fajl, $red) {
        $GLOBALS['UPOZORENJA'][] = basename($fajl) . ":$red – $tekst";
        return true;
    });
    register_shutdown_function(function () {
        $e = error_get_last();
        if ($e && in_array($e['type'], [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR, E_USER_ERROR], true)) {
            while (ob_get_level()) ob_end_clean();
            if (!headers_sent()) { http_response_code(500); header('Content-Type: application/json; charset=utf-8'); }
            echo json_encode(['ok' => false, 'greska' => 'PHP greška na serveru.',
                'detalji' => basename($e['file']) . ':' . $e['line'] . ' – ' . $e['message']], JSON_UNESCAPED_UNICODE);
        }
    });
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
}
function json_izlaz(array $podaci, $kod = 200) {
    while (ob_get_level()) ob_end_clean();
    http_response_code($kod);
    if (empty($podaci['ok']) && !empty($GLOBALS['UPOZORENJA']) && empty($podaci['detalji'])) {
        $podaci['detalji'] = implode(' | ', array_slice($GLOBALS['UPOZORENJA'], 0, 3));
    }
    echo json_encode($podaci, JSON_UNESCAPED_UNICODE);
    exit;
}
function duzina($s) { return function_exists('mb_strlen') ? mb_strlen($s) : strlen($s); }

// ---------- Podaci ----------
function podaci_putanja($ime) {
    if (!is_dir(PODACI)) { mkdir(PODACI, 0755, true); }
    return PODACI . '/' . $ime . '.php';
}

function procitaj_json($ime, $podrazumevano = []) {
    $f = podaci_putanja($ime);
    if (!is_file($f)) return $podrazumevano;
    $sadrzaj = file_get_contents($f);
    if (strpos($sadrzaj, ZASTITA) === 0) $sadrzaj = substr($sadrzaj, strlen(ZASTITA));
    $d = json_decode($sadrzaj, true);
    return is_array($d) ? $d : $podrazumevano;
}

// Bezbedno čitanje-izmena-upis sa zaključavanjem fajla.
// $izmena dobija trenutne podatke i vraća nove (ili null = bez promene).
function izmeni_json($ime, callable $izmena, $podrazumevano = []) {
    $f = podaci_putanja($ime);
    $h = fopen($f, 'c+');
    if (!$h) return false;
    flock($h, LOCK_EX);
    $sadrzaj = stream_get_contents($h);
    if (strpos($sadrzaj, ZASTITA) === 0) $sadrzaj = substr($sadrzaj, strlen(ZASTITA));
    $d = json_decode($sadrzaj, true);
    if (!is_array($d)) $d = $podrazumevano;
    $novo = $izmena($d);
    $ok = true;
    if ($novo !== null) {
        ftruncate($h, 0);
        rewind($h);
        $ok = fwrite($h, ZASTITA . json_encode($novo, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT)) !== false;
        fflush($h);
    }
    flock($h, LOCK_UN);
    fclose($h);
    return $ok;
}

function sacuvaj_poruku(array $p) {
    $p['id'] = bin2hex(random_bytes(8));
    $p['datum'] = date('c');
    $p['procitano'] = false;
    $ok = izmeni_json('poruke', function ($sve) use ($p) {
        array_unshift($sve, $p);
        return array_slice($sve, 0, 2000); // čuva najviše 2000 poslednjih poruka
    });
    return $ok ? $p['id'] : false;
}

// ---------- Mejl ----------
// Vraća [true, ''] ili [false, 'razlog'].
function posalji_mejl($za, $naslov, $telo, $odgovorNa = null) {
    if (SMTP_LOZINKA !== '') return smtp_posalji($za, $naslov, $telo, $odgovorNa);
    if (!function_exists('mail')) return [false, 'Funkcija mail() je isključena na serveru – podesite SMTP u admin/podesavanja.php.'];
    $n = '=?UTF-8?B?' . base64_encode($naslov) . '?=';
    $z = "From: Sajt <" . POSILJALAC . ">\r\n"
       . ($odgovorNa ? "Reply-To: $odgovorNa\r\n" : '')
       . "MIME-Version: 1.0\r\nContent-Type: text/plain; charset=UTF-8\r\nContent-Transfer-Encoding: 8bit\r\n";
    $ok = mail($za, $n, $telo, $z, '-f' . POSILJALAC);
    if (!$ok) $ok = mail($za, $n, $telo, $z); // neki serveri ne dozvoljavaju -f
    return $ok ? [true, ''] : [false, 'Server je odbio slanje preko mail(). Podesite SMTP u admin/podesavanja.php.'];
}

function smtp_posalji($za, $naslov, $telo, $odgovorNa = null) {
    $host = (SMTP_SIFROVANJE === 'ssl' ? 'ssl://' : '') . SMTP_SERVER;
    $ctx = stream_context_create(['ssl' => ['verify_peer' => true, 'verify_peer_name' => true, 'SNI_enabled' => true]]);
    $s = stream_socket_client("$host:" . SMTP_PORT, $errno, $errstr, 15, STREAM_CLIENT_CONNECT, $ctx);
    if (!$s) return [false, "SMTP: ne mogu da se povežem na " . SMTP_SERVER . ':' . SMTP_PORT . " ($errstr)"];
    stream_set_timeout($s, 15);
    $citaj = function () use ($s) { $r = ''; while (($l = fgets($s, 515)) !== false) { $r .= $l; if (isset($l[3]) && $l[3] === ' ') break; } return $r; };
    $kom = function ($c, $ocekivano) use ($s, $citaj) {
        if ($c !== null) fwrite($s, $c . "\r\n");
        $r = $citaj();
        if (strpos($r, (string)$ocekivano) !== 0) throw new Exception(trim($r) ?: 'nema odgovora');
        return $r;
    };
    try {
        $kom(null, 220);
        $domen = substr(strrchr(POSILJALAC, '@'), 1) ?: 'localhost';
        $kom("EHLO $domen", 250);
        if (SMTP_SIFROVANJE === 'tls') {
            $kom('STARTTLS', 220);
            if (!stream_socket_enable_crypto($s, true, STREAM_CRYPTO_METHOD_TLS_CLIENT)) throw new Exception('STARTTLS nije uspeo');
            $kom("EHLO $domen", 250);
        }
        $kom('AUTH LOGIN', 334);
        $kom(base64_encode(SMTP_KORISNIK), 334);
        $kom(base64_encode(SMTP_LOZINKA), 235);
        $kom('MAIL FROM:<' . POSILJALAC . '>', 250);
        $kom("RCPT TO:<$za>", 250);
        $kom('DATA', 354);
        $zag = "Date: " . date('r') . "\r\n"
             . "From: Sajt <" . POSILJALAC . ">\r\n"
             . "To: <$za>\r\n"
             . ($odgovorNa ? "Reply-To: $odgovorNa\r\n" : '')
             . "Subject: =?UTF-8?B?" . base64_encode($naslov) . "?=\r\n"
             . "Message-ID: <" . bin2hex(random_bytes(12)) . "@$domen>\r\n"
             . "MIME-Version: 1.0\r\nContent-Type: text/plain; charset=UTF-8\r\nContent-Transfer-Encoding: base64\r\n";
        $kom($zag . "\r\n" . chunk_split(base64_encode($telo)) . "\r\n.", 250);
        fwrite($s, "QUIT\r\n");
        fclose($s);
        return [true, ''];
    } catch (Exception $e) {
        fclose($s);
        $m = $e->getMessage();
        if (strpos($m, '535') === 0) $m = 'pogrešno korisničko ime ili lozinka sandučeta (' . $m . ')';
        return [false, 'SMTP: ' . $m];
    }
}
