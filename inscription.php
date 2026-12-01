<?php
/**
 * inscription.php — Demande d'inscription (étudiant(e) ou professeur).
 *
 * Anti-usurpation :
 *  - le rôle « administrateur » n'existe PAS ici ; le type vient d'une liste fermée ;
 *  - le compte est créé avec le statut « attente » : AUCUN accès à l'espace avant la
 *    validation de l'administration (Directeur des Études) ;
 *  - photo + pièce justificative (stockée hors accès public) pour vérifier l'identité ;
 *  - le matricule n'est attribué qu'à la validation ;
 *  - question anti-robot, limite de demandes par adresse IP, code d'invitation pour les professeurs.
 */
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/uploads.php';

$type = get_str('type') ?: post('type');
if ($type === 'professeur') $type = 'enseignant';
if (!in_array($type, ['etudiant', 'enseignant'], true)) $type = 'etudiant';
if (($u = user()) && $u['statut'] === 'actif') redirect(accueil_du_role($u['role']));
if ($u) redirect('en_attente.php');

$ouvert = param_bool($type === 'etudiant' ? 'inscriptions_etudiants' : 'inscriptions_professeurs');
$pdo = db();
$filieres = $pdo->query('SELECT id, code, nom FROM filieres ORDER BY code')->fetchAll();
$erreurs = [];
$v = $_POST;

// Fichiers trop lourds pour le serveur : PHP vide alors tout le formulaire. On l'explique au lieu d'afficher « session expirée ».
$trop_gros = $_SERVER['REQUEST_METHOD'] === 'POST' && !$_POST && (int)($_SERVER['CONTENT_LENGTH'] ?? 0) > 0;
if ($trop_gros) $erreurs[] = 'Les fichiers envoyés sont trop lourds (maximum 4 Mo en tout). Choisis une photo ou une pièce plus légère, puis recommence.';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $ouvert && !$trop_gros) {
    csrf_verifier();
    if (post('site_web') !== '') redirect('index.php');           // champ piège (honeypot) : seuls les robots le remplissent
    try {
        // Les fichiers sont gardés côté serveur (dans la session) : si un champ est erroné, l'utilisateur n'a rien à renvoyer.
        foreach (['photo' => 'enregistrer_photo', 'piece' => 'enregistrer_piece'] as $champ => $enregistrer) {
            if (!upload_present($champ)) continue;
            $_SESSION['insc_nb'] = ($_SESSION['insc_nb'] ?? 0) + 1;
            if ($_SESSION['insc_nb'] > 12) throw new RuntimeException('Trop d\'envois de fichiers. Réessaie plus tard.');
            $nouveau = $enregistrer($champ);
            $ancien = $_SESSION['insc_fichiers'][$champ] ?? null;
            $_SESSION['insc_fichiers'][$champ] = $nouveau;
            if ($ancien) supprimer_fichier($ancien);
        }
        captcha_verifier();
        $st = $pdo->prepare("SELECT COUNT(*) FROM journal WHERE action = 'inscription_demande' AND ip = ? AND cree_le > (NOW() - INTERVAL 1 HOUR)");
        $st->execute([ip_client()]);
        if ((int)$st->fetchColumn() >= 5) throw new RuntimeException('Trop de demandes depuis cette connexion. Réessaie plus tard.');

        $nom = mb_substr(post('nom'), 0, 80); $prenom = mb_substr(post('prenom'), 0, 80);
        $email = strtolower(mb_substr(post('email'), 0, 150)); $tel = mb_substr(post('telephone'), 0, 30);
        if ($nom === '' || $prenom === '') throw new RuntimeException('Le nom et le prénom sont obligatoires.');
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) throw new RuntimeException('Adresse email invalide.');
        if (!preg_match('/^[+0-9 ().-]{8,30}$/', $tel)) throw new RuntimeException('Numéro de téléphone invalide.');
        verifier_mot_de_passe($_POST['mot_de_passe'] ?? '', $_POST['mot_de_passe2'] ?? '');
        if (post('certifie') !== '1') throw new RuntimeException('Tu dois certifier l\'exactitude des informations.');
        $st = $pdo->prepare('SELECT 1 FROM users WHERE email = ?'); $st->execute([$email]);
        if ($st->fetchColumn()) throw new RuntimeException('Cette adresse email est déjà utilisée.');

        if ($type === 'etudiant') {
            $filiere = (int)post('filiere_id'); $niveau = post('niveau'); $sexe = post('sexe');
            if (!in_array($niveau, NIVEAUX, true) || !in_array($sexe, ['M', 'F'], true)) throw new RuntimeException('Niveau ou sexe invalide.');
            $st = $pdo->prepare('SELECT 1 FROM filieres WHERE id = ?'); $st->execute([$filiere]);
            if (!$st->fetchColumn()) throw new RuntimeException('Choisis une filière.');
            $naiss = post('date_naissance');
            $d = DateTime::createFromFormat('Y-m-d', $naiss);
            if (!$d || $d->format('Y-m-d') !== $naiss) throw new RuntimeException('Date de naissance invalide.');
            $age = $d->diff(new DateTime('today'))->y;
            if ($age < (int)param('age_minimum') || $age > 80) throw new RuntimeException('Âge non conforme aux conditions d\'inscription (minimum ' . (int)param('age_minimum') . ' ans).');
            if (!isset(TYPES_PIECE[post('type_piece')])) throw new RuntimeException('Choisis le type de pièce justificative.');
        } else {
            $code = param('code_professeur');
            if ($code !== '' && !hash_equals($code, post('code_invitation'))) throw new RuntimeException('Code d\'invitation incorrect.');
            if (post('specialite') === '') throw new RuntimeException('Indique ta spécialité.');
        }
        $photo = $_SESSION['insc_fichiers']['photo'] ?? null;
        if (!$photo && param_bool('photo_obligatoire')) throw new RuntimeException('La photo d\'identité est obligatoire.');
        $piece = $_SESSION['insc_fichiers']['piece'] ?? null;
        if (!$piece && ($type === 'enseignant' || param_bool('piece_obligatoire'))) throw new RuntimeException('La pièce justificative est obligatoire.');

        $pdo->beginTransaction();
        $pdo->prepare("INSERT INTO users (nom, prenom, email, mot_de_passe, role, statut, photo) VALUES (?,?,?,?,?, 'attente', ?)")
            ->execute([$nom, $prenom, $email, password_hash($_POST['mot_de_passe'], PASSWORD_DEFAULT), $type, $photo]);
        $uid = (int)$pdo->lastInsertId();
        if ($type === 'etudiant') {
            $pdo->prepare('INSERT INTO etudiants (user_id, filiere_id, niveau, sexe, telephone, date_naissance, lieu_naissance, adresse, tuteur_nom, tuteur_tel, dernier_diplome, type_piece, piece, annee_academique, date_inscription)
                           VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?, CURDATE())')
                ->execute([$uid, $filiere, $niveau, $sexe, $tel, $naiss, mb_substr(post('lieu_naissance'), 0, 100), mb_substr(post('adresse'), 0, 150),
                           mb_substr(post('tuteur_nom'), 0, 100), mb_substr(post('tuteur_tel'), 0, 30), mb_substr(post('dernier_diplome'), 0, 150),
                           post('type_piece'), $piece, param('annee_academique')]);
        } else {
            $pdo->prepare('INSERT INTO enseignants (user_id, specialite, grade, telephone, diplome, piece) VALUES (?,?,?,?,?,?)')
                ->execute([$uid, mb_substr(post('specialite'), 0, 120), mb_substr(post('grade'), 0, 60), $tel, mb_substr(post('diplome'), 0, 150), $piece]);
        }
        $pdo->commit();
        unset($_SESSION['insc_fichiers'], $_SESSION['insc_nb']);   // les fichiers appartiennent maintenant au compte
        journaliser('inscription_demande', "$type : $prenom $nom", $uid);
        notifier_admins('Nouvelle demande d\'inscription', "$prenom $nom (" . ($type === 'etudiant' ? 'étudiant(e)' : 'professeur') . ') attend votre validation.', 'admin/validations.php');
        ouvrir_session(['id' => $uid, 'nom' => $nom, 'prenom' => $prenom, 'email' => $email, 'role' => $type, 'statut' => 'attente', 'photo' => $photo]);
        flash('ok', 'Demande envoyée ! Elle sera examinée par l\'administration.');
        redirect('en_attente.php');
    } catch (RuntimeException $ex) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        $erreurs[] = $ex->getMessage();
    } catch (PDOException $ex) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        $erreurs[] = message_erreur_bdd($ex);
    }
}

header('Cache-Control: no-store');   // le formulaire peut contenir les mots de passe saisis : jamais mis en cache
$gardes = $_SESSION['insc_fichiers'] ?? [];
$espace = 'auth';
$titre_page = 'Inscription';
$main_class = 'wide';
require __DIR__ . '/includes/header.php';
$val = fn(string $k) => e($v[$k] ?? '');
?>
<a class="back-link" href="<?= e(url('index.php')) ?>"><?= icon('arrow') ?> Retour</a>
<div class="auth-card">
  <h1>Créer un compte <?= $type === 'etudiant' ? 'étudiant(e)' : 'professeur' ?></h1>
  <p class="sous">Ta demande sera <b>validée par l'administration</b> avant l'accès à ton espace.</p>
  <div class="tabs" style="margin-bottom:16px">
    <a href="?type=etudiant" class="<?= $type === 'etudiant' ? 'active' : '' ?>">Étudiant(e)</a>
    <a href="?type=enseignant" class="<?= $type === 'enseignant' ? 'active' : '' ?>">Professeur</a>
  </div>
  <?php if (!$ouvert): ?>
    <div class="alert alert-warn">Les inscriptions sont actuellement fermées pour ce profil. Contacte l'administration.</div>
  <?php else: ?>
  <?php foreach ($erreurs as $m): ?><div class="alert alert-err"><?= e($m) ?></div><?php endforeach; ?>
  <form method="post" enctype="multipart/form-data" autocomplete="on">
    <?= csrf_field() ?><input type="hidden" name="type" value="<?= e($type) ?>">
    <div style="position:absolute;left:-9999px" aria-hidden="true"><label>Ne pas remplir<input name="site_web" tabindex="-1" autocomplete="off"></label></div>
    <div class="form-grid">
      <div><label for="prenom">Prénom</label><input id="prenom" name="prenom" required maxlength="80" value="<?= $val('prenom') ?>"></div>
      <div><label for="nom">Nom</label><input id="nom" name="nom" required maxlength="80" value="<?= $val('nom') ?>"></div>
      <div><label for="email">Email</label><input id="email" type="email" name="email" required maxlength="150" value="<?= $val('email') ?>"></div>
      <div><label for="tel">Téléphone</label><input id="tel" type="tel" name="telephone" required maxlength="30" placeholder="01 00 00 00 00" value="<?= $val('telephone') ?>"></div>
      <?php if ($type === 'etudiant'): ?>
        <div><label for="sexe">Sexe</label><select id="sexe" name="sexe"><option value="F" <?= sel($v['sexe'] ?? '', 'F') ?>>Féminin</option><option value="M" <?= sel($v['sexe'] ?? '', 'M') ?>>Masculin</option></select></div>
        <div><label for="dn">Date de naissance</label><input id="dn" type="date" name="date_naissance" required value="<?= $val('date_naissance') ?>"></div>
        <div><label for="ln">Lieu de naissance</label><input id="ln" name="lieu_naissance" maxlength="100" value="<?= $val('lieu_naissance') ?>"></div>
        <div><label for="ad">Adresse</label><input id="ad" name="adresse" maxlength="150" value="<?= $val('adresse') ?>"></div>
        <div><label for="filiere">Filière souhaitée</label><select id="filiere" name="filiere_id" required><option value="">— Choisir —</option>
          <?php foreach ($filieres as $f): ?><option value="<?= (int)$f['id'] ?>" <?= sel($v['filiere_id'] ?? '', $f['id']) ?>><?= e($f['code'] . ' — ' . $f['nom']) ?></option><?php endforeach; ?></select></div>
        <div><label for="niv">Niveau</label><select id="niv" name="niveau"><?php foreach (NIVEAUX as $n): ?><option <?= sel($v['niveau'] ?? 'L1', $n) ?>><?= e($n) ?></option><?php endforeach; ?></select></div>
        <div class="full"><label for="dip">Dernier diplôme (ex. Baccalauréat D 2024)</label><input id="dip" name="dernier_diplome" maxlength="150" value="<?= $val('dernier_diplome') ?>"></div>
        <div><label for="tn">Nom du tuteur / parent</label><input id="tn" name="tuteur_nom" maxlength="100" value="<?= $val('tuteur_nom') ?>"></div>
        <div><label for="tt">Téléphone du tuteur</label><input id="tt" name="tuteur_tel" maxlength="30" value="<?= $val('tuteur_tel') ?>"></div>
        <div><label for="tp">Type de pièce justificative</label><select id="tp" name="type_piece"><?php foreach (TYPES_PIECE as $k => $lib): ?><option value="<?= e($k) ?>" <?= sel($v['type_piece'] ?? 'cni', $k) ?>><?= e($lib) ?></option><?php endforeach; ?></select></div>
      <?php else: ?>
        <div><label for="sp">Spécialité</label><input id="sp" name="specialite" required maxlength="120" value="<?= $val('specialite') ?>"></div>
        <div><label for="gr">Grade</label><input id="gr" name="grade" maxlength="60" placeholder="Licence, Master, Doctorat…" value="<?= $val('grade') ?>"></div>
        <div class="full"><label for="dp">Diplôme le plus élevé</label><input id="dp" name="diplome" maxlength="150" value="<?= $val('diplome') ?>"></div>
        <?php if (param('code_professeur') !== ''): ?><div class="full"><label for="ci">Code d'invitation (donné par l'administration)</label><input id="ci" name="code_invitation" autocomplete="off" required value="<?= $val('code_invitation') ?>"></div><?php endif; ?>
      <?php endif; ?>
      <?php $apercu = fn(?string $c) => ($c && upload_url($c)) ? '<img src="' . e(upload_url($c)) . '" alt="" width="56" height="56" style="border-radius:12px;object-fit:cover;vertical-align:middle;margin-right:10px">' : ''; ?>
      <div class="full"><label for="photo">Photo d'identité (tous formats d'image)<?= param_bool('photo_obligatoire') ? '' : ' — facultative' ?></label>
        <?php if (!empty($gardes['photo'])): ?><p class="fichier-garde"><?= $apercu($gardes['photo']) ?><b>✓ Photo déjà reçue.</b> Garde-la, ou choisis-en une autre ci-dessous.</p><?php endif; ?>
        <input id="photo" type="file" name="photo" accept="image/*" <?= (param_bool('photo_obligatoire') && empty($gardes['photo'])) ? 'required' : '' ?>>
        <small class="aide">Maximum 4 Mo. Les photos HEIC d'iPhone doivent être converties en JPG.</small></div>
      <div class="full"><label for="piece"><?= $type === 'etudiant' ? 'Pièce justificative (CNI, acte de naissance, relevé du bac…)' : 'Pièce justificative (diplôme ou pièce d\'identité)' ?> — PDF ou image</label>
        <?php if (!empty($gardes['piece'])): ?><p class="fichier-garde"><b>✓ Pièce déjà reçue.</b> Garde-la, ou choisis-en une autre ci-dessous.</p><?php endif; ?>
        <input id="piece" type="file" name="piece" accept="application/pdf,image/*" <?= (($type === 'enseignant' || param_bool('piece_obligatoire')) && empty($gardes['piece'])) ? 'required' : '' ?>>
        <small class="aide">Cette pièce n'est visible que par l'administration. Elle sert à vérifier ton identité. Maximum 4 Mo.</small></div>
      <div><label for="mdp">Mot de passe</label><span class="mdp-wrap"><input type="checkbox" class="mdp-voir" id="voir-1" aria-label="Afficher le mot de passe"><input id="mdp" type="text" class="mdp-input" autocapitalize="off" autocorrect="off" spellcheck="false" name="mot_de_passe" value="<?= $val('mot_de_passe') ?>" required autocomplete="new-password" minlength="<?= max(6, (int)param('mdp_longueur_min')) ?>"><?= mdp_oeil('voir-1') ?></span></div>
      <div><label for="mdp2">Confirmer le mot de passe</label><span class="mdp-wrap"><input type="checkbox" class="mdp-voir" id="voir-2" aria-label="Afficher le mot de passe"><input id="mdp2" type="text" class="mdp-input" autocapitalize="off" autocorrect="off" spellcheck="false" name="mot_de_passe2" value="<?= $val('mot_de_passe2') ?>" required autocomplete="new-password"><?= mdp_oeil('voir-2') ?></span></div>
      <?= captcha_champ() ?>
      <div class="full"><label class="check"><input type="checkbox" name="certifie" value="1" required <?= !empty($v['certifie']) ? 'checked' : '' ?>> Je certifie que ces informations sont exactes. Je sais qu'une fausse déclaration entraîne le refus ou la suppression du compte.</label></div>
    </div>
    <button class="btn btn-block btn-lg" type="submit"><?= icon('user-plus') ?> Envoyer ma demande</button>
  </form>
  <?php endif; ?>
</div>
<?php require __DIR__ . '/includes/footer.php'; ?>
