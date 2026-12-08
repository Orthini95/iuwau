<?php
/**
 * fil.php (includes) — Fil d'actualité : publications, photos, réactions, commentaires, anonymat, profils publics.
 * Visible par tous les étudiants et enseignants connectés. Les tables se créent seules au premier usage.
 * Anonymat : les autres membres ne voient jamais l'auteur ; l'administration le voit (modération).
 */
require_once __DIR__ . '/messagerie.php';

const FIL_SQL = [
"CREATE TABLE IF NOT EXISTS fil_posts (
  id INT AUTO_INCREMENT PRIMARY KEY, auteur_id INT NOT NULL,
  texte TEXT NULL, image VARCHAR(120) NULL, anonyme TINYINT(1) NOT NULL DEFAULT 0,
  supprime TINYINT(1) NOT NULL DEFAULT 0, cree_le TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  KEY k_date (supprime, id), KEY k_auteur (auteur_id, id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
"CREATE TABLE IF NOT EXISTS fil_reactions (
  post_id INT NOT NULL, user_id INT NOT NULL, type VARCHAR(10) NOT NULL,
  PRIMARY KEY (post_id, user_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
"CREATE TABLE IF NOT EXISTS fil_commentaires (
  id INT AUTO_INCREMENT PRIMARY KEY, post_id INT NOT NULL, parent_id INT NULL, auteur_id INT NOT NULL,
  texte VARCHAR(1000) NOT NULL, anonyme TINYINT(1) NOT NULL DEFAULT 0,
  supprime TINYINT(1) NOT NULL DEFAULT 0, cree_le TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  KEY k_post (post_id, id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
"CREATE TABLE IF NOT EXISTS fil_signalements (
  id INT AUTO_INCREMENT PRIMARY KEY, cible ENUM('post','commentaire') NOT NULL, cible_id INT NOT NULL,
  signale_par INT NOT NULL, motif VARCHAR(200) NULL, traite TINYINT(1) NOT NULL DEFAULT 0,
  cree_le TIMESTAMP DEFAULT CURRENT_TIMESTAMP, UNIQUE KEY uq (cible, cible_id, signale_par)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
"CREATE TABLE IF NOT EXISTS profils (
  user_id INT NOT NULL PRIMARY KEY,
  a_propos VARCHAR(500) NULL, ville VARCHAR(80) NULL, interets VARCHAR(200) NULL,
  vis_filiere ENUM('tous','amis','moi') NOT NULL DEFAULT 'tous',
  vis_apropos ENUM('tous','amis','moi') NOT NULL DEFAULT 'tous',
  vis_ville ENUM('tous','amis','moi') NOT NULL DEFAULT 'amis',
  vis_interets ENUM('tous','amis','moi') NOT NULL DEFAULT 'tous'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
];

const FIL_REACTIONS = ['like' => '👍', 'coeur' => '❤️', 'rire' => '😂', 'wow' => '😮', 'triste' => '😢'];
const FIL_VISIBILITES = ['tous' => 'Tout le monde', 'amis' => 'Mes amis', 'moi' => 'Moi seul(e)'];

function fil_installer(): void { foreach (FIL_SQL as $q) db()->exec($q); }

function fil_sur(callable $f)
{
    try { return $f(); }
    catch (PDOException $ex) {
        if ($ex->getCode() !== '42S02') throw $ex;
        fil_installer();
        try { msg_installer(); } catch (Throwable $e) {}
        return $f();
    }
}

/** Utilisateur autorisé à utiliser le fil : étudiants et enseignants (compte actif). */
function fil_roles(): array { return ['etudiant', 'enseignant']; }

/** Ajoute (une seule fois) les colonnes « public » et « fond » aux publications. */
function fil_colonnes(): bool
{
    static $ok = null;
    if ($ok !== null) return $ok;
    if (!empty($_SESSION['_fil_col'])) return $ok = true;
    try {
        if (!db()->query("SHOW COLUMNS FROM fil_posts LIKE 'fond'")->fetch()) {
            db()->exec('ALTER TABLE fil_posts ADD COLUMN fond TINYINT NOT NULL DEFAULT 0, ADD COLUMN cache_profs TINYINT(1) NOT NULL DEFAULT 0, ADD COLUMN cache_admin TINYINT(1) NOT NULL DEFAULT 0');
        }
        $_SESSION['_fil_col'] = 1;
        return $ok = true;
    } catch (PDOException $e) {
        return $ok = false;   // table pas encore créée : fil_sur() l'installera, la prochaine page migrera
    }
}

/** Lignes SQL communes : posts avec auteur, compteurs et ma réaction. Les publications cachées aux professeurs / à l'administration disparaissent pour eux (sauf l'auteur). */
function fil_select_posts(): string
{
    $aud = '';
    if (fil_colonnes()) {
        $r = $_SESSION['user']['role'] ?? '';
        if ($r === 'enseignant') $aud = ' AND (p.cache_profs = 0 OR p.auteur_id = :moi)';
        elseif ($r === 'admin') $aud = ' AND p.cache_admin = 0';
    }
    return "SELECT p.*, u.prenom, u.nom, u.photo, u.role,
        (SELECT COUNT(*) FROM fil_reactions r WHERE r.post_id = p.id) AS nb_reac,
        (SELECT COUNT(*) FROM fil_commentaires c WHERE c.post_id = p.id AND c.supprime = 0) AS nb_com,
        (SELECT r.type FROM fil_reactions r WHERE r.post_id = p.id AND r.user_id = :moi) AS ma_reac
      FROM fil_posts p JOIN users u ON u.id = p.auteur_id$aud ";
}

/** Compteurs par type pour une liste de posts : [post_id => [type => n]]. */
function fil_compteurs(array $ids): array
{
    if (!$ids) return [];
    $in = implode(',', array_map('intval', $ids));
    $r = [];
    foreach (db()->query("SELECT post_id, type, COUNT(*) n FROM fil_reactions WHERE post_id IN ($in) GROUP BY post_id, type")->fetchAll() as $x) $r[(int)$x['post_id']][$x['type']] = (int)$x['n'];
    return $r;
}

function fil_ago(string $dt): string
{
    $s = time() - strtotime($dt);
    if ($s < 60) return 'à l\'instant';
    if ($s < 3600) return 'il y a ' . floor($s / 60) . ' min';
    if ($s < 86400) return 'il y a ' . floor($s / 3600) . ' h';
    if ($s < 7 * 86400) return 'il y a ' . floor($s / 86400) . ' j';
    return date_fr(substr($dt, 0, 10));
}

/** Avatar + nom de l'auteur (ou « Anonyme »). $admin : voit le vrai auteur. */
function fil_auteur_html(array $p, bool $admin = false): string
{
    if (!empty($p['anonyme'])) {
        $h = '<span class="avatar avatar-anonyme">' . icon('eye-slash') . '</span><div class="msg-qui"><b>Anonyme</b><small>' . e(fil_ago($p['cree_le'])) . '</small>';
        if ($admin) $h .= '<small class="admin-vrai">Auteur réel : ' . e($p['prenom'] . ' ' . $p['nom']) . '</small>';
        return $h . '</div>';
    }
    $lien = e(url('membre.php?id=' . (int)$p['auteur_id']));
    $role = ($p['role'] ?? '') === 'enseignant' ? ' <span class="badge">Enseignant</span>' : '';
    if ($admin) return '<span class="fil-av">' . avatar($p) . '</span><div class="msg-qui"><b>' . e($p['prenom'] . ' ' . $p['nom']) . '</b><small>' . e(fil_ago($p['cree_le'])) . '</small></div>';   // la modération ne consulte pas les profils sociaux (page réservée aux étudiants/enseignants)
    return '<a href="' . $lien . '" class="fil-av">' . avatar($p) . '</a><div class="msg-qui"><a href="' . $lien . '"><b>' . e($p['prenom'] . ' ' . $p['nom']) . '</b></a><small>' . e(fil_ago($p['cree_le'])) . $role . ((!empty($p['cache_profs']) || !empty($p['cache_admin'])) ? ' · <span title="Visibilité restreinte">' . icon('lock') . '</span>' : '') . '</small></div>';
}

/** Carte d'une publication. $detail : page de la publication (commentaires affichés dessous). */
function fil_carte(array $p, int $moi, array $comp, bool $admin = false, bool $detail = false): string
{
    $id = (int)$p['id'];
    $retour = e(basename($_SERVER['SCRIPT_NAME'] ?? 'fil.php'));
    $h = '<article class="fil-post card" id="post-' . $id . '"><div class="fil-tete">' . fil_auteur_html($p, $admin);
    // Menu « ••• » : supprimer (auteur / admin) ou signaler
    $menu = '';
    if ($admin) {
        $menu = '<form method="post" action="' . e(url('admin/fil.php')) . '">' . csrf_field() . '<input type="hidden" name="action" value="supprimer_post"><input type="hidden" name="id" value="' . $id . '"><button data-confirm="Supprimer cette publication ?" data-titre="Supprimer ?" data-oui="Supprimer">' . icon('trash') . ' Supprimer</button></form>';
    } elseif ((int)$p['auteur_id'] === $moi) {
        $menu = '<form method="post" action="' . e(url('fil.php')) . '">' . csrf_field() . '<input type="hidden" name="action" value="supprimer"><input type="hidden" name="id" value="' . $id . '"><input type="hidden" name="retour" value="' . $retour . '"><input type="hidden" name="membre" value="' . (int)$p['auteur_id'] . '"><button data-confirm="Supprimer cette publication ?" data-titre="Supprimer ?" data-oui="Supprimer">' . icon('trash') . ' Supprimer</button></form>';
    } else {
        $menu = '<form method="post" action="' . e(url('fil.php')) . '">' . csrf_field() . '<input type="hidden" name="action" value="signaler"><input type="hidden" name="cible" value="post"><input type="hidden" name="id" value="' . $id . '"><input type="hidden" name="retour" value="' . $retour . '"><input type="hidden" name="membre" value="' . (int)$p['auteur_id'] . '"><button data-confirm="Il sera transmis à l\'administration." data-titre="Signaler cette publication ?" data-oui="Signaler">' . icon('triangle-exclamation') . ' Signaler</button></form>';
    }
    $h .= '<details class="fil-menu"><summary aria-label="Options">•••</summary><div class="fil-menu-liste">' . $menu . '</div></details></div>';

    $texte = (string)($p['texte'] ?? '');
    $fd = (int)($p['fond'] ?? 0);
    if ($texte !== '' && !$p['image'] && (($fd === 0 && mb_strlen($texte) < 110) || ($fd > 0 && mb_strlen($texte) < 260)) && substr_count($texte, "\n") < 5) {
        $h .= '<div class="fil-affiche bgf-' . ($fd > 0 ? $fd - 1 : $id % 6) . '"><p>' . nl2br(e($texte)) . '</p></div>';       // texte court seul : grande affiche colorée
    } elseif ($texte !== '') {
        $h .= '<p class="fil-texte">' . nl2br(e($texte)) . '</p>';
    }
    if ($p['image']) $h .= '<a href="' . e(url('fichier_fil.php?id=' . $id)) . '" data-zoom="' . e(url('fichier_fil.php?id=' . $id)) . '"><img class="fil-img" loading="lazy" src="' . e(url('fichier_fil.php?id=' . $id)) . '" alt="Photo de la publication"></a>';

    $c = $comp[$id] ?? [];
    $total = array_sum($c);
    $nb = (int)$p['nb_com'];
    arsort($c);
    $emos = '';
    foreach (array_slice(array_keys(array_filter($c)), 0, 3) as $t) $emos .= '<i>' . FIL_REACTIONS[$t] . '</i>';
    $h .= '<div class="fil-resume" data-post="' . $id . '"><button type="button" class="fil-qui" data-qui="' . $id . '" aria-label="Voir qui a réagi"><span class="fil-emos">' . $emos . '</span><span class="fil-total">' . ($total ?: '') . '</span></button>'
        . ($admin ? '<span class="fil-nbcom">' . ($nb ? $nb . ' commentaire' . ($nb > 1 ? 's' : '') : '') . '</span>' : '<a class="fil-nbcom" href="' . e(url('publication.php?id=' . $id)) . '">' . ($nb ? $nb . ' commentaire' . ($nb > 1 ? 's' : '') : 'Commenter') . '</a>') . '</div>';

    $ma = (string)($p['ma_reac'] ?? '');
    $dis = $admin ? ' disabled' : '';
    $h .= '<div class="fil-bas"><div class="fil-actions" data-post="' . $id . '">'
        . '<button type="button"' . $dis . ' class="fil-act fil-aime' . ($ma ? ' actif' : '') . '" data-reagir="' . ($ma ?: 'like') . '" data-like="1"><i>' . ($ma ? FIL_REACTIONS[$ma] : '👍') . '</i> J\'aime</button>'
        . ($admin ? '' : '<a class="fil-act" href="' . e(url('publication.php?id=' . $id)) . '"><i>' . icon('chat') . '</i> Commenter</a>')
        . '<button type="button"' . $dis . ' class="fil-act" data-picker="1"><i>😀</i> Réagir</button></div>';
    $h .= '<div class="fil-picker" data-post="' . $id . '" hidden>';
    foreach (FIL_REACTIONS as $t => $emo) {
        $h .= '<button type="button"' . $dis . ' class="fil-reac' . ($ma === $t ? ' actif' : '') . '" data-reagir="' . $t . '" data-emo="' . $emo . '" aria-label="' . e($t) . '">' . $emo . '<span>' . (($c[$t] ?? 0) ?: '') . '</span></button>';
    }
    return $h . '</div></div></article>';
}

/** Traite tous les envois de formulaire du fil. Retourne vers la page d'origine. */
function fil_traiter_post(array $u): void
{
    $moi = (int)$u['id']; $admin = $u['role'] === 'admin';
    $action = post('action');
    $ajax = ($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') === 'iuwau-fil';
    $retour = 'fil.php';
    if (preg_match('/^(fil|publication|membre)\.php$/', post('retour'))) $retour = post('retour');
    if ($retour === 'publication.php') $retour .= '?id=' . (int)post('post_id', post('id'));
    elseif ($retour === 'membre.php') $retour .= '?id=' . (int)post('membre');
    $pdo = db(); $image = null;
    try {
        fil_sur(function () use ($pdo, $u, $moi, $admin, $action, &$image, $ajax) {
            if ($action === 'publier') {
                $texte = trim(str_replace("\r", '', post('texte')));
                if (mb_strlen($texte) > 3000) throw new RuntimeException('Texte trop long (3000 caractères maximum).');
                $lim = $pdo->prepare('SELECT COUNT(*) FROM fil_posts WHERE auteur_id = ? AND cree_le > (NOW() - INTERVAL 1 HOUR)');
                $lim->execute([$moi]);
                if ($lim->fetchColumn() >= 10) throw new RuntimeException('Tu as déjà publié 10 fois cette heure. Réessaie un peu plus tard.');
                if (upload_present('image')) {
                    $nom = upload_nom();
                    $ext = enregistrer_document('image', 'storage/fil', $nom, 'Envoie une photo (JPG, PNG, HEIC…).');
                    if ($ext === 'pdf') { supprimer_fichier("storage/fil/$nom.pdf"); throw new RuntimeException('Seules les photos sont acceptées (pas de PDF ni de vidéo).'); }
                    $image = "$nom.$ext";
                }
                if ($texte === '' && $image === null) throw new RuntimeException('Écris quelque chose ou ajoute une photo.');
                $fond = max(0, min(10, (int)post("fond")));
                if (fil_colonnes()) {
                    $pdo->prepare('INSERT INTO fil_posts (auteur_id, texte, image, anonyme, fond, cache_profs, cache_admin) VALUES (?,?,?,?,?,?,?)')
                        ->execute([$moi, $texte !== '' ? $texte : null, $image, post('anonyme') === '1' ? 1 : 0, $fond, post('cache_profs') === '1' ? 1 : 0, post('cache_admin') === '1' ? 1 : 0]);
                } else {
                    $pdo->prepare('INSERT INTO fil_posts (auteur_id, texte, image, anonyme) VALUES (?,?,?,?)')->execute([$moi, $texte !== '' ? $texte : null, $image, post('anonyme') === '1' ? 1 : 0]);
                }
                flash('ok', post('anonyme') === '1' ? 'Publié anonymement.' : 'Publication partagée.');
            } elseif ($action === 'supprimer') {
                $id = (int)post('id');
                $q = $pdo->prepare('UPDATE fil_posts SET supprime = 1 WHERE id = ?' . ($admin ? '' : ' AND auteur_id = ?'));
                $q->execute($admin ? [$id] : [$id, $moi]);
                if ($admin) journaliser('fil_suppression', 'post #' . $id, $moi);
                flash('ok', 'Publication supprimée.');
            } elseif ($action === 'reagir') {
                $id = (int)post('id'); $t = post('type');
                if (!isset(FIL_REACTIONS[$t])) throw new RuntimeException('Réaction inconnue.');
                $ex = $pdo->prepare('SELECT 1 FROM fil_posts WHERE id = ? AND supprime = 0'); $ex->execute([$id]);
                if (!$ex->fetchColumn()) throw new RuntimeException('Publication introuvable.');
                $cur = $pdo->prepare('SELECT type FROM fil_reactions WHERE post_id = ? AND user_id = ?'); $cur->execute([$id, $moi]);
                $actuel = $cur->fetchColumn();
                if ($actuel === $t) $pdo->prepare('DELETE FROM fil_reactions WHERE post_id = ? AND user_id = ?')->execute([$id, $moi]);
                else $pdo->prepare('REPLACE INTO fil_reactions (post_id, user_id, type) VALUES (?,?,?)')->execute([$id, $moi, $t]);
                if ($ajax) {
                    $c = fil_compteurs([$id])[$id] ?? [];
                    $mine = $actuel === $t ? '' : $t;
                    header('Content-Type: application/json; charset=utf-8'); header('Cache-Control: no-store');
                    echo json_encode(['ok' => true, 'compteurs' => (object)$c, 'moi' => $mine]);
                    exit;
                }
            } elseif ($action === 'commenter') {
                $pid = (int)post('post_id'); $texte = trim(str_replace("\r", '', post('texte'))); $parent = (int)post('parent_id');
                if ($texte === '' || mb_strlen($texte) > 1000) throw new RuntimeException('Écris un commentaire (1000 caractères maximum).');
                $ex = $pdo->prepare('SELECT auteur_id FROM fil_posts WHERE id = ? AND supprime = 0'); $ex->execute([$pid]);
                $auteur_post = $ex->fetchColumn();
                if (!$auteur_post) throw new RuntimeException('Publication introuvable.');
                $lim = $pdo->prepare('SELECT COUNT(*) FROM fil_commentaires WHERE auteur_id = ? AND cree_le > (NOW() - INTERVAL 10 MINUTE)');
                $lim->execute([$moi]);
                if ($lim->fetchColumn() >= 30) throw new RuntimeException('Doucement : trop de commentaires en peu de temps.');
                if ($parent) {   // réponse : une seule profondeur, on rattache au commentaire racine
                    $pq = $pdo->prepare('SELECT id, parent_id FROM fil_commentaires WHERE id = ? AND post_id = ? AND supprime = 0'); $pq->execute([$parent, $pid]);
                    $pr = $pq->fetch();
                    if (!$pr) throw new RuntimeException('Commentaire introuvable.');
                    if ($pr['parent_id']) $parent = (int)$pr['parent_id'];
                }
                $pdo->prepare('INSERT INTO fil_commentaires (post_id, parent_id, auteur_id, texte, anonyme) VALUES (?,?,?,?,?)')
                    ->execute([$pid, $parent ?: null, $moi, $texte, post('anonyme') === '1' ? 1 : 0]);
                if ((int)$auteur_post !== $moi) notifier((int)$auteur_post, 'Nouveau commentaire', (post('anonyme') === '1' ? 'Quelqu\'un' : $u['prenom'] . ' ' . $u['nom']) . ' a commenté ta publication.', 'publication.php?id=' . $pid);
            } elseif ($action === 'supprimer_com') {
                $id = (int)post('id');
                $q = $pdo->prepare('UPDATE fil_commentaires SET supprime = 1 WHERE id = ?' . ($admin ? '' : ' AND auteur_id = ?'));
                $q->execute($admin ? [$id] : [$id, $moi]);
                flash('ok', 'Commentaire supprimé.');
            } elseif ($action === 'signaler') {
                $cible = post('cible') === 'commentaire' ? 'commentaire' : 'post';
                $pdo->prepare('INSERT IGNORE INTO fil_signalements (cible, cible_id, signale_par, motif) VALUES (?,?,?,?)')->execute([$cible, (int)post('id'), $moi, mb_substr(trim(post('motif')), 0, 200)]);
                notifier_admins('Contenu signalé', $u['prenom'] . ' ' . $u['nom'] . ' a signalé une publication ou un commentaire.', 'admin/fil.php');
                flash('ok', 'Merci : l\'administration va examiner ce contenu.');
            }
        });
    } catch (RuntimeException $ex) {
        if ($image) supprimer_fichier('storage/fil/' . $image);
        if ($ajax) { header('Content-Type: application/json; charset=utf-8'); echo json_encode(['ok' => false, 'erreur' => langue() === 'en' ? i18n_texte($ex->getMessage(), i18n_dico()) : $ex->getMessage()]); exit; }
        flash('err', $ex->getMessage());
    }
    redirect($retour);
}

/** Profil public d'un utilisateur, avec ce que $voyeur a le droit de voir. */
function fil_profil(int $uid, int $voyeur): ?array
{
    $st = db()->prepare("SELECT u.id, u.nom, u.prenom, u.photo, u.role, u.statut FROM users u WHERE u.id = ? AND u.role IN ('etudiant','enseignant') AND u.statut = 'actif'");
    $st->execute([$uid]);
    if (!($u = $st->fetch())) return null;
    $pr = db()->prepare('SELECT * FROM profils WHERE user_id = ?'); $pr->execute([$uid]);
    $p = $pr->fetch() ?: ['a_propos' => '', 'ville' => '', 'interets' => '', 'vis_filiere' => 'tous', 'vis_apropos' => 'tous', 'vis_ville' => 'amis', 'vis_interets' => 'tous'];
    $soi = $uid === $voyeur;
    $amis = $soi ? true : (msg_relation($voyeur, $uid) === 'amis');
    $ok = fn(string $v) => $soi || $v === 'tous' || ($v === 'amis' && $amis);
    $u['champs'] = [];
    if ($u['role'] === 'etudiant') {
        $f = db()->prepare('SELECT f.code, f.nom, e.niveau FROM etudiants e JOIN filieres f ON f.id = e.filiere_id WHERE e.user_id = ?'); $f->execute([$uid]);
        if (($fl = $f->fetch()) && $ok($p['vis_filiere'])) $u['champs']['Filière'] = $fl['nom'] . ' (' . $fl['code'] . ') · ' . $fl['niveau'];
    } else $u['champs']['Statut'] = 'Enseignant à l\'IUWAU';
    if ($p['a_propos'] !== '' && $p['a_propos'] !== null && $ok($p['vis_apropos'])) $u['champs']['À propos'] = $p['a_propos'];
    if ($p['ville'] !== '' && $p['ville'] !== null && $ok($p['vis_ville'])) $u['champs']['Ville'] = $p['ville'];
    if ($p['interets'] !== '' && $p['interets'] !== null && $ok($p['vis_interets'])) $u['champs']['Centres d\'intérêt'] = $p['interets'];
    $u['prefs'] = $p;
    return $u;
}
