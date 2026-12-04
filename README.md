# IUWAU v5 — Gestion d'université (PHP · MySQL/TiDB · JavaScript maison dans assets/app.js)

## Installation (XAMPP)
1. Copie le dossier `iuwau` dans `C:\xampp\htdocs\` (le chemin est détecté automatiquement, même dans un sous-dossier).
2. Lance **Apache** et **MySQL** dans XAMPP.
3. Dans phpMyAdmin → *Importer* → choisis `database.sql` (⚠ il **recrée** la base `iuwau` : les anciennes données sont effacées).
4. Ouvre `http://localhost/iuwau/`.
5. PHP ≥ 8.1 et l'extension **GD** sont nécessaires (photos, signatures). Dans `C:\xampp\php\php.ini` vérifie que `extension=gd` n'est pas précédé d'un `;`, puis redémarre Apache.

## Comptes de démonstration
| Rôle | Email | Mot de passe |
|---|---|---|
| Administrateur (= Directeur des Études) | admin@iuwau.bj | Admin@123 (changement obligatoire à la 1re connexion) |
| Professeur | prof@iuwau.bj | Prof@123 |
| Professeur **responsable de la filière SIL** | resp@iuwau.bj | Resp@123 |
| Étudiant **délégué de SIL L2** | etudiant@iuwau.bj | Etud@123 |
| Étudiants | etudiant@ / etudiant2@ / etudiant3@iuwau.bj | Etud@123 |
| Étudiant en attente de validation | candidat@iuwau.bj | Cand@123 |
| Professeur en attente | candidat.prof@iuwau.bj | Cand@123 |

Avant la vraie mise en service : décoche « Afficher les comptes de démonstration » (Paramètres → Sécurité) et supprime ces comptes.

## Nouveautés de la v3
- **Menu gauche (PC)** : le problème d'espace au survol est corrigé ; menu groupé par thèmes.
- **Validation par l'administration** : toute inscription (étudiant ou professeur) reste « en attente » ; aucun accès avant validation. Motif de refus, notification de la décision, matricule généré à la validation. Même principe pour paiements déclarés, photos et écrits.
- **Anti-usurpation** : le rôle n'est jamais choisi par le visiteur ; impossible de se faire passer pour professeur ou admin.
- **Nominations** (Admin → Nominations) : l'administrateur nomme **2 responsables au plus par filière** et **1 délégué par niveau d'étude**. La personne nommée est notifiée et voit apparaître son espace.
  - *Responsable de filière* : appel et fiches de présence, surveillance, tableau de bord, co-responsable, délégués, **rapports des délégués** (ceux de sa filière) avec réponse.
  - *Délégué de classe* : liste et assiduité de sa classe, **rapports** envoyés à l'administration et aux responsables, suivi des réponses. Pas d'accès aux notes des camarades.
- **Pointage par QR code** : le professeur (Pointage QR) ou l'admin ouvre une séance pour un cours et affiche le QR sur l'écran de la salle. L'étudiant le scanne avec l'**appareil photo de son téléphone** (le site n'a pas de JavaScript, il ne peut pas ouvrir la caméra lui-même), confirme, et son **heure d'arrivée** est enregistrée (retard automatique après la tolérance) dans la fiche de présence. Le QR change toutes les 60 s ; un **code à 6 chiffres** sert de secours (page « Scanner » de l'étudiant). Les professeurs pointent aussi (QR ouvert par l'admin).
  ⚠ Sous XAMPP : dans *Paramètres → Vie académique → Adresse du site pour les QR codes*, mets l'adresse de ton PC sur le réseau (ex. `http://192.168.1.20/iuwau`) : `localhost` n'est pas atteignable depuis un téléphone. PC et téléphones doivent être sur le même Wi-Fi (ou héberge le site en ligne).
- **Reçus** : Admin → Paramètres → « Logo, signatures et cachet » : logo, signature du secrétariat (signataire par défaut du reçu), cachet. Sans image, le reçu garde un cadre pour signer et tamponner à la main.
- **Photo de profil**, **changement de mot de passe** (admin inclus), **police Poppins** (site et PDF).
- **Galerie** et **Écrits** sur le site officiel ; les étudiants/profs proposent, l'admin valide.
- **Signatures** (directeur, Directeur des Études) et **cachet** sur attestation, bulletin et reçu ; logo et photo sur l'attestation.
- **50+ paramètres** administrables (8 sections).
- **Sécurité** : en-têtes (CSP), sessions durcies, blocage après échecs (email + IP), CSRF, anti-robot, uploads contrôlés, journal d'audit.

## Dossier `docs/`
Cahier des charges, Analyse SI (Word + PDF), `IUWAU.asi` (toutes les tables, pour AnalyseSI) et `Dictionnaire_de_donnees.md` (liste des 27 tables et colonnes, utile si AnalyseSI refuse l'import).

## Sur un vrai serveur
Active HTTPS, change les mots de passe, garde les fichiers `.htaccess` (ils protègent `includes/`, `storage/` et bloquent l'exécution PHP dans `uploads/`) et sauvegarde la base régulièrement.

Nouveautés v5 (messagerie, fil d'actualité, connexion mémorisée, mot de passe oublié par code) : voir `LISEZMOI.md` à la racine du zip.
