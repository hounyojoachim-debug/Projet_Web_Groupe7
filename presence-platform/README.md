# Plateforme de gestion de presence des établissements scolaires

API REST Laravel pour la gestion de presence des établissements primaires et secondaires. La plateforme couvre les comptes et rôles, les classes et programmes de cours, le suivi des présences, les demandes d’absence et les notifications.

## Fonctionnalités

- Authentification par Laravel Sanctum avec tokens Bearer.
- Gestion des années scolaires, classes, élèves, comptes parents et liens parent-élève.
- Gestion des matières et des créneaux d’emploi du temps.
- Ouverture et clôture des séances de présence, pointage manuel ou par QR code, retards et absences justifiées.
- Demandes d’absence ou de permission avec justificatif privé, décision de la direction et consultation des demandes acceptées par les enseignants concernés.
- Notifications internes consultables depuis l’API. Les emails restent utilisés pour la réinitialisation du mot de passe.
- Rapports de présence exportables en PDF.

## Prérequis

- PHP 8.3 ou plus récent et les extensions requises par Laravel.
- Composer 2.
- MySQL.
- Un serveur web configuré avec `public/` comme racine web en production.

## Installation locale

Depuis la racine de ce dépôt :

```bash
composer install
cp .env.example .env
php artisan key:generate
```

Configurer ensuite `.env` avec le nom de base de données, l’utilisateur et le mot de passe. Exemple MySQL :

```dotenv
APP_NAME=Gestion_de_presence
APP_ENV=local
APP_DEBUG=true
APP_URL=http://127.0.0.1:8000
APP_FRONTEND_URL=http://localhost:5173

DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=presence_platform
DB_USERNAME=root
DB_PASSWORD=

FILESYSTEM_DISK=local

# À renseigner avant de créer le premier compte administrateur
SEED_ADMIN_EMAIL=
SEED_ADMIN_NAME=
SEED_ADMIN_PASSWORD=
```

Les variables `SEED_ADMIN_*` doivent être renseignées avant d’exécuter le seeder. Ne laisse pas l’adresse et le nom vides : choisis également un mot de passe temporaire fort.

Créer la base de données, puis lancer les migrations et l’API :

```bash
php artisan migrate --seed
php artisan storage:link
php artisan serve
```

L’API est alors disponible sous `http://127.0.0.1:8000/api`. Le projet ne doit pas versionner `.env`, les secrets SMTP, les tokens ou les fichiers téléversés.

### Création du premier compte administrateur

Renseigne les variables `SEED_ADMIN_*` dans `.env` avec les informations souhaitées pour le premier compte :

```dotenv
SEED_ADMIN_EMAIL=admin@exemple.com
SEED_ADMIN_NAME=Administrateur
SEED_ADMIN_PASSWORD=CHOISIR_UN_MOT_DE_PASSE_TEMPORAIRE_FORT
```

Après avoir exécuté les migrations, lancer le seeder :

```bash
php artisan db:seed
```

Le compte est créé avec l’adresse, le nom et le mot de passe que vous avez configurés. Le seeder doit être exécuté une seule fois pour initialiser l’administrateur. Retirer ensuite `SEED_ADMIN_PASSWORD` des variables d’environnement ; si le seeder est relancé, il peut réinitialiser le mot de passe du compte.

### Configuration email

Les notifications fonctionnelles (absence, création de profil, liaison parent-élève, etc.) sont enregistrées dans la boîte de notifications interne. Un serveur SMTP est nécessaire pour envoyer les liens de réinitialisation du mot de passe. Configure les paramètres `MAIL_MAILER`, `MAIL_HOST`, `MAIL_PORT`, `MAIL_USERNAME`, `MAIL_PASSWORD`, `MAIL_ENCRYPTION` et `MAIL_FROM_ADDRESS` dans les variables d’environnement de l’hébergeur. Ne mets jamais les identifiants SMTP dans Git.

## Règles d’accès principales

Tous les endpoints métier, à l’exception de l’inscription, de la connexion et de la réinitialisation du mot de passe, requièrent un token Sanctum :

```http
Authorization: Bearer <token>
Accept: application/json
```

- **Admin** : administration des comptes d’établissement et accès aux fonctions d’administration autorisées.
- **Direction** : gestion des données scolaires, des comptes enseignants/direction selon les règles du contrôleur, revue des demandes d’absence, gestion des séances et rapports.
- **Enseignant** : consultation de ses classes et emplois du temps, ouverture/pointage/clôture des séances de ses cours, consultation des permissions acceptées concernant ses classes.
- **Élève** : consultation de sa classe et de son programme, lecture du code QR avec son propre compte et demandes d’absence le concernant.
- **Parent** : consultation du programme des classes de ses enfants, demandes d’absence pour ses enfants, lecture de ses demandes et téléchargement autorisé de leurs justificatifs.

Les rôles transmis par le client ne donnent pas de privilèges élevés : l’inscription publique ne crée que des comptes élève ou parent. La création des comptes administratifs et enseignants est restreinte aux rôles autorisés côté API. Un enseignant ne peut consulter que les créneaux et demandes relatifs aux classes où il enseigne. Parents et élèves sont limités aux enfants ou au profil qui leur sont liés.

## Routes utiles

Toutes les routes sont préfixées par `/api`.

|Méthode|Route|Accès / usage|
|---|---|---|
|`POST`|`/register`, `/login`|Inscription élève/parent et connexion|
|`GET`|`/classes`|Classes visibles par le compte authentifié|
|`GET`|`/classes/{schoolClass}/schedule`|Programme hebdomadaire d’une classe accessible|
|`GET`|`/schedules?school_class_id={id}`|Créneaux filtrés par classe, avec contrôle des classes visibles|
|`GET`|`/teacher/absence-requests/approved`|Permissions/justifications acceptées pour les classes de l’enseignant; filtres `school_class_id`, `date`, `per_page`|
|`GET`|`/absence-requests/{id}/document`|Téléchargement authentifié d’un justificatif autorisé|
|`POST`|`/attendance-sessions`|Ouvrir une séance de présence|
|`POST`|`/attendance-sessions/{id}/mark`|Marquer `present`, `absent`, `late` ou `excused`|
|`POST`|`/attendance/scan`|Pointage par scan QR d’un élève connecté|
|`GET`|`/notifications`|Boîte de notifications de l’utilisateur connecté|
|`GET`|`/reports/attendance`|Export PDF des présences d’une classe sur une période|
|`GET/POST/DELETE`|`/admin/users`|Gestion des comptes par l’admin ou la direction|

Pour marquer comme justifiée une absence d’une séance déjà clôturée, l’API exige une demande acceptée de type permission ou justification correspondant à l’élève et à la séance (identifiant de présence ou intervalle de dates). Le pointage d’un élève reste limité à la classe de la séance et l’enseignant doit être assigné au cours.

## Format des réponses

Les réponses JSON usuelles suivent l’enveloppe `{ "message": "...", "data": ... }`. Les erreurs de validation utilisent le format Laravel avec un statut HTTP `422`. Les listes paginées peuvent également renvoyer un objet `meta`.

## Tests et outils

```bash
php artisan test
vendor/bin/pint --test
```
