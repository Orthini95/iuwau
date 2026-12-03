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
