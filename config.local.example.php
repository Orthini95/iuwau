<?php
/**
 * Modèle de configuration de PRODUCTION.
 * 1) Copie ce fichier en « config.local.php »  2) remplis les lignes  3) ne le publie jamais (GitHub, etc.).
 */
// --- Exemple hébergeur classique (cPanel) ---
define('DB_HOST', 'localhost');
define('DB_NAME', 'cpaneluser_iuwau');
define('DB_USER', 'cpaneluser_iuwau');
define('DB_PASS', 'UN_MOT_DE_PASSE_LONG_ET_UNIQUE');

// --- Exemple TiDB Cloud (décommente et remplace les lignes ci-dessus) ---
// define('DB_HOST', 'gateway01.ap-northeast-1.prod.aws.tidbcloud.com');
// define('DB_PORT', '4000');
// define('DB_NAME', 'iuwau');
// define('DB_USER', 'XXXXXXXX.root');
// define('DB_PASS', 'MOT_DE_PASSE_TIDB');
// define('DB_SSL', true);
// Si le site est sur Vercel (pas de disque durable) : sessions stockées dans la base
// define('SESSIONS_DB', true);
