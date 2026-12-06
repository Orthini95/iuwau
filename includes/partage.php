<?php
/**
 * partage.php — Fichiers PDF / Word partagés par l'administration (cours, supports, circulaires).
 * Stockage via fichier_ecrire() (disque ou base). Lecture uniquement par fichier_document.php (jamais de lien direct).
 * Un document peut viser tout le monde, une filière, ou une classe (filière + niveau).
 */
require_once __DIR__ . '/uploads.php';

function docs_table(): void
{
    if (!empty($_SESSION['_docs_ok'])) return;
    db()->exec("CREATE TABLE IF NOT EXISTS documents_partages (
        id INT AUTO_INCREMENT PRIMARY KEY,
        titre VARCHAR(160) NOT NULL,
        description VARCHAR(400) NOT NULL DEFAULT '',
        filiere_id INT NULL, niveau VARCHAR(4) NULL,
        chemin VARCHAR(120) NOT NULL, nom_origine VARCHAR(160) NOT NULL, ext VARCHAR(5) NOT NULL, taille INT NOT NULL DEFAULT 0,
        auteur_id INT NOT NULL, telechargements INT NOT NULL DEFAULT 0,
        cree_le TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
        INDEX idx_cible (filiere_id, niveau), INDEX idx_date (cree_le)
    )");
    $_SESSION['_docs_ok'] = 1;
}

/** Vérifie et enregistre le fichier envoyé (champ « fichier »). Retourne [chemin, ext, taille, nom_origine]. */
function docs_enregistrer(string $champ = 'fichier'): array
{
    $max = max(1, min(4, (int)param('doc_max_mo', '4'))) * 1048576;
    $f = upload_verifier($champ, $max);
    $nom = (string)($_FILES[$champ]['name'] ?? 'document');
    $ext = strtolower(pathinfo($nom, PATHINFO_EXTENSION));
    $octets = (string)file_get_contents($f['tmp_name']);
    if ($ext === 'pdf') {
        if (substr($octets, 0, 5) !== '%PDF-') throw new RuntimeException('Ce fichier n\'est pas un vrai PDF.');
        $mime = 'application/pdf';
    } elseif ($ext === 'docx') {
        if (substr($octets, 0, 4) !== "PK\x03\x04") throw new RuntimeException('Ce fichier n\'est pas un vrai document Word (.docx).');
        if (class_exists('ZipArchive')) {
            $z = new ZipArchive();
            if ($z->open($f['tmp_name']) !== true || $z->locateName('word/document.xml') === false) throw new RuntimeException('Ce fichier n\'est pas un vrai document Word (.docx).');
            $z->close();
        }
        $mime = 'application/vnd.openxmlformats-officedocument.wordprocessingml.document';
    } else {
        throw new RuntimeException('Formats acceptés : PDF ou Word (.docx).');
    }
    $chemin = 'storage/documents/' . bin2hex(random_bytes(16)) . '.' . $ext;
    fichier_ecrire($chemin, $octets, $mime);
    return [$chemin, $ext, strlen($octets), mb_substr(preg_replace('/[^\p{L}\p{N}._ -]/u', '_', $nom), 0, 150)];
}

/** Documents visibles pour un utilisateur (étudiant : sa classe + généraux ; personnel : tout). */
function docs_liste(PDO $pdo, array $u, int $limite = 200): array
{
    docs_table();
    $sql = 'SELECT d.*, f.code AS filiere_code FROM documents_partages d LEFT JOIN filieres f ON f.id = d.filiere_id';
    $a = [];
    if ($u['role'] === 'etudiant') {
        $sql .= ' WHERE (d.filiere_id IS NULL OR (d.filiere_id = (SELECT filiere_id FROM etudiants WHERE user_id = ?) AND (d.niveau IS NULL OR d.niveau = (SELECT niveau FROM etudiants WHERE user_id = ?))))';
        $a = [$u['id'], $u['id']];
    }
    $st = $pdo->prepare($sql . ' ORDER BY d.cree_le DESC, d.id DESC LIMIT ' . (int)$limite);
    $st->execute($a);
    return $st->fetchAll();
}

function docs_visible_pour(PDO $pdo, array $u, array $d): bool
{
    if ($u['role'] !== 'etudiant') return true;
    if (empty($d['filiere_id'])) return true;
    $st = $pdo->prepare('SELECT filiere_id, niveau FROM etudiants WHERE user_id = ?');
    $st->execute([$u['id']]);
    $e = $st->fetch();
    return $e && (int)$e['filiere_id'] === (int)$d['filiere_id'] && (empty($d['niveau']) || $d['niveau'] === $e['niveau']);
}

function docs_taille(int $o): string
{
    return $o >= 1048576 ? number_format($o / 1048576, 1, ',', ' ') . ' Mo' : max(1, (int)round($o / 1024)) . ' Ko';
}
