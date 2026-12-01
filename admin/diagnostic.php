<?php
/** diagnostic.php — Mesure la vitesse du site (temps de la base, région, extensions). Réservé à l'administrateur. */
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/uploads.php';
$u = require_role('admin');

$t0 = microtime(true);
$pdo = db();
$ms = fn(float $a) => round((microtime(true) - $a) * 1000);

// 1) Temps d'un aller-retour vers la base (5 mesures)
$mesures = [];
for ($i = 0; $i < 5; $i++) { $t = microtime(true); $pdo->query('SELECT 1')->fetchColumn(); $mesures[] = $ms($t); }
sort($mesures);
$rtt = $mesures[2];

// 2) Temps d'une NOUVELLE connexion (poignée de main + chiffrement)
$tc = microtime(true);
$connexion = 'n/a';
try {
    $dsn = 'mysql:host=' . DB_HOST . ';port=' . DB_PORT . ';dbname=' . DB_NAME . ';charset=utf8mb4';
    $opt = [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION];
    if (DB_SSL) {
        $opt[PDO::MYSQL_ATTR_SSL_VERIFY_SERVER_CERT] = true;
        $opt[PDO::MYSQL_ATTR_SSL_CA] = DB_SSL_CA !== '' ? DB_SSL_CA : (is_file('/etc/ssl/certs/ca-certificates.crt') ? '/etc/ssl/certs/ca-certificates.crt' : '/etc/pki/tls/certs/ca-bundle.crt');
    }
    $p2 = new PDO($dsn, DB_USER, DB_PASS, $opt); $p2->query('SELECT 1');
    $connexion = $ms($tc) . ' ms';
} catch (Throwable $e) { $connexion = 'échec'; }

$t = microtime(true); $pdo->query('SELECT cle, valeur FROM parametres')->fetchAll(); $q_params = $ms($t);
$t = microtime(true); $pdo->query('SELECT COUNT(*) FROM users')->fetchColumn(); $q_users = $ms($t);

$region = getenv('VERCEL_REGION') ?: (getenv('AWS_REGION') ?: 'inconnue (hébergement classique ?)');
$verdict = $rtt <= 15 ? ['ok', 'Excellent : la base est tout près du site.']
         : ($rtt <= 60 ? ['warn', 'Correct, mais une page qui fait 8 requêtes ajoute déjà environ ' . (8 * $rtt) . ' ms.']
         : ['err', 'Lent : la base est trop loin du site. Chaque page fait une dizaine de requêtes, soit environ ' . (10 * $rtt) . ' ms perdues. Rapproche la région du site (Vercel) de celle de la base (TiDB), ou utilise un hébergeur avec la base sur le même serveur.']);

$lignes = [
    'Aller-retour vers la base (médiane de 5)' => $rtt . ' ms',
    'Nouvelle connexion à la base' => $connexion,
    'Requête « réglages »' => $q_params . ' ms',
    'Requête « utilisateurs »' => $q_users . ' ms',
    'Région du serveur du site' => $region,
    'Hôte de la base' => DB_HOST,
    'Extension GD (images)' => extension_loaded('gd') ? 'oui' : 'NON (les images sont gardées telles quelles)',
    'Sessions' => (defined('SESSIONS_DB') && SESSIONS_DB) ? 'dans la base' : 'dans des fichiers',
    'Photos et pièces' => fichiers_en_base() ? 'dans la base' : 'dans les dossiers du site',
    'Version de PHP' => PHP_VERSION,
];
$titre_page = 'Diagnostic de vitesse';
require __DIR__ . '/../includes/header.php';
?>
<div class="card">
  <h2><?= icon('sliders') ?> Diagnostic de vitesse</h2>
  <div class="alert alert-<?= $verdict[0] === 'ok' ? 'ok' : ($verdict[0] === 'warn' ? 'warn' : 'err') ?>"><?= e($verdict[1]) ?></div>
  <table class="table">
    <?php foreach ($lignes as $k => $val): ?><tr><th><?= e($k) ?></th><td><?= e((string)$val) ?></td></tr><?php endforeach; ?>
  </table>
  <p class="aide">Génération de cette page : <?= $ms($t0) ?> ms. Recharge la page 2 ou 3 fois : la première mesure peut être plus lente (démarrage du serveur).</p>
</div>
<?php require __DIR__ . '/../includes/footer.php'; ?>
