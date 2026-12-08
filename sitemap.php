<?php
/** sitemap.php — Plan du site (sitemap.xml) pour Google : pages publiques + écrits publiés. Adresse : /sitemap.xml */
require_once __DIR__ . '/includes/auth.php';
$h = $_SERVER['HTTP_HOST'] ?? 'localhost';
$sch = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
$base = $sch . '://' . $h;
$liens = [
    ['', '0.8', 'weekly'],
    ['site/accueil.php', '1.0', 'weekly'], ['site/formations.php', '0.9', 'weekly'], ['site/a_propos.php', '0.7', 'monthly'],
    ['site/faq.php', '0.6', 'monthly'], ['site/contact.php', '0.6', 'monthly'], ['site/exploits.php', '0.6', 'monthly'],
    ['site/verifier.php', '0.3', 'yearly'], ['site/confidentialite.php', '0.2', 'yearly'],
];
if (param_bool('galerie_publique')) $liens[] = ['site/galerie.php', '0.5', 'weekly'];
if (param_bool('ecrits_publics')) {
    $liens[] = ['site/ecrits.php', '0.6', 'weekly'];
    try { foreach (db()->query("SELECT id, cree_le FROM ecrits WHERE statut = 'publie' ORDER BY id DESC LIMIT 500") as $x) $liens[] = ['site/ecrits.php?id=' . (int)$x['id'], '0.5', 'monthly', substr((string)$x['cree_le'], 0, 10)]; } catch (Throwable $e) {}
}
header('Content-Type: application/xml; charset=utf-8');
header('Cache-Control: public, max-age=3600');
echo '<?xml version="1.0" encoding="UTF-8"?>' . "\n" . '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . "\n";
foreach ($liens as $l) {
    echo '  <url><loc>' . htmlspecialchars($base . url($l[0]), ENT_XML1) . '</loc>' . (!empty($l[3]) ? '<lastmod>' . $l[3] . '</lastmod>' : '') . '<changefreq>' . $l[2] . '</changefreq><priority>' . $l[1] . '</priority></url>' . "\n";
}
echo '</urlset>' . "\n";
