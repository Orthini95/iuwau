<?php
/** etudiant/messages.php — Messagerie : mes discussions, mes amis, demandes, recherche, création de groupe. */
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/messagerie.php';
$u = require_role('etudiant');
$pdo = db();
$moi = (int)$u['id'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = post('action'); $cible = (int)post('cible');
    try {
        msg_sur(function () use ($pdo, $moi, $action, $cible, $u) {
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
    redirect('etudiant/messages.php' . (post('retour') === 'recherche' && get_str('q') !== '' ? '?q=' . rawurlencode(get_str('q')) : ''));
}

// ----- Données -----
$q = trim(get_str('q'));
$d = msg_sur(function () use ($pdo, $moi, $q) {
    $st = $pdo->prepare("SELECT c.id, c.type, c.titre, c.maj_le, cm.lu_jusqua,
          (SELECT COUNT(*) FROM messages_prives m WHERE m.conversation_id = c.id AND m.id > cm.lu_jusqua AND m.auteur_id <> ?) AS non_lus,
          (SELECT CONCAT(IFNULL(m.texte, '📷 Photo')) FROM messages_prives m WHERE m.conversation_id = c.id ORDER BY m.id DESC LIMIT 1) AS dernier,
          (SELECT u2.prenom FROM conversation_membres c2 JOIN users u2 ON u2.id = c2.user_id WHERE c2.conversation_id = c.id AND c2.user_id <> ? AND c.type = 'prive' LIMIT 1) AS ap,
          (SELECT u2.nom FROM conversation_membres c2 JOIN users u2 ON u2.id = c2.user_id WHERE c2.conversation_id = c.id AND c2.user_id <> ? AND c.type = 'prive' LIMIT 1) AS an,
          (SELECT u2.photo FROM conversation_membres c2 JOIN users u2 ON u2.id = c2.user_id WHERE c2.conversation_id = c.id AND c2.user_id <> ? AND c.type = 'prive' LIMIT 1) AS aph
        FROM conversations c JOIN conversation_membres cm ON cm.conversation_id = c.id AND cm.user_id = ?
        ORDER BY IFNULL(c.maj_le, c.cree_le) DESC LIMIT 60");
    $st->execute([$moi, $moi, $moi, $moi, $moi]);
    $convs = $st->fetchAll();
    $rec = $pdo->prepare("SELECT u.id, u.nom, u.prenom, u.photo FROM amities a JOIN users u ON u.id = a.demandeur_id WHERE a.destinataire_id = ? AND a.statut = 'attente' ORDER BY a.cree_le DESC");
    $rec->execute([$moi]);
    $res = [];
    if (mb_strlen($q) >= 2) {
        $like = '%' . str_replace(['%', '_'], ['\\%', '\\_'], $q) . '%';
        $s = $pdo->prepare("SELECT u.id, u.nom, u.prenom, u.photo, e.matricule FROM users u JOIN etudiants e ON e.user_id = u.id
            WHERE u.role = 'etudiant' AND u.statut = 'actif' AND u.id <> ? AND (CONCAT(u.prenom,' ',u.nom) LIKE ? OR CONCAT(u.nom,' ',u.prenom) LIKE ? OR e.matricule LIKE ?) ORDER BY u.prenom LIMIT 15");
        $s->execute([$moi, $like, $like, $like]);
        $res = $s->fetchAll();
        foreach ($res as &$r) $r['rel'] = msg_relation($moi, (int)$r['id']);
        unset($r);
    }
    return [$convs, $rec->fetchAll(), msg_amis($moi), $res];
});
[$convs, $recues, $amis, $res] = $d;

$titre_page = 'Messages';
require __DIR__ . '/../includes/header.php';
?>
<div class="msg-grid">
<div>
  <?php if ($recues): ?>
  <div class="card"><h2><?= icon('user-plus') ?> Demandes reçues <span class="badge badge-warn"><?= count($recues) ?></span></h2>
    <?php foreach ($recues as $r): ?>
    <div class="msg-ligne"><?= avatar($r) ?><div class="msg-qui"><b><?= e($r['prenom'] . ' ' . $r['nom']) ?></b><small>veut discuter avec toi</small></div>
      <form method="post" class="msg-btns"><?= csrf_field() ?><input type="hidden" name="cible" value="<?= (int)$r['id'] ?>">
        <button class="btn btn-sm" name="action" value="accepter">Accepter</button>
        <button class="btn btn-sm btn-light" name="action" value="refuser">Refuser</button></form></div>
    <?php endforeach; ?></div>
  <?php endif; ?>

  <div class="card"><h2><?= icon('chat') ?> Mes discussions</h2>
    <?php if (!$convs): ?><p class="vide">Aucune discussion pour le moment. Cherche un camarade ci-contre pour lui envoyer une demande.</p><?php endif; ?>
    <?php foreach ($convs as $c): $nom = $c['type'] === 'groupe' ? ($c['titre'] ?: 'Groupe') : trim(($c['ap'] ?? '') . ' ' . ($c['an'] ?? '')); ?>
    <a class="msg-ligne msg-conv<?= $c['non_lus'] ? ' msg-nonlu' : '' ?>" href="<?= e(url('etudiant/discussion.php?id=' . (int)$c['id'])) ?>">
      <?php if ($c['type'] === 'groupe'): ?><span class="avatar avatar-groupe"><?= icon('users') ?></span><?php else: echo avatar(['prenom' => $c['ap'], 'nom' => $c['an'], 'photo' => $c['aph']]); endif; ?>
      <div class="msg-qui"><b><?= e($nom) ?></b><small><?= e(mb_strimwidth((string)($c['dernier'] ?? 'Dis bonjour 👋'), 0, 60, '…')) ?></small></div>
      <?php if ($c['non_lus']): ?><span class="badge badge-ko"><?= (int)$c['non_lus'] ?></span><?php endif; ?></a>
    <?php endforeach; ?></div>
</div>

<div>
  <div class="card"><h2><?= icon('search') ?> Trouver un camarade</h2>
    <form method="get" class="msg-recherche"><input type="search" name="q" value="<?= e($q) ?>" placeholder="Nom, prénom ou matricule" minlength="2" autocomplete="off"><button class="btn" type="submit"><?= icon('search') ?></button></form>
    <?php if ($q !== '' && mb_strlen($q) < 2): ?><p class="aide">Écris au moins 2 lettres.</p><?php endif; ?>
    <?php if (mb_strlen($q) >= 2 && !$res): ?><p class="vide">Personne trouvé.</p><?php endif; ?>
    <?php foreach ($res as $r): ?>
    <div class="msg-ligne"><?= avatar($r) ?><div class="msg-qui"><b><?= e($r['prenom'] . ' ' . $r['nom']) ?></b><small><?= e($r['matricule']) ?></small></div>
      <form method="post" class="msg-btns"><?= csrf_field() ?><input type="hidden" name="cible" value="<?= (int)$r['id'] ?>"><input type="hidden" name="retour" value="recherche">
        <?php if ($r['rel'] === ''): ?><button class="btn btn-sm" name="action" value="demander"><?= icon('user-plus') ?> Ajouter</button>
        <?php elseif ($r['rel'] === 'amis'): ?><button class="btn btn-sm" name="action" value="ouvrir"><?= icon('chat') ?> Écrire</button>
        <?php elseif ($r['rel'] === 'envoyee'): ?><span class="badge badge-warn">Demande envoyée</span>
        <?php elseif ($r['rel'] === 'recue'): ?><button class="btn btn-sm" name="action" value="accepter">Accepter</button>
        <?php endif; ?></form></div>
    <?php endforeach; ?></div>

  <div class="card"><h2><?= icon('users') ?> Mes amis <span class="badge"><?= count($amis) ?></span></h2>
    <?php if (!$amis): ?><p class="vide">Tes amis acceptés apparaîtront ici.</p><?php endif; ?>
    <?php foreach ($amis as $a): ?>
    <div class="msg-ligne"><?= avatar($a) ?><div class="msg-qui"><b><?= e($a['prenom'] . ' ' . $a['nom']) ?></b></div>
      <form method="post" class="msg-btns"><?= csrf_field() ?><input type="hidden" name="cible" value="<?= (int)$a['id'] ?>">
        <button class="btn btn-sm" name="action" value="ouvrir"><?= icon('chat') ?> Écrire</button>
        <button class="btn btn-sm btn-light" name="action" value="retirer" data-confirm="Retirer ce contact ?" title="Retirer"><?= icon('x') ?></button></form></div>
    <?php endforeach; ?></div>

  <?php if ($amis): ?>
  <div class="card"><h2><?= icon('plus') ?> Créer un groupe</h2>
    <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="groupe">
      <label for="titre">Nom du groupe</label><input id="titre" name="titre" maxlength="60" required>
      <p class="aide mt">Ajoute des amis :</p>
      <div class="msg-choix"><?php foreach ($amis as $a): ?><label class="msg-case"><input type="checkbox" name="membres[]" value="<?= (int)$a['id'] ?>"> <?= e($a['prenom'] . ' ' . $a['nom']) ?></label><?php endforeach; ?></div>
      <button class="btn mt" type="submit"><?= icon('check') ?> Créer le groupe</button></form></div>
  <?php endif; ?>
</div>
</div>
<?php require __DIR__ . '/../includes/footer.php'; ?>
