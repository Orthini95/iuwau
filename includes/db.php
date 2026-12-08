<?php
/**
 * db.php — Connexion à la base de données avec PDO.
 * On appelle db() partout où on a besoin de parler à MySQL.
 */
require_once __DIR__ . '/../config.php';

function db(): PDO
{
    static $pdo = null;   // "static" : la connexion est créée une seule fois
    if ($pdo === null) {
        $dsn = 'mysql:host=' . DB_HOST . ';port=' . DB_PORT . ';dbname=' . DB_NAME . ';charset=utf8mb4';
        $options = [
                PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,  // erreurs = exceptions
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,        // lignes = tableaux associatifs
                PDO::ATTR_EMULATE_PREPARES   => true,                    // 1 seul aller-retour par requête (utile avec une base distante) ; sûr car charset utf8mb4 dans le DSN
        ];
        if (DB_SSL) {   // base distante : connexion chiffrée obligatoire
            $options[PDO::MYSQL_ATTR_SSL_VERIFY_SERVER_CERT] = true;
            if (DB_SSL_CA !== '') $options[PDO::MYSQL_ATTR_SSL_CA] = DB_SSL_CA;
            else $options[PDO::MYSQL_ATTR_SSL_CA] = is_file('/etc/ssl/certs/ca-certificates.crt') ? '/etc/ssl/certs/ca-certificates.crt' : '/etc/pki/tls/certs/ca-bundle.crt';
        }
        try {
            for ($essai = 0; ; $essai++) {   // base distante : un réveil lent ne doit pas déconnecter l'utilisateur → 3 tentatives
                try {
                    $pdo = new PDO($dsn, DB_USER, DB_PASS, $options);
                    $pdo->exec("SET time_zone = '" . date('P') . "'");   // MySQL à la même heure que PHP
                    break;
                } catch (PDOException $e2) {
                    $pdo = null;
                    if ($essai >= 2) throw $e2;
                    usleep($essai === 0 ? 200000 : 600000);
                }
            }
        } catch (PDOException $e) {
            http_response_code(500);
            exit('<h2>Connexion à la base impossible</h2><p>Vérifie que MySQL est démarré dans XAMPP, '
               . 'que la base <b>' . htmlspecialchars(DB_NAME) . '</b> a bien été importée (fichier database.sql), '
               . 'et que les réglages de <code>config.php</code> sont corrects.</p>'
               . ((defined('DB_DEBUG') && DB_DEBUG) ? '<pre style="background:#fee;padding:10px;white-space:pre-wrap">' . htmlspecialchars($e->getMessage()) . '</pre>' : ''));
        }
    }
    return $pdo;
}
