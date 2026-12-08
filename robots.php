<?php
/** robots.php — /robots.txt : consignes pour Google + adresse du plan du site. */
header('Content-Type: text/plain; charset=utf-8');
header('Cache-Control: public, max-age=3600');
$h = $_SERVER['HTTP_HOST'] ?? 'localhost';
$sch = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
echo <<<'TXT'
User-agent: *
Disallow: /admin/
Disallow: /secretaire/
Disallow: /enseignant/
Disallow: /etudiant/
Disallow: /pdf/
Disallow: /storage/
Disallow: /includes/
Disallow: /login.php
Disallow: /inscription.php
Disallow: /api/
Disallow: /parametres.php
Disallow: /profil.php
Allow: /site/


TXT;
echo 'Sitemap: ' . $sch . '://' . $h . '/sitemap.xml' . "\n";
