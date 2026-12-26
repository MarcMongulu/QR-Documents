# QR Documents

Application web et Android pour classer des documents et les partager par QR Code.

Site en ligne : https://qrdocuments.lxi.be

## Fonctionnalités

- Dossiers et sous-dossiers, bibliothèque avec recherche et filtres, corbeille
- Partages par QR Code : durée limitée, désactivation, révocation, compteurs
- Plusieurs administrateurs, avec un super administrateur
- Documents stockés hors du dossier public

## Technologies

PHP (PDO), MySQL / MariaDB, JavaScript, Flutter

## Organisation

- `web/` : pages du site
- `backend/` : traitements et API mobile
- `mobile/` : application Flutter

## Configuration

Copier `backend/config/hosting.exemple.php` en `hosting.php` sur le serveur et le remplir. La structure de la base de données n’est pas incluse.

Développé par Marc Mongulu.
