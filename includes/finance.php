<?php
/**
 * finance.php — Scolarité par tranches, restrictions d'accès, encaissements sécurisés.
 *
 * Principes de sécurité (contre les faux paiements) :
 *  1. Un étudiant ne peut JAMAIS marquer un paiement comme payé : il « déclare », la secrétaire (ou l'administrateur) compare
 *     avec le relevé Mobile Money / bancaire puis confirme. Seul ce geste crée le paiement.
 *  2. Une même référence de transaction ne peut servir qu'une fois (anti-rejeu / double déclaration).
 *  3. La preuve (capture / photo du bordereau) est stockée hors du web (storage/preuves), relue et ré-encodée,
 *     et visible seulement par le personnel concerné et l'étudiant lui-même.
 *  4. Un paiement n'est jamais supprimé : il est ANNULÉ avec un motif (traçabilité), et tout est dans le journal d'audit.
 *  5. Chaque reçu porte un code de vérification unique, vérifiable sur le site public : un reçu falsifié ne passe pas.
 */
require_once __DIR__ . '/uploads.php';

/** Rubriques que l'administrateur peut bloquer tant qu'une tranche n'est pas payée. */
const RUBRIQUES_RESTREINTES = [
    'notes'       => 'Notes',
    'emploi'      => 'Emploi du temps',
    'bulletin'    => 'Bulletin de notes (PDF)',
    'attestation' => 'Attestation d\'inscription (PDF)',
];

/** Tranches d'une filière (ordre croissant). */
function tranches_filiere(PDO $pdo, int $filiere_id): array
{
    $st = $pdo->prepare('SELECT * FROM tranches WHERE filiere_id = ? ORDER BY numero');
    $st->execute([$filiere_id]);
    return $st->fetchAll();
}

/**
 * Situation de scolarité d'un étudiant : dû, payé (hors paiements annulés), reste, et état de chaque tranche
 * (les paiements remplissent les tranches dans l'ordre).
 */
function situation_scolarite(PDO $pdo, int $etudiant_id): array
{
    $st = $pdo->prepare('SELECT e.filiere_id, f.frais_scolarite FROM etudiants e JOIN filieres f ON f.id = e.filiere_id WHERE e.id = ?');
    $st->execute([$etudiant_id]);
    $f = $st->fetch() ?: ['filiere_id' => 0, 'frais_scolarite' => 0];
    $st = $pdo->prepare('SELECT COALESCE(SUM(montant), 0) FROM paiements WHERE etudiant_id = ? AND annule_le IS NULL');
    $st->execute([$etudiant_id]);
    $paye = (int)$st->fetchColumn();

    $tr = tranches_filiere($pdo, (int)$f['filiere_id']);
    $du = $tr ? (int)array_sum(array_column($tr, 'montant')) : (int)$f['frais_scolarite'];
    if (!$tr && $du > 0) $tr = [['numero' => 1, 'libelle' => 'Scolarité', 'montant' => $du, 'date_limite' => null]];
    $restant = $paye; $cumul = 0; $prochaine = null;
    foreach ($tr as &$t) {
        $t['montant'] = (int)$t['montant'];
        $cumul += $t['montant'];
        $t['cumul'] = $cumul;
        $t['paye'] = min($t['montant'], max(0, $restant));
        $restant -= $t['montant'];
        $t['soldee'] = $t['paye'] >= $t['montant'];
        $t['en_retard'] = !$t['soldee'] && !empty($t['date_limite']) && $t['date_limite'] < date('Y-m-d');
        if (!$t['soldee'] && $prochaine === null) $prochaine = $t;
    }
    unset($t);
    $reste = max(0, $du - $paye);
    return [
        'du' => $du, 'paye' => $paye, 'reste' => $reste,
        'pourcent' => $du > 0 ? min(100, (int)round($paye * 100 / $du)) : 100,
        'statut' => $reste === 0 ? 'Soldé' : ($paye > 0 ? 'Partiel' : 'Impayé'),
        'tranches' => $tr, 'prochaine' => $prochaine,
    ];
}

/** Somme à avoir payée pour débloquer la tranche n° $k (cumul des tranches 1..k ; au-delà : tout). */
function montant_requis(array $situation, int $k): int
{
    if ($k <= 0) return 0;
    $req = 0;
    foreach ($situation['tranches'] as $t) {
        if ($t['numero'] <= $k) $req = $t['cumul'];
    }
    return $req ?: (int)$situation['du'];
}

/**
 * L'étudiant a-t-il accès à cette rubrique ? Retourne null si oui, sinon les détails du blocage.
 * Le personnel n'est jamais restreint ; une dérogation (« accès libre jusqu'au… ») levée par le secrétariat est respectée.
 */
function restriction_scolarite(PDO $pdo, array $u, string $rubrique): ?array
{
    if ($u['role'] !== 'etudiant' || !isset(RUBRIQUES_RESTREINTES[$rubrique])) return null;
    $k = (int)param('restr_' . $rubrique);
    if ($k <= 0) return null;
    $st = $pdo->prepare('SELECT id, acces_libre_jusqu FROM etudiants WHERE user_id = ?');
    $st->execute([$u['id']]);
    $e = $st->fetch();
    if (!$e) return null;
    if (!empty($e['acces_libre_jusqu']) && $e['acces_libre_jusqu'] >= date('Y-m-d')) return null;
    $sit = situation_scolarite($pdo, (int)$e['id']);
    $requis = montant_requis($sit, $k);
    if ($sit['paye'] >= $requis) return null;
    $tranche = null;
    foreach ($sit['tranches'] as $t) if ($t['numero'] <= $k && !$t['soldee']) { $tranche = $t; break; }
    return ['rubrique' => RUBRIQUES_RESTREINTES[$rubrique], 'requis' => $requis, 'paye' => $sit['paye'], 'manque' => $requis - $sit['paye'],
            'tranche' => $tranche, 'k' => $k];
}

/** Contenu du bandeau « accès restreint ». */
function html_restriction(array $r): string
{
    $ech = !empty($r['tranche']['date_limite']) ? ' (échéance : ' . date_fr($r['tranche']['date_limite']) . ')' : '';
    return '<div class="card restriction"><h2>' . icon('lock') . ' Accès restreint : ' . e($r['rubrique']) . '</h2>'
         . '<p class="big-due">Tu dois d\'abord payer <b>' . e(fcfa($r['manque'])) . '</b>' . e($ech) . '</p>'
         . '<p class="aide">Il faut avoir réglé au total ' . e(fcfa($r['requis'])) . ' (tu as payé ' . e(fcfa($r['paye'])) . ').</p>'
         . '<p>' . nl2br(e(param('restr_message'))) . '</p>'
         . '<a class="btn" href="' . e(url('etudiant/scolarite.php')) . '">' . icon('wallet') . ' Aller à Ma scolarité</a></div>';
}

/** Garde pour une page HTML : affiche le blocage et s'arrête si l'accès est restreint. */
function exiger_acces_scolarite(array $u, string $rubrique): void
{
    $r = restriction_scolarite(db(), $u, $rubrique);
    if (!$r) return;
    journaliser('acces_restreint', $rubrique, (int)$u['id']);
    $titre_page = $r['rubrique'];
    require __DIR__ . '/header.php';
    echo html_restriction($r);
    require __DIR__ . '/footer.php';
    exit;
}

/** Garde pour un PDF : redirige vers Ma scolarité avec un message. */
function exiger_acces_scolarite_pdf(array $u, string $rubrique): void
{
    $r = restriction_scolarite(db(), $u, $rubrique);
    if (!$r) return;
    flash('err', 'Accès restreint : paie d\'abord ' . fcfa($r['manque']) . ' pour obtenir ce document.');
    redirect('etudiant/scolarite.php');
}

/** Génère un code de vérification lisible (sans 0/O/1/I) et unique. */
function code_verification_recu(PDO $pdo): string
{
    $alpha = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
    do {
        $c = '';
        for ($i = 0; $i < 12; $i++) $c .= $alpha[random_int(0, strlen($alpha) - 1)];
        $st = $pdo->prepare('SELECT COUNT(*) FROM paiements WHERE code_verification = ?');
        $st->execute([$c]);
    } while ($st->fetchColumn() > 0);
    return $c;
}

/** Cette référence de transaction a-t-elle déjà servi (paiement validé ou déclaration en cours) ? */
function reference_deja_utilisee(PDO $pdo, string $ref, ?int $sauf_declaration = null): bool
{
    if ($ref === '') return false;
    $st = $pdo->prepare('SELECT COUNT(*) FROM paiements WHERE ref_transaction = ? AND annule_le IS NULL');
    $st->execute([$ref]);
    if ($st->fetchColumn() > 0) return true;
    $st = $pdo->prepare("SELECT COUNT(*) FROM declarations_paiement WHERE reference_transaction = ? AND statut IN ('attente','valide') AND id <> ?");
    $st->execute([$ref, (int)$sauf_declaration]);
    return $st->fetchColumn() > 0;
}

/**
 * Enregistre un encaissement (espèces au guichet, ou confirmation d'une déclaration) : reçu numéroté + code de vérification.
 * À appeler dans une transaction. Retourne ['id', 'reference'].
 */
function enregistrer_paiement(PDO $pdo, int $etudiant_id, int $montant, string $motif, string $mode, string $date, ?string $ref_tx, int $recu_par): array
{
    if ($montant < 1 || $montant > 20000000) throw new RuntimeException('Montant invalide.');
    $pdo->prepare('INSERT INTO paiements (etudiant_id, montant, motif, mode, date_paiement, ref_transaction, recu_par, code_verification) VALUES (?,?,?,?,?,?,?,?)')
        ->execute([$etudiant_id, $montant, mb_substr($motif, 0, 120), $mode, $date, $ref_tx ?: null, $recu_par, code_verification_recu($pdo)]);
    $id = (int)$pdo->lastInsertId();
    $ref = 'REC-' . str_pad((string)$id, 4, '0', STR_PAD_LEFT);
    $pdo->prepare('UPDATE paiements SET reference = ? WHERE id = ?')->execute([$ref, $id]);
    return ['id' => $id, 'reference' => $ref];
}

/** Traite une déclaration de paiement (confirmer ou refuser). Réservé au personnel financier (admin, secrétaire). */
function traiter_declaration(PDO $pdo, array $u, int $id, string $decision, string $motif = ''): string
{
    $pdo->beginTransaction();
    try {
        $st = $pdo->prepare("SELECT d.*, e.user_id FROM declarations_paiement d JOIN etudiants e ON e.id = d.etudiant_id WHERE d.id = ? AND d.statut = 'attente' FOR UPDATE");
        $st->execute([$id]);
        $d = $st->fetch();
        if (!$d) throw new RuntimeException('Cette déclaration a déjà été traitée.');
        if ($decision === 'valider') {
            if (reference_deja_utilisee($pdo, $d['reference_transaction'], $id)) {
                throw new RuntimeException('Cette référence de transaction a déjà servi pour un autre paiement : vérifie avant de confirmer (refuse-la si c\'est un doublon).');
            }
            $r = enregistrer_paiement($pdo, (int)$d['etudiant_id'], (int)$d['montant'], 'Scolarité', $d['mode'], $d['date_paiement'], $d['reference_transaction'], (int)$u['id']);
            $pdo->prepare("UPDATE declarations_paiement SET statut='valide', traite_par=?, traite_le=NOW() WHERE id=?")->execute([$u['id'], $id]);
            notifier((int)$d['user_id'], 'Paiement confirmé', 'Ton paiement de ' . fcfa($d['montant']) . ' est enregistré (reçu ' . $r['reference'] . ').', 'etudiant/scolarite.php', 'succes');
            $msg = 'Paiement confirmé (reçu ' . $r['reference'] . ').';
        } else {
            $motif = trim($motif) !== '' ? mb_substr(trim($motif), 0, 255) : 'Paiement introuvable sur le relevé.';
            $pdo->prepare("UPDATE declarations_paiement SET statut='refuse', motif_refus=?, traite_par=?, traite_le=NOW() WHERE id=?")->execute([$motif, $u['id'], $id]);
            notifier((int)$d['user_id'], 'Paiement non confirmé', 'Motif : ' . $motif, 'etudiant/scolarite.php', 'alerte');
            $msg = 'Déclaration refusée : l\'étudiant a été prévenu.';
        }
        $pdo->commit();
    } catch (Throwable $ex) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        throw $ex;
    }
    journaliser($decision . '_paiement', '#' . $id);
    return $msg;
}

/** Moyens de paiement actifs (affichés à l'étudiant). */
function moyens_paiement_actifs(PDO $pdo): array
{
    return $pdo->query('SELECT * FROM moyens_paiement WHERE actif = 1 ORDER BY ordre, id')->fetchAll();
}

const TYPES_MOYEN = ['banque' => 'Compte bancaire', 'mobile_money' => 'Mobile Money', 'caisse' => 'Caisse (espèces)', 'autre' => 'Autre'];

/**
 * Preuve de paiement (capture d'écran, photo du bordereau) : JPG/PNG/PDF, ré-encodée, stockée dans storage/preuves
 * (jamais accessible directement ; lue via fichier_preuve.php).
 */
function enregistrer_preuve(string $champ): string
{
    $f = upload_verifier($champ, 4 * 1048576);
    $mime = upload_mime($f['tmp_name']);
    $nom = upload_nom();
    $dossier = upload_dossier('storage/preuves');
    if ($mime === 'application/pdf') {
        if ((string)file_get_contents($f['tmp_name'], false, null, 0, 5) !== '%PDF-') throw new RuntimeException('PDF invalide.');
        if (!move_uploaded_file($f['tmp_name'], "$dossier/$nom.pdf")) throw new RuntimeException('Impossible d\'enregistrer la preuve.');
        return "$nom.pdf";
    }
    if (!isset(IMAGES_AUTORISEES[$mime])) throw new RuntimeException('Preuve : envoie une image (JPG, PNG) ou un PDF.');
    if (!extension_loaded('gd')) {
        if ($mime !== 'image/jpeg') throw new RuntimeException('Envoie la preuve en JPG ou en PDF.');
        if (!move_uploaded_file($f['tmp_name'], "$dossier/$nom.jpg")) throw new RuntimeException('Impossible d\'enregistrer la preuve.');
        return "$nom.jpg";
    }
    upload_ecrire(upload_reduire(upload_ouvrir_image($f['tmp_name'], $mime), 1600), "$dossier/$nom.jpg", false);
    return "$nom.jpg";
}

/** Prévient toute l'équipe financière (administrateurs actifs et secrétaires actives). */
function notifier_personnel_finance(string $titre, string $message): void
{
    $lignes = db()->query("SELECT id, role FROM users WHERE role IN ('admin','secretaire') AND statut = 'actif'")->fetchAll();
    foreach ($lignes as $l) notifier((int)$l['id'], $titre, $message, $l['role'] === 'admin' ? 'admin/paiements.php' : 'secretaire/paiements.php', 'info');
}
