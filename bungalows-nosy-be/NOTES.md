# Notes du binôme

**Binôme :** RAKOTONIRINA Tokiniaina Fabrice (Personne A) et ANDRIAMALALA Antsa Manoina (Personne B)
**Groupe / classe :** à compléter

## Répartition du travail

| Niveau | Personne A | Personne B |
|---|---|---|
| 1 | Validation R1, R3, R4 | Disponibilité R2 |
| 2 | Saisons, week-end, séjour minimal R5 à R7 | Remises, taxe, acompte R8 à R12 |
| 3 | Annulation R13, R14 | Réservation sûre R9, R15 |

## Architecture choisie

| Classe / fichier | Rôle |
|---|---|
| `Base` (`src/Base.php`) | Connexion SQLite et base en mémoire pour les tests. |
| `Dates` (`src/Dates.php`) | Validation des dates, écart en jours et énumération des nuits. |
| `Tarification` (`src/Tarification.php`) | Saison, tarif du week-end et séjour minimal (R5-R7), dépendance importée de `dev`. |
| `GestionReservations` (`src/GestionReservations.php`) | Disponibilité R2, devis R8-R12 et réservation transactionnelle R15. La méthode `annuler()` reste à implémenter. |
| `public/index.php` | Routes Flight pour le devis, la réservation et l'annulation. |
| `concurrence.php` | Démonstration du double contrôle sans verrou et du refus avec `BEGIN IMMEDIATE`, sur des bases temporaires. |

## Cas limites repérés

| N° | Exigence | Cas limite | Décision prise | Comment vérifié |
|---|---|---|---|---|
| 1 | R2 | Un séjour commence le jour du départ précédent. | Accepté : aucune nuit n'est commune. | Test Ylang, du 14 au 16 puis du 16 au 19 janvier. |
| 2 | R2 | Deux séjours partagent une nuit ou croisent une fermeture. | Refusé ; la réouverture le 8 mars permet une nouvelle arrivée. | `php tests/GestionReservationsTest.php`. |
| 3 | R8 | Séjour de 6, 7 ou 14 nuits. | Aucune remise avant 7 nuits, 10 % dès 7 nuits et 15 % dès 14 nuits. | Exemples de devis ciblés, dont B et F. |
| 4 | R9 | Courriel avec espaces/majuscules, séjours futurs ou haute saison. | Courriel normalisé ; seuls les séjours confirmés terminés comptent ; fidélité exclue en haute saison. | Exemples Faly, Rakoto et séjour contenant une nuit du 15 juillet. |
| 5 | R10 | Remise longue durée et fidélité possibles simultanément ; remise de 18,5 Ar. | Une seule remise, la plus forte ; arrondi de 0,5 vers le haut. | Devis Faly et test avec tarif réduit pour obtenir exactement 18,5 Ar. |
| 6 | R11 | Séjour de 14 nuits pour 2 adultes. | Taxe plafonnée aux 7 premières nuits : 28 000 Ar, ajoutée après remise. | Exemple F et test automatisé. |
| 7 | R12 | Arrivée dans moins de 7 jours et net inférieur à 1 000 Ar. | Net entier exigé à court délai ; acompte arrondi plafonné au net. | Exemple G et test automatisé du plafond. |
| 8 | R15 | Deux connexions vérifient la même période avant insertion. | Sans transaction, doublon possible ; avec verrou, seconde demande refusée puis recontrôlée après le commit. | `php concurrence.php`, qui utilise uniquement des bases temporaires. |

## Table de décision de l'annulation

Le délai est le nombre de jours calendaires avant l'arrivée ; la haute saison
est déterminée par la nuit d'arrivée.

| Jours avant l'arrivée | Hors haute saison | Haute saison |
|---|---:|---:|
| 14 jours ou plus | 0 % | — |
| 28 jours ou plus | — | 0 % |
| 7 à 13 jours | 30 % | — |
| 14 à 27 jours | — | 30 % |
| 2 à 6 jours | 70 % | — |
| 4 à 13 jours | — | 70 % |
| 0 à 1 jour ou arrivée dépassée | 100 % | — |
| 0 à 3 jours ou arrivée dépassée | — | 100 % |

## Réponses aux questions

1. Deux séjours se chevauchent si `arrivée1 < départ2` et `arrivée2 < départ1`. Les bornes strictes permettent un départ et une arrivée le même jour.
2. Le jour du départ n'est pas une nuit. Un séjour du 10 au 14 libère le bungalow le 14 ; une nouvelle arrivée le 14 ne partage aucune nuit avec le premier séjour.
3. « Non cumulable » signifie que les remises existent, mais qu'une seule est appliquée : la plus forte (longue durée en cas d'égalité). « Non applicable » signifie que la condition de fidélité est désactivée, par exemple si une nuit est en haute saison.
4. La taxe est de 2 000 Ar par adulte et par nuit sur les sept premières nuits. Pour 2 adultes et 14 nuits : `2 × 2 000 × 7 = 28 000 Ar`.
5. Pour une arrivée le 14 juillet, la nuit d'arrivée est en moyenne saison et 13 jours avant donne le palier de 30 %. Pour une arrivée le 15 juillet, elle est en haute saison et les seuils doublés donnent 70 % à 13 jours.
6. Une annulation logique conserve les montants, dates et l'historique du client tout en libérant le bungalow par le statut `ANNULEE`. Une suppression physique ferait perdre ces informations.
7. Sans verrou, A et B peuvent tous deux vérifier la disponibilité avant qu'A insère, puis créer un doublon. `BEGIN IMMEDIATE` prend le verrou avant le contrôle ; B reçoit un refus de concurrence ou, après le commit de A, échoue au nouveau contrôle de disponibilité.

## Bogue le plus instructif

1. **Symptôme :** deux demandes pouvaient réserver le même bungalow et les mêmes dates.
2. **Cause :** disponibilité vérifiée avant l'insertion, sans transaction protégeant les deux opérations.
3. **Correction :** démarrer `BEGIN IMMEDIATE` avant de vérifier, insérer dans cette transaction, puis terminer par `COMMIT` ou `ROLLBACK`.
4. **Vérification :** `concurrence.php` produit deux insertions sans verrou et refuse la seconde avec le verrou.
5. **Sécurité du test :** le script utilise des bases temporaires et ne supprime pas la base locale de l'application.

## État de la branche

Sur `Manoina_dev`, R2, R5-R12 et R15 sont intégrés. R1/R3/R4 et R13/R14
restent à intégrer depuis les tâches de la personne A ; `GestionReservations::annuler()`
est encore un stub.
