<?php
/** communiques.php — Communiqués / notifications (tous les rôles sauf admin). */
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/vues.php';
$u = require_role('etudiant', 'enseignant', 'secretaire');
$pdo = db();

$cibles = cibles_role($u['role']);
$in = implode(',', array_fill(0, count($cibles), '?'));
$st = $pdo->prepare("SELECT * FROM communiques WHERE cible IN ($in) ORDER BY cree_le DESC, id DESC LIMIT 100");
$st->execute($cibles);
$liste = $st->fetchAll();

// Les communiqués non lus sont mis en évidence, puis marqués comme lus
$st = $pdo->prepare('SELECT communique_id FROM communiques_lus WHERE user_id = ?');
$st->execute([$u['id']]);
$lus = array_map('intval', $st->fetchAll(PDO::FETCH_COLUMN));
$non_lus = array_values(array_diff(array_map(fn($c) => (int)$c['id'], $liste), $lus));
$ins = $pdo->prepare('INSERT INTO communiques_lus (user_id, communique_id) VALUES (?, ?)');
foreach ($non_lus as $cid) $ins->execute([$u['id'], $cid]);

$titre_page = 'Communiqués';
require __DIR__ . '/includes/header.php';
if ($non_lus): ?><p class="muted"><?= count($non_lus) ?> nouveau(x) communiqué(s).</p><?php endif;
afficher_communiques($liste, $non_lus);
require __DIR__ . '/includes/footer.php';
