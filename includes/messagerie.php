<?php
/**
 * messagerie.php — Messagerie privée des étudiants : amis, discussions à deux, groupes.
 * Les tables se créent toutes seules au premier usage (rien à lancer à la main).
 * Vie privée : l'administration NE LIT PAS les conversations ; seuls les messages signalés lui sont transmis.
 */

const MSG_SQL = [
"CREATE TABLE IF NOT EXISTS amities (
  id INT AUTO_INCREMENT PRIMARY KEY,
  demandeur_id INT NOT NULL, destinataire_id INT NOT NULL,
  statut ENUM('attente','accepte','bloque') NOT NULL DEFAULT 'attente',
  cree_le TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_paire (demandeur_id, destinataire_id), KEY k_dest (destinataire_id, statut)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
"CREATE TABLE IF NOT EXISTS conversations (
  id INT AUTO_INCREMENT PRIMARY KEY,
  type ENUM('prive','groupe') NOT NULL,
  titre VARCHAR(80) NULL, cree_par INT NOT NULL,
  cle_prive VARCHAR(24) NULL UNIQUE,
  cree_le TIMESTAMP DEFAULT CURRENT_TIMESTAMP, maj_le DATETIME NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
"CREATE TABLE IF NOT EXISTS conversation_membres (
  conversation_id INT NOT NULL, user_id INT NOT NULL,
  role ENUM('admin','membre') NOT NULL DEFAULT 'membre',
  lu_jusqua INT NOT NULL DEFAULT 0,
  PRIMARY KEY (conversation_id, user_id), KEY k_user (user_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
"CREATE TABLE IF NOT EXISTS messages_prives (
  id INT AUTO_INCREMENT PRIMARY KEY,
  conversation_id INT NOT NULL, auteur_id INT NOT NULL,
  texte TEXT NULL, image VARCHAR(120) NULL,
  cree_le TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  modifie_le DATETIME NULL, supprime TINYINT(1) NOT NULL DEFAULT 0,
  KEY k_conv (conversation_id, id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
"CREATE TABLE IF NOT EXISTS presence (
  user_id INT NOT NULL PRIMARY KEY, vu_le DATETIME NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
"CREATE TABLE IF NOT EXISTS messagerie_notes (
  user_id INT NOT NULL PRIMARY KEY, texte VARCHAR(80) NOT NULL, cree_le DATETIME NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
"CREATE TABLE IF NOT EXISTS messages_signales (
  id INT AUTO_INCREMENT PRIMARY KEY,
  message_id INT NOT NULL, signale_par INT NOT NULL, auteur_id INT NOT NULL,
  texte_copie TEXT NULL, motif VARCHAR(200) NULL, traite TINYINT(1) NOT NULL DEFAULT 0,
  cree_le TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
];

function msg_installer(): void
{
    foreach (MSG_SQL as $sql) db()->exec($sql);
}

/** Exécute $f ; si les tables n'existent pas encore, les crée puis recommence. */
/** Ajoute (une seule fois) les colonnes « modifié » et « supprimé » aux bases créées avant la v5.7. */
function msg_colonnes(): void
{
    if (!empty($_SESSION['msg_cols2'])) return;
    try { db()->query('SELECT modifie_le, supprime, reponse_a FROM messages_prives LIMIT 0'); }
    catch (PDOException $e) {
        if ($e->getCode() === '42S02') msg_installer();
        elseif ($e->getCode() === '42S22') {
            foreach (['modifie_le DATETIME NULL', 'supprime TINYINT(1) NOT NULL DEFAULT 0', 'reponse_a INT NULL'] as $def) {
                try { db()->exec('ALTER TABLE messages_prives ADD COLUMN ' . $def); } catch (PDOException $e2) {}   // déjà présente : on passe
            }
        }
        else throw $e;
    }
    try {
        db()->exec('CREATE TABLE IF NOT EXISTS messages_reactions (message_id INT NOT NULL, user_id INT NOT NULL, emoji VARCHAR(16) NOT NULL DEFAULT \'\', maj_le DATETIME NOT NULL, PRIMARY KEY (message_id, user_id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
    } catch (PDOException $e) {}
    $_SESSION['msg_cols2'] = 1;
}
function msg_sur(callable $f)
{
    try { return $f(); }
    catch (PDOException $ex) {
        if ($ex->getCode() !== '42S02') throw $ex;
        msg_installer();
        return $f();
    }
}

/** Nombre de messages non lus (toutes conversations). Jamais bloquant. */
function msg_non_lus(int $uid): int
{
    static $cache = [];
    if (isset($cache[$uid])) return $cache[$uid];
    try {
        $st = db()->prepare('SELECT COUNT(*) FROM messages_prives m JOIN conversation_membres cm ON cm.conversation_id = m.conversation_id AND cm.user_id = ?
                             WHERE m.id > cm.lu_jusqua AND m.auteur_id <> ?');
        $st->execute([$uid, $uid]);
        $n = (int)$st->fetchColumn();
    } catch (Throwable $e) { $n = 0; }
    return $cache[$uid] = $n;
}

function msg_demandes_recues(int $uid): int
{
    try {
        $st = db()->prepare("SELECT COUNT(*) FROM amities WHERE destinataire_id = ? AND statut = 'attente'");
        $st->execute([$uid]);
        return (int)$st->fetchColumn();
    } catch (Throwable $e) { return 0; }
}

/** Relation entre $a et $b vue de $a : 'amis', 'envoyee', 'recue', 'bloque' (par l'un des deux) ou ''. */
function msg_relation(int $a, int $b): string
{
    $st = db()->prepare('SELECT demandeur_id, statut FROM amities WHERE (demandeur_id = ? AND destinataire_id = ?) OR (demandeur_id = ? AND destinataire_id = ?)');
    $st->execute([$a, $b, $b, $a]);
    $r = $st->fetch();
    if (!$r) return '';
    if ($r['statut'] === 'accepte') return 'amis';
    if ($r['statut'] === 'bloque') return 'bloque';
    return (int)$r['demandeur_id'] === $a ? 'envoyee' : 'recue';
}

/** Peut-on s'écrire ? Amis acceptés, ou un enseignant avec un étudiant (sauf blocage). */
function msg_peut_ecrire(int $a, int $b): bool
{
    $r = msg_relation($a, $b);
    if ($r === 'amis') return true;
    if ($r === 'bloque') return false;
    $st = db()->prepare("SELECT COUNT(*) FROM users WHERE id IN (?, ?) AND role = 'enseignant' AND statut = 'actif'");
    $st->execute([$a, $b]);
    return (int)$st->fetchColumn() > 0;
}

/** Un étudiant actif : id user + nom, prénom, photo. */
function msg_etudiant_actif(int $uid): ?array
{
    $st = db()->prepare("SELECT u.id, u.nom, u.prenom, u.photo, e.matricule FROM users u JOIN etudiants e ON e.user_id = u.id WHERE u.id = ? AND u.role = 'etudiant' AND u.statut = 'actif'");
    $st->execute([$uid]);
    return $st->fetch() ?: null;
}

function msg_membre(int $conv, int $uid): ?array
{
    $st = db()->prepare('SELECT c.*, cm.role AS mon_role, cm.lu_jusqua FROM conversations c JOIN conversation_membres cm ON cm.conversation_id = c.id AND cm.user_id = ? WHERE c.id = ?');
    $st->execute([$uid, $conv]);
    return $st->fetch() ?: null;
}

/** Retrouve ou crée la discussion à deux. */
function msg_conversation_privee(int $a, int $b): int
{
    $cle = min($a, $b) . '-' . max($a, $b);
    $st = db()->prepare('SELECT id FROM conversations WHERE cle_prive = ?');
    $st->execute([$cle]);
    if ($id = (int)$st->fetchColumn()) return $id;
    $pdo = db();
    $pdo->prepare("INSERT INTO conversations (type, cree_par, cle_prive, maj_le) VALUES ('prive', ?, ?, NOW())")->execute([$a, $cle]);
    $id = (int)$pdo->lastInsertId();
    $pdo->prepare('INSERT INTO conversation_membres (conversation_id, user_id) VALUES (?,?),(?,?)')->execute([$id, $a, $id, $b]);
    return $id;
}

/** Liste des amis acceptés : [user_id => [id, nom, prenom, photo]] */
function msg_amis(int $uid): array
{
    $st = db()->prepare("SELECT u.id, u.nom, u.prenom, u.photo FROM amities a
        JOIN users u ON u.id = IF(a.demandeur_id = ?, a.destinataire_id, a.demandeur_id)
        WHERE a.statut = 'accepte' AND (a.demandeur_id = ? OR a.destinataire_id = ?) AND u.statut = 'actif' ORDER BY u.prenom, u.nom");
    $st->execute([$uid, $uid, $uid]);
    $r = [];
    foreach ($st->fetchAll() as $x) $r[(int)$x['id']] = $x;
    return $r;
}

/** Message envoyé : texte et/ou image déjà enregistrée. */
function msg_envoyer(int $conv, int $uid, string $texte, ?string $image, ?int $reponse_a = null): int
{
    $pdo = db();
    if ($reponse_a) {   // on ne peut répondre qu'à un message de la même discussion
        $v = $pdo->prepare('SELECT COUNT(*) FROM messages_prives WHERE id = ? AND conversation_id = ?');
        $v->execute([$reponse_a, $conv]);
        if (!$v->fetchColumn()) $reponse_a = null;
    }
    $pdo->prepare('INSERT INTO messages_prives (conversation_id, auteur_id, texte, image, reponse_a) VALUES (?,?,?,?,?)')
        ->execute([$conv, $uid, $texte !== '' ? $texte : null, $image, $reponse_a ?: null]);
    $id = (int)$pdo->lastInsertId();
    $pdo->prepare('UPDATE conversations SET maj_le = NOW() WHERE id = ?')->execute([$conv]);
    $pdo->prepare('UPDATE conversation_membres SET lu_jusqua = ? WHERE conversation_id = ? AND user_id = ?')->execute([$id, $conv, $uid]);
    // Notification sur le téléphone des autres membres (sauf s'ils regardent déjà la discussion). Jamais bloquant.
    try {
        require_once __DIR__ . '/webpush.php';
        if (wp_disponible()) {
            $st = $pdo->prepare('SELECT m.user_id FROM conversation_membres m LEFT JOIN presence p ON p.user_id = m.user_id
                WHERE m.conversation_id = ? AND m.user_id <> ? AND (p.vu_le IS NULL OR p.vu_le < (NOW() - INTERVAL 30 SECOND))');
            $st->execute([$conv, $uid]);
            $dest = array_map('intval', $st->fetchAll(PDO::FETCH_COLUMN));
            if ($dest) {
                $n = $pdo->prepare('SELECT prenom, nom FROM users WHERE id = ?'); $n->execute([$uid]); $x = $n->fetch();
                push_envoyer($dest, 'Nouveau message', trim(($x['prenom'] ?? '') . ' ' . ($x['nom'] ?? '')) . ' t\'a écrit', 'etudiant/discussion.php?id=' . $conv);
            }
        }
    } catch (Throwable $e) {
    }
    return $id;
}

/** Date courte façon messagerie. */
function msg_heure(string $dt): string
{
    $t = strtotime($dt);
    return date('Y-m-d', $t) === date('Y-m-d') ? date('H:i', $t) : date('d/m H:i', $t);
}

/** Nom affiché d'une conversation vue par $uid. */
function msg_titre(array $c, int $uid, ?array $autre = null): string
{
    if ($c['type'] === 'groupe') return $c['titre'] ?: 'Groupe';
    return $autre ? trim($autre['prenom'] . ' ' . $autre['nom']) : 'Discussion';
}


/** Enregistre « je suis en ligne » (au plus une fois par $min secondes et par session). */
function presence_maj(int $uid, int $min = 60): void
{
    $t = (int)($_SESSION['presence_t'] ?? 0);
    if (time() - $t < $min) return;
    $_SESSION['presence_t'] = time();
    try { msg_sur(fn() => db()->prepare('REPLACE INTO presence (user_id, vu_le) VALUES (?, NOW())')->execute([$uid])); } catch (Throwable $e) {}
}

/** Secondes écoulées depuis la dernière présence de chaque utilisateur : [user_id => secondes]. */
function presence_de(array $ids): array
{
    $ids = array_values(array_unique(array_filter(array_map('intval', $ids))));
    if (!$ids) return [];
    try {
        $r = [];
        foreach (db()->query('SELECT user_id, TIMESTAMPDIFF(SECOND, vu_le, NOW()) AS s FROM presence WHERE user_id IN (' . implode(',', $ids) . ')')->fetchAll() as $x) $r[(int)$x['user_id']] = (int)$x['s'];
        return $r;
    } catch (Throwable $e) { return []; }
}

const PRESENCE_EN_LIGNE = 100;   // secondes

function msg_en_ligne(?int $sec): bool { return $sec !== null && $sec < PRESENCE_EN_LIGNE; }

/** « en ligne », « vu il y a 5 min »… */
function msg_presence_libelle(?int $sec): string
{
    if ($sec === null) return 'hors ligne';
    if ($sec < PRESENCE_EN_LIGNE) return 'en ligne';
    if ($sec < 3600) return 'vu il y a ' . max(2, (int)floor($sec / 60)) . ' min';
    if ($sec < 86400) return 'vu il y a ' . (int)floor($sec / 3600) . ' h';
    if ($sec < 2 * 86400) return 'vu hier';
    return 'vu il y a ' . (int)floor($sec / 86400) . ' j';
}

/** Avatar avec pastille verte « en ligne ». */
function msg_avatar(array $u, bool $en_ligne, string $classe = ''): string
{
    return '<span class="av-pres' . ($en_ligne ? ' on' : '') . '">' . avatar($u, $classe) . '</span>';
}

/** Colonnes SQL « livré » / « lu par tous » pour un message $m (état des coches). */
const MSG_SQL_ETAT = "(NOT EXISTS (SELECT 1 FROM conversation_membres cm WHERE cm.conversation_id = m.conversation_id AND cm.user_id <> m.auteur_id AND cm.lu_jusqua < m.id)) AS lu_tous,
  (NOT EXISTS (SELECT 1 FROM conversation_membres cm LEFT JOIN presence p ON p.user_id = cm.user_id WHERE cm.conversation_id = m.conversation_id AND cm.user_id <> m.auteur_id AND (p.vu_le IS NULL OR p.vu_le < m.cree_le))) AS livre,
  (m.cree_le > (NOW() - INTERVAL 30 MINUTE)) AS modifiable,
  (SELECT GROUP_CONCAT(CONCAT(x.user_id, ':', x.emoji) SEPARATOR ',') FROM messages_reactions x WHERE x.message_id = m.id AND x.emoji <> '') AS reacs,
  (SELECT r.texte FROM messages_prives r WHERE r.id = m.reponse_a) AS rep_texte,
  (SELECT r.image FROM messages_prives r WHERE r.id = m.reponse_a) AS rep_image,
  (SELECT r.supprime FROM messages_prives r WHERE r.id = m.reponse_a) AS rep_sup,
  (SELECT r.auteur_id FROM messages_prives r WHERE r.id = m.reponse_a) AS rep_auteur,
  (SELECT CONCAT(ru.prenom, ' ', ru.nom) FROM messages_prives r JOIN users ru ON ru.id = r.auteur_id WHERE r.id = m.reponse_a) AS rep_nom";

/** 0 = envoyé (✓), 1 = reçu (✓✓ gris), 2 = lu (✓✓ bleu). */
function msg_etat(array $m): int { return !empty($m['lu_tous']) ? 2 : (!empty($m['livre']) ? 1 : 0); }


/** Suggestions de personnes à ajouter (étudiants) : même classe, amis en commun, même filière. [ligne + 'raison'] */
function msg_suggestions(int $moi, int $limite = 8): array
{
    // Conçu pour 10 000+ étudiants : on ne parcourt JAMAIS toute la table (amis d'amis, puis camarades de classe/filière, via index).
    try {
        $pdo = db();
        $q = $pdo->prepare('SELECT filiere_id, niveau FROM etudiants WHERE user_id = ?'); $q->execute([$moi]);
        $me = $q->fetch(); if (!$me) return [];
        // Toutes mes relations (amis, demandes envoyées/reçues, bloqués) : à exclure
        $q = $pdo->prepare("SELECT IF(demandeur_id = :a, destinataire_id, demandeur_id) AS autre, statut FROM amities WHERE demandeur_id = :b OR destinataire_id = :c LIMIT 2000");
        $q->execute([':a' => $moi, ':b' => $moi, ':c' => $moi]);
        $exclus = [$moi => true]; $amis = [];
        foreach ($q->fetchAll() as $r) { $exclus[(int)$r['autre']] = true; if ($r['statut'] === 'accepte') $amis[] = (int)$r['autre']; }
        $communs = [];
        if ($amis) {
            $amis = array_slice($amis, 0, 200);
            $in = implode(',', $amis);
            $rows = $pdo->query("SELECT x.id, COUNT(*) AS n FROM (
                    SELECT destinataire_id AS id FROM amities WHERE demandeur_id IN ($in) AND statut = 'accepte'
                    UNION ALL SELECT demandeur_id FROM amities WHERE destinataire_id IN ($in) AND statut = 'accepte') x
                  GROUP BY x.id ORDER BY n DESC LIMIT 60")->fetchAll();
            foreach ($rows as $r) if (empty($exclus[(int)$r['id']])) $communs[(int)$r['id']] = (int)$r['n'];
        }
        // Camarades : même classe d'abord, puis même filière, au hasard mais SANS tri aléatoire sur toute la table
        $lim = (int)$limite;
        $pris = [];
        $prendre = function (string $where, array $par) use ($pdo, $exclus, $lim, &$pris) {
            $mx = (int)$pdo->query('SELECT MAX(id) FROM etudiants')->fetchColumn();
            $debut = $mx > 0 ? random_int(1, $mx) : 1;
            foreach ([['>=', 'ASC'], ['<', 'ASC']] as [$op, $ord]) {
                if (count($pris) >= $lim * 3) break;
                $st = $pdo->prepare("SELECT e.user_id FROM etudiants e JOIN users u ON u.id = e.user_id AND u.statut = 'actif' WHERE $where AND e.id $op ? ORDER BY e.id $ord LIMIT " . ($lim * 3));
                $st->execute(array_merge($par, [$debut]));
                foreach ($st->fetchAll(PDO::FETCH_COLUMN) as $uid) if (empty($exclus[(int)$uid])) $pris[(int)$uid] = 1;
            }
        };
        $prendre('e.filiere_id = ? AND e.niveau = ?', [$me['filiere_id'], $me['niveau']]);
        $memeClasse = $pris;
        if (count($pris) < $lim * 2) $prendre('e.filiere_id = ?', [$me['filiere_id']]);
        if (count($pris) < $lim) $prendre('1 = 1', []);
        // Classement : amis en commun > même classe > autres
        $ids = array_keys($communs) + [];
        $score = [];
        foreach (array_unique(array_merge(array_keys($communs), array_keys($pris))) as $uid) {
            $score[$uid] = ($communs[$uid] ?? 0) * 100 + (isset($memeClasse[$uid]) ? 10 : 0) + random_int(0, 9);
        }
        arsort($score);
        $choix = array_slice(array_keys($score), 0, $lim);
        if (!$choix) return [];
        $in = implode(',', array_map('intval', $choix));
        $rows = $pdo->query("SELECT u.id, u.nom, u.prenom, u.photo, e.niveau, e.filiere_id FROM users u JOIN etudiants e ON e.user_id = u.id WHERE u.id IN ($in)")->fetchAll();
        $par_id = []; foreach ($rows as $r) $par_id[(int)$r['id']] = $r;
        $out = [];
        foreach ($choix as $uid) {
            if (!isset($par_id[$uid])) continue;
            $x = $par_id[$uid]; $n = $communs[$uid] ?? 0;
            $x['communs'] = $n; $x['meme_classe'] = isset($memeClasse[$uid]) ? 1 : 0;
            $x['raison'] = $n > 0 ? $n . ' ami' . ($n > 1 ? 's' : '') . ' en commun' : ($x['meme_classe'] ? 'Ta classe' : 'Étudiant(e) IUWAU');
            $out[] = $x;
        }
        return $out;
    } catch (Throwable $e) { return []; }
}

/** Bloc HTML de suggestions avec bouton « Ajouter ». */
function msg_bloc_suggestions(array $liste, string $retour = 'etudiant/messages.php', bool $prof = false): string
{
    if (!$liste) return '';
    $h = '<section class="card fil-sugg"><h2>' . icon('users') . ($prof ? ' Responsables et délégués' : ' Personnes que tu pourrais connaître') . '</h2><div class="sugg-liste">';
    foreach ($liste as $x) {
        $h .= '<div class="sugg-item"><a href="' . e(url('membre.php?id=' . (int)$x['id'])) . '" class="sugg-qui">' . avatar($x) . '<span><b>' . e($x['prenom'] . ' ' . $x['nom']) . '</b><small>' . e($x['raison']) . '</small></span></a>'
            . '<form method="post" action="' . e(url('etudiant/messages.php')) . '">' . csrf_field() . '<input type="hidden" name="cible" value="' . (int)$x['id'] . '"><button class="btn btn-sm" name="action" value="' . ($prof ? 'ouvrir' : 'demander') . '">' . ($prof ? icon('chat') . ' Écrire' : icon('user-plus') . ' Ajouter') . '</button></form></div>';
    }
    return $h . '</div></section>';
}


/** Suggestions pour un enseignant : uniquement les responsables de filière et les délégués (les autres étudiants se trouvent par recherche). */
function msg_suggestions_prof(int $limite = 8): array
{
    try {
        $pdo = db();
        $rows = $pdo->query("(SELECT u.id, u.nom, u.prenom, u.photo, CONCAT('Responsable ', f.code) AS raison FROM responsables_etudiants r JOIN etudiants e ON e.id = r.etudiant_id JOIN users u ON u.id = e.user_id JOIN filieres f ON f.id = r.filiere_id WHERE u.statut = 'actif' LIMIT 200)
            UNION ALL (SELECT u.id, u.nom, u.prenom, u.photo, CONCAT('Délégué ', f.code, ' ', d.niveau) FROM delegues d JOIN etudiants e ON e.id = d.etudiant_id JOIN users u ON u.id = e.user_id JOIN filieres f ON f.id = d.filiere_id WHERE u.statut = 'actif' LIMIT 200)")->fetchAll();
    } catch (Throwable $e) { return []; }
    $vu = []; $out = [];
    shuffle($rows);
    foreach ($rows as $r) { if (isset($vu[$r['id']])) continue; $vu[$r['id']] = 1; $out[] = $r; if (count($out) >= $limite) break; }
    return $out;
}

/** Émojis proposés pour réagir à un message. */
const MSG_REACTIONS = ['👍', '❤️', '😂', '😮', '😢', '🙏'];


/** Mes discussions (les plus récentes d'abord) avec dernier message, non-lus, interlocuteur. */
function msg_liste_convs(int $moi): array
{
    $st = db()->prepare("SELECT c.id, c.type, c.titre, c.maj_le, cm.lu_jusqua,
          (SELECT COUNT(*) FROM messages_prives m WHERE m.conversation_id = c.id AND m.id > cm.lu_jusqua AND m.auteur_id <> ?) AS non_lus,
          (SELECT CASE WHEN m.supprime = 1 THEN '🚫 Message supprimé' ELSE IFNULL(m.texte, '📷 Photo') END FROM messages_prives m WHERE m.conversation_id = c.id ORDER BY m.id DESC LIMIT 1) AS dernier,
          (SELECT u2.prenom FROM conversation_membres c2 JOIN users u2 ON u2.id = c2.user_id WHERE c2.conversation_id = c.id AND c2.user_id <> ? AND c.type = 'prive' LIMIT 1) AS ap,
          (SELECT u2.nom FROM conversation_membres c2 JOIN users u2 ON u2.id = c2.user_id WHERE c2.conversation_id = c.id AND c2.user_id <> ? AND c.type = 'prive' LIMIT 1) AS an,
          (SELECT u2.photo FROM conversation_membres c2 JOIN users u2 ON u2.id = c2.user_id WHERE c2.conversation_id = c.id AND c2.user_id <> ? AND c.type = 'prive' LIMIT 1) AS aph,
          (SELECT c2.user_id FROM conversation_membres c2 WHERE c2.conversation_id = c.id AND c2.user_id <> ? AND c.type = 'prive' LIMIT 1) AS aid,
          (SELECT m.auteur_id FROM messages_prives m WHERE m.conversation_id = c.id ORDER BY m.id DESC LIMIT 1) AS dernier_auteur,
          (SELECT NOT EXISTS (SELECT 1 FROM conversation_membres cm WHERE cm.conversation_id = m.conversation_id AND cm.user_id <> m.auteur_id AND cm.lu_jusqua < m.id) FROM messages_prives m WHERE m.conversation_id = c.id ORDER BY m.id DESC LIMIT 1) AS dernier_lu
        FROM conversations c JOIN conversation_membres cm ON cm.conversation_id = c.id AND cm.user_id = ?
        ORDER BY IFNULL(c.maj_le, c.cree_le) DESC LIMIT 60");
    $st->execute([$moi, $moi, $moi, $moi, $moi, $moi]);
    return $st->fetchAll();
}

/** Lignes HTML des discussions ($actif = id de la discussion ouverte, surlignée). */
function msg_html_convs(array $convs, int $moi, array $pres, int $actif = 0): string
{
    $h = '';
    foreach ($convs as $c) {
        $nom = $c['type'] === 'groupe' ? ($c['titre'] ?: 'Groupe') : trim(($c['ap'] ?? '') . ' ' . ($c['an'] ?? ''));
        $mien = (int)($c['dernier_auteur'] ?? 0) === $moi;
        $h .= '<a class="msgr-conv' . ($c['non_lus'] ? ' nonlu' : '') . ((int)$c['id'] === $actif ? ' actif' : '') . '" href="' . e(url('etudiant/discussion.php?id=' . (int)$c['id'])) . '">';
        $h .= $c['type'] === 'groupe' ? '<span class="avatar avatar-groupe">' . icon('users') . '</span>'
            : msg_avatar(['prenom' => $c['ap'], 'nom' => $c['an'], 'photo' => $c['aph']], msg_en_ligne($pres[(int)$c['aid']] ?? null));
        $h .= '<span class="msgr-texte"><b>' . e($nom) . '</b><small>';
        if ($mien && $c['dernier']) $h .= '<span class="coches ' . ($c['dernier_lu'] ? 'c2' : 'c0') . '">' . ($c['dernier_lu'] ? '✓✓' : '✓') . '</span> ';
        $h .= e(mb_strimwidth((string)($c['dernier'] ?? 'Dis bonjour 👋'), 0, 60, '…')) . '</small></span>';
        $h .= '<span class="msgr-droite"><time>' . ($c['maj_le'] ? e(msg_heure($c['maj_le'])) : '') . '</time>' . ($c['non_lus'] ? '<i class="msgr-point">' . (int)$c['non_lus'] . '</i>' : '') . '</span></a>';
    }
    return $h;
}
