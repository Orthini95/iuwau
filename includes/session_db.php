<?php
/**
 * session_db.php — Sessions PHP stockées dans la base de données (au lieu de fichiers).
 * Nécessaire sur les hébergements « sans disque durable » (Vercel, serveurs multiples).
 * Activation : définir SESSIONS_DB à true dans config.local.php (ou variable IUWAU_SESSIONS_DB=1).
 */
require_once __DIR__ . '/db.php';

class SessionBase implements SessionHandlerInterface
{
    private static bool $prete = false;

    private function table(): void
    {
        if (self::$prete) return;
        db()->exec("CREATE TABLE IF NOT EXISTS sessions (
            id VARCHAR(128) NOT NULL PRIMARY KEY,
            donnees MEDIUMBLOB NOT NULL,
            maj INT UNSIGNED NOT NULL,
            INDEX idx_sessions_maj (maj)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        self::$prete = true;
    }

    public function open(string $path, string $name): bool { return true; }
    public function close(): bool { return true; }

    public function read(string $id): string|false
    {
        $this->table();
        $st = db()->prepare('SELECT donnees FROM sessions WHERE id = ? AND maj > ?');
        $st->execute([$id, time() - (int)ini_get('session.gc_maxlifetime')]);
        $d = $st->fetchColumn();
        return $d === false ? '' : (string)$d;
    }

    public function write(string $id, string $data): bool
    {
        $this->table();
        $st = db()->prepare('REPLACE INTO sessions (id, donnees, maj) VALUES (?, ?, ?)');
        return $st->execute([$id, $data, time()]);
    }

    public function destroy(string $id): bool
    {
        $this->table();
        return db()->prepare('DELETE FROM sessions WHERE id = ?')->execute([$id]);
    }

    public function gc(int $max_lifetime): int|false
    {
        $this->table();
        $st = db()->prepare('DELETE FROM sessions WHERE maj < ?');
        $st->execute([time() - $max_lifetime]);
        return $st->rowCount();
    }
}
