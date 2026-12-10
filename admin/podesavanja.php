<?php
// ===== PODEŠAVANJA – menjate samo ovaj fajl =====
if (basename($_SERVER['SCRIPT_FILENAME'] ?? '') === 'podesavanja.php') { http_response_code(404); exit; }

// Gde stižu poruke sa sajta i linkovi za zaboravljenu lozinku
const ADMIN_EMAIL = 'rapic.021@gmail.com';

// Adresa pošiljaoca – mora biti sa vašeg domena
const POSILJALAC = 'noreply@rapicdev.rs';

// --- SMTP (preporučeno) ---
// Ako ostavite SMTP_LOZINKA prazno, koristi se PHP mail().
// Za pouzdanu isporuku: u SuperHosting panelu napravite sanduče noreply@rapicdev.rs
// i ovde upišite njegovu lozinku. Server je obično mail.rapicdev.rs, port 465 (ssl).
const SMTP_SERVER     = 'mail.rapicdev.rs';
const SMTP_PORT       = 465;          // 465 = ssl, 587 = tls
const SMTP_SIFROVANJE = 'ssl';        // 'ssl', 'tls' ili '' (bez)
const SMTP_KORISNIK   = 'noreply@rapicdev.rs';
const SMTP_LOZINKA    = '';
