-- ============================================================
--  IUWAU v3 — Base de données (MySQL / MariaDB)
--  Import : phpMyAdmin > onglet "Importer" > choisir ce fichier
--  ATTENTION : ce script repart de zéro (il supprime les anciennes
--  tables IUWAU avant de les recréer).
-- ============================================================

SET NAMES utf8mb4;
CREATE DATABASE IF NOT EXISTS iuwau CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE iuwau;

SET FOREIGN_KEY_CHECKS = 0;
DROP TABLE IF EXISTS pointages, seances_qr, salles, tranches, moyens_paiement, rapports_delegue, delegues, responsables_filiere, tentatives_connexion, journal, notifications, declarations_paiement, surveillance,
  ecrits, galerie, communiques_lus, communiques, messages_contact, exploits, parametres,
  paiements, presences, fiches_presence, emploi_du_temps, notes, cours, etudiants, filieres, enseignants, users;
SET FOREIGN_KEY_CHECKS = 1;

-- Réglages modifiables par l'administrateur (nom, WhatsApp, signatures, sécurité...)
CREATE TABLE parametres (
  cle    VARCHAR(60) PRIMARY KEY,
  valeur TEXT NOT NULL
) ENGINE=InnoDB;

-- Comptes de connexion (admin, enseignants, étudiants).
-- statut : 'attente' = inscription en attente de validation par l'administration.
CREATE TABLE users (
  id                 INT AUTO_INCREMENT PRIMARY KEY,
  nom                VARCHAR(80)  NOT NULL,
  prenom             VARCHAR(80)  NOT NULL,
  email              VARCHAR(150) NOT NULL UNIQUE,
  mot_de_passe       VARCHAR(255) NOT NULL,          -- toujours HASHÉ, jamais en clair
  role               ENUM('admin','secretaire','enseignant','etudiant') NOT NULL,
  statut             ENUM('attente','actif','refuse','suspendu') NOT NULL DEFAULT 'attente',
  motif_refus        VARCHAR(255) NULL,
  photo              VARCHAR(120) NULL,              -- chemin relatif dans uploads/photos
  mdp_a_changer      TINYINT(1)   NOT NULL DEFAULT 0, -- 1 = doit changer son mot de passe à la prochaine connexion
  valide_par         INT NULL,
  valide_le          DATETIME NULL,
  derniere_connexion DATETIME NULL,
  cree_le            TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_users_statut (statut, role),
  FOREIGN KEY (valide_par) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB;

-- Informations propres aux enseignants
CREATE TABLE enseignants (
  id         INT AUTO_INCREMENT PRIMARY KEY,
  user_id    INT NOT NULL UNIQUE,
  specialite VARCHAR(120) NULL,
  grade      VARCHAR(60)  NULL,
  telephone  VARCHAR(30)  NULL,
  diplome    VARCHAR(150) NULL,
  piece      VARCHAR(120) NULL,                      -- pièce justificative (dossier storage/, jamais publique)
  FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- Filières (SIL, GC, ...) : frais annuels + un enseignant RESPONSABLE de filière
CREATE TABLE filieres (
  id              INT AUTO_INCREMENT PRIMARY KEY,
  code            VARCHAR(20)  NOT NULL UNIQUE,
  nom             VARCHAR(150) NOT NULL,
  description     TEXT NULL,
  frais_scolarite INT NOT NULL DEFAULT 0              -- en FCFA, par année
) ENGINE=InnoDB;

-- Responsables de filière : 2 au maximum par filière (limite contrôlée par l'application),
-- nommés par l'administration. Ils font l'appel et la surveillance de leur filière.
CREATE TABLE responsables_filiere (
  id            INT AUTO_INCREMENT PRIMARY KEY,
  filiere_id    INT NOT NULL,
  enseignant_id INT NOT NULL,
  nomme_par     INT NULL,
  nomme_le      TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uniq_resp (filiere_id, enseignant_id),
  FOREIGN KEY (filiere_id)    REFERENCES filieres(id)    ON DELETE CASCADE,
  FOREIGN KEY (enseignant_id) REFERENCES enseignants(id) ON DELETE CASCADE,
  FOREIGN KEY (nomme_par)     REFERENCES users(id)       ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE etudiants (
  id                INT AUTO_INCREMENT PRIMARY KEY,
  user_id           INT NOT NULL UNIQUE,
  matricule         VARCHAR(30) NULL UNIQUE,
  filiere_id        INT NOT NULL,
  niveau            ENUM('L1','L2','L3','M1','M2') NOT NULL DEFAULT 'L1',
  sexe              ENUM('M','F') NOT NULL DEFAULT 'M',
  telephone         VARCHAR(30) NULL,
  date_naissance    DATE NULL,
  lieu_naissance    VARCHAR(100) NULL,
  adresse           VARCHAR(150) NULL,
  tuteur_nom        VARCHAR(100) NULL,
  tuteur_tel        VARCHAR(30)  NULL,
  dernier_diplome   VARCHAR(150) NULL,                -- ex. Baccalauréat D 2024
  type_piece        ENUM('cni','acte_naissance','releve_bac','passeport','autre') NULL,
  piece             VARCHAR(120) NULL,                -- pièce d'identité / justificative (storage/)
  annee_academique  VARCHAR(9) NOT NULL,              -- ex. 2026-2027
  acces_libre_jusqu DATE NULL,                        -- dérogation : accès sans restriction de scolarité jusqu à cette date
  code_verification VARCHAR(20) NULL UNIQUE,          -- code imprimé sur l'attestation
  date_inscription  DATE NOT NULL,                    -- date de la demande
  date_validation   DATE NULL,
  INDEX idx_etu_classe (filiere_id, niveau),
  FOREIGN KEY (user_id)    REFERENCES users(id)    ON DELETE CASCADE,
  FOREIGN KEY (filiere_id) REFERENCES filieres(id) ON DELETE RESTRICT
) ENGINE=InnoDB;

-- Délégués : un seul par classe (filière + niveau d'étude), nommé par l'administration.
CREATE TABLE delegues (
  id          INT AUTO_INCREMENT PRIMARY KEY,
  filiere_id  INT NOT NULL,
  niveau      VARCHAR(10) NOT NULL,
  etudiant_id INT NOT NULL,
  nomme_par   INT NULL,
  nomme_le    TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uniq_delegue_classe (filiere_id, niveau),
  UNIQUE KEY uniq_delegue_etudiant (etudiant_id),
  FOREIGN KEY (filiere_id)  REFERENCES filieres(id)  ON DELETE CASCADE,
  FOREIGN KEY (etudiant_id) REFERENCES etudiants(id) ON DELETE CASCADE,
  FOREIGN KEY (nomme_par)   REFERENCES users(id)     ON DELETE SET NULL
) ENGINE=InnoDB;

-- Rapports du délégué : remontées de la classe vers l'administration et les responsables
CREATE TABLE rapports_delegue (
  id          INT AUTO_INCREMENT PRIMARY KEY,
  delegue_id  INT NOT NULL,
  sujet       VARCHAR(150) NOT NULL,
  message     TEXT NOT NULL,
  statut      ENUM('nouveau','traite') NOT NULL DEFAULT 'nouveau',
  reponse     VARCHAR(500) NULL,
  traite_par  INT NULL,
  cree_le     TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (delegue_id) REFERENCES delegues(id) ON DELETE CASCADE,
  FOREIGN KEY (traite_par) REFERENCES users(id)    ON DELETE SET NULL
) ENGINE=InnoDB;

-- Informations propres aux étudiants. Le matricule et le code de vérification
-- ne sont attribués qu'à la VALIDATION de l'inscription par l'administration.
-- Cours (matières)
CREATE TABLE cours (
  id            INT AUTO_INCREMENT PRIMARY KEY,
  code          VARCHAR(20)  NOT NULL UNIQUE,
  intitule      VARCHAR(150) NOT NULL,
  filiere_id    INT NOT NULL,
  niveau        ENUM('L1','L2','L3','M1','M2') NOT NULL,
  semestre      ENUM('S1','S2') NOT NULL DEFAULT 'S1',
  credits       TINYINT NOT NULL DEFAULT 3,
  enseignant_id INT NULL,
  FOREIGN KEY (filiere_id)    REFERENCES filieres(id)    ON DELETE RESTRICT,
  FOREIGN KEY (enseignant_id) REFERENCES enseignants(id) ON DELETE SET NULL
) ENGINE=InnoDB;

-- Notes : une ligne par (étudiant, cours)
CREATE TABLE notes (
  id          INT AUTO_INCREMENT PRIMARY KEY,
  etudiant_id INT NOT NULL,
  cours_id    INT NOT NULL,
  note_cc     DECIMAL(4,2) NULL,     -- contrôle continu /20
  note_examen DECIMAL(4,2) NULL,     -- examen /20
  UNIQUE KEY uniq_etudiant_cours (etudiant_id, cours_id),
  FOREIGN KEY (etudiant_id) REFERENCES etudiants(id) ON DELETE CASCADE,
  FOREIGN KEY (cours_id)    REFERENCES cours(id)     ON DELETE CASCADE
) ENGINE=InnoDB;

-- Emploi du temps hebdomadaire
CREATE TABLE emploi_du_temps (
  id          INT AUTO_INCREMENT PRIMARY KEY,
  cours_id    INT NOT NULL,
  jour        ENUM('Lundi','Mardi','Mercredi','Jeudi','Vendredi','Samedi') NOT NULL,
  heure_debut TIME NOT NULL,
  heure_fin   TIME NOT NULL,
  salle       VARCHAR(40) NULL,
  FOREIGN KEY (cours_id) REFERENCES cours(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- Fiche de présence : une par cours et par date (créée par le professeur,
-- le responsable de filière ou l'administrateur)
CREATE TABLE fiches_presence (
  id          INT AUTO_INCREMENT PRIMARY KEY,
  cours_id    INT NOT NULL,
  date_seance DATE NOT NULL,
  cree_par    INT NULL,
  cree_le     TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uniq_cours_date (cours_id, date_seance),
  FOREIGN KEY (cours_id) REFERENCES cours(id) ON DELETE CASCADE,
  FOREIGN KEY (cree_par) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB;

-- Statut de chaque étudiant sur une fiche (heure_arrivee renseignée quand l'étudiant pointe par QR code)
CREATE TABLE presences (
  id          INT AUTO_INCREMENT PRIMARY KEY,
  fiche_id    INT NOT NULL,
  etudiant_id INT NOT NULL,
  statut      ENUM('present','absent','retard','excuse') NOT NULL DEFAULT 'present',
  heure_arrivee DATETIME NULL,
  UNIQUE KEY uniq_fiche_etudiant (fiche_id, etudiant_id),
  FOREIGN KEY (fiche_id)    REFERENCES fiches_presence(id) ON DELETE CASCADE,
  FOREIGN KEY (etudiant_id) REFERENCES etudiants(id)       ON DELETE CASCADE
) ENGINE=InnoDB;

-- Salles de cours : chaque salle a un QR code fixe à coller sur la porte
CREATE TABLE salles (
  id     INT AUTO_INCREMENT PRIMARY KEY,
  nom    VARCHAR(60) NOT NULL UNIQUE,
  jeton  CHAR(24) NOT NULL UNIQUE,
  actif  TINYINT(1) NOT NULL DEFAULT 1
) ENGINE=InnoDB;

-- Pointage : séance ouverte par un enseignant (cours) ou l'administration (enseignants), dans une salle
CREATE TABLE seances_qr (
  id            INT AUTO_INCREMENT PRIMARY KEY,
  cours_id      INT NULL,
  salle_id      INT NULL,
  cible         ENUM('etudiants','enseignants') NOT NULL DEFAULT 'etudiants',
  libelle       VARCHAR(150) NOT NULL,
  date_seance   DATE NOT NULL,
  ouvre_le      DATETIME NOT NULL,
  ferme_le      DATETIME NOT NULL,
  tolerance_min INT NOT NULL DEFAULT 15,
  code_pin      CHAR(4) NOT NULL,             -- code annoncé en classe par l'enseignant
  ouverte       TINYINT(1) NOT NULL DEFAULT 1,
  cree_par      INT NULL,
  cree_le       TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_ouverte (ouverte, ferme_le),
  FOREIGN KEY (cours_id) REFERENCES cours(id) ON DELETE CASCADE,
  FOREIGN KEY (salle_id) REFERENCES salles(id) ON DELETE SET NULL,
  FOREIGN KEY (cree_par) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB;

-- Journal des arrivées (étudiants et enseignants) avec l'heure exacte
CREATE TABLE pointages (
  id            INT AUTO_INCREMENT PRIMARY KEY,
  seance_id     INT NOT NULL,
  user_id       INT NOT NULL,
  heure_arrivee DATETIME NOT NULL,
  statut        ENUM('present','retard') NOT NULL DEFAULT 'present',
  mode          ENUM('qr','manuel') NOT NULL DEFAULT 'qr',   -- manuel = marqué par l'enseignant (étudiant sans connexion)
  ip            VARCHAR(45) NULL,
  UNIQUE KEY uniq_seance_user (seance_id, user_id),
  FOREIGN KEY (seance_id) REFERENCES seances_qr(id) ON DELETE CASCADE,
  FOREIGN KEY (user_id)   REFERENCES users(id)      ON DELETE CASCADE
) ENGINE=InnoDB;

-- Surveillance : registre de discipline tenu par le responsable de filière
CREATE TABLE surveillance (
  id               INT AUTO_INCREMENT PRIMARY KEY,
  etudiant_id      INT NOT NULL,
  auteur_id        INT NULL,
  type             ENUM('retard','absence','indiscipline','tricherie','tenue','felicitation','autre') NOT NULL DEFAULT 'autre',
  gravite          ENUM('info','avertissement','grave') NOT NULL DEFAULT 'info',
  description      TEXT NOT NULL,
  date_faits       DATE NOT NULL,
  visible_etudiant TINYINT(1) NOT NULL DEFAULT 1,
  cree_le          TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_surv_etudiant (etudiant_id, date_faits),
  FOREIGN KEY (etudiant_id) REFERENCES etudiants(id) ON DELETE CASCADE,
  FOREIGN KEY (auteur_id)   REFERENCES users(id)     ON DELETE SET NULL
) ENGINE=InnoDB;

-- Paiements de scolarité (encaissés / validés)
CREATE TABLE paiements (
  id            INT AUTO_INCREMENT PRIMARY KEY,
  etudiant_id   INT NOT NULL,
  montant       INT NOT NULL,                 -- en FCFA
  motif         VARCHAR(120) NOT NULL DEFAULT 'Scolarité',
  mode          VARCHAR(30)  NOT NULL DEFAULT 'Espèces',
  date_paiement DATE NOT NULL,
  reference     VARCHAR(40) NULL,             -- numéro du reçu (REC-0001)
  code_verification CHAR(12) NULL,            -- code imprimé sur le reçu : permet de vérifier son authenticité sur le site
  ref_transaction VARCHAR(60) NULL,           -- référence Mobile Money / bordereau (anti-doublon)
  recu_par      INT NULL,                     -- qui a enregistré / confirmé l'encaissement
  annule_le     DATETIME NULL,                -- un paiement n'est jamais supprimé : il est annulé (traçabilité)
  annule_par    INT NULL,
  annule_motif  VARCHAR(255) NULL,
  INDEX idx_paiement_etudiant (etudiant_id, annule_le),
  UNIQUE KEY uniq_code_recu (code_verification),
  FOREIGN KEY (etudiant_id) REFERENCES etudiants(id) ON DELETE CASCADE,
  FOREIGN KEY (recu_par)    REFERENCES users(id)     ON DELETE SET NULL,
  FOREIGN KEY (annule_par)  REFERENCES users(id)     ON DELETE SET NULL
) ENGINE=InnoDB;

-- Échéancier : montant de chaque tranche de la scolarité, par filière
CREATE TABLE tranches (
  id          INT AUTO_INCREMENT PRIMARY KEY,
  filiere_id  INT NOT NULL,
  numero      TINYINT NOT NULL,
  libelle     VARCHAR(60) NOT NULL,
  montant     INT NOT NULL,
  date_limite DATE NULL,
  UNIQUE KEY uniq_tranche (filiere_id, numero),
  FOREIGN KEY (filiere_id) REFERENCES filieres(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- Où payer : comptes bancaires, Mobile Money, caisse...
CREATE TABLE moyens_paiement (
  id        INT AUTO_INCREMENT PRIMARY KEY,
  type      ENUM('banque','mobile_money','caisse','autre') NOT NULL DEFAULT 'banque',
  libelle   VARCHAR(80) NOT NULL,
  titulaire VARCHAR(120) NULL,
  numero    VARCHAR(80) NOT NULL,
  details   VARCHAR(255) NULL,
  actif     TINYINT(1) NOT NULL DEFAULT 1,
  ordre     INT NOT NULL DEFAULT 0
) ENGINE=InnoDB;


-- Paiements DÉCLARÉS par l'étudiant (Mobile Money...) : à valider par l'administration
CREATE TABLE declarations_paiement (
  id                   INT AUTO_INCREMENT PRIMARY KEY,
  etudiant_id          INT NOT NULL,
  montant              INT NOT NULL,
  mode                 VARCHAR(30) NOT NULL,
  reference_transaction VARCHAR(60) NOT NULL,
  preuve               VARCHAR(80) NULL,       -- capture / photo du bordereau (stockée hors du web, voir fichier.php)
  date_paiement        DATE NOT NULL,
  statut               ENUM('attente','valide','refuse') NOT NULL DEFAULT 'attente',
  traite_par           INT NULL,
  traite_le            DATETIME NULL,
  motif_refus          VARCHAR(255) NULL,
  cree_le              TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_decl_statut (statut),
  FOREIGN KEY (etudiant_id) REFERENCES etudiants(id) ON DELETE CASCADE,
  FOREIGN KEY (traite_par)  REFERENCES users(id)     ON DELETE SET NULL
) ENGINE=InnoDB;

-- Communiqués publiés par l'administration
CREATE TABLE communiques (
  id        INT AUTO_INCREMENT PRIMARY KEY,
  titre     VARCHAR(150) NOT NULL,
  contenu   TEXT NOT NULL,
  cible     ENUM('tous','etudiants','enseignants') NOT NULL DEFAULT 'tous',
  urgent    TINYINT(1) NOT NULL DEFAULT 0,
  auteur_id INT NULL,
  cree_le   TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (auteur_id) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB;

-- Qui a lu quel communiqué (pour le badge de notification)
CREATE TABLE communiques_lus (
  user_id       INT NOT NULL,
  communique_id INT NOT NULL,
  PRIMARY KEY (user_id, communique_id),
  FOREIGN KEY (user_id)       REFERENCES users(id)       ON DELETE CASCADE,
  FOREIGN KEY (communique_id) REFERENCES communiques(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- Notifications personnelles (inscription validée, note publiée, sanction...)
CREATE TABLE notifications (
  id      INT AUTO_INCREMENT PRIMARY KEY,
  user_id INT NOT NULL,
  titre   VARCHAR(150) NOT NULL,
  message VARCHAR(500) NOT NULL,
  lien    VARCHAR(150) NULL,
  type    ENUM('info','succes','alerte') NOT NULL DEFAULT 'info',
  lu      TINYINT(1) NOT NULL DEFAULT 0,
  cree_le TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_notif_user (user_id, lu),
  FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- Messages envoyés depuis le formulaire de contact du site
CREATE TABLE messages_contact (
  id      INT AUTO_INCREMENT PRIMARY KEY,
  nom     VARCHAR(100) NOT NULL,
  email   VARCHAR(150) NOT NULL,
  sujet   VARCHAR(150) NOT NULL,
  message TEXT NOT NULL,
  lu      TINYINT(1) NOT NULL DEFAULT 0,
  cree_le TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

-- Exploits / réalisations affichés sur le site
CREATE TABLE exploits (
  id          INT AUTO_INCREMENT PRIMARY KEY,
  titre       VARCHAR(150) NOT NULL,
  description TEXT NOT NULL,
  annee       SMALLINT NOT NULL,
  categorie   VARCHAR(40) NOT NULL DEFAULT 'Réussite'
) ENGINE=InnoDB;

-- Galerie : souvenirs en photos (publication après validation de l'administration)
CREATE TABLE galerie (
  id           INT AUTO_INCREMENT PRIMARY KEY,
  titre        VARCHAR(150) NOT NULL,
  legende      VARCHAR(255) NULL,
  image        VARCHAR(120) NOT NULL,
  miniature    VARCHAR(120) NOT NULL,
  categorie    VARCHAR(40) NOT NULL DEFAULT 'Souvenirs',
  date_souvenir DATE NULL,
  statut       ENUM('attente','publie','refuse') NOT NULL DEFAULT 'attente',
  motif_refus  VARCHAR(255) NULL,
  auteur_id    INT NULL,
  cree_le      TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_galerie_statut (statut, cree_le),
  FOREIGN KEY (auteur_id) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB;

-- Écrits : articles, témoignages, poèmes, discours (publication après validation)
CREATE TABLE ecrits (
  id          INT AUTO_INCREMENT PRIMARY KEY,
  titre       VARCHAR(150) NOT NULL,
  categorie   ENUM('Article','Témoignage','Poème','Discours','Actualité') NOT NULL DEFAULT 'Article',
  resume      VARCHAR(255) NULL,
  contenu     TEXT NOT NULL,
  image       VARCHAR(120) NULL,
  auteur_id   INT NULL,
  auteur_nom  VARCHAR(120) NOT NULL,
  statut      ENUM('attente','publie','refuse') NOT NULL DEFAULT 'attente',
  motif_refus VARCHAR(255) NULL,
  cree_le     TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_ecrits_statut (statut, cree_le),
  FOREIGN KEY (auteur_id) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB;

-- Journal d'audit : qui a fait quoi, quand, depuis quelle adresse IP
CREATE TABLE journal (
  id      INT AUTO_INCREMENT PRIMARY KEY,
  user_id INT NULL,
  action  VARCHAR(60)  NOT NULL,
  details VARCHAR(255) NULL,
  ip      VARCHAR(45)  NULL,
  cree_le TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_journal_action (action),
  INDEX idx_journal_date (cree_le),
  FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB;

-- Tentatives de connexion (anti force brute : blocage par adresse e-mail et par IP)
CREATE TABLE tentatives_connexion (
  id          INT AUTO_INCREMENT PRIMARY KEY,
  identifiant VARCHAR(150) NOT NULL,
  ip          VARCHAR(45)  NOT NULL,
  succes      TINYINT(1)   NOT NULL DEFAULT 0,
  cree_le     TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_tent_id (identifiant, cree_le),
  INDEX idx_tent_ip (ip, cree_le)
) ENGINE=InnoDB;

-- ============================================================
--  Données de départ
--  Comptes de démonstration (à changer / supprimer avant la vraie mise en service) :
--    admin@iuwau.bj      / Admin@123   (administrateur : pas d'inscription publique ;
--                                         il doit changer son mot de passe à la 1re connexion)
--    prof@iuwau.bj       / Prof@123    (professeur)
--    resp@iuwau.bj       / Resp@123    (professeur RESPONSABLE de la filière SIL)
--    etudiant@iuwau.bj   / Etud@123    (+ etudiant2@ et etudiant3@, même mot de passe)
--    candidat@iuwau.bj   / Cand@123    (étudiant EN ATTENTE de validation)
-- ============================================================
INSERT INTO parametres (cle, valeur) VALUES
 ('nom_universite',   'Institut Universitaire West Africa Union'),
 ('sigle',            'IUWAU'),
 ('slogan',           'Former aujourd''hui les talents de demain'),
 ('ville',            'Calavi'),
 ('adresse',          'Abomey-Calavi, Bénin'),
 ('telephone',        '+229 00 00 00 00'),
 ('email_contact',    'contact@exemple.bj'),
 ('whatsapp_url',     'https://chat.whatsapp.com/REMPLACE_PAR_TON_LIEN'),
 ('annee_academique', '2026-2027'),
 ('directeur',        'Le Directeur'),
 ('directeur_fonction','Le Directeur'),
 ('de_nom',           'Le Directeur des Études'),
 ('de_fonction',      'Directeur des Études'),
 ('a_propos',         'Notre institut accompagne ses étudiants vers l''excellence académique et professionnelle, avec des formations tournées vers le numérique, l''ingénierie et les sciences.'),
 ('mission',          'Offrir une formation supérieure de qualité, accessible et adaptée aux réalités du marché de l''emploi en Afrique de l''Ouest.'),
 ('vision',           'Devenir une université de référence qui forme des diplômés compétents, créatifs et engagés dans le développement de leur pays.'),
 ('bulletins_publies','1'),
 ('code_professeur',  '');

INSERT INTO users (id, nom, prenom, email, mot_de_passe, role, statut, mdp_a_changer, valide_le) VALUES
 (1,'Administrateur','Principal','admin@iuwau.bj','$2y$10$o3vQ6ISeEL/EnLw5Yf7MrOSROUMo4kDmoWrNvqau1yTSs8qcNDj.6','admin','actif',1,NOW()),
 (2,'Agbodjan','Marc','prof@iuwau.bj','$2y$10$9SZbyQloDP3EqkIXP98/COJ.wJDr9oxlBzwmdEqpzm4UqRUqMrVL2','enseignant','actif',0,NOW()),
 (3,'Houngbo','Awa','etudiant@iuwau.bj','$2y$10$M.tMxarU5TEsX1wYb8CAJei5E51NKv6exq7st6Ztkhw00A3jTW6XS','etudiant','actif',0,NOW()),
 (4,'Kpossou','Jean','etudiant2@iuwau.bj','$2y$10$M.tMxarU5TEsX1wYb8CAJei5E51NKv6exq7st6Ztkhw00A3jTW6XS','etudiant','actif',0,NOW()),
 (5,'Dossou','Marie','etudiant3@iuwau.bj','$2y$10$M.tMxarU5TEsX1wYb8CAJei5E51NKv6exq7st6Ztkhw00A3jTW6XS','etudiant','actif',0,NOW()),
 (6,'Gbaguidi','Sylvie','resp@iuwau.bj','$2y$10$K/b71PldswywkbJFEk9mr./WsV.36byCPwYuKPArThubhakmLYdt2','enseignant','actif',0,NOW()),
 (9,'Secrétaire','Principale','secretaire@iuwau.bj','$2y$10$kB2jaMM0J4akmpzrLNES6.fs/LUTmxOCg/xid2IB0xYS7Toixq3/G','secretaire','actif',0,NOW()),
 (7,'Ahouansou','Prince','candidat@iuwau.bj','$2y$10$W8tZfNP/12BLABsrWaC/3e8Wv4v0BjS7/zhc5EKy1PUMolT7spgKG','etudiant','attente',0,NULL),
 (8,'Tokpanou','Rodrigue','candidat.prof@iuwau.bj','$2y$10$W8tZfNP/12BLABsrWaC/3e8Wv4v0BjS7/zhc5EKy1PUMolT7spgKG','enseignant','attente',0,NULL);

INSERT INTO enseignants (id, user_id, specialite, grade, telephone, diplome) VALUES
 (1,2,'Programmation web','Master','0100000000','Master en Génie logiciel'),
 (2,6,'Réseaux et cybersécurité','Master','0100000009','Master en Réseaux et télécoms'),
 (3,8,'Bases de données','Licence','0100000010','Licence en Informatique');

INSERT INTO filieres (id, code, nom, description, frais_scolarite) VALUES
 (1,'SIL','Systèmes Informatiques et Logiciels','Développement logiciel, bases de données, réseaux et cybersécurité.',250000),
 (2,'GC','Génie Civil','Construction, structures, topographie et gestion de chantier.',300000),
 (3,'MICROBIO','Microbiologie','Analyses biologiques, hygiène, qualité et laboratoire.',280000);

INSERT INTO responsables_filiere (filiere_id, enseignant_id, nomme_par) VALUES (1, 2, 1);

INSERT INTO etudiants (id, user_id, matricule, filiere_id, niveau, sexe, telephone, date_naissance, lieu_naissance, dernier_diplome, annee_academique, code_verification, date_inscription, date_validation) VALUES
 (1,3,'ETU260001',1,'L2','F','0100000001','2005-03-14','Cotonou','Baccalauréat D 2024','2026-2027','AB12CD34EF','2026-10-05','2026-10-05'),
 (2,4,'ETU260002',1,'L2','M','0100000002','2004-08-22','Porto-Novo','Baccalauréat C 2023','2026-2027','GH56JK78LM','2026-10-06','2026-10-06'),
 (3,5,'ETU260003',1,'L2','F','0100000003','2005-11-02','Abomey-Calavi','Baccalauréat D 2024','2026-2027','NP90QR12ST','2026-10-06','2026-10-06'),
 (4,7,NULL,1,'L1','M','0100000007','2007-01-19','Cotonou','Baccalauréat D 2026','2026-2027',NULL,'2026-11-20',NULL);
INSERT INTO delegues (filiere_id, niveau, etudiant_id, nomme_par) VALUES (1, 'L2', 1, 1);

INSERT INTO cours (id, code, intitule, filiere_id, niveau, semestre, credits, enseignant_id) VALUES
 (1,'WEB201','Développement web',1,'L2','S1',4,1),
 (2,'BDD201','Bases de données',1,'L2','S1',4,1),
 (3,'ALG201','Algorithmique avancée',1,'L2','S1',3,NULL),
 (4,'RES202','Réseaux informatiques',1,'L2','S2',3,2),
 (5,'SEC201','Introduction à la cybersécurité',1,'L2','S1',3,2);

INSERT INTO notes (etudiant_id, cours_id, note_cc, note_examen) VALUES
 (1,1,14.50,12.00),(1,2,11.00,13.50),(1,3,9.00,10.50),
 (2,1,12.00,15.00),(2,2,8.50,9.00),(2,3,13.00,12.00),
 (3,1,16.00,14.50),(3,2,15.00,16.00),(3,3,12.50,11.00);

INSERT INTO emploi_du_temps (cours_id, jour, heure_debut, heure_fin, salle) VALUES
 (1,'Lundi','08:00:00','10:00:00','Salle A1'),
 (2,'Mercredi','10:00:00','12:00:00','Labo 2'),
 (3,'Jeudi','14:00:00','16:00:00','Salle B3'),
 (1,'Vendredi','08:00:00','10:00:00','Salle A1'),
 (5,'Mardi','10:00:00','12:00:00','Salle B1');

INSERT INTO fiches_presence (id, cours_id, date_seance, cree_par) VALUES (1,1,'2026-11-16',2),(2,1,'2026-11-20',2);
INSERT INTO presences (fiche_id, etudiant_id, statut) VALUES
 (1,1,'present'),(1,2,'absent'),(1,3,'present'),
 (2,1,'retard'),(2,2,'present'),(2,3,'present');

INSERT INTO surveillance (etudiant_id, auteur_id, type, gravite, description, date_faits, visible_etudiant) VALUES
 (2,6,'absence','avertissement','Absence non justifiée au cours de Développement web du 16/11/2026.','2026-11-16',1),
 (3,6,'felicitation','info','Félicitations pour l''assiduité et la participation en classe.','2026-11-18',1);

INSERT INTO paiements (etudiant_id, montant, motif, mode, date_paiement, reference, code_verification, ref_transaction, recu_par) VALUES
 (1,150000,'Scolarité - 1re tranche','Mobile Money','2026-10-05','REC-0001','K7M2Q9XA4TBD','MP261005.1234.A56789',1),
 (2,250000,'Scolarité - totalité','Espèces','2026-10-06','REC-0002','R3W8N5ZC6HYE',NULL,1),
 (3,100000,'Scolarité - 1re tranche','Espèces','2026-10-06','REC-0003','V9D4P2LF7GJS',NULL,1);

INSERT INTO tranches (filiere_id, numero, libelle, montant, date_limite) VALUES
 (1,1,'1re tranche (inscription)',100000,'2026-10-31'),(1,2,'2e tranche',100000,'2027-01-31'),(1,3,'3e tranche (solde)',50000,'2027-04-30'),
 (2,1,'1re tranche (inscription)',120000,'2026-10-31'),(2,2,'2e tranche',120000,'2027-01-31'),(2,3,'3e tranche (solde)',60000,'2027-04-30'),
 (3,1,'1re tranche (inscription)',110000,'2026-10-31'),(3,2,'2e tranche',110000,'2027-01-31'),(3,3,'3e tranche (solde)',60000,'2027-04-30');

INSERT INTO moyens_paiement (type, libelle, titulaire, numero, details, ordre) VALUES
 ('banque','Virement bancaire','IUWAU','BJ00 0000 0000 0000 0000 0000','Banque exemple, agence de Calavi — mets le motif « Scolarité + ton matricule »',1),
 ('mobile_money','MTN MoMo','IUWAU','01 00 00 00 00','Dépôt sur ce numéro puis déclare le paiement avec la référence reçue par SMS',2),
 ('mobile_money','Moov Money','IUWAU','01 00 00 00 01',NULL,3),
 ('caisse','Caisse du secrétariat','Secrétariat','—','Paiement en espèces au secrétariat : le reçu est établi sur place',4);

INSERT INTO salles (nom, jeton) VALUES ('Salle A1','a1f3k9x2m7q4w8e5r6t1y3u0'),('Salle B2','b2g4l0y3n8r5x9f6s7u2z4v1'),('Amphithéâtre','c3h5m1z4p9s6y0g7t8v3a5w2');

INSERT INTO declarations_paiement (etudiant_id, montant, mode, reference_transaction, date_paiement, statut) VALUES
 (3,50000,'Mobile Money','MP261118.1234.A56789','2026-11-18','attente');

INSERT INTO communiques (titre, contenu, cible, urgent, auteur_id) VALUES
 ('Début des examens du semestre 1','Les examens du premier semestre débuteront le lundi 8 décembre 2026. Les convocations seront affichées une semaine avant.','tous',1,1),
 ('Paiement de la 2e tranche','Les étudiants sont invités à régler la deuxième tranche de la scolarité avant la fin du mois de décembre.','etudiants',0,1),
 ('Remise des notes de contrôle continu','Les enseignants sont priés de saisir les notes de contrôle continu avant le 30 novembre.','enseignants',0,1);

INSERT INTO notifications (user_id, titre, message, lien, type) VALUES
 (3,'Bienvenue sur IUWAU','Ton inscription est validée : tu peux consulter tes notes, ton emploi du temps et ta scolarité.','etudiant/accueil.php','succes'),
 (2,'Bienvenue sur IUWAU','Ton compte professeur est actif. L''administration t''a attribué la responsabilité de la filière SIL.','enseignant/filiere.php','succes'),
 (1,'Nouvelles demandes d''inscription','Des inscriptions attendent votre validation.','admin/validations.php','alerte');

INSERT INTO exploits (titre, description, annee, categorie) VALUES
 ('Hackathon inter-universitaire (exemple)','Texte d''exemple à remplacer : une équipe d''étudiants a remporté une place sur le podium d''un hackathon.',2026,'Compétition'),
 ('Taux de réussite en hausse (exemple)','Texte d''exemple à remplacer : décrivez ici une réussite réelle de votre université.',2025,'Réussite'),
 ('Partenariat avec des entreprises (exemple)','Texte d''exemple à remplacer : stages et insertion professionnelle des diplômés.',2025,'Partenariat');

INSERT INTO ecrits (titre, categorie, resume, contenu, auteur_id, auteur_nom, statut) VALUES
 ('Mot de bienvenue (exemple)','Discours','Un texte d''exemple à remplacer par le vrai mot de la direction.','Chers étudiants, chers enseignants,\n\nBienvenue dans cette nouvelle année académique. Ce texte est un exemple : remplacez-le depuis l''espace administrateur, rubrique « Écrits ».\n\nTravaillons ensemble avec rigueur et passion.',1,'La Direction','publie'),
 ('Ma première semaine à l''université (exemple)','Témoignage','Témoignage d''exemple d''une étudiante de L1.','Texte d''exemple : les étudiants peuvent proposer leurs propres témoignages depuis leur espace ; l''administration les valide avant publication.',3,'Awa H.','publie');
