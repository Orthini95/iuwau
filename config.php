<?php
/**
 * config.php — Les réglages techniques de l'application.
 * Avec XAMPP, les valeurs par défaut ci-dessous fonctionnent directement.
 * (Le nom de l'université, le lien WhatsApp, etc. se modifient depuis
 *  l'espace administrateur > Paramètres, pas ici.)
 */

// Fuseau horaire (heures d'arrivée, pointages QR, dates des fiches) : Bénin, UTC+1
date_default_timezone_set('Africa/Porto-Novo');

// Jamais d'erreur technique visible par les visiteurs (elles vont dans le journal du serveur).
// Pour déboguer en local : définir la variable d'environnement IUWAU_DEBUG=1.
ini_set('display_errors', getenv('IUWAU_DEBUG') ? '1' : '0');
ini_set('log_errors', '1');

// --- Connexion à MySQL ---
// En production, crée un fichier config.local.php (modèle : config.local.example.php) : il remplace les valeurs ci-dessous.
if (is_file(__DIR__ . '/config.local.php')) require __DIR__ . '/config.local.php';
defined('DB_HOST') || define('DB_HOST', getenv('IUWAU_DB_HOST') ?: 'localhost');
defined('DB_PORT') || define('DB_PORT', getenv('IUWAU_DB_PORT') ?: '3306');
// Connexion chiffrée (TiDB Cloud, etc.) : mettre DB_SSL à true ; DB_SSL_CA = chemin du certificat (vide = certificats du système)
defined('DB_SSL') || define('DB_SSL', (bool)getenv('IUWAU_DB_SSL'));
defined('DB_SSL_CA') || define('DB_SSL_CA', getenv('IUWAU_DB_SSL_CA') ?: '');
// Sessions en base : forcées par IUWAU_SESSIONS_DB (1/0), sinon automatiques sur Vercel / disque en lecture seule
$sess_env = getenv('IUWAU_SESSIONS_DB');
defined('SESSIONS_DB') || define('SESSIONS_DB', ($sess_env !== false && $sess_env !== '')
    ? in_array(strtolower($sess_env), ['1', 'true', 'on', 'oui'], true)
    : (getenv('VERCEL') || getenv('IUWAU_VERCEL') || !is_writable(__DIR__)));
defined('DB_NAME') || define('DB_NAME', getenv('IUWAU_DB_NAME') ?: 'iuwau');
defined('DB_USER') || define('DB_USER', getenv('IUWAU_DB_USER') ?: 'root');   // XAMPP : root
defined('DB_PASS') || define('DB_PASS', getenv('IUWAU_DB_PASS') ?: '');       // XAMPP : mot de passe vide

// --- Application ---
define('APP_NAME', 'IUWAU');
// Chemin du projet détecté automatiquement (fonctionne dans htdocs/iuwau, htdocs/sitewao/iuwau, etc.)
$racine = rtrim(str_replace('\\', '/', realpath($_SERVER['DOCUMENT_ROOT'] ?? '') ?: ''), '/');
$dossier = str_replace('\\', '/', __DIR__);
define('BASE_URL', getenv('IUWAU_BASE_URL') !== false
    ? rtrim((string)getenv('IUWAU_BASE_URL'), '/')   // ex. Vercel : IUWAU_BASE_URL= (vide = site à la racine)
    : (($racine !== '' && strpos($dossier, $racine) === 0) ? substr($dossier, strlen($racine)) : '/iuwau'));

// Les poids CC/examen et la note de passage se règlent dans Admin > Paramètres > Vie académique.

// --- Listes fixes ---
const NIVEAUX   = ['L1', 'L2', 'L3', 'M1', 'M2'];
const JOURS     = ['Lundi', 'Mardi', 'Mercredi', 'Jeudi', 'Vendredi', 'Samedi'];
const SEMESTRES = ['S1', 'S2'];
const STATUTS_PRESENCE = ['present' => 'Présent', 'absent' => 'Absent', 'retard' => 'Retard', 'excuse' => 'Excusé'];
const MODES_PAIEMENT   = ['Espèces', 'Mobile Money', 'Virement', 'Chèque'];
const ROLES = ['etudiant' => 'Étudiant(e)', 'enseignant' => 'Professeur', 'secretaire' => 'Secrétariat', 'admin' => 'Administrateur'];
const TYPES_PIECE = ['cni' => 'Carte d\'identité (CNI)', 'acte_naissance' => 'Acte de naissance', 'releve_bac' => 'Relevé de notes du Bac', 'passeport' => 'Passeport', 'autre' => 'Autre pièce'];
const TYPES_INCIDENT = ['retard' => 'Retard', 'absence' => 'Absence injustifiée', 'indiscipline' => 'Indiscipline', 'tricherie' => 'Tricherie / fraude', 'tenue' => 'Tenue / comportement', 'felicitation' => 'Félicitations', 'autre' => 'Autre'];
const GRAVITES = ['info' => 'Information', 'avertissement' => 'Avertissement', 'grave' => 'Grave'];
const CATEGORIES_ECRITS = ['Article', 'Témoignage', 'Poème', 'Discours', 'Actualité'];
const CATEGORIES_GALERIE = ['Souvenirs', 'Cérémonies', 'Sorties', 'Cours et ateliers', 'Fêtes et culture', 'Sport'];
