<?php
/** etudiant/discussion.php — Une discussion (à deux ou en groupe). Rafraîchie en direct par assets/app.js. */
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/messagerie.php';
require_once __DIR__ . '/../includes/uploads.php';
$u = require_role('etudiant', 'enseignant');
$pdo = db();
msg_sur(fn() => msg_colonnes());
$moi = (int)$u['id'];
$cid = (int)get_str('id');
$c = msg_sur(fn() => msg_membre($cid, $moi));
if (!$c) { flash('err', 'Discussion introuvable.'); redirect('etudiant/messages.php'); }
$groupe = $c['type'] === 'groupe';

/** HTML d'un message. */
function msg_bulle(array $m, int $moi, bool $groupe): string
{
    $mien = (int)$m['auteur_id'] === $moi;
    $sup = !empty($m['supprime']);
    $h = '<div class="bulle-ligne ' . ($mien ? 'moi' : 'autre') . ($sup ? ' supprime' : '') . '" data-mid="' . (int)$m['id'] . '" data-au="' . (int)$m['auteur_id'] . '" data-t="' . e(substr((string)$m['cree_le'], 0, 16)) . '" data-nom="' . e(trim(($m['prenom'] ?? '') . ' ' . ($m['nom'] ?? ''))) . '"'
        . ($sup ? '' : ' data-brut="' . e((string)$m['texte']) . '"') . ' data-modifiable="' . ($mien && !$sup && $m['texte'] !== null && $m['texte'] !== '' && !empty($m['modifiable']) ? '1' : '0') . '"><span class="bulle-av">' . avatar(['prenom' => $m['prenom'] ?? '', 'nom' => $m['nom'] ?? '', 'photo' => $m['photo'] ?? null], 'avatar-sm') . '</span><div class="bulle">';
    if ($groupe && !$mien) $h .= '<b class="bulle-nom">' . e($m['prenom'] . ' ' . $m['nom']) . '</b>';
    if (!$sup && !empty($m['reponse_a'])) {
        $qn = (int)($m['rep_auteur'] ?? 0) === $moi ? 'Toi' : (string)($m['rep_nom'] ?? '');
        $qt = !empty($m['rep_sup']) ? '🚫 Message supprimé' : (($m['rep_texte'] ?? '') !== '' ? mb_strimwidth((string)$m['rep_texte'], 0, 90, '…') : ($m['rep_image'] ? '📷 Photo' : 'Message'));
        $h .= '<button type="button" class="bulle-cite' . ((int)($m['rep_auteur'] ?? 0) === $moi ? ' cite-moi' : '') . '" data-cite="' . (int)$m['reponse_a'] . '"><b>' . e($qn) . '</b><span>' . e($qt) . '</span></button>';
    }
    if ($sup) {
        $h .= '<span class="bulle-texte bulle-sup">🚫 ' . ($mien ? 'Tu as supprimé ce message' : 'Message supprimé') . '</span>';
    } else {
        if ($m['image']) $h .= '<a href="' . e(url('fichier_message.php?id=' . (int)$m['id'])) . '" data-dur><img class="bulle-img" loading="lazy" src="' . e(url('fichier_message.php?id=' . (int)$m['id'])) . '" alt="Photo envoyée"></a>';
        if ($m['texte'] !== null && $m['texte'] !== '') $h .= '<span class="bulle-texte">' . nl2br(e($m['texte'])) . '</span>';
    }
    $h .= '<span class="bulle-meta">' . (!$sup && !empty($m['modifie_le']) ? 'modifié · ' : '') . e(msg_heure($m['cree_le']));
    if ($mien && !$sup) { $et = msg_etat($m); $h .= ' <span class="coches c' . $et . '" data-coches title="' . ['Envoyé', 'Reçu', 'Lu'][$et] . '">' . ($et ? '✓✓' : '✓') . '</span>'; }
    $h .= '</span>';
    if (!$sup && !empty($m['reacs'])) {
        $cpt = []; $mes = [];
        foreach (explode(',', (string)$m['reacs']) as $x) {
            [$uid, $emo] = array_pad(explode(':', $x, 2), 2, '');
            if ($emo === '') continue;
            $cpt[$emo] = ($cpt[$emo] ?? 0) + 1;
            if ((int)$uid === $moi) $mes[$emo] = true;
        }
        arsort($cpt);
        $h .= '<span class="bulle-reacs">';
        foreach ($cpt as $emo => $n) $h .= '<button type="button" class="bulle-reac' . (isset($mes[$emo]) ? ' mienne' : '') . '" data-reac="' . e($emo) . '">' . e($emo) . ($n > 1 ? ' <i>' . $n . '</i>' : '') . '</button>';
        $h .= '</span>';
    }
    return $h . '</div></div>';
}

/** Un message (avec coches) pour le renvoyer après modification / suppression. */
function msg_un(int $mid, int $cid): ?array
{
    $st = db()->prepare('SELECT m.*, u.prenom, u.nom, u.photo, ' . MSG_SQL_ETAT . ' FROM messages_prives m JOIN users u ON u.id = m.auteur_id WHERE m.id = ? AND m.conversation_id = ?');
    $st->execute([$mid, $cid]);
    return $st->fetch() ?: null;
}

/** Messages après $apres, avec nom de l'auteur ; marque la discussion comme lue. */
function msg_nouveaux(int $cid, int $moi, int $apres): array
{
    $st = db()->prepare('SELECT m.*, u.prenom, u.nom, u.photo, ' . MSG_SQL_ETAT . ' FROM messages_prives m JOIN users u ON u.id = m.auteur_id WHERE m.conversation_id = ? AND m.id > ? ORDER BY m.id ASC LIMIT 100');
    $st->execute([$cid, $apres]);
    $r = $st->fetchAll();
    if ($r) db()->prepare('UPDATE conversation_membres SET lu_jusqua = GREATEST(lu_jusqua, ?) WHERE conversation_id = ? AND user_id = ?')->execute([(int)end($r)['id'], $cid, $moi]);
    return $r;
}

function msg_json(array $d): never
{
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    if (langue() === 'en') {
        if (isset($d['maj']) && is_array($d['maj'])) foreach ($d['maj'] as $i => $h) if (is_string($h)) $d['maj'][$i] = i18n_sortie($h);
        foreach (['html', 'erreur'] as $k) if (isset($d[$k]) && is_string($d[$k]) && $d[$k] !== '') $d[$k] = $k === 'html' ? i18n_sortie($d[$k]) : i18n_texte($d[$k], i18n_dico());
    }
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

/** Messages modifiés ou supprimés depuis le dernier passage + heure du serveur (pour le prochain passage). */
function msg_changes(int $cid, int $moi, bool $groupe, int $apres, string $depuis): array
{
    $now = (string)db()->query('SELECT NOW()')->fetchColumn();
    $maj = [];
    if (preg_match('/^\d{4}-\d\d-\d\d \d\d:\d\d:\d\d$/', $depuis)) {
        $st = db()->prepare('SELECT m.*, u.prenom, u.nom, u.photo, ' . MSG_SQL_ETAT . ' FROM messages_prives m JOIN users u ON u.id = m.auteur_id
            WHERE m.conversation_id = ? AND m.id <= ? AND ((m.modifie_le IS NOT NULL AND m.modifie_le > (? - INTERVAL 10 SECOND))
              OR EXISTS (SELECT 1 FROM messages_reactions x WHERE x.message_id = m.id AND x.maj_le > (? - INTERVAL 10 SECOND))) ORDER BY m.id LIMIT 50');
        $st->execute([$cid, $apres, $depuis, $depuis]);
        foreach ($st->fetchAll() as $m) $maj[] = msg_bulle($m, $moi, $groupe);
    }
    return ['maj' => $maj, 'now' => $now];
}

// ----- Interrogation en direct (GET ?json=1&apres=ID) -----
if ($_SERVER['REQUEST_METHOD'] === 'GET' && get_str('json') === '1') {
    $nouveaux = msg_nouveaux($cid, $moi, (int)get_str('apres'));
    $h = ''; $dernier = (int)get_str('apres');
    foreach ($nouveaux as $m) { $h .= msg_bulle($m, $moi, $groupe); $dernier = (int)$m['id']; }
    presence_maj($moi, 15);
    msg_json(['html' => $h, 'dernier' => $dernier] + msg_live($cid, $moi, $groupe) + msg_changes($cid, $moi, $groupe, (int)get_str('apres'), get_str('depuis')));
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
                if (!msg_peut_ecrire($moi, (int)$autre->fetchColumn())) throw new RuntimeException('Vous n\'êtes plus en contact : tu ne peux plus écrire dans cette discussion.');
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
            // Anti-doublon : un même envoi (identifiant « cid ») renvoyé après une coupure réseau n'est enregistré qu'une fois
            $cle_envoi = preg_replace('/[^a-z0-9]/', '', strtolower(post('cid')));
            $deja = false;
            if ($cle_envoi !== '') {
                $pdo->exec('CREATE TABLE IF NOT EXISTS messages_cid (cid VARCHAR(40) NOT NULL PRIMARY KEY, auteur_id INT NOT NULL, cree_le TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP)');
                $ins = $pdo->prepare('INSERT IGNORE INTO messages_cid (cid, auteur_id) VALUES (?, ?)');
                $ins->execute([substr($cle_envoi, 0, 40), $moi]);
                $deja = $ins->rowCount() === 0;
                if (mt_rand(1, 60) === 1) $pdo->exec('DELETE FROM messages_cid WHERE cree_le < (NOW() - INTERVAL 1 DAY)');
            }
            if (!$deja) msg_envoyer($cid, $moi, $texte, $image, (int)post('reponse') ?: null);
            if ($ajax) {
                $nouveaux = msg_nouveaux($cid, $moi, (int)post('apres'));
                $h = ''; $dernier = (int)post('apres');
                foreach ($nouveaux as $m) { $h .= msg_bulle($m, $moi, $groupe); $dernier = (int)$m['id']; }
                msg_json(['ok' => true, 'html' => $h, 'dernier' => $dernier] + msg_live($cid, $moi, $groupe));
            }
        } elseif ($action === 'modifier' || $action === 'supprimer') {
            $mid = (int)post('mid');
            $st = $pdo->prepare('SELECT * FROM messages_prives WHERE id = ? AND conversation_id = ? AND auteur_id = ? AND supprime = 0');
            $st->execute([$mid, $cid, $moi]);
            if (!($m = $st->fetch())) throw new RuntimeException('Message introuvable.');
            if ($action === 'modifier') {
                $texte = trim(str_replace("\r", '', post('texte')));
                if ($texte === '') throw new RuntimeException('Le message ne peut pas être vide : utilise « Supprimer » pour l\'enlever.');
                if (mb_strlen($texte) > 2000) throw new RuntimeException('Message trop long (2000 caractères maximum).');
                $ok = $pdo->prepare('UPDATE messages_prives SET texte = ?, modifie_le = NOW() WHERE id = ? AND cree_le > (NOW() - INTERVAL 30 MINUTE)');
                $ok->execute([$texte, $mid]);
                if (!$ok->rowCount()) throw new RuntimeException('Tu ne peux modifier un message que pendant 30 minutes. Tu peux encore le supprimer.');
            } else {
                $signale = $pdo->prepare('SELECT 1 FROM messages_signales WHERE message_id = ? LIMIT 1');
                $signale->execute([$mid]);
                $garde = (bool)$signale->fetchColumn();      // message déjà signalé : la photo reste pour l'administration (preuve)
                $pdo->prepare('UPDATE messages_prives SET supprime = 1, modifie_le = NOW(), texte = ' . ($garde ? 'texte' : 'NULL') . ($garde ? '' : ', image = NULL') . ' WHERE id = ?')->execute([$mid]);
                if (!$garde && $m['image']) supprimer_fichier('storage/messages/' . $m['image']);
            }
            if ($ajax) {
                $n = msg_un($mid, $cid);
                msg_json(['ok' => true, 'html' => $n ? msg_bulle($n, $moi, $groupe) : '', 'mid' => $mid]);
            }
        } elseif ($action === 'reagir') {
            $mid = (int)post('mid'); $emo = post('emoji');
            if (!in_array($emo, MSG_REACTIONS, true)) throw new RuntimeException('Réaction invalide.');
            $st = $pdo->prepare('SELECT id FROM messages_prives WHERE id = ? AND conversation_id = ? AND supprime = 0');
            $st->execute([$mid, $cid]);
            if (!$st->fetchColumn()) throw new RuntimeException('Message introuvable.');
            $cur = $pdo->prepare('SELECT emoji FROM messages_reactions WHERE message_id = ? AND user_id = ?');
            $cur->execute([$mid, $moi]);
            $nouveau = ($cur->fetchColumn() === $emo) ? '' : $emo;   // même émoji = on retire sa réaction
            $pdo->prepare('INSERT INTO messages_reactions (message_id, user_id, emoji, maj_le) VALUES (?,?,?,NOW()) ON DUPLICATE KEY UPDATE emoji = VALUES(emoji), maj_le = NOW()')->execute([$mid, $moi, $nouveau]);
            $n = msg_un($mid, $cid);
            msg_json(['ok' => true, 'html' => $n ? msg_bulle($n, $moi, $groupe) : '', 'mid' => $mid]);
        } elseif ($action === 'signaler') {
            $mid = (int)post('mid');
            $st = $pdo->prepare('SELECT * FROM messages_prives WHERE id = ? AND conversation_id = ? AND auteur_id <> ? AND supprime = 0');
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
    } catch (Throwable $ex) {      // erreur technique : on la note (Admin → Journal) et on répond proprement
        if ($image) supprimer_fichier('storage/messages/' . $image);
        journaliser('erreur_messagerie', $action . ' | ' . get_class($ex) . ' : ' . mb_substr($ex->getMessage(), 0, 300), $moi);
        if ($ajax) msg_json(['ok' => false, 'erreur' => 'Petit problème du serveur, réessaie dans un instant.', 'technique' => true]);
        flash('err', 'Petit problème du serveur, réessaie.');
    }
    redirect('etudiant/discussion.php?id=' . $cid);
}

// ----- Affichage -----
$derniers = $pdo->prepare('SELECT * FROM (SELECT m.*, u.prenom, u.nom, u.photo, ' . MSG_SQL_ETAT . ' FROM messages_prives m JOIN users u ON u.id = m.auteur_id WHERE m.conversation_id = ? ORDER BY m.id DESC LIMIT 60) t ORDER BY id ASC');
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
// Colonnes « ChatFlow » (PC) : liste à gauche, infos du contact à droite
$cf_convs = msg_liste_convs($moi);
$cf_pres = presence_de(array_filter(array_merge(array_column($cf_convs, 'aid'), $autre ? [(int)$autre['id']] : [])));
$cf_info = null; $cf_note = null;
if (!$groupe && $autre) {
    $q = $pdo->prepare('SELECT f.code, f.nom AS filiere, e.niveau FROM etudiants e JOIN filieres f ON f.id = e.filiere_id WHERE e.user_id = ?');
    $q->execute([(int)$autre['id']]); $cf_info = $q->fetch() ?: null;
    try { $q = $pdo->prepare('SELECT texte FROM messagerie_notes WHERE user_id = ? AND cree_le > (NOW() - INTERVAL 24 HOUR)'); $q->execute([(int)$autre['id']]); $cf_note = $q->fetchColumn() ?: null; } catch (Throwable $e) {}
}
$q = $pdo->prepare('SELECT id FROM messages_prives WHERE conversation_id = ? AND image IS NOT NULL AND supprime = 0 ORDER BY id DESC LIMIT 6');
$q->execute([$cid]); $cf_medias = $q->fetchAll(PDO::FETCH_COLUMN);
$cf_nb_medias = 0;
$peut_ecrire = $groupe || ($autre && msg_peut_ecrire($moi, (int)$autre['id']));

presence_maj($moi, 15);
$titre_page = $titre;
require __DIR__ . '/../includes/header.php';
?>
<style>.bottom-nav{display:none}.main{padding-bottom:0}.page-head{display:none}</style>
<div class="cf cf-discussion">
<aside class="cf-liste"><div class="msgr">
  <form method="get" class="msgr-recherche" action="<?= e(url('etudiant/messages.php')) ?>"><span class="msgr-loupe"><?= icon('search') ?></span><input type="search" name="q" placeholder="Chercher un camarade" minlength="2" autocomplete="off" aria-label="Rechercher un camarade"></form>
  <div class="msgr-section"><h3>Discussions récentes</h3><a href="<?= e(url('etudiant/messages.php')) ?>">Tout voir</a></div>
  <div class="msgr-liste"><?= msg_html_convs($cf_convs, $moi, $cf_pres, (int)$cid) ?></div>
</div></aside>
<div class="cf-centre">
<div class="chat" data-chat="<?= (int)$cid ?>" data-url="<?= e(url('etudiant/discussion.php?id=' . $cid)) ?>">
  <div class="chat-tete">
    <a class="btn btn-sm btn-light" href="<?= e(url('etudiant/messages.php')) ?>" aria-label="Retour"><?= icon('chevron-l') ?></a>
    <?php $psec = (!$groupe && $autre) ? ($cf_pres[(int)$autre['id']] ?? null) : null; ?>
    <?php $lien_page = (!$groupe && $autre) ? url('membre.php?id=' . (int)$autre['id']) : ''; ?>
    <<?= $lien_page ? 'a href="' . e($lien_page) . '"' : 'div' ?> class="chat-qui">
    <?php if ($groupe): ?><span class="avatar avatar-groupe"><?= icon('users') ?></span><?php else: echo msg_avatar($autre ?? [], msg_en_ligne($psec)); endif; ?>
    <span class="msg-qui"><b><?= e($titre) ?></b><small class="chat-presence<?= (!$groupe && msg_en_ligne($psec)) ? ' on' : '' ?>"><?= $groupe ? count($membres) . ' membres' : e(msg_presence_libelle($psec)) ?></small></span>
    </<?= $lien_page ? 'a' : 'div' ?>>
    <?php if ($groupe): ?><a class="btn btn-sm btn-light" href="#membres" data-membres aria-label="Membres"><?= icon('users') ?></a><?php endif; ?>
  </div>

  <div class="chat-fil" id="fil" data-dernier="<?= (int)$dernier ?>" data-depuis="<?= e((string)$pdo->query('SELECT NOW()')->fetchColumn()) ?>">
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
</div>
<aside class="cf-info">
  <div class="cf-carte cf-profil">
    <?php if ($groupe): ?><span class="avatar avatar-groupe cf-grand"><?= icon('users') ?></span><?php else: echo msg_avatar($autre ?? [], msg_en_ligne($psec), 'cf-grand'); endif; ?>
    <h3><?= e($titre) ?></h3>
    <small class="<?= (!$groupe && msg_en_ligne($psec)) ? 'cf-on' : '' ?>"><?= $groupe ? count($membres) . ' membres' : e(msg_presence_libelle($psec)) ?></small>
    <?php if ($lien_page): ?><a class="btn btn-sm" href="<?= e($lien_page) ?>"><?= icon('user') ?> Voir le profil</a><?php endif; ?>
  </div>
  <?php if (!$groupe && ($cf_info || $cf_note)): ?>
  <div class="cf-carte"><h4>À propos</h4>
    <?php if ($cf_info): ?><p><b><?= e($cf_info['code']) ?></b> · <?= e($cf_info['niveau']) ?><br><small class="muted"><?= e($cf_info['filiere']) ?></small></p><?php endif; ?>
    <?php if ($cf_note): ?><p class="cf-note">💬 <?= e($cf_note) ?></p><?php endif; ?>
  </div>
  <?php endif; ?>
  <?php if ($groupe): ?>
  <div class="cf-carte"><h4>Membres</h4>
    <?php foreach (array_slice($membres, 0, 8) as $m): ?><div class="cf-membre"><?= avatar($m, 'avatar-sm') ?><span><?= e($m['prenom'] . ' ' . $m['nom']) ?><?= (int)$m['id'] === $moi ? ' (moi)' : '' ?></span><?php if ($m['role'] === 'admin'): ?><small>admin</small><?php endif; ?></div><?php endforeach; ?>
    <?php if (count($membres) > 8): ?><small class="muted">+ <?= count($membres) - 8 ?> autres</small><?php endif; ?>
    <a class="btn btn-sm btn-light" href="#membres" data-membres>Gérer les membres</a>
  </div>
  <?php endif; ?>
  <div class="cf-carte"><h4>Photos partagées <?php if ($cf_nb_medias): ?><small class="muted">(<?= $cf_nb_medias ?>)</small><?php endif; ?></h4>
    <?php if (!$cf_medias): ?><p class="aide">Aucune photo pour le moment.</p><?php else: ?>
    <div class="cf-medias"><?php foreach ($cf_medias as $mid): ?><a href="<?= e(url('fichier_message.php?id=' . (int)$mid)) ?>" data-dur><img loading="lazy" src="<?= e(url('fichier_message.php?id=' . (int)$mid)) ?>" alt="Photo partagée"></a><?php endforeach; ?></div><?php endif; ?>
  </div>
  <div class="cf-carte"><h4>Astuce</h4><p class="aide">Appuie longtemps sur un message pour réagir, répondre, copier, modifier ou signaler.</p></div>
</aside>
</div>

<?php if ($groupe): ?>
<div class="card mt" id="membres"><a class="btn btn-sm btn-light chat-retour-membres" href="#" data-retour-chat><?= icon('chevron-l') ?> Retour à la discussion</a><h2><?= icon('users') ?> Membres du groupe</h2>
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
