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
if (getenv('VERCEL') || getenv('IUWAU_VERCEL')) {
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
if (substr($chemin, -1) === '/') $chemin .= 'index.php';

// Zones jamais accessibles depuis le web
if (preg_match('#(^|/)(\.|includes/|storage/|api/)#', $chemin)
    || preg_match('#(^|/)config(\.[a-z]+)?\.php$#i', $chemin)
    || preg_match('#\.(sql|md|asi|log|ini|bak|inc|json|pem|env)$#i', $chemin)) {
    refuser(404);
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
$types = ['css' => 'text/css', 'woff2' => 'font/woff2', 'svg' => 'image/svg+xml', 'png' => 'image/png',
          'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'webp' => 'image/webp', 'ico' => 'image/x-icon',
          'txt' => 'text/plain; charset=utf-8', 'ttf' => 'font/ttf', 'woff' => 'font/woff'];
if (!isset($types[$ext])) refuser(404);
header('Content-Type: ' . $types[$ext]);
header('Cache-Control: public, max-age=86400');
header('Content-Length: ' . filesize($reel));
readfile($reel);
