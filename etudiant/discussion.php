<?php
/** etudiant/discussion.php — Une discussion (à deux ou en groupe). Rafraîchie en direct par assets/app.js. */
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/messagerie.php';
require_once __DIR__ . '/../includes/uploads.php';
$u = require_role('etudiant');
$pdo = db();
$moi = (int)$u['id'];
$cid = (int)get_str('id');
$c = msg_sur(fn() => msg_membre($cid, $moi));
if (!$c) { flash('err', 'Discussion introuvable.'); redirect('etudiant/messages.php'); }
$groupe = $c['type'] === 'groupe';

/** HTML d'un message. */
function msg_bulle(array $m, int $moi, bool $groupe): string
{
    $mien = (int)$m['auteur_id'] === $moi;
    $h = '<div class="bulle-ligne ' . ($mien ? 'moi' : 'autre') . '" data-mid="' . (int)$m['id'] . '" data-t="' . e(substr((string)$m['cree_le'], 0, 16)) . '"><div class="bulle">';
    if ($groupe && !$mien) $h .= '<b class="bulle-nom">' . e($m['prenom'] . ' ' . $m['nom']) . '</b>';
    if ($m['image']) $h .= '<a href="' . e(url('fichier_message.php?id=' . (int)$m['id'])) . '" data-dur><img class="bulle-img" loading="lazy" src="' . e(url('fichier_message.php?id=' . (int)$m['id'])) . '" alt="Photo envoyée"></a>';
    if ($m['texte'] !== null && $m['texte'] !== '') $h .= '<span class="bulle-texte">' . nl2br(e($m['texte'])) . '</span>';
    $h .= '<span class="bulle-meta">' . e(msg_heure($m['cree_le']));
    if ($mien) { $et = msg_etat($m); $h .= ' <span class="coches c' . $et . '" data-coches title="' . ['Envoyé', 'Reçu', 'Lu'][$et] . '">' . ($et ? '✓✓' : '✓') . '</span>'; }
    if (!$mien) $h .= ' · <button class="bulle-signaler" type="button" data-signaler="' . (int)$m['id'] . '" title="Signaler ce message">Signaler</button>';
    return $h . '</span></div></div>';
}

/** Messages après $apres, avec nom de l'auteur ; marque la discussion comme lue. */
function msg_nouveaux(int $cid, int $moi, int $apres): array
{
    $st = db()->prepare('SELECT m.*, u.prenom, u.nom, ' . MSG_SQL_ETAT . ' FROM messages_prives m JOIN users u ON u.id = m.auteur_id WHERE m.conversation_id = ? AND m.id > ? ORDER BY m.id ASC LIMIT 100');
    $st->execute([$cid, $apres]);
    $r = $st->fetchAll();
    if ($r) db()->prepare('UPDATE conversation_membres SET lu_jusqua = GREATEST(lu_jusqua, ?) WHERE conversation_id = ? AND user_id = ?')->execute([(int)end($r)['id'], $cid, $moi]);
    return $r;
}

function msg_json(array $d): never
{
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode($d, JSON_UNESCAPED_UNICODE);
    exit;
}

/** État des coches de mes derniers messages + présence de l'interlocuteur (discussion à deux). */
function msg_live(int $cid, int $moi, bool $groupe): array
{
    $st = db()->prepare('SELECT m.id, ' . MSG_SQL_ETAT . ' FROM messages_prives m WHERE m.conversation_id = ? AND m.auteur_id = ? ORDER BY m.id DESC LIMIT 40');
    $st->execute([$cid, $moi]);
    $etats = [];
    foreach ($st->fetchAll() as $x) $etats[(int)$x['id']] = msg_etat($x);
    $pres = null;
    if (!$groupe) {
        $o = db()->prepare('SELECT user_id FROM conversation_membres WHERE conversation_id = ? AND user_id <> ?');
        $o->execute([$cid, $moi]);
        if ($oid = (int)$o->fetchColumn()) $pres = msg_presence_libelle(presence_de([$oid])[$oid] ?? null);
    }
    return ['etats' => (object)$etats, 'presence' => $pres];
}

// ----- Interrogation en direct (GET ?json=1&apres=ID) -----
if ($_SERVER['REQUEST_METHOD'] === 'GET' && get_str('json') === '1') {
    $nouveaux = msg_nouveaux($cid, $moi, (int)get_str('apres'));
    $h = ''; $dernier = (int)get_str('apres');
    foreach ($nouveaux as $m) { $h .= msg_bulle($m, $moi, $groupe); $dernier = (int)$m['id']; }
    presence_maj($moi, 15);
    msg_json(['html' => $h, 'dernier' => $dernier] + msg_live($cid, $moi, $groupe));
}

// ----- Actions -----
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = post('action');
    $ajax = ($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') === 'iuwau-chat';
    $image = null;
    try {
        if ($action === 'envoyer') {
            $texte = trim(str_replace("\r", '', post('texte')));
            if (mb_strlen($texte) > 2000) throw new RuntimeException('Message trop long (2000 caractères maximum).');
            if (!$groupe) {   // discussion à deux : il faut toujours être amis
                $autre = $pdo->prepare('SELECT user_id FROM conversation_membres WHERE conversation_id = ? AND user_id <> ?');
                $autre->execute([$cid, $moi]);
                if (msg_relation($moi, (int)$autre->fetchColumn()) !== 'amis') throw new RuntimeException('Vous n\'êtes plus en contact : tu ne peux plus écrire dans cette discussion.');
            }
            // Limite anti-spam : 30 messages par minute
            $lim = $pdo->prepare('SELECT COUNT(*) FROM messages_prives WHERE auteur_id = ? AND cree_le > (NOW() - INTERVAL 1 MINUTE)');
            $lim->execute([$moi]);
            if ($lim->fetchColumn() >= 30) throw new RuntimeException('Doucement : trop de messages en une minute.');
            if (upload_present('image')) {
                $nom = upload_nom();
                $ext = enregistrer_document('image', 'storage/messages', $nom, 'Envoie une photo (JPG, PNG, HEIC…).');
                if ($ext === 'pdf') { supprimer_fichier("storage/messages/$nom.pdf"); throw new RuntimeException('Seules les photos sont acceptées (pas de PDF ni de vidéo).'); }
                $image = "$nom.$ext";
            }
            if ($texte === '' && $image === null) throw new RuntimeException('Écris un message ou joins une photo.');
            msg_envoyer($cid, $moi, $texte, $image);
            if ($ajax) {
                $nouveaux = msg_nouveaux($cid, $moi, (int)post('apres'));
                $h = ''; $dernier = (int)post('apres');
                foreach ($nouveaux as $m) { $h .= msg_bulle($m, $moi, $groupe); $dernier = (int)$m['id']; }
                msg_json(['ok' => true, 'html' => $h, 'dernier' => $dernier] + msg_live($cid, $moi, $groupe));
            }
        } elseif ($action === 'signaler') {
            $mid = (int)post('mid');
            $st = $pdo->prepare('SELECT * FROM messages_prives WHERE id = ? AND conversation_id = ? AND auteur_id <> ?');
            $st->execute([$mid, $cid, $moi]);
            if (!($m = $st->fetch())) throw new RuntimeException('Message introuvable.');
            $pdo->prepare('INSERT INTO messages_signales (message_id, signale_par, auteur_id, texte_copie, motif) VALUES (?,?,?,?,?)')
                ->execute([$mid, $moi, $m['auteur_id'], mb_substr((string)$m['texte'], 0, 1000) . ($m['image'] ? ' [photo]' : ''), mb_substr(trim(post('motif')), 0, 200)]);
            notifier_admins('Message signalé', $u['prenom'] . ' ' . $u['nom'] . ' a signalé un message.', 'admin/signalements.php');
            flash('ok', 'Merci : le message a été transmis à l\'administration.');
        } elseif ($action === 'ajouter' && $groupe && $c['mon_role'] === 'admin') {
            $amis = msg_amis($moi);
            $ids = array_unique(array_map('intval', (array)($_POST['membres'] ?? [])));
            $n = $pdo->prepare('SELECT COUNT(*) FROM conversation_membres WHERE conversation_id = ?'); $n->execute([$cid]);
            $place = 50 - (int)$n->fetchColumn();
            $ins = $pdo->prepare('INSERT IGNORE INTO conversation_membres (conversation_id, user_id) VALUES (?, ?)');
            $k = 0;
            foreach ($ids as $i) { if (isset($amis[$i]) && $k < $place) { $ins->execute([$cid, $i]); $k++; notifier($i, 'Nouveau groupe', $u['prenom'] . ' t\'a ajouté(e) au groupe « ' . $c['titre'] . ' ».', 'etudiant/discussion.php?id=' . $cid); } }
            flash('ok', $k . ' personne(s) ajoutée(s).');
        } elseif ($action === 'retirer' && $groupe && $c['mon_role'] === 'admin') {
            $cible = (int)post('cible');
            if ($cible !== $moi) { $pdo->prepare('DELETE FROM conversation_membres WHERE conversation_id = ? AND user_id = ?')->execute([$cid, $cible]); flash('ok', 'Membre retiré.'); }
        } elseif ($action === 'quitter' && $groupe) {
            $pdo->prepare('DELETE FROM conversation_membres WHERE conversation_id = ? AND user_id = ?')->execute([$cid, $moi]);
            $adm = $pdo->prepare("SELECT COUNT(*) FROM conversation_membres WHERE conversation_id = ? AND role = 'admin'"); $adm->execute([$cid]);
            if (!$adm->fetchColumn()) $pdo->prepare("UPDATE conversation_membres SET role = 'admin' WHERE conversation_id = ? ORDER BY user_id LIMIT 1")->execute([$cid]);
            flash('ok', 'Tu as quitté le groupe.');
            redirect('etudiant/messages.php');
        }
    } catch (RuntimeException $ex) {
        if ($image) supprimer_fichier('storage/messages/' . $image);
        if ($ajax) msg_json(['ok' => false, 'erreur' => $ex->getMessage()]);
        flash('err', $ex->getMessage());
    }
    redirect('etudiant/discussion.php?id=' . $cid);
}

// ----- Affichage -----
$derniers = $pdo->prepare('SELECT * FROM (SELECT m.*, u.prenom, u.nom, ' . MSG_SQL_ETAT . ' FROM messages_prives m JOIN users u ON u.id = m.auteur_id WHERE m.conversation_id = ? ORDER BY m.id DESC LIMIT 60) t ORDER BY id ASC');
$derniers->execute([$cid]);
$msgs = $derniers->fetchAll();
$dernier = $msgs ? (int)end($msgs)['id'] : 0;
if ($dernier > (int)$c['lu_jusqua']) $pdo->prepare('UPDATE conversation_membres SET lu_jusqua = ? WHERE conversation_id = ? AND user_id = ?')->execute([$dernier, $cid, $moi]);

$mb = $pdo->prepare('SELECT u.id, u.nom, u.prenom, u.photo, cm.role FROM conversation_membres cm JOIN users u ON u.id = cm.user_id WHERE cm.conversation_id = ? ORDER BY cm.role, u.prenom');
$mb->execute([$cid]);
$membres = $mb->fetchAll();
$autre = null;
foreach ($membres as $m) if ((int)$m['id'] !== $moi) $autre = $m;
$titre = msg_titre($c, $moi, $autre);
$peut_ecrire = $groupe || ($autre && msg_relation($moi, (int)$autre['id']) === 'amis');

presence_maj($moi, 15);
$titre_page = $titre;
require __DIR__ . '/../includes/header.php';
?>
<style>.bottom-nav{display:none}.main{padding-bottom:0}.page-head{display:none}</style>
<div class="chat" data-chat="<?= (int)$cid ?>" data-url="<?= e(url('etudiant/discussion.php?id=' . $cid)) ?>">
  <div class="chat-tete">
    <a class="btn btn-sm btn-light" href="<?= e(url('etudiant/messages.php')) ?>" aria-label="Retour"><?= icon('chevron-l') ?></a>
    <?php $psec = (!$groupe && $autre) ? (presence_de([(int)$autre['id']])[(int)$autre['id']] ?? null) : null; ?>
    <?php $lien_page = (!$groupe && $autre) ? url('membre.php?id=' . (int)$autre['id']) : ''; ?>
    <<?= $lien_page ? 'a href="' . e($lien_page) . '"' : 'div' ?> class="chat-qui">
    <?php if ($groupe): ?><span class="avatar avatar-groupe"><?= icon('users') ?></span><?php else: echo msg_avatar($autre ?? [], msg_en_ligne($psec)); endif; ?>
    <span class="msg-qui"><b><?= e($titre) ?></b><small class="chat-presence<?= (!$groupe && msg_en_ligne($psec)) ? ' on' : '' ?>"><?= $groupe ? count($membres) . ' membres' : e(msg_presence_libelle($psec)) ?></small></span>
    </<?= $lien_page ? 'a' : 'div' ?>>
    <?php if ($groupe): ?><a class="btn btn-sm btn-light" href="#membres" aria-label="Membres"><?= icon('users') ?></a><?php endif; ?>
  </div>

  <div class="chat-fil" id="fil" data-dernier="<?= (int)$dernier ?>">
    <?php if (!$msgs): ?><p class="vide" id="fil-vide">Aucun message. Dis bonjour 👋</p><?php endif; ?>
    <?php foreach ($msgs as $m) echo msg_bulle($m, $moi, $groupe); ?>
  </div>

  <?php if ($peut_ecrire): ?>
  <form class="chat-saisie" method="post" enctype="multipart/form-data" data-chat-form data-libre><?= csrf_field() ?>
    <input type="hidden" name="action" value="envoyer">
    <label class="chat-photo" title="Photo"><?= icon('camera') ?><input type="file" name="image" accept="image/*"></label>
    <div class="chat-pill"><textarea name="texte" rows="1" maxlength="2000" placeholder="Message" aria-label="Message"></textarea><button type="button" class="chat-emoji" aria-label="Émojis">😊</button></div>
    <button class="chat-envoi" type="submit" aria-label="Envoyer"><span class="ce-pouce">👍</span><span class="ce-fleche"><?= icon('arrow') ?></span></button>
  </form>
  <p class="aide chat-info" hidden></p>
  <?php else: ?><p class="aide">Vous n'êtes plus en contact : tu ne peux plus écrire ici.</p><?php endif; ?>
</div>

<?php if ($groupe): ?>
<div class="card mt" id="membres"><h2><?= icon('users') ?> Membres du groupe</h2>
  <?php foreach ($membres as $m): ?>
  <div class="msg-ligne"><?= avatar($m) ?><div class="msg-qui"><b><?= e($m['prenom'] . ' ' . $m['nom']) ?><?= (int)$m['id'] === $moi ? ' (moi)' : '' ?></b><small><?= $m['role'] === 'admin' ? 'Administrateur du groupe' : 'Membre' ?></small></div>
    <?php if ($c['mon_role'] === 'admin' && (int)$m['id'] !== $moi): ?><form method="post" class="msg-btns"><?= csrf_field() ?><input type="hidden" name="action" value="retirer"><input type="hidden" name="cible" value="<?= (int)$m['id'] ?>"><button class="btn btn-sm btn-light" data-confirm="Retirer ce membre ?"><?= icon('x') ?></button></form><?php endif; ?></div>
  <?php endforeach; ?>
  <?php if ($c['mon_role'] === 'admin'): $amis = msg_amis($moi); $deja = array_column($membres, 'id'); $dispo = array_filter($amis, fn($a) => !in_array($a['id'], $deja)); if ($dispo): ?>
  <form method="post" class="mt"><?= csrf_field() ?><input type="hidden" name="action" value="ajouter"><p class="aide">Ajouter des amis :</p>
    <div class="msg-choix"><?php foreach ($dispo as $a): ?><label class="msg-case"><input type="checkbox" name="membres[]" value="<?= (int)$a['id'] ?>"> <?= e($a['prenom'] . ' ' . $a['nom']) ?></label><?php endforeach; ?></div>
    <button class="btn btn-sm mt"><?= icon('plus') ?> Ajouter</button></form><?php endif; endif; ?>
  <form method="post" class="mt"><?= csrf_field() ?><input type="hidden" name="action" value="quitter"><button class="btn btn-sm btn-light" data-confirm="Quitter ce groupe ?">Quitter le groupe</button></form>
</div>
<?php endif; ?>

<form method="post" id="form-signaler" hidden><?= csrf_field() ?><input type="hidden" name="action" value="signaler"><input type="hidden" name="mid" id="signaler-mid"><input type="hidden" name="motif" value="Signalé depuis la discussion"></form>
<?php require __DIR__ . '/../includes/footer.php'; ?>
