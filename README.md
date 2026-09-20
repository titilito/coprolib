# Coprolib

Plateforme gratuite et open source pour gérer sa copropriété : documents,
compteurs d'eau, comptabilité, appels de fonds, messagerie, AG, signature
électronique.

## Fonctionnalités

- **Documents** — dépôt, classement par type, recherche plein texte (OCR
  inclus), métadonnées (ex. type de facture), aperçu inline, liaison avec les
  transactions bancaires.
- **Compte bancaire** — suivi des transactions, pièces jointes, export.
- **Compteurs d'eau** — relevés par appartement, graphique de consommation
  avec extrapolation quand la période dépasse le dernier relevé, coût estimé.
- **Appels de fonds** — génération par période (semestre), calcul par
  appartement, export PDF.
- **Signature électronique** — signature de documents PDF, génération du
  document signé.
- **Messagerie & AG** — messages aux résidents, créneaux et votes pour
  l'assemblée générale, calendrier.
- **Recherche & transport** — recherche transverse sur le site, horaires de
  transports en commun (API PRIM Île-de-France Mobilités).
- **Administration** — utilisateurs, association utilisateur ↔ appartement,
  types de documents, règles d'imputation, tâches cron, Tesseract.

## Stack technique

- **Backend** : PHP 8.2, MySQL/MariaDB, sans framework (contrôleurs plats).
- **Dépendances PHP** (Composer) : PHPMailer, client Gmail API/OAuth2 Google,
  SDK horaires RATP, FPDF/FPDI (PDF).
- **Frontend** : Bootstrap 5, DataTables, Chart.js, flatpickr, SweetAlert2 —
  chargés en CDN, pas de bundler.
- **OCR** : Tesseract + Poppler (`pdftotext`, `pdftoppm`) invoqués en ligne de
  commande depuis `lib/ocr_helpers.php`.
- **Docker** : image `php:8.2-apache` fournie (`Dockerfile`,
  `docker-compose.yml`) pour le développement local.

## Structure du projet

```
db.php, env.php, header.php, footer.php, index.php   Fichiers partagés (restent à la racine)
pages/            Contrôleurs de pages et gestionnaires de formulaires
lib/              Aides partagées (OCR, banque, appels de fonds, mailer...)
api/              Endpoints AJAX/JSON
css/, js/         Styles et scripts front (un fichier par page en général)
documents/, signatures/, signed_documents/, uploads/, files/, tmp_upload/
                  Fichiers déposés par les utilisateurs (hors dépôt git)
pdfjs/            Lecteur PDF vendorisé
scripts/          Scripts de maintenance ponctuels (backfill OCR, sha256...)
translations/     Locales DataTables
logs/             Journaux applicatifs
```

`pages/` contient la quasi-totalité des pages historiquement à plat à la
racine (`documents.php`, `bank.php`, `admin.php`...). **Les URLs publiques
n'ont pas changé** : une règle de réécriture Apache sert `pages/documents.php`
de façon transparente pour une requête sur `/documents.php` (voir
[Configuration Apache](#configuration-apache) ci-dessous). Pas besoin de
mettre à jour un lien ou un favori existant.

## Installation

### Prérequis

- PHP 8.2+ avec `mysqli`, `mbstring`, `gd`.
- MySQL/MariaDB.
- [Composer](https://getcomposer.org/).
- Tesseract OCR + Poppler-utils (`pdftotext`, `pdftoppm`) pour l'OCR des
  documents.
- Apache avec `mod_rewrite`.

### Étapes

1. Cloner le dépôt et installer les dépendances PHP :
   ```bash
   composer install
   ```
2. Copier `.env.example` en `.env` et renseigner les identifiants (base de
   données, SMTP, clé API PRIM pour les horaires de transport) :
   ```bash
   cp .env.example .env
   ```
3. Créer la base de données et importer le schéma (voir `scripts/` pour les
   scripts de backfill ponctuels si besoin).
4. Pointer le `DocumentRoot` Apache vers la racine du projet.

### Configuration Apache

`mod_rewrite` doit être activé, et le bloc suivant doit être présent dans la
configuration du vhost (à l'intérieur de `<Directory VOTRE_DOCROOT>`) pour
que les anciennes URLs à plat continuent de fonctionner après le rangement de
`pages/` :

```apache
RewriteEngine On
RewriteCond %{REQUEST_FILENAME} !-f
RewriteCond %{DOCUMENT_ROOT}/pages%{REQUEST_URI} -f
RewriteRule ^(.+)$ pages/$1 [L]
```

Avec Docker (`docker-compose up`), `a2enmod rewrite` est déjà exécuté dans le
`Dockerfile` ; il ne reste qu'à ajouter la règle ci-dessus dans la config du
vhost Apache de l'image.

## Développement local avec Docker

```bash
docker-compose up
```

Le site est alors accessible sur `http://localhost:8080`.

## Licence

MIT — voir [`LICENSE`](LICENSE).
