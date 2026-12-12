# School Presence — Frontend

Application web de gestion des présences scolaires, développée avec React et Vite. Elle communique avec l’API Laravel du projet `presence-platform`.

## Prérequis

- Node.js et npm installés
- Le backend Laravel démarré et accessible depuis le navigateur

## Installation et démarrage

Depuis le dossier `my-app` :

```bash
npm install
npm run dev
```

Vite affiche l’adresse locale dans le terminal. Par défaut, elle est `http://localhost:5173`.

## Configuration de l’API

Par défaut, le frontend utilise l’API à l’adresse `http://127.0.0.1:8000/api`. Pour indiquer une autre adresse, créez le fichier `my-app/.env.local` :

```env
VITE_API_URL=http://127.0.0.1:8000/api
```

Redémarrez Vite après toute modification de cette variable. Le backend doit autoriser les requêtes provenant de l’adresse de Vite (configuration CORS).

## Commandes disponibles

- `npm run dev` : démarrer le serveur de développement avec rechargement à chaud
- `npm run build` : créer la version de production dans `my-app/dist`
- `npm run preview` : prévisualiser la version construite
- `npm run lint` : analyser le code avec Oxlint

## Fonctionnalités

- Inscription et connexion des élèves et des parents
- Réinitialisation du mot de passe
- Accueil et navigation adaptés au rôle connecté
- Consultation des emplois du temps, avec filtres par classe ou par enfant
- Ouverture des séances de présence par les enseignants et la direction
- Génération et affichage du QR code et de son UUID
- Pointage des élèves par scan QR ou saisie manuelle de l’UUID
- Saisie et consultation des listes de présence
- Dépôt, consultation et traitement des demandes d’absence
- Marquage « Justifié » lorsque la demande approuvée correspond à l’absence
- Notifications avec filtres, pagination, compteur et alertes dans l’application
- Administration des années scolaires, classes, matières, élèves, emplois du temps, comptes et liens parent-élève
- Téléchargement des rapports de présence
- Gestion du profil et changement de mot de passe

## Organisation des fichiers

```text
my-app/
├── public/           # Icônes et fichiers statiques
├── src/
│   ├── components/   # Accueil, navigation et composants partagés
│   ├── Pages/        # Pages de l’application
│   ├── lib/          # Appels API et gestion de la session
│   ├── App.jsx       # Routes et mise en page
│   └── main.jsx      # Point d’entrée React
├── package.json
└── vite.config.js
```

## Notes d’utilisation

- Les requêtes authentifiées envoient le jeton dans l’en-tête `Authorization: Bearer <token>`.
- Les notifications sont vérifiées périodiquement afin d’afficher les nouvelles entrées sans recharger la page. Selon les réglages du navigateur, le son peut nécessiter une première interaction avec la page.
- L’accès à la caméra nécessite une origine sécurisée (`HTTPS` ou `localhost`) et l’autorisation du navigateur.
- La lecture automatique du QR code dépend de la prise en charge de `BarcodeDetector` par le navigateur. Si elle n’est pas disponible, l’élève peut saisir l’UUID affiché par l’enseignant.
