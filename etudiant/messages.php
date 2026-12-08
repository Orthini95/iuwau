<?php
/** etudiant/messages.php — Messagerie : mes discussions, mes amis, demandes, recherche, création de groupe. */
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/messagerie.php';
$u = require_role('etudiant', 'enseignant');
$pdo = db();
$moi = (int)$u['id'];
$prof = $u['role'] === 'enseignant';   // un enseignant écrit directement à un étudiant (sans invitation)

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = post('action'); $cible = (int)post('cible');
    try {
        msg_sur(function () use ($pdo, $moi, $action, $cible, $u, $prof) {
            if ($prof && $action !== 'ouvrir') throw new RuntimeException('Action non disponible.');
            if ($prof) {
                if (!msg_etudiant_actif($cible)) throw new RuntimeException('Étudiant introuvable.');
                redirect('etudiant/discussion.php?id=' . msg_conversation_privee($moi, $cible));
            }
            if ($action === 'demander') {
                $x = msg_etudiant_actif($cible);
                if (!$x || $cible === $moi) throw new RuntimeException('Étudiant introuvable.');
                if (msg_relation($moi, $cible) !== '') throw new RuntimeException('Une demande existe déjà avec cette personne.');
                $n = $pdo->prepare("SELECT COUNT(*) FROM amities WHERE demandeur_id = ? AND statut = 'attente'");
                $n->execute([$moi]);
                if ($n->fetchColumn() >= 20) throw new RuntimeException('Tu as déjà 20 demandes en attente.');
                $pdo->prepare('INSERT INTO amities (demandeur_id, destinataire_id) VALUES (?,?)')->execute([$moi, $cible]);
                notifier($cible, 'Demande d\'ami', $u['prenom'] . ' ' . $u['nom'] . ' veut discuter avec toi.', 'etudiant/messages.php');
                flash('ok', 'Demande envoyée à ' . $x['prenom'] . '. Tu pourras discuter dès qu\'elle sera acceptée.');
            } elseif ($action === 'accepter' || $action === 'refuser') {
                if (msg_relation($moi, $cible) !== 'recue') throw new RuntimeException('Demande introuvable.');
                if ($action === 'accepter') {
                    $pdo->prepare("UPDATE amities SET statut = 'accepte' WHERE demandeur_id = ? AND destinataire_id = ?")->execute([$cible, $moi]);
                    notifier($cible, 'Demande acceptée', $u['prenom'] . ' ' . $u['nom'] . ' a accepté ta demande : vous pouvez discuter.', 'etudiant/messages.php');
                    flash('ok', 'Demande acceptée. Vous pouvez discuter.');
                } else {
                    $pdo->prepare("DELETE FROM amities WHERE demandeur_id = ? AND destinataire_id = ? AND statut = 'attente'")->execute([$cible, $moi]);
                    flash('ok', 'Demande refusée.');
                }
            } elseif ($action === 'retirer') {
                $pdo->prepare("DELETE FROM amities WHERE statut IN ('accepte','attente') AND ((demandeur_id = ? AND destinataire_id = ?) OR (demandeur_id = ? AND destinataire_id = ?))")->execute([$moi, $cible, $cible, $moi]);
                flash('ok', 'Contact retiré.');
            } elseif ($action === 'note') {
                $t = trim(post('texte'));
                if ($t === '') { $pdo->prepare('DELETE FROM messagerie_notes WHERE user_id = ?')->execute([$moi]); flash('ok', 'Note supprimée.'); }
                else { $pdo->prepare('REPLACE INTO messagerie_notes (user_id, texte, cree_le) VALUES (?,?,NOW())')->execute([$moi, mb_substr($t, 0, 60)]); flash('ok', 'Note publiée pour 24 h : tes amis la voient.'); }
            } elseif ($action === 'ouvrir') {
                if (msg_relation($moi, $cible) !== 'amis') throw new RuntimeException('Tu dois d\'abord être ami(e) avec cette personne.');
                redirect('etudiant/discussion.php?id=' . msg_conversation_privee($moi, $cible));
            } elseif ($action === 'groupe') {
                $titre = trim(post('titre'));
                if ($titre === '' || mb_strlen($titre) > 60) throw new RuntimeException('Donne un nom au groupe (60 caractères maximum).');
                $ids = array_unique(array_map('intval', (array)($_POST['membres'] ?? [])));
                $amis = msg_amis($moi);
                $ids = array_values(array_filter($ids, fn($i) => isset($amis[$i])));
                if (!$ids) throw new RuntimeException('Choisis au moins un ami à ajouter. Tu ne peux ajouter que tes amis.');
                if (count($ids) > 49) throw new RuntimeException('Un groupe est limité à 50 personnes.');
                $pdo->prepare("INSERT INTO conversations (type, titre, cree_par, maj_le) VALUES ('groupe', ?, ?, NOW())")->execute([$titre, $moi]);
                $cid = (int)$pdo->lastInsertId();
                $pdo->prepare("INSERT INTO conversation_membres (conversation_id, user_id, role) VALUES (?, ?, 'admin')")->execute([$cid, $moi]);
                $ins = $pdo->prepare('INSERT INTO conversation_membres (conversation_id, user_id) VALUES (?, ?)');
                foreach ($ids as $i) { $ins->execute([$cid, $i]); notifier($i, 'Nouveau groupe', $u['prenom'] . ' t\'a ajouté(e) au groupe « ' . $titre . ' ».', 'etudiant/discussion.php?id=' . $cid); }
                journaliser('groupe_cree', $titre);
                redirect('etudiant/discussion.php?id=' . $cid);
            }
        });
    } catch (RuntimeException $ex) { flash('err', $ex->getMessage()); }
    redirect('etudiant/messages.php' . (post('retour') === 'recherche' ? '?o=chercher' : (in_array($action, ['accepter', 'refuser', 'retirer'], true) ? '?o=amis' : '')));
}

// ----- Données -----
msg_sur(fn() => msg_colonnes());
$q = trim(get_str('q'));
$d = msg_sur(function () use ($pdo, $moi, $q, $prof) {
    $convs = msg_liste_convs($moi);
    $rec = $pdo->prepare("SELECT u.id, u.nom, u.prenom, u.photo FROM amities a JOIN users u ON u.id = a.demandeur_id WHERE a.destinataire_id = ? AND a.statut = 'attente' ORDER BY a.cree_le DESC");
    $rec->execute([$moi]);
    $res = [];
    if (mb_strlen($q) >= 2) {
        $like = '%' . str_replace(['%', '_'], ['\\%', '\\_'], $q) . '%';
        $s = $pdo->prepare("SELECT u.id, u.nom, u.prenom, u.photo, e.matricule FROM users u JOIN etudiants e ON e.user_id = u.id
            WHERE u.role = 'etudiant' AND u.statut = 'actif' AND u.id <> ? AND (CONCAT(u.prenom,' ',u.nom) LIKE ? OR CONCAT(u.nom,' ',u.prenom) LIKE ? OR e.matricule LIKE ?) ORDER BY u.prenom LIMIT 15");
        $s->execute([$moi, $like, $like, $like]);
        $res = $s->fetchAll();
        foreach ($res as &$r) $r['rel'] = $prof ? 'amis' : msg_relation($moi, (int)$r['id']);
        unset($r);
    }
    $amis = $prof ? [] : msg_amis($moi);
    $notes = [];
    $ids = array_merge([$moi], array_keys($amis));
    foreach ($pdo->query('SELECT user_id, texte FROM messagerie_notes WHERE cree_le > (NOW() - INTERVAL 24 HOUR) AND user_id IN (' . implode(',', array_map('intval', $ids)) . ')')->fetchAll() as $n) $notes[(int)$n['user_id']] = $n['texte'];
    return [$convs, $rec->fetchAll(), $amis, $res, $notes];
});
[$convs, $recues, $amis, $res, $notes] = $d;
$pres = presence_de(array_merge(array_keys($amis), array_filter(array_column($convs, 'aid'))));

$titre_page = 'Messages';
require __DIR__ . '/../includes/header.php';
?>
<div class="cf cf-accueil">
<div class="cf-liste"><div class="msgr" data-auto-liste>
  <form method="get" class="msgr-recherche" action="<?= e(url('etudiant/messages.php')) ?>">
    <span class="msgr-loupe"><?= icon('search') ?></span><input type="search" name="q" value="<?= e($q) ?>" placeholder="<?= $prof ? 'Chercher un étudiant (nom ou matricule)' : 'Chercher un camarade' ?>" minlength="2" autocomplete="off" aria-label="Rechercher">
  </form>

<?php if ($q !== ''): ?>
  <div class="msgr-section"><h3>Résultats pour « <?= e($q) ?> »</h3><a href="<?= e(url('etudiant/messages.php')) ?>">Fermer</a></div>
  <div class="msgr-liste">
    <?php if (mb_strlen($q) < 2): ?><p class="aide" style="padding:14px">Écris au moins 2 lettres.</p><?php endif; ?>
    <?php if (mb_strlen($q) >= 2 && !$res): ?><div class="msgr-vide"><p class="aide">Personne trouvé.</p></div><?php endif; ?>
    <?php foreach ($res as $r): ?>
    <div class="msgr-conv"><a href="<?= e(url('membre.php?id=' . (int)$r['id'])) ?>" class="fil-av"><?= avatar($r) ?></a><span class="msgr-texte"><b><?= e($r['prenom'] . ' ' . $r['nom']) ?></b><small><?= e($r['matricule']) ?></small></span>
      <form method="post" class="msg-btns"><?= csrf_field() ?><input type="hidden" name="cible" value="<?= (int)$r['id'] ?>"><input type="hidden" name="retour" value="recherche">
        <?php if ($r['rel'] === ''): ?><button class="btn btn-sm" name="action" value="demander"><?= icon('user-plus') ?> Ajouter</button>
        <?php elseif ($r['rel'] === 'amis'): ?><button class="btn btn-sm" name="action" value="ouvrir"><?= icon('chat') ?> Écrire</button>
        <?php elseif ($r['rel'] === 'envoyee'): ?><span class="badge badge-warn">Envoyée</span>
        <?php elseif ($r['rel'] === 'recue'): ?><button class="btn btn-sm" name="action" value="accepter">Accepter</button><?php endif; ?></form></div>
    <?php endforeach; ?>
  </div>
<?php endif; ?>

  <!-- Notes et amis : touche un ami pour lui écrire -->
  <?php if (!$prof): ?>
  <div class="msgr-bande" aria-label="Notes et amis">
    <details class="note-moi">
      <summary><?php if (isset($notes[$moi])): ?><span class="note-bulle"><?= e($notes[$moi]) ?></span><?php endif; ?><?= avatar($u) ?><span class="note-plus">+</span><span><?= isset($notes[$moi]) ? 'Ta note' : 'Ta note' ?></span></summary>
      <form method="post" class="note-form"><?= csrf_field() ?><input type="hidden" name="action" value="note">
        <b>Ta note</b><p class="aide">Une courte phrase visible par tes amis pendant 24 h. Laisse vide pour la retirer.</p>
        <input name="texte" maxlength="60" value="<?= e($notes[$moi] ?? '') ?>" placeholder="Que se passe-t-il ?" autocomplete="off">
        <div class="msg-btns"><button class="btn btn-sm" type="submit">Partager</button></div></form>
    </details>
    <?php foreach ($amis as $a): $aid = (int)$a['id']; ?>
    <form method="post" class="msgr-ami"><?= csrf_field() ?><input type="hidden" name="cible" value="<?= $aid ?>"><input type="hidden" name="action" value="ouvrir">
      <button type="submit" title="Écrire à <?= e($a['prenom']) ?>"><?php if (isset($notes[$aid])): ?><span class="note-bulle"><?= e($notes[$aid]) ?></span><?php endif; ?><?= msg_avatar($a, msg_en_ligne($pres[$aid] ?? null)) ?><span><?= e($a['prenom']) ?></span></button></form>
    <?php endforeach; ?>
  </div>
  <?php endif; ?>

<?php if ($recues): ?>
  <div class="msgr-section"><h3>Invitations (<?= count($recues) ?>)</h3></div>
  <div class="msgr-liste">
    <?php foreach ($recues as $r): ?>
    <div class="msgr-conv"><a href="<?= e(url('membre.php?id=' . (int)$r['id'])) ?>" class="fil-av"><?= avatar($r) ?></a><span class="msgr-texte"><b><?= e($r['prenom'] . ' ' . $r['nom']) ?></b><small>veut discuter avec toi</small></span>
      <form method="post" class="msg-btns"><?= csrf_field() ?><input type="hidden" name="cible" value="<?= (int)$r['id'] ?>"><button class="btn btn-sm" name="action" value="accepter">Accepter</button><button class="btn btn-sm btn-light" name="action" value="refuser" aria-label="Refuser"><?= icon('x') ?></button></form></div>
    <?php endforeach; ?></div>
<?php endif; ?>

  <div class="msgr-section"><h3>Discussions</h3></div>
  <div class="msgr-liste">
    <?php if (!$convs): ?><div class="msgr-vide"><?= icon('chat') ?><p><b>Aucune discussion</b></p><p class="aide"><?= $prof ? 'Cherche un étudiant (nom ou matricule) ou choisis un responsable / délégué ci-dessous.' : 'Cherche un camarade dans la barre ci-dessus pour lui envoyer une invitation.' ?></p></div><?php endif; ?>
    <?= msg_html_convs($convs, $moi, $pres) ?>
  </div>

  <?= $prof ? msg_bloc_suggestions(msg_suggestions_prof(8), 'etudiant/messages.php', true) : msg_bloc_suggestions(msg_suggestions($moi, 6)) ?>
  <?php if (!$prof): ?><details class="card msgr-groupe"><summary><?= icon('users') ?> Mes amis (<?= count($amis) ?>) et groupes</summary>
    <?php if (!$amis): ?><p class="aide mt">Tes amis acceptés apparaîtront ici.</p><?php endif; ?>
    <?php foreach ($amis as $a): $aid = (int)$a['id']; ?>
    <div class="msgr-conv" style="padding-left:0;padding-right:0"><a href="<?= e(url('membre.php?id=' . $aid)) ?>" class="fil-av"><?= msg_avatar($a, msg_en_ligne($pres[$aid] ?? null)) ?></a><span class="msgr-texte"><b><?= e($a['prenom'] . ' ' . $a['nom']) ?></b><small><?= e(msg_presence_libelle($pres[$aid] ?? null)) ?></small></span>
      <form method="post" class="msg-btns"><?= csrf_field() ?><input type="hidden" name="cible" value="<?= $aid ?>">
        <button class="btn btn-sm" name="action" value="ouvrir" aria-label="Écrire"><?= icon('chat') ?></button>
        <button class="btn btn-sm btn-light" name="action" value="retirer" data-confirm="Retirer ce contact ?" aria-label="Retirer"><?= icon('x') ?></button></form></div>
    <?php endforeach; ?>
    <?php if ($amis): ?>
    <form method="post" class="mt"><?= csrf_field() ?><input type="hidden" name="action" value="groupe">
      <h4>Créer un groupe</h4>
      <label for="titre">Nom du groupe</label><input id="titre" name="titre" maxlength="60" required>
      <p class="aide mt">Ajoute des amis :</p>
      <div class="msg-choix"><?php foreach ($amis as $a): ?><label class="msg-case"><input type="checkbox" name="membres[]" value="<?= (int)$a['id'] ?>"> <?= e($a['prenom'] . ' ' . $a['nom']) ?></label><?php endforeach; ?></div>
      <button class="btn mt" type="submit"><?= icon('check') ?> Créer le groupe</button></form>
    <?php endif; ?>
  </details><?php endif; ?>
</div></div>
<div class="cf-vide"><span class="cf-vide-ic"><?= icon('chat') ?></span><h2>Tes messages</h2><p class="aide">Choisis une discussion à gauche, ou cherche un camarade pour lui envoyer une invitation.</p></div>
</div>
<?php require __DIR__ . '/../includes/footer.php'; ?>
