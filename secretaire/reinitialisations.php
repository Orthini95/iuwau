<?php
/** secretaire/reinitialisations.php — Codes à 5 chiffres pour les étudiants/professeurs qui ont oublié leur mot de passe. */
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/reinit.php';
$u = require_role('secretaire');
$pdo = db();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verifier();
    $id = (int)post('id');
    if (post('action') === 'generer') {
        $r = reinit_sur(function () use ($pdo, $id) {
            $q = $pdo->prepare("SELECT r.id, r.user_id, u.prenom, u.nom, COALESCE(e.telephone, p.telephone) AS telephone FROM reinit_mdp r JOIN users u ON u.id = r.user_id LEFT JOIN etudiants e ON e.user_id = u.id LEFT JOIN enseignants p ON p.user_id = u.id WHERE r.id = ? AND r.statut IN ('attente','actif','expire')");
            $q->execute([$id]);
            return $q->fetch();
        });
        if ($r) {
            $code = reinit_activer((int)$r['user_id'], (int)$r['id'], (int)$u['id'], 'secretaire');
            journaliser('reinit_code_genere_secretaire', 'Code généré pour user #' . $r['user_id'], (int)$u['id']);
            notifier_admins('Code mot de passe généré par le secrétariat', $r['prenom'] . ' ' . $r['nom'], 'admin/reinitialisations.php', 'info');
            $_SESSION['reinit_code'] = ['nom' => $r['prenom'] . ' ' . $r['nom'], 'code' => $code, 'tel' => reinit_wa_numero($r['telephone'])];
        }
    }
    redirect('secretaire/reinitialisations.php');
}

$affiche = $_SESSION['reinit_code'] ?? null;
unset($_SESSION['reinit_code']);
$liste = reinit_sur(fn() => $pdo->query("SELECT r.*, u.prenom, u.nom, u.email, COALESCE(e.telephone, p.telephone) AS telephone, e.matricule, u.role,
    (r.expire_le > NOW()) AS valide FROM reinit_mdp r JOIN users u ON u.id = r.user_id LEFT JOIN etudiants e ON e.user_id = u.id LEFT JOIN enseignants p ON p.user_id = u.id ORDER BY (r.statut = 'attente') DESC, r.id DESC LIMIT 60")->fetchAll());
$titre_page = 'Codes mot de passe';
require __DIR__ . '/../includes/header.php';
?>
<?php if ($affiche): ?>
<div class="card code-reinit">
  <h2><?= icon('key') ?> Code pour <?= e($affiche['nom']) ?></h2>
  <p class="code-gros"><?= e($affiche['code']) ?></p>
  <p class="aide">Ce code n'est affiché qu'une seule fois. Valable <?= REINIT_MINUTES ?> minutes. Transmets-le à la personne :</p>
  <?php $msg = 'Bonjour, voici ton code IUWAU pour changer ton mot de passe : ' . $affiche['code'] . ' (valable ' . REINIT_MINUTES . ' minutes). Ne le partage avec personne.'; ?>
  <?php if ($affiche['tel']): ?><a class="btn" href="https://wa.me/<?= e($affiche['tel']) ?>?text=<?= e(rawurlencode($msg)) ?>" target="_blank" rel="noopener" data-dur>Envoyer par WhatsApp</a><?php endif; ?>
</div>
<?php endif; ?>
<div class="card"><h2><?= icon('key') ?> Mots de passe oubliés</h2>
  <p class="aide">Quand une personne demande un code, clique sur « Générer le code » puis transmets-le (WhatsApp, appel, en personne). Elle le saisit sur la page « Mot de passe oublié » avec son email.
  <?= reinit_mail_actif() ? 'L\'envoi automatique par email est <b>actif</b>.' : 'L\'envoi automatique par email n\'est pas configuré : les codes passent par toi.' ?></p>
  <?php if (!$liste): ?><p class="vide">Aucune demande pour le moment.</p><?php endif; ?>
  <?php foreach ($liste as $r): ?>
  <div class="msg-signale<?= in_array($r['statut'], ['utilise', 'expire'], true) ? ' traite' : '' ?>">
    <p><b><?= e($r['prenom'] . ' ' . $r['nom']) ?></b> <small>(<?= $r['role'] === 'enseignant' ? 'Professeur' : 'Étudiant' ?><?= $r['matricule'] ? ' · ' . e($r['matricule']) : '' ?>)</small></p>
    <p class="aide"><?= e($r['email']) ?><?= $r['telephone'] ? ' · ' . e($r['telephone']) : '' ?> — demandé le <?= e(date_fr(substr($r['cree_le'], 0, 10))) ?> à <?= e(substr($r['cree_le'], 11, 5)) ?></p>
    <?php if ($r['statut'] === 'attente'): ?><span class="badge badge-warn">En attente</span>
    <?php elseif ($r['statut'] === 'actif' && $r['valide']): ?><span class="badge badge-ok">Code actif</span>
    <?php elseif ($r['statut'] === 'utilise'): ?><span class="badge badge-ok">Utilisé</span>
    <?php else: ?><span class="badge">Expiré</span><?php endif; ?>
    <?php if ($r['statut'] !== 'utilise'): ?>
    <form method="post" class="msg-btns"><?= csrf_field() ?><input type="hidden" name="action" value="generer"><input type="hidden" name="id" value="<?= (int)$r['id'] ?>">
      <button class="btn btn-sm"><?= icon('key') ?> Générer le code</button></form><?php endif; ?>
  </div>
  <?php endforeach; ?>
</div>
<?php require __DIR__ . '/../includes/footer.php'; ?>
