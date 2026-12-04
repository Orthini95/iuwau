<?php
/**
 * reinit.php — Réinitialisation du mot de passe par code à 5 chiffres (étudiants et professeurs).
 * 1) La personne demande un code (par email, ou auprès de l'administration).
 * 2) Elle saisit : email + code + nouveau mot de passe. Le code expire (30 min), 5 essais maximum, usage unique.
 * Le code n'est jamais stocké en clair (empreinte signée). Jamais d'indice sur l'existence d'un compte.
 * Envoi d'email : API Brevo (Vercel n'a pas mail()). Variables : IUWAU_MAIL_KEY, IUWAU_MAIL_FROM, IUWAU_MAIL_NAME.
 */
const REINIT_SQL = "CREATE TABLE IF NOT EXISTS reinit_mdp (
  id INT AUTO_INCREMENT PRIMARY KEY,
  user_id INT NOT NULL,
  code_hash CHAR(64) NULL,
  expire_le DATETIME NULL,
  tentatives TINYINT NOT NULL DEFAULT 0,
  statut VARCHAR(10) NOT NULL DEFAULT 'attente',
  canal VARCHAR(10) NOT NULL DEFAULT 'admin',
  ip VARCHAR(45) NULL,
  genere_par INT NULL,
  cree_le TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX (user_id, statut), INDEX (cree_le)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4";

const REINIT_MINUTES = 30;

function reinit_sur(callable $f)
{
    try { return $f(); }
    catch (PDOException $ex) {
        if ($ex->getCode() !== '42S02') throw $ex;
        db()->exec(REINIT_SQL);
        return $f();
    }
}

function reinit_empreinte(int $uid, string $code): string
{
    return hash_hmac('sha256', $uid . ':' . $code, hash('sha256', DB_HOST . '|' . DB_NAME . '|' . DB_PASS . '|iuwau-reinit'));
}

function reinit_mail_actif(): bool { return (string)getenv('IUWAU_MAIL_KEY') !== '' && (string)getenv('IUWAU_MAIL_FROM') !== ''; }

/** Envoie un email via l'API Brevo. Retourne true si accepté. */
function reinit_envoyer_mail(string $a, string $nom, string $sujet, string $html): bool
{
    if (!reinit_mail_actif()) return false;
    $corps = json_encode([
        'sender' => ['name' => (string)(getenv('IUWAU_MAIL_NAME') ?: 'IUWAU'), 'email' => (string)getenv('IUWAU_MAIL_FROM')],
        'to' => [['email' => $a, 'name' => $nom]],
        'subject' => $sujet, 'htmlContent' => $html,
    ], JSON_UNESCAPED_UNICODE);
    $ent = ['accept: application/json', 'content-type: application/json', 'api-key: ' . getenv('IUWAU_MAIL_KEY')];
    if (function_exists('curl_init')) {
        $c = curl_init('https://api.brevo.com/v3/smtp/email');
        curl_setopt_array($c, [CURLOPT_POST => true, CURLOPT_POSTFIELDS => $corps, CURLOPT_HTTPHEADER => $ent, CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 8, CURLOPT_CONNECTTIMEOUT => 5]);
        curl_exec($c);
        $code = (int)curl_getinfo($c, CURLINFO_HTTP_CODE);
        curl_close($c);
        return $code >= 200 && $code < 300;
    }
    $ctx = stream_context_create(['http' => ['method' => 'POST', 'header' => implode("\r\n", $ent), 'content' => $corps, 'timeout' => 8, 'ignore_errors' => true]]);
    $r = @file_get_contents('https://api.brevo.com/v3/smtp/email', false, $ctx);
    return $r !== false && isset($http_response_header[0]) && preg_match('~ 2\d\d ~', $http_response_header[0]);
}

/** Crée/active un code pour un compte. Retourne le code en clair (à transmettre) — jamais conservé. */
function reinit_activer(int $uid, ?int $demande_id, ?int $genere_par, string $canal): string
{
    $code = (string)random_int(10000, 99999);
    $h = reinit_empreinte($uid, $code);
    reinit_sur(function () use ($uid, $demande_id, $genere_par, $canal, $h) {
        $pdo = db();
        $pdo->prepare("UPDATE reinit_mdp SET statut = 'expire' WHERE user_id = ? AND statut = 'actif'")->execute([$uid]);
        if ($demande_id) {
            $pdo->prepare("UPDATE reinit_mdp SET code_hash = ?, expire_le = (NOW() + INTERVAL " . REINIT_MINUTES . " MINUTE), statut = 'actif', tentatives = 0, canal = ?, genere_par = ? WHERE id = ?")
                ->execute([$h, $canal, $genere_par, $demande_id]);
        } else {
            $pdo->prepare("INSERT INTO reinit_mdp (user_id, code_hash, expire_le, statut, canal, genere_par, ip) VALUES (?,?,(NOW() + INTERVAL " . REINIT_MINUTES . " MINUTE),'actif',?,?,?)")
                ->execute([$uid, $h, $canal, $genere_par, ip_client()]);
        }
    });
    return $code;
}

/**
 * Demande de la personne. $par_mail = true : on tente l'envoi par email ; sinon (ou si l'envoi échoue) la demande attend l'administration.
 * Ne révèle jamais si le compte existe.
 */
function reinit_demander(string $email, bool $par_mail): void
{
    $email = strtolower(mb_substr(trim($email), 0, 150));
    if ($email === '') return;
    $st = db()->prepare("SELECT id, nom, prenom, email FROM users WHERE email = ? AND role IN ('etudiant','enseignant') AND statut <> 'suspendu'");
    $st->execute([$email]);
    if (!($u = $st->fetch())) { usleep(random_int(150000, 350000)); return; }
    $uid = (int)$u['id'];
    $limite = reinit_sur(function () use ($uid) {
        $a = db()->prepare("SELECT COUNT(*) FROM reinit_mdp WHERE user_id = ? AND cree_le > (NOW() - INTERVAL 1 HOUR)"); $a->execute([$uid]);
        $b = db()->prepare("SELECT COUNT(*) FROM reinit_mdp WHERE ip = ? AND cree_le > (NOW() - INTERVAL 1 HOUR)"); $b->execute([ip_client()]);
        return (int)$a->fetchColumn() >= 3 || (int)$b->fetchColumn() >= 10;
    });
    if ($limite) return;
    reinit_sur(fn() => db()->prepare("INSERT INTO reinit_mdp (user_id, statut, canal, ip) VALUES (?, 'attente', ?, ?)")->execute([$uid, $par_mail ? 'mail' : 'admin', ip_client()]));
    $demande = (int)db()->lastInsertId();

    if ($par_mail && reinit_mail_actif()) {
        $code = reinit_activer($uid, $demande, null, 'mail');
        $univ = (string)param('nom_universite');
        $ok = reinit_envoyer_mail($u['email'], $u['prenom'] . ' ' . $u['nom'], 'Ton code de réinitialisation : ' . $code,
            '<div style="font-family:Arial,sans-serif;max-width:420px;margin:auto"><h2>' . htmlspecialchars($univ) . '</h2><p>Bonjour ' . htmlspecialchars($u['prenom']) . ',</p>'
            . '<p>Voici ton code pour choisir un nouveau mot de passe :</p><p style="font-size:34px;letter-spacing:8px;font-weight:bold;background:#eef3ff;padding:14px;text-align:center;border-radius:10px">' . $code . '</p>'
            . '<p>Il est valable ' . REINIT_MINUTES . ' minutes. Si tu n\'es pas à l\'origine de cette demande, ignore ce message.</p></div>');
        if ($ok) { journaliser('reinit_mail', 'Code envoyé par email', $uid); return; }
        // L'envoi a échoué : la demande revient à l'administration.
        reinit_sur(fn() => db()->prepare("UPDATE reinit_mdp SET statut = 'attente', code_hash = NULL, canal = 'admin' WHERE id = ?")->execute([$demande]));
    }
    notifier_admins('Mot de passe oublié', $u['prenom'] . ' ' . $u['nom'] . ' demande un code de réinitialisation.', 'admin/reinitialisations.php');
    journaliser('reinit_demande', 'Demande de code à l\'administration', $uid);
}

/** Vérifie le code puis change le mot de passe. Lève RuntimeException avec un message simple. */
function reinit_appliquer(string $email, string $code, string $mdp, string $confirmation): void
{
    $email = strtolower(mb_substr(trim($email), 0, 150));
    $code = preg_replace('/\D/', '', $code);
    $erreur = 'Code invalide ou expiré. Redemande un code.';
    $st = db()->prepare("SELECT id FROM users WHERE email = ? AND role IN ('etudiant','enseignant') AND statut <> 'suspendu'");
    $st->execute([$email]);
    if (!($uid = (int)$st->fetchColumn()) || strlen($code) !== 5) { usleep(200000); throw new RuntimeException($erreur); }
    $r = reinit_sur(function () use ($uid) {
        $q = db()->prepare("SELECT * FROM reinit_mdp WHERE user_id = ? AND statut = 'actif' ORDER BY id DESC LIMIT 1"); $q->execute([$uid]);
        return $q->fetch();
    });
    if (!$r) throw new RuntimeException($erreur);
    $valide = db()->prepare("SELECT (expire_le > NOW()) FROM reinit_mdp WHERE id = ?"); $valide->execute([$r['id']]);
    if (!(int)$valide->fetchColumn() || (int)$r['tentatives'] >= 5) {
        db()->prepare("UPDATE reinit_mdp SET statut = 'expire' WHERE id = ?")->execute([$r['id']]);
        throw new RuntimeException($erreur);
    }
    if (!hash_equals((string)$r['code_hash'], reinit_empreinte($uid, $code))) {
        db()->prepare("UPDATE reinit_mdp SET tentatives = tentatives + 1 WHERE id = ?")->execute([$r['id']]);
        journaliser('reinit_echec', 'Mauvais code', $uid);
        throw new RuntimeException($erreur);
    }
    verifier_mot_de_passe($mdp, $confirmation);          // le code reste valable si le mot de passe est refusé
    db()->prepare('UPDATE users SET mot_de_passe = ?, mdp_a_changer = 0 WHERE id = ?')->execute([password_hash($mdp, PASSWORD_DEFAULT), $uid]);
    db()->prepare("UPDATE reinit_mdp SET statut = 'utilise' WHERE user_id = ? AND statut IN ('actif','attente')")->execute([$uid]);
    db()->prepare('DELETE FROM tentatives_connexion WHERE identifiant = ?')->execute([$email]);
    oublier_connexion($uid, true);
    journaliser('reinit_ok', 'Mot de passe réinitialisé par code', $uid);
}

/** Numéro WhatsApp (Bénin par défaut : 229) à partir d'un numéro saisi librement. */
function reinit_wa_numero(?string $tel): string
{
    $n = preg_replace('/\D/', '', (string)$tel);
    $n = ltrim($n, '0');
    if (strlen($n) <= 10 && strpos($n, '229') !== 0) $n = '229' . $n;
    return $n;
}
