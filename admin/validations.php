<?php
/**
 * admin/validations.php — Centre de validation du Directeur des Études / de l'administration.
 * Rien n'est accessible ni publié tant que l'administration n'a pas validé :
 *   étudiants · professeurs · galerie · écrits · paiements déclarés.
 */
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/uploads.php';
$u = require_role('admin');
$pdo = db();

/** Matricule unique : ETU + année sur 2 chiffres + numéro sur 4 chiffres. */
function nouveau_matricule(PDO $pdo): string
{
    $yy = date('y');
    $st = $pdo->prepare("SELECT MAX(CAST(SUBSTRING(matricule, 6) AS UNSIGNED)) FROM etudiants WHERE matricule LIKE ?");
    $st->execute(["ETU$yy%"]);
    return 'ETU' . $yy . str_pad((string)((int)$st->fetchColumn() + 1), 4, '0', STR_PAD_LEFT);
}

$onglets = ['etudiants' => 'Étudiants', 'enseignants' => 'Professeurs', 'galerie' => 'Galerie', 'ecrits' => 'Écrits'];
$t = get_str('t', 'etudiants');
if (!isset($onglets[$t])) $t = 'etudiants';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $t = post('t', 'etudiants');
    if (!isset($onglets[$t])) $t = 'etudiants';
    $id = (int)post('id');
    $decision = post('decision');
    $motif = mb_substr(trim(post('motif')), 0, 250);
    try {
        if (!in_array($decision, ['valider', 'refuser'], true)) throw new RuntimeException('Action inconnue.');
        if ($decision === 'refuser' && $motif === '') throw new RuntimeException('Indique le motif du refus : la personne le verra.');
        $pdo->beginTransaction();

        if ($t === 'etudiants' || $t === 'enseignants') {
            $role = $t === 'etudiants' ? 'etudiant' : 'enseignant';
            $st = $pdo->prepare("SELECT * FROM users WHERE id = ? AND role = ? AND statut IN ('attente','refuse') FOR UPDATE");
            $st->execute([$id, $role]);
            $cible = $st->fetch();
            if (!$cible) throw new RuntimeException('Cette demande a déjà été traitée.');
            if ($decision === 'valider') {
                $pdo->prepare("UPDATE users SET statut='actif', motif_refus=NULL, valide_par=?, valide_le=NOW() WHERE id=?")->execute([$u['id'], $id]);
                if ($role === 'etudiant') {
                    $niv = post('niveau'); $fil = (int)post('filiere_id');
                    if (!in_array($niv, NIVEAUX, true)) throw new RuntimeException('Niveau invalide.');
                    $chk = $pdo->prepare('SELECT COUNT(*) FROM filieres WHERE id = ?'); $chk->execute([$fil]);
                    if (!$chk->fetchColumn()) throw new RuntimeException('Filière invalide.');
                    $pdo->prepare('UPDATE etudiants SET matricule = ?, code_verification = ?, filiere_id = ?, niveau = ?, date_validation = CURDATE() WHERE user_id = ?')
                        ->execute([nouveau_matricule($pdo), generer_code(10), $fil, $niv, $id]);
                    $msg = 'Ton inscription est validée. Ton matricule et ton attestation sont disponibles dans ton espace.';
                } else {
                    $msg = 'Ta candidature est validée : tu peux accéder à ton espace professeur.';
                }
                notifier($id, 'Inscription validée ✔', $msg, 'dashboard.php', 'succes');
                journaliser('validation_' . $role, $cible['email']);
                flash('ok', 'Compte validé : ' . $cible['prenom'] . ' ' . $cible['nom'] . ' a été notifié(e).');
            } else {
                $pdo->prepare("UPDATE users SET statut='refuse', motif_refus=?, valide_par=?, valide_le=NOW() WHERE id=?")->execute([$motif, $u['id'], $id]);
                notifier($id, 'Demande refusée', 'Motif : ' . $motif, 'en_attente.php', 'alerte');
                journaliser('refus_' . $role, $cible['email'] . ' — ' . $motif);
                flash('ok', 'Demande refusée : le motif a été envoyé.');
            }
        } elseif ($t === 'galerie' || $t === 'ecrits') {
            $st = $pdo->prepare("SELECT auteur_id, titre FROM $t WHERE id = ? AND statut = 'attente' FOR UPDATE");
            $st->execute([$id]);
            $el = $st->fetch();
            if (!$el) throw new RuntimeException('Cet élément a déjà été traité.');
            if ($decision === 'valider') {
                $pdo->prepare("UPDATE $t SET statut='publie', motif_refus=NULL WHERE id=?")->execute([$id]);
                if ($el['auteur_id']) notifier((int)$el['auteur_id'], 'Contribution publiée', '« ' . $el['titre'] . ' » est maintenant visible sur le site officiel.', 'site/' . $t . '.php', 'succes');
                flash('ok', 'Publié sur le site.');
            } else {
                $pdo->prepare("UPDATE $t SET statut='refuse', motif_refus=? WHERE id=?")->execute([$motif, $id]);
                if ($el['auteur_id']) notifier((int)$el['auteur_id'], 'Contribution refusée', '« ' . $el['titre'] . ' » : ' . $motif, 'contribuer.php', 'alerte');
                flash('ok', 'Refusé : l\'auteur a été prévenu.');
            }
            journaliser($decision . '_' . $t, '#' . $id);
        }
        $pdo->commit();
    } catch (RuntimeException $ex) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        flash('err', $ex->getMessage());
    } catch (PDOException $ex) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        flash('err', message_erreur_bdd($ex));
    }
    redirect('admin/validations.php?t=' . $t);
}

$nb = nb_validations();
$filieres = $pdo->query('SELECT id, code, nom FROM filieres ORDER BY code')->fetchAll();

/** Formulaire valider / refuser réutilisable. */
function form_decision(string $t, int $id, string $extra = ''): void
{
    echo '<form method="post" class="decision">' . csrf_field()
       . '<input type="hidden" name="t" value="' . e($t) . '"><input type="hidden" name="id" value="' . $id . '">' . $extra
       . '<input type="text" name="motif" maxlength="250" placeholder="Motif (obligatoire si refus)" aria-label="Motif du refus">'
       . '<button class="btn btn-sm" name="decision" value="valider" type="submit">' . icon('check') . ' Valider</button>'
       . '<button class="btn btn-sm btn-danger" name="decision" value="refuser" type="submit">' . icon('x') . ' Refuser</button></form>';
}

$titre_page = 'Validations';
require __DIR__ . '/../includes/header.php';
?>
<div class="tabs scroll">
  <?php foreach ($onglets as $k => $lib): ?>
    <a href="<?= e(url('admin/validations.php?t=' . $k)) ?>" class="<?= $t === $k ? 'on' : '' ?>"><?= e($lib) ?><?= $nb[$k] ? ' <span class="n">' . (int)$nb[$k] . '</span>' : '' ?></a>
  <?php endforeach; ?>
</div>

<?php if ($t === 'etudiants' || $t === 'enseignants'):
    $role = $t === 'etudiants' ? 'etudiant' : 'enseignant';
    $sql = $role === 'etudiant'
        ? 'SELECT u.*, e.* , u.id AS uid, e.id AS eid FROM users u JOIN etudiants e ON e.user_id = u.id WHERE u.role = "etudiant" AND u.statut IN ("attente","refuse") ORDER BY u.statut, u.cree_le'
        : 'SELECT u.*, e.*, u.id AS uid, e.id AS eid FROM users u JOIN enseignants e ON e.user_id = u.id WHERE u.role = "enseignant" AND u.statut IN ("attente","refuse") ORDER BY u.statut, u.cree_le';
    $liste = $pdo->query($sql)->fetchAll();
?>
  <?php if (!$liste): ?><div class="card"><p class="vide">Aucune demande en attente.</p></div><?php endif; ?>
  <?php foreach ($liste as $d):
      // Alertes : même nom / même téléphone déjà inscrit
      $dup = $pdo->prepare('SELECT COUNT(*) FROM users WHERE id <> ? AND statut <> "refuse" AND LOWER(nom) = LOWER(?) AND LOWER(prenom) = LOWER(?)');
      $dup->execute([$d['uid'], $d['nom'], $d['prenom']]);
      $doublon = (int)$dup->fetchColumn();
  ?>
  <div class="card dossier">
    <div style="display:flex;gap:14px;align-items:center;flex-wrap:wrap">
      <?= avatar($d, 'avatar-lg') ?>
      <div><h2 style="margin:0"><?= e($d['prenom'] . ' ' . mb_strtoupper($d['nom'])) ?></h2>
        <small><?= e($d['email']) ?> · demande du <?= e(date('d/m/Y', strtotime($d['cree_le']))) ?></small><br>
        <?= $d['statut'] === 'refuse' ? '<span class="badge badge-ko">Refusée</span>' : '<span class="badge badge-warn">En attente</span>' ?></div>
    </div>
    <?php if ($doublon): ?><div class="alert alert-warn"><?= icon('alert') ?> Une personne portant le même nom et prénom existe déjà (<?= $doublon ?>). Vérifie qu'il ne s'agit pas d'un doublon.</div><?php endif; ?>
    <div class="kv">
      <?php if ($role === 'etudiant'): ?>
        <div><span>Sexe</span><b><?= $d['sexe'] === 'F' ? 'Féminin' : 'Masculin' ?></b></div>
        <div><span>Né(e) le</span><b><?= e(date_fr($d['date_naissance'])) ?><?= $d['lieu_naissance'] ? ' à ' . e($d['lieu_naissance']) : '' ?></b></div>
        <div><span>Téléphone</span><b><?= e($d['telephone'] ?: '—') ?></b></div>
        <div><span>Adresse</span><b><?= e($d['adresse'] ?: '—') ?></b></div>
        <div><span>Dernier diplôme</span><b><?= e($d['dernier_diplome'] ?: '—') ?></b></div>
        <div><span>Tuteur</span><b><?= e(trim(($d['tuteur_nom'] ?: '—') . ' ' . ($d['tuteur_tel'] ?: ''))) ?></b></div>
        <div><span>Demande</span><b><?= e($d['code'] ?? '') ?> <?= e($d['niveau']) ?> · <?= e($d['annee_academique']) ?></b></div>
      <?php else: ?>
        <div><span>Spécialité</span><b><?= e($d['specialite'] ?: '—') ?></b></div>
        <div><span>Grade</span><b><?= e($d['grade'] ?: '—') ?></b></div>
        <div><span>Diplôme</span><b><?= e($d['diplome'] ?: '—') ?></b></div>
        <div><span>Téléphone</span><b><?= e($d['telephone'] ?: '—') ?></b></div>
      <?php endif; ?>
      <div><span>Pièce justificative</span><b><?= $d['piece'] ? '<a href="' . e(url('fichier.php?id=' . (int)$d['uid'])) . '" target="_blank" rel="noopener">' . icon('eye') . ' Voir' . ($role === 'etudiant' && $d['type_piece'] ? ' (' . e(TYPES_PIECE[$d['type_piece']] ?? '') . ')' : '') . '</a>' : '<span class="muted">Aucune</span>' ?></b></div>
    </div>
    <?php if ($d['statut'] === 'refuse'): ?><p class="aide">Motif du refus : <?= e($d['motif_refus']) ?></p><?php endif; ?>
    <?php
      $extra = '';
      if ($role === 'etudiant') {
          $extra = '<select name="filiere_id" aria-label="Filière">';
          foreach ($filieres as $f) $extra .= '<option value="' . (int)$f['id'] . '"' . sel($f['id'], $d['filiere_id']) . '>' . e($f['code']) . '</option>';
          $extra .= '</select><select name="niveau" aria-label="Niveau">';
          foreach (NIVEAUX as $n) $extra .= '<option' . sel($n, $d['niveau']) . '>' . e($n) . '</option>';
          $extra .= '</select>';
      }
      form_decision($t, (int)$d['uid'], $extra);
    ?>
  </div>
  <?php endforeach; ?>

<?php elseif ($t === 'galerie'):
    $liste = $pdo->query('SELECT g.*, u.prenom, u.nom FROM galerie g LEFT JOIN users u ON u.id = g.auteur_id WHERE g.statut = "attente" ORDER BY g.cree_le')->fetchAll(); ?>
  <?php if (!$liste): ?><div class="card"><p class="vide">Aucune photo en attente.</p></div><?php endif; ?>
  <?php foreach ($liste as $g): ?>
  <div class="card dossier">
    <img src="<?= e(upload_url($g['miniature'])) ?>" alt="" style="max-width:100%;width:320px;border-radius:12px">
    <h2><?= e($g['titre']) ?></h2>
    <p><?= e($g['legende']) ?> <small>· <?= e($g['categorie']) ?> · proposé par <?= e(trim(($g['prenom'] ?? '') . ' ' . ($g['nom'] ?? '')) ?: 'inconnu') ?></small></p>
    <?php form_decision('galerie', (int)$g['id']); ?>
  </div>
  <?php endforeach; ?>

<?php elseif ($t === 'ecrits'):
    $liste = $pdo->query('SELECT * FROM ecrits WHERE statut = "attente" ORDER BY cree_le')->fetchAll(); ?>
  <?php if (!$liste): ?><div class="card"><p class="vide">Aucun écrit en attente.</p></div><?php endif; ?>
  <?php foreach ($liste as $x): ?>
  <div class="card dossier">
    <span class="badge"><?= e($x['categorie']) ?></span>
    <h2><?= e($x['titre']) ?></h2><small>par <?= e($x['auteur_nom']) ?></small>
    <div class="article" style="max-height:260px;overflow:auto;margin:10px 0"><?= nl2br(e($x['contenu'])) ?></div>
    <?php form_decision('ecrits', (int)$x['id']); ?>
  </div>
  <?php endforeach; ?>

<?php endif; ?>
<?php require __DIR__ . '/../includes/footer.php'; ?>
