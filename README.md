# Projet_Web_Groupe7
# School Presence — Plateforme de gestion de présence scolaire (Groupe 7)

> **Application en ligne :** https://ephemeral-melba-a50ca4.netlify.app

## 1. But de l'application

**School Presence** est une plateforme web complète destinée aux établissements scolaires (primaires et secondaires, enseignement général et technique). Elle permet de digitaliser et automatiser tout le suivi des présences :

- Organiser les années scolaires, les classes, les matières et les emplois du temps.
- Faciliter la prise de présence en cours (par **liste numérique** ou par **scan de QR code**).
- Alerter automatiquement les parents en cas d'absence et détecter les **absences successives**.
- Gérer les demandes de **permission** (absence imprévue), de **justification** et de **contestation** avec pièce justificative.
- Générer des **rapports de présence au format PDF**.

---

## 2. Structure du projet

Le dépôt regroupe le Back-end et le Front-end sur la branche `main` :

```text
Projet_Web_Groupe7/
├── presence-platform/      # API REST Back-end (PHP / Laravel 13 / Sanctum / MySQL)
├── react-project/my-app/   # Interface Front-end (React 19 / Vite / Sass)
└── README.md               # Documentation générale du projet
```

Documentations techniques détaillées :
- Back-end : [`presence-platform/README.md`](presence-platform/README.md)
- Front-end : [`react-project/README.md`](react-project/README.md)

---

## 3. Ce qui a été réalisé

### Back-end (`presence-platform/`)
- **Authentification & Sécurité (Laravel Sanctum) :** inscription élève/parent, connexion par token Bearer, déconnexion, profil utilisateur, réinitialisation de mot de passe par e-mail et contrôle d'accès par rôles (`EnsureUserHasRole`).
- **Organisation scolaire :** CRUD complet des années scolaires, classes (avec consultation des élèves et du programme d'une classe), élèves, liens parent-élève, matières et emplois du temps (avec détection des conflits horaires de classe, d'enseignant et de salle).
- **Présences & QR Code :** ouverture et clôture des séances de cours, génération d'un token QR unique par séance, pointage élève par scan QR (avec détection automatique des retards) et pointage manuel par l'enseignant ou la direction.
- **Demandes liées aux absences :** dépôt de demandes (`permission`, `justification`, `dispute`) avec téléversement de justificatif privé (PDF/JPG/PNG), validation ou refus par la direction, et téléchargement sécurisé du justificatif.
- **Notifications & Alertes :** notification automatique aux parents lors de la clôture d'une séance avec absence, alerte en cas d'absences successives, et notifications d'activité (profil, changement de classe, lien parent-élève).
- **Rapports PDF :** export des relevés de présence par classe et par période au format PDF (`/api/reports/attendance`).
- **Tests automatisés :** suite complète PHPUnit couvrant l'authentification, les autorisations, les emplois du temps, les présences, les demandes d'absence, les notifications et le seeder.

### Front-end (`react-project/my-app/`)
- **Connexion & Inscription (`/connexion`) :** interface unifiée avec bascule connexion / création de compte élève ou parent / mot de passe oublié.
- **Accueil & Navigation adaptés au rôle :** menus dynamiques selon les droits de l'utilisateur connecté.
- **Programmes (`/programme`) :** consultation hebdomadaire des cours par classe ou par enfant.
- **Présences (`/presence`) :** ouverture de séance, affichage du QR code, saisie manuelle des statuts et scan QR par caméra (ou saisie de l'UUID en secours) côté élève.
- **Demandes d'absence (`/demandes`) :** formulaire de dépôt avec pièce justificative, suivi des statuts et interface de validation/refus pour la direction.
- **Notifications (`/notifications`) :** centre de notifications avec compteur de non-lues, filtres, pagination et alerte sonore/visuelle.
- **Consultation & Rapports (`/consultation`) :** historique des présences et téléchargement des relevés PDF.
- **Administration (`/administration`) :** gestion complète des années scolaires, classes, élèves, liens parent-élève, matières, emplois du temps et comptes utilisateurs.
- **Mon compte (`/profil`) :** consultation et mise à jour des informations personnelles et du mot de passe.

---

## 4. Comment les utilisateurs se connectent (Rôles et accès)

La plateforme utilise **une seule page de connexion (`/connexion`)** pour tous les profils :

| Rôle | Comment obtenir un compte ? | Comment se connecter ? | Droits principaux |
|---|---|---|---|
| **Élève (`student`)** | Inscription libre sur `/connexion` (« Créer un compte » → *Élève*) ou créé par l'établissement | E-mail + mot de passe sur « Se connecter » | Consulter son programme, scanner le QR code de présence, soumettre des demandes d'absence |
| **Parent (`parent`)** | Inscription libre sur `/connexion` (« Créer un compte » → *Parent*) ou créé par l'établissement | E-mail + mot de passe sur « Se connecter » | Consulter le programme et les présences de ses enfants, recevoir les alertes d'absence, soumettre des demandes |
| **Enseignant (`teacher`)** | Créé par l'administrateur dans **Administration** | E-mail + mot de passe fournis par l'établissement sur « Se connecter » | Ouvrir/clôturer ses séances, afficher le QR code, marquer les présences, consulter les permissions approuvées |
| **Direction (`direction`)** | Créé par l'administrateur dans **Administration** | E-mail + mot de passe fournis par l'établissement sur « Se connecter » | Gérer les données scolaires, traiter (accepter/refuser) les demandes d'absence, marquer les présences, exporter les PDF |
| **Administrateur (`admin`)** | Créé au démarrage via `php artisan migrate --seed` | E-mail + mot de passe admin sur « Se connecter » | Administrer les utilisateurs (`direction`, `teacher`, `student`, `parent`) et les ressources scolaires |

> **Important :** par sécurité, le formulaire public « Créer un compte » est volontairement limité aux **élèves** et aux **parents**. Les enseignants, la direction et les administrateurs utilisent directement l'onglet **« Se connecter »** avec les identifiants créés par l'établissement.

---

## 5. Installation et lancement en local

### Prérequis
- PHP 8.3+ (avec `openssl`, `pdo_mysql`, `mbstring`, `fileinfo`, `curl`, `zip`)
- Composer 2
- MySQL 8.0+ (ou MariaDB)
- Node.js & npm

### 1) Démarrer le Back-end (`presence-platform/`)

1. Créer une base de données MySQL vide (ex. `presence_platform`).
2. Copier `.env.example` en `.env` et configurer l'accès MySQL (`DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD`).
3. *(Optionnel, recommandé avant le seed)* Définir les identifiants du premier compte administrateur dans `.env` (sans jamais les commiter sur GitHub) :
   ```dotenv
   SEED_ADMIN_EMAIL=admin@ecole.test
   SEED_ADMIN_NAME="Administrateur"
   SEED_ADMIN_PASSWORD=votre-mot-de-passe
   ```
   *(Si `SEED_ADMIN_PASSWORD` n'est pas défini, un mot de passe temporaire aléatoire sera généré et affiché une fois dans le terminal lors du seed.)*
4. Installer les dépendances, migrer et lancer le serveur API :
   ```bash
   cd presence-platform
   composer install
   php artisan key:generate
   php artisan migrate --seed
   php artisan storage:link
   php artisan serve
   ```
   Le back-end écoute sur `http://127.0.0.1:8000`.

### 2) Démarrer le Front-end (`react-project/my-app/`)

Dans un second terminal :
```bash
cd react-project/my-app
npm install
npm run dev
```
L'application est accessible dans le navigateur sur **`http://localhost:5173`**.

---

## 6. Vérification technique (Tests & Build)

- **Tests Back-end :**
  ```bash
  cd presence-platform
  php artisan test
  ```
- **Build & Lint Front-end :**
  ```bash
  cd react-project/my-app
  npm run lint
  npm run build
  ```
