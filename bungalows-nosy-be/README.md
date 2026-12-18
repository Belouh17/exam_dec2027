# Bungalows de Nosy Be

Application de réservation réalisée avec Flight PHP et SQLite pour le TP.
Les exigences fonctionnelles et les jeux d'essai attendus sont détaillés dans
[`tp-etudiant.md`](tp-etudiant.md).

## Démarrage

Depuis ce dossier :

```bash
composer install
php -S localhost:8000 -t public
```

Ouvrir <http://localhost:8000>. La base `data/bungalows.sqlite` est créée à
partir de `schema.sql` et `seed.sql` si elle n'existe pas. Sauvegardez-la avant
de la supprimer pour réinitialiser les données locales.

## Fonctionnalités et architecture

- `POST /devis` : valide les dates, la capacité et la disponibilité, puis
  affiche les nuits, les remises, la taxe et l'acompte.
- `POST /reserver` : recalcule le devis et contrôle puis enregistre la
  réservation dans une transaction `BEGIN IMMEDIATE`.
- `POST /annuler/@id` : applique les règles R13/R14 et conserve l'historique
  avec une annulation logique.
- `src/Base.php` et `src/Dates.php` : accès SQLite et outils de dates.
- `src/ValidationDemande.php` : validations R1/R3/R4 et disponibilité R2.
- `src/Tarification.php` : prix R5/R6, minimum R7 et devis R8 à R12.
- `src/GestionReservations.php` : orchestration des devis et réservations ; elle réutilise les classes de validation et de tarification.
- `src/Annulation.php` : calcul de la pénalité et du remboursement.
- `app/views/accueil.php` : formulaire, résultat et liste des réservations.

## Vérification de concurrence

Lancer `php tests/GestionReservationsTest.php
Lancer `php concurrence.php` pour comparer deux connexions sans verrou puis
avec `BEGIN IMMEDIATE`. Le script initialise des bases SQLite temporaires et
les supprime ensuite ; il ne touche pas à `data/bungalows.sqlite`.

## Livraison

Le dossier [`journal/`](journal/) contient les modèles et les journaux
individuels attendus :

- `journal-ETU003991.md` et `journal-ETU004035.md`
- `journal-ia-ETU003991.md` et `journal-ia-ETU004035.md`

Les journaux actuels sont des brouillons : les attributions, relectures,
étiquettes poussées et bilans personnels doivent être confirmés par chaque
étudiant avant la livraison. Voir aussi [`NOTES.md`](NOTES.md).
