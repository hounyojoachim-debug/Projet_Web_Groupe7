# School Presence — Frontend

Application web de gestion de presence, développée avec React et Vite. Elle communique avec l’API Laravel du projet `presence-platform`.

## Prérequis

- Node.js et npm
- Le backend Laravel démarré et accessible depuis le navigateur

## Installation et démarrage

Depuis le dossier `my-app` :

```bash
npm install
npm run dev
```

Vite affiche l’adresse locale dans le terminal (par défaut `http://localhost:5173`).

## Configuration de l’API

Le frontend utilise par défaut `http://127.0.0.1:8000/api`. Pour définir une autre adresse, créez `my-app/.env.local` :

```env
VITE_API_URL=http://127.0.0.1:8000/api
```

Redémarrez Vite après avoir modifié cette variable. Le backend doit autoriser les requêtes du domaine utilisé par Vite (CORS).

## Scripts disponibles

- `npm run dev` : serveur de développement avec rechargement à chaud
- `npm run build` : génération de la version de production dans `my-app/dist`
- `npm run preview` : prévisualisation de la version construite
- `npm run lint` : vérification statique avec Oxlint

## Fonctionnalités

- Inscription et connexion des élèves et parents, récupération et réinitialisation du mot de passe
- Accueil et navigation adaptés au rôle connecté
- Consultation des programmes et filtrage par classe ou par enfant
- Ouverture de séances de présence, génération du QR code et affichage de son UUID
- Saisie manuelle des présences et scan QR par un élève connecté
- Dépôt, consultation et traitement des demandes d’absence
- Mise à jour des présences en « Justifié » pour les demandes approuvées correspondantes
- Notifications avec filtres, pagination, compteur, alertes dans l’application et signal sonore
- Administration des années scolaires, classes, matières, élèves, emplois du temps, comptes et liens parent-élève
- Consultation des rapports et gestion du profil

## Structure du frontend

```text
my-app/
├── public/           # Icônes et ressources statiques
├── src/
│   ├── components/   # Accueil, navigation, composants d’interface
│   ├── Pages/        # Écrans de l’application
│   ├── lib/          # Accès API et session locale
│   ├── App.jsx       # Routes et mise en page
│   └── main.jsx      # Point d’entrée React
├── package.json
└── vite.config.js
```

## Notes

- Les appels authentifiés transmettent le jeton sous la forme `Authorization: Bearer <token>`.
- L’API des notifications est interrogée périodiquement pour afficher les nouvelles entrées sans recharger la page. Le navigateur peut limiter la lecture du son tant que l’utilisateur n’a pas interagi avec la page.
- L’accès caméra demande une origine sécurisée (`HTTPS` ou `localhost`) et l’autorisation du navigateur. La lecture automatique du QR dépend de la prise en charge de `BarcodeDetector` ; la saisie de l’UUID reste disponible en secours.
