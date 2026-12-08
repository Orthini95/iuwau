<?php
/**
 * includes/webpush.php — Notifications « push » sur le téléphone (Web Push, RFC 8030 / 8291 / 8292).
 * 100 % PHP + extension openssl (aucune bibliothèque à installer, compatible Vercel).
 *  - clés VAPID créées automatiquement à la première utilisation (table push_cle) ;
 *  - chiffrement aes128gcm (RFC 8291) ;
 *  - envoi en parallèle (curl_multi) avec délai court : un service de push lent ne bloque jamais le site ;
 *  - un abonnement expiré (404/410) est supprimé tout seul ;
 *  - AUCUNE erreur ici ne doit casser une page : tout est entouré de try/catch.
 */

function wp_b64u(string $s): string { return rtrim(strtr(base64_encode($s), '+/', '-_'), '='); }
function wp_b64d(string $s): string { return (string)base64_decode(strtr($s, '-_', '+/') . str_repeat('=', (4 - strlen($s) % 4) % 4)); }

/** Le serveur sait-il faire du push ? (openssl + curl + fonctions de chiffrement) */
function wp_disponible(): bool
{
    return extension_loaded('openssl') && function_exists('openssl_pkey_derive') && function_exists('hash_hkdf') && function_exists('curl_multi_init');
}

/** Clé publique (point non compressé, 65 octets) → PEM SPKI. */
function wp_pub_pem(string $raw): string
{
    $der = hex2bin('3059301306072a8648ce3d020106082a8648ce3d030107034200') . $raw;
    return "-----BEGIN PUBLIC KEY-----\n" . chunk_split(base64_encode($der), 64, "\n") . "-----END PUBLIC KEY-----\n";
}

/** Clé privée (32 octets) + publique (65 octets) → PEM EC. */
function wp_priv_pem(string $d, string $pub): string
{
    $der = hex2bin('30770201010420') . $d . hex2bin('a00a06082a8648ce3d030107a144034200') . $pub;
    return "-----BEGIN EC PRIVATE KEY-----\n" . chunk_split(base64_encode($der), 64, "\n") . "-----END EC PRIVATE KEY-----\n";
}

function wp_raw_pub($key): string
{
    $d = openssl_pkey_get_details($key);
    return "\x04" . str_pad($d['ec']['x'], 32, "\0", STR_PAD_LEFT) . str_pad($d['ec']['y'], 32, "\0", STR_PAD_LEFT);
}

/** Génère une paire de clés P-256 : [pem privé, public brut 65 octets]. */
function wp_nouvelle_paire(): array
{
    // On ne passe plus par openssl_pkey_new() : sur Vercel openssl n'a pas de fichier de configuration et refuse de créer une clé.
    // On fabrique la clé privée P-256 (32 octets aléatoires dans une enveloppe SEC1) ; openssl sait la relire et en déduire la clé publique.
    $k = null; $pem = '';
    for ($i = 0; $i < 8 && !$k; $i++) {
        $der = "\x30\x31\x02\x01\x01\x04\x20" . random_bytes(32) . "\xa0\x0a\x06\x08\x2a\x86\x48\xce\x3d\x03\x01\x07";
        $pem = "-----BEGIN EC PRIVATE KEY-----\n" . chunk_split(base64_encode($der), 64, "\n") . "-----END EC PRIVATE KEY-----\n";
        $k = @openssl_pkey_get_private($pem);
    }
    if (!$k) throw new RuntimeException('openssl ne sait pas créer une clé EC');
    return [$pem, wp_raw_pub($k)];
}

/** Clés VAPID du site (créées une fois, gardées en base). [pem, pub brut] */
function wp_cles_vapid(): array
{
    static $c = null;
    if ($c) return $c;
    $pdo = db();
    $sql_t = 'CREATE TABLE IF NOT EXISTS push_cle (id TINYINT PRIMARY KEY, pem TEXT NOT NULL, pub VARCHAR(120) NOT NULL, cree_le TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP) ENGINE=InnoDB';
    try { $r = $pdo->query('SELECT pem, pub FROM push_cle WHERE id = 1')->fetch(); }
    catch (PDOException $e) { $pdo->exec($sql_t); $r = false; }
    if (!$r) {
        [$pem, $pub] = wp_nouvelle_paire();
        $pdo->prepare('INSERT IGNORE INTO push_cle (id, pem, pub) VALUES (1, ?, ?)')->execute([$pem, wp_b64u($pub)]);
        $r = $pdo->query('SELECT pem, pub FROM push_cle WHERE id = 1')->fetch();   // si deux requêtes se croisent, la première gagne
    }
    return $c = [$r['pem'], wp_b64d($r['pub'])];
}

function wp_cle_publique_b64(): string { return wp_b64u(wp_cles_vapid()[1]); }

/** Signature ES256 brute (R||S, 64 octets) d'un texte. */
function wp_signer(string $texte, string $pem): string
{
    if (!openssl_sign($texte, $der, $pem, OPENSSL_ALGO_SHA256)) throw new RuntimeException('signature impossible');
    $o = 2; if (ord($der[1]) & 0x80) $o += ord($der[1]) & 0x7f;
    $lr = ord($der[$o + 1]); $r = substr($der, $o + 2, $lr);
    $o2 = $o + 2 + $lr; $ls = ord($der[$o2 + 1]); $s = substr($der, $o2 + 2, $ls);
    $f = fn($x) => str_pad(ltrim($x, "\0"), 32, "\0", STR_PAD_LEFT);
    return $f($r) . $f($s);
}

/** En-tête VAPID (RFC 8292) pour un point d'accès donné. */
function wp_vapid(string $endpoint, ?string $pem = null, ?string $pub = null): string
{
    if ($pem === null) [$pem, $pub] = wp_cles_vapid();
    $p = parse_url($endpoint);
    $aud = $p['scheme'] . '://' . $p['host'] . (isset($p['port']) ? ':' . $p['port'] : '');
    $sujet = getenv('IUWAU_MAIL_FROM') ?: 'admin@iuwau.bj';
    if (!str_starts_with($sujet, 'mailto:') && !str_starts_with($sujet, 'https:')) $sujet = 'mailto:' . $sujet;
    $in = wp_b64u(json_encode(['typ' => 'JWT', 'alg' => 'ES256'])) . '.' . wp_b64u(json_encode(['aud' => $aud, 'exp' => time() + 12 * 3600, 'sub' => $sujet]));
    return 'vapid t=' . $in . '.' . wp_b64u(wp_signer($in, $pem)) . ', k=' . wp_b64u($pub);
}

/** Chiffre un message pour un abonné (RFC 8291, aes128gcm). $eph_pem/$sel : uniquement pour les tests. */
function wp_chiffrer(string $msg, string $ua_pub, string $auth, ?string $eph_pem = null, ?string $sel = null): string
{
    if ($eph_pem === null) [$eph_pem, ] = wp_nouvelle_paire();
    $eph = openssl_pkey_get_private($eph_pem);
    $as_pub = wp_raw_pub($eph);
    $secret = openssl_pkey_derive(openssl_pkey_get_public(wp_pub_pem($ua_pub)), $eph, 32);
    if ($secret === false) throw new RuntimeException('échange de clés impossible');
    $sel = $sel ?? random_bytes(16);
    $ikm = hash_hkdf('sha256', $secret, 32, "WebPush: info\0" . $ua_pub . $as_pub, $auth);
    $cek = hash_hkdf('sha256', $ikm, 16, "Content-Encoding: aes128gcm\0", $sel);
    $nonce = hash_hkdf('sha256', $ikm, 12, "Content-Encoding: nonce\0", $sel);
    $tag = '';
    $chiffre = openssl_encrypt($msg . "\x02", 'aes-128-gcm', $cek, OPENSSL_RAW_DATA, $nonce, $tag, '', 16);
    if ($chiffre === false) throw new RuntimeException('chiffrement impossible');
    return $sel . pack('N', 4096) . chr(65) . $as_pub . $chiffre . $tag;
}

/** Déchiffre (sert uniquement à l'auto-test : vérifie que ce serveur chiffre correctement). */
function wp_dechiffrer(string $corps, string $ua_pem, string $ua_pub, string $auth): string
{
    $sel = substr($corps, 0, 16); $idl = ord($corps[20]); $as_pub = substr($corps, 21, $idl); $reste = substr($corps, 21 + $idl);
    $secret = openssl_pkey_derive(openssl_pkey_get_public(wp_pub_pem($as_pub)), openssl_pkey_get_private($ua_pem), 32);
    $ikm = hash_hkdf('sha256', $secret, 32, "WebPush: info\0" . $ua_pub . $as_pub, $auth);
    $cek = hash_hkdf('sha256', $ikm, 16, "Content-Encoding: aes128gcm\0", $sel);
    $nonce = hash_hkdf('sha256', $ikm, 12, "Content-Encoding: nonce\0", $sel);
    $clair = openssl_decrypt(substr($reste, 0, -16), 'aes-128-gcm', $cek, OPENSSL_RAW_DATA, $nonce, substr($reste, -16));
    return $clair === false ? '' : rtrim($clair, "\x02\0");
}

/** Auto-test du serveur : renvoie une liste [libellé => true/false/texte]. */
function wp_autotest(): array
{
    $res = ['openssl' => extension_loaded('openssl'), 'curl' => function_exists('curl_multi_init'), 'ECDH (openssl_pkey_derive)' => function_exists('openssl_pkey_derive'), 'HKDF' => function_exists('hash_hkdf')];
    if (!wp_disponible()) return $res;
    try {
        [$upem, $upub] = wp_nouvelle_paire(); $auth = random_bytes(16);
        $txt = 'Test é à ü — ' . bin2hex(random_bytes(4));
        $res['Chiffrement puis déchiffrement'] = wp_dechiffrer(wp_chiffrer($txt, $upub, $auth), $upem, $upub, $auth) === $txt;
        [$spem, $spub] = wp_nouvelle_paire();
        $h = wp_vapid('https://fcm.googleapis.com/fcm/send/x', $spem, $spub);
        preg_match('/t=([^,]+)\./', $h, $m1); $jwt = substr($h, 8, strpos($h, ', k=') - 8);
        $parts = explode('.', $jwt); $sig = wp_b64d($parts[2]);
        $der = function (string $x) { $x = ltrim($x, "\0"); if (ord($x[0]) & 0x80) $x = "\0" . $x; return "\x02" . chr(strlen($x)) . $x; };
        $seq = $der(substr($sig, 0, 32)) . $der(substr($sig, 32));
        $res['Signature VAPID (ES256)'] = strlen($sig) === 64 && openssl_verify($parts[0] . '.' . $parts[1], "\x30" . chr(strlen($seq)) . $seq, openssl_pkey_get_public(wp_pub_pem($spub)), OPENSSL_ALGO_SHA256) === 1;
        $res['Clés du site (VAPID)'] = strlen(wp_cles_vapid()[1]) === 65;
    } catch (Throwable $e) {
        $res['Erreur'] = $e->getMessage();
    }
    return $res;
}

/** Table des abonnements (créée au besoin). */
function wp_table(): void
{
    static $ok = false;
    if ($ok) return;
    db()->exec('CREATE TABLE IF NOT EXISTS push_abonnements (
        id INT AUTO_INCREMENT PRIMARY KEY, user_id INT NOT NULL, hash CHAR(64) NOT NULL UNIQUE, endpoint TEXT NOT NULL,
        p256dh VARCHAR(120) NOT NULL, auth VARCHAR(40) NOT NULL, appareil VARCHAR(160) NULL,
        cree_le TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP, dernier_envoi DATETIME NULL, echecs TINYINT NOT NULL DEFAULT 0,
        INDEX (user_id)) ENGINE=InnoDB');
    $ok = true;
}

/** Envoie le message à une liste d'abonnements (lignes de push_abonnements). Retourne le nombre d'envois acceptés. */
function wp_envoyer_abos(array $abos, array $msg): int
{
    if (!$abos || !wp_disponible()) return 0;
    [$pem, $pub] = wp_cles_vapid();
    $json = json_encode($msg + ['icone' => url('assets/favicon.svg')], JSON_UNESCAPED_UNICODE);
    $mh = curl_multi_init(); $cs = [];
    foreach ($abos as $a) {
        try { $corps = wp_chiffrer($json, wp_b64d($a['p256dh']), wp_b64d($a['auth'])); } catch (Throwable $e) { continue; }
        $ch = curl_init($a['endpoint']);
        curl_setopt_array($ch, [CURLOPT_POST => true, CURLOPT_POSTFIELDS => $corps, CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 6, CURLOPT_CONNECTTIMEOUT => 4,
            CURLOPT_HTTPHEADER => ['Authorization: ' . wp_vapid($a['endpoint'], $pem, $pub), 'Content-Encoding: aes128gcm', 'Content-Type: application/octet-stream', 'TTL: 86400', 'Urgency: high']]);
        curl_multi_add_handle($mh, $ch); $cs[] = [$ch, $a];
    }
    $actif = 0;
    do { curl_multi_exec($mh, $actif); if ($actif) curl_multi_select($mh, 0.5); } while ($actif > 0);
    $ok = 0; $morts = []; $vus = [];
    foreach ($cs as [$ch, $a]) {
        $code = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        if ($code >= 200 && $code < 300) { $ok++; $vus[] = (int)$a['id']; }
        elseif ($code === 404 || $code === 410) $morts[] = (int)$a['id'];
        curl_multi_remove_handle($mh, $ch); curl_close($ch);
    }
    curl_multi_close($mh);
    try {
        if ($morts) db()->exec('DELETE FROM push_abonnements WHERE id IN (' . implode(',', $morts) . ')');
        if ($vus) db()->exec('UPDATE push_abonnements SET dernier_envoi = NOW(), echecs = 0 WHERE id IN (' . implode(',', $vus) . ')');
    } catch (Throwable $e) {
    }
    return $ok;
}

/**
 * Envoie une notification push à un ou plusieurs utilisateurs. Ne lève jamais d'erreur.
 * $ids : id(s) users. $lien : page à ouvrir au clic (relative au site).
 */
function push_envoyer(int|array $ids, string $titre, string $corps, string $lien = ''): int
{
    try {
        $ids = array_values(array_unique(array_map('intval', (array)$ids)));
        if (!$ids || !wp_disponible()) return 0;
        wp_table();
        $abos = [];
        foreach (array_chunk($ids, 500) as $lot) {
            $in = implode(',', $lot);
            foreach (db()->query("SELECT id, endpoint, p256dh, auth FROM push_abonnements WHERE user_id IN ($in) AND echecs < 5")->fetchAll() as $a) $abos[] = $a;
        }
        if (!$abos) return 0;
        $abos = array_slice($abos, 0, 400);   // garde-fou : une requête n'envoie jamais plus de 400 notifications
        $msg = ['titre' => mb_substr($titre, 0, 80), 'corps' => mb_substr($corps, 0, 160), 'lien' => $lien !== '' ? url($lien) : url('notifications.php')];
        $ok = 0;
        foreach (array_chunk($abos, 50) as $lot) $ok += wp_envoyer_abos($lot, $msg);
        return $ok;
    } catch (Throwable $e) {
        try { journaliser('erreur_push', mb_substr($e->getMessage(), 0, 200)); } catch (Throwable $e2) {}
        return 0;
    }
}

/** Notification push d'une annonce : cible = tous / etudiants / enseignants ; filière/niveau optionnels (étudiants). Ne lève jamais d'erreur. */
function push_annonce(string $cible, string $titre, string $corps, ?int $filiere = null, ?string $niveau = null, int $sauf = 0): int
{
    try {
        if (!wp_disponible()) return 0;
        wp_table();
        $roles = match ($cible) { 'etudiants' => "'etudiant'", 'enseignants' => "'enseignant'", default => "'etudiant','enseignant','secretaire'" };
        $sql = "SELECT DISTINCT us.id FROM users us JOIN push_abonnements pa ON pa.user_id = us.id WHERE us.statut = 'actif' AND us.role IN ($roles) AND us.id <> " . (int)$sauf;
        $par = [];
        if ($filiere) {
            $sql .= ' AND EXISTS (SELECT 1 FROM etudiants e WHERE e.user_id = us.id AND e.filiere_id = ?' . ($niveau ? ' AND e.niveau = ?' : '') . ')';
            $par[] = $filiere; if ($niveau) $par[] = $niveau;
        }
        $st = db()->prepare($sql); $st->execute($par);
        return push_envoyer(array_map('intval', $st->fetchAll(PDO::FETCH_COLUMN)), $titre, $corps, 'communiques.php');
    } catch (Throwable $e) {
        return 0;
    }
}

/**
 * Prévient (cloche + notification téléphone, même hors du site) les étudiants de la classe d'un cours et son professeur
 * qu'une séance de l'emploi du temps a été ajoutée ou retirée. Si plusieurs séances sont saisies à la suite,
 * un seul envoi par classe toutes les 10 minutes (pas de spam). Ne lève jamais d'erreur.
 */
function notifier_programme(int $cours_id, string $texte): void
{
    try {
        $c = db()->prepare('SELECT c.code, c.intitule, c.filiere_id, c.niveau, f.code AS fcode, (SELECT user_id FROM enseignants WHERE id = c.enseignant_id) AS prof_user FROM cours c JOIN filieres f ON f.id = c.filiere_id WHERE c.id = ?');
        $c->execute([$cours_id]);
        $c = $c->fetch();
        if (!$c) return;
        $cle = 'prog:' . $c['filiere_id'] . ':' . $c['niveau'];
        $d = db()->prepare("SELECT COUNT(*) FROM journal WHERE action = 'push_programme' AND details = ? AND cree_le > DATE_SUB(NOW(), INTERVAL 10 MINUTE)");
        $d->execute([$cle]);
        if ($d->fetchColumn() > 0) return;
        journaliser('push_programme', $cle);
        $st = db()->prepare("SELECT us.id FROM users us JOIN etudiants e ON e.user_id = us.id WHERE us.statut = 'actif' AND e.filiere_id = ? AND e.niveau = ?");
        $st->execute([$c['filiere_id'], $c['niveau']]);
        $ids = array_map('intval', $st->fetchAll(PDO::FETCH_COLUMN));
        if (!empty($c['prof_user'])) $ids[] = (int)$c['prof_user'];
        if (!$ids) return;
        $titre = 'Emploi du temps modifié';
        $msg = $c['fcode'] . ' ' . $c['niveau'] . ' : ' . $texte . ' (' . $c['intitule'] . '). Ouvre ton emploi du temps.';
        $ins = db()->prepare("INSERT INTO notifications (user_id, titre, message, lien, type) VALUES (?,?,?,?,'info')");
        foreach ($ids as $i) $ins->execute([$i, $titre, mb_substr($msg, 0, 500), 'etudiant/emploi.php']);
        push_envoyer($ids, $titre, $msg, 'etudiant/emploi.php');
    } catch (Throwable $e) {
    }
}
