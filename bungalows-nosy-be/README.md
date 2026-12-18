# Bungalows de Nosy Be

Application de réservation du TP Flight PHP / SQLite.

## Démarrage

Depuis ce dossier :

```bash
composer install
php -S localhost:8000 -t public
```

Ouvrir <http://localhost:8000>. La base `data/bungalows.sqlite` est créée à
partir de `schema.sql` et `seed.sql` lorsqu'elle n'existe pas. Sauvegardez-la
avant toute réinitialisation.

## Fonctionnalités présentes sur `Manoina_dev`

- `POST /devis` : disponibilité R2, prix R5-R6, minimum R7, remises R8-R10,
  taxe R11 et acompte R12.
- `POST /reserver` : recalcule le devis et contrôle puis insère la réservation
  dans une transaction `BEGIN IMMEDIATE` (R15).
- `POST /annuler/@id` : la route existe, mais la méthode d'annulation reste à
  implémenter.
- R1/R3/R4 et R13/R14 restent à intégrer depuis les tâches de la personne A.

## Vérifications

```bash
php tests/GestionReservationsTest.php
php concurrence.php
```

Le script de concurrence crée et supprime des bases SQLite temporaires ; il ne
modifie pas `data/bungalows.sqlite`.

Les notes du binôme sont dans [`NOTES.md`](NOTES.md). Les journaux individuels
sont sous [`journal/`](journal/).
