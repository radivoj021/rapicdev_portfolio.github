<?php
// Prijem upita sa kontakt forme: čuva poruku za admin panel i šalje je na email.
// Podešavanja (email, SMTP) su u admin/podesavanja.php
require __DIR__ . '/admin/skladiste.php';
json_start();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') json_izlaz(['ok' => false, 'poruka' => 'Nedozvoljen zahtev.'], 405);

// Zamka za botove: polje "website" je skriveno, ljudi ga ne popunjavaju
if (!empty($_POST['website'])) json_izlaz(['ok' => true]);

$ocisti = function ($v) { return trim(str_replace(["\r", "\n"], ' ', strip_tags($v ?? ''))); };
$ime     = $ocisti($_POST['ime'] ?? '');
$email   = trim($_POST['email'] ?? '');
$telefon = $ocisti($_POST['telefon'] ?? '');
$firma   = $ocisti($_POST['firma'] ?? '');
$poruka  = trim(strip_tags($_POST['poruka'] ?? ''));

if ($ime === '' || $poruka === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
    json_izlaz(['ok' => false, 'poruka' => 'Popunite obavezna polja.'], 422);
}
if (duzina($poruka) > 5000) json_izlaz(['ok' => false, 'poruka' => 'Poruka je predugačka.'], 422);

// 1) Sačuvaj za admin panel
$sacuvano = sacuvaj_poruku(['ime' => $ime, 'email' => $email, 'telefon' => $telefon, 'firma' => $firma, 'poruka' => $poruka]);

// 2) Pošalji email
$telo = "Ime: $ime\nEmail: $email\nTelefon: " . ($telefon ?: '-') . "\nFirma: " . ($firma ?: '-') . "\n\nPoruka:\n$poruka\n";
[$poslato, $razlog] = posalji_mejl(ADMIN_EMAIL, "Nova poruka sa portfolija: $ime", $telo, $email);
if (!$poslato) error_log("posalji.php: mejl nije poslat – $razlog");

// Poruka nije izgubljena ako je bar sačuvana ili poslata
if ($sacuvano || $poslato) json_izlaz(['ok' => true]);
json_izlaz(['ok' => false, 'poruka' => 'Slanje nije uspelo.', 'detalji' => $razlog], 500);
