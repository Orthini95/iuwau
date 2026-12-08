<?php
/**
 * session_db.php — Sessions PHP stockées dans la base de données (au lieu de fichiers).
 * Nécessaire sur les hébergements « sans disque durable » (Vercel, serveurs multiples).
 * Activation : définir SESSIONS_DB à true dans config.local.php (ou variable IUWAU_SESSIONS_DB=1).
 */
require_once __DIR__ . '/db.php';

class SessionBase implements SessionHandlerInterface
{
    private string $lu = '';      // contenu lu au début de la requête
    private int $lu_a = 0;
    private string $lu_id = '';   // identifiant de la session lue (après session_regenerate_id, il change : il FAUT alors écrire)        // heure de la dernière sauvegarde connue

    /** Crée la table seulement si elle manque (évite une requête de plus à chaque page). */
    private function creer_table(): void
    {
        db()->exec("CREATE TABLE IF NOT EXISTS sessions (
            id VARCHAR(128) NOT NULL PRIMARY KEY,
            donnees MEDIUMBLOB NOT NULL,
            maj INT UNSIGNED NOT NULL,
            INDEX idx_sessions_maj (maj)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    }

    /** Exécute une requête ; si la table manque, la crée puis réessaie une fois. */
    private function requete(string $sql, array $params): PDOStatement
    {
        try {
            $st = db()->prepare($sql); $st->execute($params); return $st;
        } catch (PDOException $e) {
            if ($e->getCode() !== '42S02') throw $e;
            $this->creer_table();
            $st = db()->prepare($sql); $st->execute($params); return $st;
        }
    }

    public function open(string $path, string $name): bool { return true; }
    public function close(): bool { return true; }

    public function read(string $id): string|false
    {
        // Durée de vie fixe (180 j) : les étudiants restent connectés ; les autres rôles sont limités à 24 h par controler_session()
        // Base distante : une lecture peut échouer ou ne rien renvoyer un court instant (connexion qui se réveille, écriture simultanée).
        // On réessaie avant de conclure que la session n'existe pas (sinon l'utilisateur serait renvoyé à la connexion à tort).
        $l = false;
        for ($essai = 0; $essai < 3; $essai++) {
            try {
                $st = $this->requete('SELECT donnees, maj FROM sessions WHERE id = ? AND maj > ?', [$id, time() - 180 * 86400]);
                $l = $st->fetch(PDO::FETCH_NUM);
                if ($l) break;
            } catch (PDOException $e) {
                if ($essai === 2) throw $e;
            }
            if ($essai < 2 && $id !== '' && !empty($_COOKIE[session_name()]) && $_COOKIE[session_name()] === $id) usleep($essai === 0 ? 120000 : 350000);
            else break;
        }
        $GLOBALS['IUWAU_SESSION_LIGNE'] = $l ? 'trouvée' : 'absente';
        $this->lu_id = $id;
        $this->lu = $l ? (string)$l[0] : '';
        $this->lu_a = $l ? (int)$l[1] : 0;
        return $this->lu;
    }

    public function write(string $id, string $data): bool
    {
        // Rien n'a changé et sauvegardé il y a moins de 2 min : on économise un aller-retour vers la base
        if ($id === $this->lu_id && $data === $this->lu && $this->lu_a > 0 && time() - $this->lu_a < 120) return true;
        // INSERT … ON DUPLICATE KEY UPDATE : la ligne n'est jamais supprimée puis recréée (pas de « trou » pour une lecture simultanée)
        for ($essai = 0; $essai < 3; $essai++) {
            try {
                $this->requete('INSERT INTO sessions (id, donnees, maj) VALUES (?, ?, ?) ON DUPLICATE KEY UPDATE donnees = VALUES(donnees), maj = VALUES(maj)', [$id, $data, time()]);
                return true;
            } catch (PDOException $e) {
                if ($essai === 2) throw $e;
                usleep(150000);
            }
        }
        return true;
    }

    public function destroy(string $id): bool
    {
        $this->requete('DELETE FROM sessions WHERE id = ?', [$id]);
        return true;
    }

    public function gc(int $max_lifetime): int|false
    {
        $st = $this->requete('DELETE FROM sessions WHERE maj < ?', [time() - 180 * 86400]);
        return $st->rowCount();
    }
}
