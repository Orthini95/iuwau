<?php
/** delegation.php — Rapports des délégués : lecture et traitement (administration, responsables de filière). */

function page_rapports(array $u, string $retour): void
{
    $pdo = db();
    $ids = null;
    if ($u['role'] === 'enseignant' || $u['role'] === 'etudiant') $ids = array_map('intval', array_column(filieres_du_responsable((int)$u['id']), 'id'));
    $filtre = $ids === null ? '' : ($ids ? ' AND d.filiere_id IN (' . implode(',', $ids) . ')' : ' AND 1=0');

    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        try {
            $rid = (int)post('id'); $rep = mb_substr(trim(post('reponse')), 0, 500);
            if ($rep === '') throw new RuntimeException('Écris une réponse courte pour le délégué.');
            $st = $pdo->prepare("SELECT r.id, r.sujet, e.user_id FROM rapports_delegue r JOIN delegues d ON d.id = r.delegue_id JOIN etudiants e ON e.id = d.etudiant_id WHERE r.id = ? AND r.statut = 'nouveau'$filtre");
            $st->execute([$rid]);
            $r = $st->fetch();
            if (!$r) throw new RuntimeException('Rapport introuvable ou déjà traité.');
            $pdo->prepare("UPDATE rapports_delegue SET statut = 'traite', reponse = ?, traite_par = ? WHERE id = ?")->execute([$rep, $u['id'], $rid]);
            notifier((int)$r['user_id'], 'Réponse à ton rapport', '« ' . $r['sujet'] . ' » : ' . $rep, 'etudiant/delegation.php', 'succes');
            journaliser('rapport_traite', '#' . $rid);
            flash('ok', 'Réponse envoyée au délégué.');
        } catch (RuntimeException $ex) {
            flash('err', $ex->getMessage());
        }
        redirect($retour);
    }
    $liste = $pdo->query("SELECT r.*, f.code, d.niveau, us.prenom, us.nom, us.photo FROM rapports_delegue r JOIN delegues d ON d.id = r.delegue_id JOIN filieres f ON f.id = d.filiere_id JOIN etudiants e ON e.id = d.etudiant_id JOIN users us ON us.id = e.user_id WHERE 1=1$filtre ORDER BY r.statut = 'nouveau' DESC, r.cree_le DESC LIMIT 60")->fetchAll();
    ?>
<?php if (!$liste): ?><div class="card"><p class="vide">Aucun rapport de délégué pour le moment.</p></div><?php endif; ?>
<?php foreach ($liste as $r): ?>
  <div class="card dossier">
    <div style="display:flex;gap:12px;align-items:center;flex-wrap:wrap"><?= avatar($r, 'avatar-sm') ?>
      <div><b><?= e($r['sujet']) ?></b><br><small>Délégué <?= e($r['code'] . ' ' . $r['niveau']) ?> · <?= e($r['prenom'] . ' ' . mb_strtoupper($r['nom'])) ?> · <?= e(date('d/m/Y H:i', strtotime($r['cree_le']))) ?></small></div>
      <span class="badge <?= $r['statut'] === 'nouveau' ? 'badge-warn' : 'badge-ok' ?>"><?= $r['statut'] === 'nouveau' ? 'Nouveau' : 'Traité' ?></span></div>
    <p><?= nl2br(e($r['message'])) ?></p>
    <?php if ($r['statut'] === 'nouveau'): ?>
      <form method="post" class="decision"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int)$r['id'] ?>">
        <input type="text" name="reponse" maxlength="500" placeholder="Ta réponse au délégué" required aria-label="Réponse"><button class="btn btn-sm" type="submit"><?= icon('check') ?> Répondre et clore</button></form>
    <?php else: ?><p class="aide">Réponse : <?= e($r['reponse']) ?></p><?php endif; ?>
  </div>
<?php endforeach;
}
