<?php
/** admin/etat.php — État du site (santé, volumes, erreurs récentes) et sauvegarde de la base en un clic. */
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/uploads.php';
$u = require_role('admin');
$pdo = db();

/** Tables jamais sauvegardées : secrets ou données temporaires (sessions, jetons, clé privée des notifications). */
const SAUVEGARDE_EXCLUES = ['sessions', 'connexions_memorisees', 'reinit_mdp', 'push_cle', 'push_abonnements', 'tentatives_connexion', 'presence'];

if ($_SERVER['REQUEST_METHOD'] === 'POST' && post('action') === 'sauvegarde') {
    $avec_fichiers = post('fichiers') === '1';
    journaliser('sauvegarde_base', $avec_fichiers ? 'avec fichiers' : 'sans fichiers', (int)$u['id']);
    @set_time_limit(120);
    header('Content-Type: application/sql; charset=utf-8');
    header('Content-Disposition: attachment; filename="iuwau_sauvegarde_' . date('Y-m-d_H-i') . '.sql"');
    header('Cache-Control: no-store');
    echo "-- Sauvegarde IUWAU du " . date('d/m/Y H:i') . "\n-- À restaurer dans une base VIDE (phpMyAdmin > Importer ou TiDB Cloud > Import).\nSET NAMES utf8mb4;\nSET FOREIGN_KEY_CHECKS=0;\n\n";
    $tables = $pdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN);
    foreach ($tables as $t) {
        if (in_array($t, SAUVEGARDE_EXCLUES, true)) continue;
        if ($t === 'fichiers' && !$avec_fichiers) continue;
        $cr = $pdo->query('SHOW CREATE TABLE `' . str_replace('`', '', $t) . '`')->fetch(PDO::FETCH_NUM);
        echo "DROP TABLE IF EXISTS `$t`;\n" . $cr[1] . ";\n\n";
        $st = $pdo->query('SELECT * FROM `' . str_replace('`', '', $t) . '`', PDO::FETCH_NUM);
        $lot = []; $n = 0;
        while ($r = $st->fetch(PDO::FETCH_NUM)) {
            $vals = array_map(fn($v) => $v === null ? 'NULL' : $pdo->quote((string)$v), $r);
            $lot[] = '(' . implode(',', $vals) . ')';
            if (count($lot) >= 100) { echo "INSERT INTO `$t` VALUES " . implode(",\n", $lot) . ";\n"; $lot = []; }
            if (++$n % 2000 === 0) { @flush(); }
        }
        if ($lot) echo "INSERT INTO `$t` VALUES " . implode(",\n", $lot) . ";\n";
        echo "\n";
    }
    echo "SET FOREIGN_KEY_CHECKS=1;\n-- Fin de la sauvegarde\n";
    exit;
}

// ---- État ----
$ver = (string)$pdo->query('SELECT VERSION()')->fetchColumn();
$taille = null; $nb_tables = 0; $lignes = [];
try {
    $r = $pdo->query('SELECT COUNT(*) n, COALESCE(SUM(data_length + index_length),0) o FROM information_schema.tables WHERE table_schema = DATABASE()')->fetch();
    $nb_tables = (int)$r['n']; $taille = (int)$r['o'];
} catch (Throwable $e) {}
foreach (['users' => 'Comptes', 'etudiants' => 'Étudiants', 'enseignants' => 'Professeurs', 'messages_prives' => 'Messages', 'fil_posts' => 'Publications', 'paiements' => 'Paiements', 'push_abonnements' => 'Appareils notifiés'] as $t => $lib) {
    try { $lignes[$lib] = (int)$pdo->query("SELECT COUNT(*) FROM `$t`")->fetchColumn(); } catch (Throwable $e) { $lignes[$lib] = null; }
}
$err = [];
try {
    $err = $pdo->query("SELECT action, COUNT(*) n, MAX(cree_le) dernier FROM journal WHERE cree_le > DATE_SUB(NOW(), INTERVAL 24 HOUR) AND (action LIKE 'erreur%' OR action LIKE 'session_perdue%' OR action LIKE 'session_ua%' OR action = 'acces_refuse' OR action LIKE 'csrf%') GROUP BY action ORDER BY n DESC")->fetchAll();
} catch (Throwable $e) {}
$verifs = [
    'Base de données' => true,
    'Fichiers des utilisateurs' => fichiers_en_base() ? 'Dans la base (Vercel)' : 'Sur le disque',
    'HTTPS' => !empty($_SERVER['HTTPS']) ? true : false,
    'Envoi d\'emails (Brevo)' => (string)getenv('IUWAU_MAIL_KEY') !== '' ? true : 'Non configuré (codes par l\'admin)',
    'Notifications téléphone' => function_exists('openssl_pkey_derive') && function_exists('curl_multi_init'),
    'Version PHP' => PHP_VERSION,
    'Mode debug désactivé' => !getenv('DB_DEBUG'),
];
$titre_page = 'État du site';
require __DIR__ . '/../includes/header.php';
?>
<div class="card">
  <h2><?= icon('shield-check') ?> État du site</h2>
  <div class="table-wrap"><table class="stack"><tbody>
  <?php foreach ($verifs as $k => $v): ?><tr><td data-label="Contrôle"><?= e($k) ?></td><td data-label="Résultat"><?= $v === true ? '<span class="badge badge-ok">OK</span>' : ($v === false ? '<span class="badge badge-ko">À vérifier</span>' : e((string)$v)) ?></td></tr><?php endforeach; ?>
  <tr><td data-label="Contrôle">Base</td><td data-label="Résultat"><?= e($ver) ?> · <?= $nb_tables ?> tables<?= $taille !== null ? ' · ' . e(number_format($taille / 1048576, 1, ',', ' ')) . ' Mo' : '' ?></td></tr>
  </tbody></table></div>
  <p class="aide">Le plan gratuit de TiDB Cloud offre quelques Go : surveille la taille de la base si les étudiants envoient beaucoup de photos.</p>
</div>
<div class="card">
  <h2><?= icon('users') ?> Volumes</h2>
  <div class="grid"><?php foreach ($lignes as $lib => $n): ?><div class="stat"><div><div class="n"><?= $n === null ? '—' : (int)$n ?></div><div class="l"><?= e($lib) ?></div></div></div><?php endforeach; ?></div>
</div>
<div class="card">
  <h2><?= icon('alert') ?> Incidents des dernières 24 h</h2>
  <?php if (!$err): ?><p class="vide">Aucun incident enregistré. 👍</p><?php else: ?>
  <div class="table-wrap"><table class="stack"><thead><tr><th>Type</th><th>Nombre</th><th>Dernier</th></tr></thead><tbody>
  <?php foreach ($err as $x): ?><tr><td data-label="Type"><?= e($x['action']) ?></td><td data-label="Nombre"><?= (int)$x['n'] ?></td><td data-label="Dernier"><?= e(date('d/m H:i', strtotime($x['dernier']))) ?></td></tr><?php endforeach; ?></tbody></table></div><?php endif; ?>
  <p class="aide">Détail complet : <a href="<?= e(url('admin/journal.php')) ?>">Journal</a>.</p>
</div>
<div class="card">
  <h2><?= icon('download') ?> Sauvegarde de la base</h2>
  <p class="aide">Télécharge toutes les données (comptes, notes, paiements, messages…) dans un fichier .sql à garder en lieu sûr (clé USB, Drive). Les sessions, jetons et clés secrètes ne sont pas inclus. Fais-le au moins chaque semaine.</p>
  <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="sauvegarde">
    <label class="check"><input type="checkbox" name="fichiers" value="1"> Inclure aussi les photos et pièces (fichier plus lourd, peut dépasser le temps maximum sur Vercel)</label>
    <p><button class="btn" type="submit" data-dur><?= icon('download') ?> Télécharger la sauvegarde</button></p>
  </form>
</div>
<?php require __DIR__ . '/../includes/footer.php'; ?>
