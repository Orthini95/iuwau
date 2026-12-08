<?php
/**
 * api/index.php — Point d'entrée unique pour Vercel.
 * Vercel envoie toutes les requêtes ici ; ce fichier choisit la page PHP à exécuter
 * (ou le fichier statique à envoyer) et protège les dossiers internes.
 */
$racine = realpath(__DIR__ . '/..');
$chemin = rawurldecode(parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/');
$chemin = '/' . ltrim(str_replace(['\\', "\0"], ['/', ''], $chemin), '/');

// Vercel est un proxy : HTTPS et adresse IP réelle viennent de ses en-têtes (posés par Vercel, non falsifiables).
if (getenv('VERCEL') || getenv('IUWAU_VERCEL') || isset($_SERVER['HTTP_X_VERCEL_ID'])) {
    if (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https') $_SERVER['HTTPS'] = 'on';
    $ip = trim(explode(',', $_SERVER['HTTP_X_REAL_IP'] ?? $_SERVER['HTTP_X_FORWARDED_FOR'] ?? '')[0] ?? '');
    if (filter_var($ip, FILTER_VALIDATE_IP)) $_SERVER['REMOTE_ADDR'] = $ip;
}

function refuser(int $code): never
{
    http_response_code($code);
    $_GET['c'] = $code;
    require dirname(__DIR__) . '/erreur.php';
    exit;
}

if ($chemin === '/') $chemin = '/index.php';
if ($chemin === '/sitemap.xml') $chemin = '/sitemap.php';   // plan du site pour Google (généré)
if ($chemin === '/robots.txt') $chemin = '/robots.php';
if (substr($chemin, -1) === '/') $chemin .= 'index.php';

// Zones jamais accessibles depuis le web
if (preg_match('#(^|/)(\.|includes/|storage/|api/)#', $chemin)
    || preg_match('#(^|/)config(\.[a-z]+)?\.php$#i', $chemin)
    || preg_match('#\.(sql|md|asi|log|ini|bak|inc|json|pem|env)$#i', $chemin)) {
    refuser(404);
}

// Images envoyées par les utilisateurs : sur Vercel elles sont rangées dans la base de données
if (preg_match('#^/(uploads/[a-z]+/[a-f0-9]{32}(?:_t)?\.(jpg|png|webp|gif))$#', $chemin, $m)) {
    require_once $racine . '/includes/db.php';
    require_once $racine . '/includes/uploads.php';
    if (fichiers_en_base()) {
        try { $octets = fichier_lire($m[1]); } catch (Throwable $e) { $octets = null; }
        if ($octets === null) refuser(404);
        header('Content-Type: ' . fichier_mime_ext($m[1]));
        header('Cache-Control: public, max-age=31536000, immutable');
        header('X-Content-Type-Options: nosniff');
        header('Content-Length: ' . strlen($octets));
        echo $octets;
        return;
    }
}

$reel = realpath($racine . $chemin);
if ($reel === false || strpos($reel, $racine . DIRECTORY_SEPARATOR) !== 0 || !is_file($reel)) refuser(404);

$ext = strtolower(pathinfo($reel, PATHINFO_EXTENSION));

if ($ext === 'php') {
    chdir(dirname($reel));
    $_SERVER['SCRIPT_NAME'] = $_SERVER['PHP_SELF'] = $chemin;
    $_SERVER['SCRIPT_FILENAME'] = $reel;
    $_SERVER['DOCUMENT_ROOT'] = $racine;
    require $reel;
    return;
}

// Fichiers statiques autorisés (CSS, polices, images, favicon…)
$types = ['css' => 'text/css; charset=utf-8', 'js' => 'application/javascript; charset=utf-8', 'woff2' => 'font/woff2', 'svg' => 'image/svg+xml', 'png' => 'image/png',
          'jpg' => 'image/jpeg', 'gif' => 'image/gif', 'jpeg' => 'image/jpeg', 'webp' => 'image/webp', 'ico' => 'image/x-icon',
          'txt' => 'text/plain; charset=utf-8', 'ttf' => 'font/ttf', 'woff' => 'font/woff'];
if (!isset($types[$ext])) refuser(404);
header('Content-Type: ' . $types[$ext]);
if ($chemin === '/sw.js') { header('Cache-Control: no-cache'); header('Service-Worker-Allowed: /'); header('Content-Length: ' . filesize($reel)); readfile($reel); return; }
// Fichiers versionnés (?v=…) et polices : le navigateur les garde longtemps (pas de retéléchargement à chaque page)
header('Cache-Control: public, max-age=' . ((isset($_GET['v']) && preg_match('/^[a-f0-9]{10}$/', (string)$_GET['v'])) || in_array($ext, ['woff2', 'woff', 'ttf'], true) ? '31536000, immutable' : '3600, must-revalidate'));
header('Content-Length: ' . filesize($reel));
readfile($reel);
