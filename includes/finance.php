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
    'cours'       => 'Documents de cours',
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

    return situation_depuis(tranches_filiere($pdo, (int)$f['filiere_id']), (int)$f['frais_scolarite'], $paye);
}

/** Calcul pur (sans requête) : permet de traiter des milliers d'étudiants avec une seule requête de données. */
function situation_depuis(array $tr, int $frais, int $paye): array
{
    $f = ['frais_scolarite' => $frais];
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
    $montant_fixe = max(0, (int)param('montant_' . $rubrique));   // somme en FCFA (prioritaire sur la tranche)
    if ($k <= 0 && $montant_fixe <= 0) return null;
    $st = $pdo->prepare('SELECT id, acces_libre_jusqu FROM etudiants WHERE user_id = ?');
    $st->execute([$u['id']]);
    $e = $st->fetch();
    if (!$e) return null;
    if (!empty($e['acces_libre_jusqu']) && $e['acces_libre_jusqu'] >= date('Y-m-d')) return null;
    $sit = situation_scolarite($pdo, (int)$e['id']);
    $requis = $montant_fixe > 0 ? ($sit['du'] > 0 ? min($montant_fixe, (int)$sit['du']) : $montant_fixe) : montant_requis($sit, $k);
    if ($sit['paye'] >= $requis) return null;
    $tranche = null;
    foreach ($sit['tranches'] as $t) if (!$t['soldee'] && ($montant_fixe > 0 || $t['numero'] <= $k)) { $tranche = $t; break; }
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

/** Référence normalisée : majuscules, sans espaces ni tirets (« mp 2312-ab » = « MP2312AB »). */
function ref_normaliser(string $ref): string
{
    return preg_replace('/[\s\-_.\/]+/', '', mb_strtoupper(trim($ref)));
}

/** Expression SQL qui normalise une colonne de la même façon que ref_normaliser(). */
const SQL_REF_NORM = "UPPER(REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(%s,' ',''),'-',''),'_',''),'.',''),'/',''))";

/** Cette référence de transaction a-t-elle déjà servi (paiement validé ou déclaration en cours) ? Insensible à la casse et aux espaces. */
function reference_deja_utilisee(PDO $pdo, string $ref, ?int $sauf_declaration = null): bool
{
    $n = ref_normaliser($ref);
    if ($n === '') return false;
    $st = $pdo->prepare('SELECT COUNT(*) FROM paiements WHERE ' . sprintf(SQL_REF_NORM, 'ref_transaction') . ' = ? AND annule_le IS NULL');
    $st->execute([$n]);
    if ($st->fetchColumn() > 0) return true;
    $st = $pdo->prepare("SELECT COUNT(*) FROM declarations_paiement WHERE " . sprintf(SQL_REF_NORM, 'reference_transaction') . " = ? AND statut IN ('attente','valide') AND id <> ?");
    $st->execute([$n, (int)$sauf_declaration]);
    return $st->fetchColumn() > 0;
}

/** Points d'attention pour le personnel avant de valider une déclaration : liste de textes (vide = rien d'anormal). */
function alertes_declaration(PDO $pdo, array $d): array
{
    $a = [];
    try {
        $sit = situation_scolarite($pdo, (int)$d['etudiant_id']);
        if ((int)$d['montant'] > $sit['reste']) $a[] = 'Montant supérieur au reste à payer (' . fcfa($sit['reste']) . ').';
        if ($sit['reste'] === 0) $a[] = 'La scolarité de cet étudiant est déjà soldée.';
        if (!empty($d['date_paiement']) && $d['date_paiement'] < date('Y-m-d', strtotime('-45 days'))) $a[] = 'Paiement daté de plus de 45 jours.';
        $r = $pdo->prepare("SELECT COUNT(*) FROM declarations_paiement WHERE etudiant_id = ? AND statut = 'refuse' AND cree_le > DATE_SUB(NOW(), INTERVAL 90 DAY)");
        $r->execute([(int)$d['etudiant_id']]);
        if ($r->fetchColumn() >= 2) $a[] = 'Cet étudiant a déjà eu 2 déclarations refusées ou plus ces 90 derniers jours.';
        if (empty($d['preuve'])) $a[] = 'Aucune preuve jointe (capture ou bordereau).';
    } catch (Throwable $e) {
    }
    return $a;
}

/** Rappel (cloche + téléphone) à l'étudiant dont une tranche arrive à échéance (≤ 7 jours) ou est en retard. 1 rappel max tous les 3 jours. */
function rappel_tranche(PDO $pdo, array $u): void
{
    try {
        if (!empty($_SESSION['rappel_tranche_vu'])) return;
        $_SESSION['rappel_tranche_vu'] = 1;
        $eid = etudiant_id_connecte();
        if (!$eid) return;
        $sit = situation_scolarite($pdo, $eid);
        $t = $sit['prochaine'];
        if (!$t || empty($t['date_limite'])) return;
        $jours = (int)floor((strtotime($t['date_limite']) - strtotime(date('Y-m-d'))) / 86400);
        if ($jours > 7) return;
        $x = $pdo->prepare("SELECT COUNT(*) FROM notifications WHERE user_id = ? AND titre LIKE 'Rappel de paiement%' AND cree_le > DATE_SUB(NOW(), INTERVAL 3 DAY)");
        $x->execute([$u['id']]);
        if ($x->fetchColumn() > 0) return;
        $reste = max(0, $t['montant'] - $t['paye']);
        notifier((int)$u['id'], 'Rappel de paiement', ($jours < 0 ? 'La tranche « ' . $t['libelle'] . ' » est en retard' : ($jours === 0 ? 'La tranche « ' . $t['libelle'] . ' » est à payer aujourd\'hui' : 'La tranche « ' . $t['libelle'] . ' » est à payer dans ' . $jours . ' jour(s)')) . ' : reste ' . fcfa($reste) . '.', 'etudiant/scolarite.php', $jours < 0 ? 'alerte' : 'info');
    } catch (Throwable $e) {
    }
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
    $nom = upload_nom();
    $ext = enregistrer_document($champ, 'storage/preuves', $nom, 'Preuve : envoie une image (JPG, PNG) ou un PDF.');
    return "$nom.$ext";
}

/** Prévient toute l'équipe financière (administrateurs actifs et secrétaires actives). */
function notifier_personnel_finance(string $titre, string $message): void
{
    $lignes = db()->query("SELECT id, role FROM users WHERE role IN ('admin','secretaire') AND statut = 'actif'")->fetchAll();
    foreach ($lignes as $l) notifier((int)$l['id'], $titre, $message, $l['role'] === 'admin' ? 'admin/paiements.php' : 'secretaire/paiements.php', 'info');
}
