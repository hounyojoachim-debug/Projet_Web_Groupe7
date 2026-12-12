# Plateforme de gestion des établissements scolaires

API REST Laravel pour la gestion des établissements primaires et secondaires, d’enseignement général et technique. La plateforme couvre les comptes et rôles, les classes et programmes de cours, le suivi des présences, les demandes d’absence et les notifications.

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

SEED_ADMIN_EMAIL=adminschool@school-presence.local
SEED_ADMIN_NAME=Administrateur
SEED_ADMIN_PASSWORD=votre-mot-de-passe

FILESYSTEM_DISK=local
```

Créer la base de données, puis lancer les migrations, le seed administrateur et l’API :

```bash
php artisan migrate --seed
php artisan storage:link
php artisan serve
```

*(Si `SEED_ADMIN_PASSWORD` est laissé vide dans `.env`, un mot de passe temporaire aléatoire est généré automatiquement et affiché une fois dans le terminal lors du seed.)*

L’API est alors disponible sous `http://127.0.0.1:8000/api`. Le projet ne doit pas versionner `.env`, les secrets SMTP, les tokens ou les fichiers téléversés.

## Déploiement

1. Installer PHP, Composer et les extensions Laravel sur le serveur, puis récupérer le code et exécuter `composer install --no-dev --optimize-autoloader`.
2. Créer `.env` sur le serveur avec `APP_ENV=production`, `APP_DEBUG=false`, une `APP_KEY` unique, `APP_URL`, `APP_FRONTEND_URL` et les paramètres de la base de données.
3. Vérifier que le serveur web pointe uniquement vers le dossier `public/` et que `storage/` ainsi que `bootstrap/cache/` sont accessibles en écriture par l’utilisateur du serveur.
4. Exécuter les migrations de production avec `php artisan migrate --force`.
5. Préparer les caches avec `php artisan optimize` et redémarrer PHP-FPM / le serveur web après la mise en ligne.
6. Sauvegarder régulièrement la base de données et `storage/app/private`, qui contient les justificatifs d’absence.

Ne jamais rendre `storage/app/private` publiquement accessible. Les justificatifs sont téléchargés via l’endpoint authentifié et soumis aux contrôles d’accès de l’API.

### Configuration email

Les notifications fonctionnelles (absence, création de profil, liaison parent-élève, etc.) sont enregistrées dans la boîte de notifications interne. Le serveur SMTP est nécessaire surtout pour les liens de réinitialisation du mot de passe. Configurer les paramètres `MAIL_MAILER`, `MAIL_HOST`, `MAIL_PORT`, `MAIL_USERNAME`, `MAIL_PASSWORD`, `MAIL_ENCRYPTION` et `MAIL_FROM_ADDRESS` dans l’environnement du serveur.

## Règles d’accès principales

Tous les endpoints métier, à l’exception de l’inscription, de la connexion et de la réinitialisation du mot de passe, requièrent un token Sanctum :

```http
Authorization: Bearer <token>
Accept: application/json
```

- **Admin** : administration des comptes d’établissement et accès aux fonctions d’administration autorisées.
- **Direction** : gestion des données scolaires, des comptes enseignants/direction selon les règles du contrôleur, revue des demandes d’absence, gestion des séances et rapports.
- **Enseignant** : consultation de ses classes et emplois du temps, ouverture/pointage/clôture des séances de ses cours, consultation des permissions acceptées concernant ses classes.
- **Élève** : consultation de sa classe et de son programme, scan QR pour son propre compte et demandes d’absence le concernant.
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
