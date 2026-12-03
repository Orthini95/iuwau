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
function msg_envoyer(int $conv, int $uid, string $texte, ?string $image): int
{
    $pdo = db();
    $pdo->prepare('INSERT INTO messages_prives (conversation_id, auteur_id, texte, image) VALUES (?,?,?,?)')
        ->execute([$conv, $uid, $texte !== '' ? $texte : null, $image]);
    $id = (int)$pdo->lastInsertId();
    $pdo->prepare('UPDATE conversations SET maj_le = NOW() WHERE id = ?')->execute([$conv]);
    $pdo->prepare('UPDATE conversation_membres SET lu_jusqua = ? WHERE conversation_id = ? AND user_id = ?')->execute([$id, $conv, $uid]);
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
  (NOT EXISTS (SELECT 1 FROM conversation_membres cm LEFT JOIN presence p ON p.user_id = cm.user_id WHERE cm.conversation_id = m.conversation_id AND cm.user_id <> m.auteur_id AND (p.vu_le IS NULL OR p.vu_le < m.cree_le))) AS livre";

/** 0 = envoyé (✓), 1 = reçu (✓✓ gris), 2 = lu (✓✓ bleu). */
function msg_etat(array $m): int { return !empty($m['lu_tous']) ? 2 : (!empty($m['livre']) ? 1 : 0); }
