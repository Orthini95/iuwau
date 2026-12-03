<?php
/** admin/signalements.php — Messages privés signalés par des étudiants (seul contenu de la messagerie que l'administration voit). */
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/messagerie.php';
$u = require_role('admin');
$pdo = db();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $id = (int)post('id'); $action = post('action');
    msg_sur(function () use ($pdo, $id, $action, $u) {
        $st = $pdo->prepare('SELECT * FROM messages_signales WHERE id = ?'); $st->execute([$id]);
        if (!($s = $st->fetch())) return;
        if ($action === 'avertir') {
            notifier((int)$s['auteur_id'], 'Avertissement', 'Un de tes messages a été signalé. Respecte les autres étudiants, sinon la messagerie pourra t\'être retirée.', 'etudiant/messages.php', 'alerte');
            journaliser('message_avertissement', '#' . $s['message_id'], (int)$u['id']);
        } elseif ($action === 'bloquer') {
            $pdo->prepare("UPDATE users SET statut = 'suspendu' WHERE id = ? AND role = 'etudiant'")->execute([$s['auteur_id']]);
            journaliser('message_suspension', 'user #' . $s['auteur_id'], (int)$u['id']);
        }
        $pdo->prepare('UPDATE messages_signales SET traite = 1 WHERE id = ?')->execute([$id]);
    });
    flash('ok', 'Signalement traité.');
    redirect('admin/signalements.php');
}

$liste = msg_sur(function () use ($pdo) {
    return $pdo->query("SELECT s.*, a.prenom AS ap, a.nom AS an, r.prenom AS rp, r.nom AS rn, m.image FROM messages_signales s
        JOIN users a ON a.id = s.auteur_id JOIN users r ON r.id = s.signale_par LEFT JOIN messages_prives m ON m.id = s.message_id
        ORDER BY s.traite, s.cree_le DESC LIMIT 100")->fetchAll();
});
$titre_page = 'Messages signalés';
require __DIR__ . '/../includes/header.php';
?>
<div class="card"><h2><?= icon('alert') ?> Messages signalés</h2>
  <p class="aide">Les conversations privées ne sont jamais lues par l'administration. Seuls les messages signalés par un participant apparaissent ici.</p>
  <?php if (!$liste): ?><p class="vide">Aucun signalement.</p><?php endif; ?>
  <?php foreach ($liste as $s): ?>
  <div class="msg-signale<?= $s['traite'] ? ' traite' : '' ?>">
    <p><b><?= e($s['ap'] . ' ' . $s['an']) ?></b> <small>(signalé par <?= e($s['rp'] . ' ' . $s['rn']) ?> — <?= e(date_fr(substr($s['cree_le'], 0, 10))) ?>)</small></p>
    <blockquote><?= nl2br(e((string)$s['texte_copie'])) ?></blockquote>
    <?php if ($s['image']): ?><p><a href="<?= e(url('fichier_message.php?id=' . (int)$s['message_id'])) ?>" data-dur>Voir la photo</a></p><?php endif; ?>
    <?php if (!$s['traite']): ?>
    <form method="post" class="msg-btns"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int)$s['id'] ?>">
      <button class="btn btn-sm btn-light" name="action" value="classer">Classer sans suite</button>
      <button class="btn btn-sm" name="action" value="avertir">Avertir l'auteur</button>
      <button class="btn btn-sm btn-danger" name="action" value="bloquer" data-confirm="Suspendre le compte de cet étudiant ?">Suspendre le compte</button></form>
    <?php else: ?><span class="badge badge-ok">Traité</span><?php endif; ?></div>
  <?php endforeach; ?>
</div>
<?php require __DIR__ . '/../includes/footer.php'; ?>
