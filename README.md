# 🏴‍☠️ Gaming Hub — « Pavillon noir »

[![Vérifications](https://github.com/timgmds/gaming-hub/actions/workflows/verifications.yml/badge.svg)](https://github.com/timgmds/gaming-hub/actions/workflows/verifications.yml)

Plateforme de jeux en PHP à l'univers pirate (parchemin, mer gravée, sceaux de cire) :
2048, Wordle, Sudoku, Démineur, Bataille navale, Échecs et Puissance 4 (solo, local et
**en ligne classé ELO**), Poker Texas Hold'em multijoueur avec bots, **défi du jour**,
équipage (amis), notifications, sceaux à collectionner, taverne (chat), classements et capitainerie (admin).

---

## 🚀 Lancer le projet en local (Docker)

Prérequis : [Docker Desktop](https://www.docker.com/products/docker-desktop/) installé et démarré.
Rien d'autre (PHP, MySQL, phpMyAdmin sont dans les conteneurs).

```bash
# 1. (première fois) créer le fichier de config
cp .env.example .env

# 2. démarrer
docker compose up -d --build
```

| Service    | Adresse                 | Identifiants                     |
|------------|-------------------------|----------------------------------|
| Site       | http://localhost:8080   | crée un compte via « Inscription » |
| phpMyAdmin | http://localhost:8081   | connexion automatique (root)     |
| MariaDB    | `localhost:3307`        | `gaminghub` / `gaminghub`        |

La base est créée automatiquement au premier démarrage à partir de `database/schema.sql`.

### Devenir administrateur

Inscris-toi sur le site, puis :

```bash
docker compose exec app php bin/make-admin.php TonPseudo
```

### Commandes utiles

```bash
docker compose logs -f app                       # erreurs PHP / Apache en direct
docker compose exec app php bin/poker-selftest.php   # simule 300 mains de poker et vérifie le moteur
docker compose exec app php bin/chess-selftest.php   # perft + fins de partie du moteur d'échecs serveur
docker compose down                              # arrêter (les données sont conservées)
docker compose down -v                           # arrêter ET effacer la base (repart de zéro)
```

Le panneau **Capitainerie → Diagnostic** vérifie aussi la base, le schéma v4 et les moteurs de poker et d'échecs depuis le navigateur.

---

## 🗂️ Organisation du code

```
gaminghub/
├── public/                 ← SEUL dossier exposé sur le web
│   ├── index.php           ← routeur : toutes les pages passent par /?page=xxx
│   ├── api/                ← endpoints JSON (chat, score, notifications, friends, echecs, puissance4, poker)
│   ├── assets/             ← css, js (app.js, duel.js, un fichier par jeu), img (textures + art/), data
│   ├── manifest.webmanifest + sw.js   ← installable comme une appli (PWA)
├── src/                    ← logique PHP
│   ├── bootstrap.php       ← chargé partout : .env, BDD, session, helpers
│   ├── Database.php        ← connexion PDO + raccourcis (fetch, fetchAll, insert…)
│   ├── auth.php            ← session, connexion, inscription
│   ├── games.php           ← catalogue des jeux + stats/classements
│   ├── helpers.php         ← e() (échappement), CSRF, flash, dates…
│   ├── api.php             ← socle des endpoints JSON
│   ├── social.php          ← équipage (amis), notifications, ELO, fil d'activité
│   ├── achievements.php    ← définitions et attribution des sceaux
│   ├── daily.php           ← défi du jour (graine commune, série, classement)
│   ├── rooms.php / duels.php ← salles en ligne (présence, abandon, ELO) + règles P4/échecs
│   ├── admin.php           ← journal de bord de la capitainerie
│   ├── Chess/              ← moteur d'échecs serveur (coups légaux, mat, pat, nulles)
│   └── Poker/              ← moteur de poker + évaluateur de mains
├── views/                  ← pages HTML (layout, auth, pages, games, admin, errors)
├── database/
│   ├── schema.sql          ← schéma complet (installation neuve)
│   └── migrations/         ← mises à jour d'une base existante
├── bin/                    ← scripts en ligne de commande
├── docker/                 ← image PHP 8.3 + Apache
├── docker-compose.yml
└── .env.example            ← modèle de configuration (copier en .env)
```

### Ajouter un jeu

1. Ajouter une entrée dans `gameRegistry()` (`src/games.php`) → il apparaît sur l'accueil, le classement et le profil.
2. Ajouter la route dans `public/index.php` et créer `views/games/monjeu.php`.
3. En fin de partie, côté JS : `GH.saveScore('monjeu', { score, won, duration })`.

---

## 🌍 Mise en ligne (hébergeur mutualisé)

1. Envoie tout le dossier sur l'hébergeur (sauf `docker/` et `docker-compose.yml`, inutiles là-bas).
   - Si tu peux choisir le dossier racine du site : pointe-le sur `public/`.
   - Sinon, le `.htaccess` à la racine redirige automatiquement vers `public/`.
2. Crée un fichier `.env` sur le serveur avec les identifiants de ta base (voir `.env.example`),
   mets `APP_ENV=production` et `APP_DEBUG=false`, et une `APP_KEY` aléatoire (la clé secrète qui choisit
   le mot du jour du Wordle : `php -r "echo bin2hex(random_bytes(32)), PHP_EOL;"`).
3. Base de données :
   - **Base neuve** : importe `database/schema.sql` dans phpMyAdmin.
   - **Base existante (v2)** : exécute `database/migrations/2026-10-08_v3.sql`, `2026-10-09_v4.sql` puis `2026-10-15_v5.sql`.
   - **Base existante (v3)** : exécute `2026-10-09_v4.sql` puis `2026-10-15_v5.sql`.
   - **Base existante (v4)** : exécute `database/migrations/2026-10-15_v5.sql` une seule fois.

⚠️ Ne mets jamais le fichier `.env` sur GitHub (il est dans `.gitignore`).

---

## 🏴‍☠️ Ce qui a changé en v4 « Pavillon noir »

- **Refonte graphique complète** : parchemin, mer gravée, bois, rubans rouges, sceaux de cire,
  notes manuscrites (Rye, Alegreya, Caveat, Nunito), illustrations détourées, version mobile avec barre d'onglets.
- **Échecs en ligne** : moteur serveur (coups vérifiés, mat, pat, 50 coups, répétition, matériel insuffisant),
  proposition de nulle, abandon, salle publique ou privée par code.
- **ELO** pour les échecs et le Puissance 4 en ligne, grades de marin (Mousse → Amiral), classements dédiés.
- **Défi du jour** : même grille de Wordle, Sudoku et Démineur pour tout le monde, un seul essai, série de jours, classement.
- **Équipage** : amis, invitations en duel en un clic, **notifications** en direct (cloche).
- **17 sceaux** (succès) à débloquer, profils publics.
- **Sécurité** : anti-bruteforce (pseudo et IP), bannissement temporaire ou définitif,
  liens de réinitialisation de mot de passe générés par un admin, changement de mot de passe.
- **Capitainerie** : bannir, générer un lien de reset, journal de bord de chaque action, diagnostic étendu.
- Sons (WebAudio, coupables), animations, règles de chaque jeu dans une fenêtre « ? », PWA installable.

## ✅ Ce qui a changé en v3

- **Poker réécrit** : création de tables qui fonctionne, bots, vrais tours d'enchères,
  relance minimale, side pots, timer de 30 s, main suivante automatique, recave, stats au classement.
- **Chat réparé** (un trigger SQL bloquait l'envoi des messages).
- **Échecs** : plateau réparé (jQuery manquant) et vraie IA à 3 niveaux.
- **Puissance 4** : IA qui respecte la difficulté, matchs nuls en ligne, stats enregistrées.
- **Bataille navale** réparée (un bateau remplissait toute la ligne) + scores sauvegardés.
- **Sécurité** : mot de passe BDD sorti du code (`.env`), protection CSRF partout,
  seul `public/` est exposé, sessions durcies, échappement systématique.
- **Admin** : vraie page de statistiques, modération protégée, diagnostic.
- Docker (PHP 8.3, MariaDB 11, phpMyAdmin) pour tout lancer en une commande.
