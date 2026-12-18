# Journal de bord individuel

**Nom et prénom :** ANDRIAMALALA Antsa Manoina
**Numéro étudiant :** ETU004035
**Binôme avec :** RAKOTONIRINA Tokiniaina Fabrice (ETU003991)

## Journal

| N° | Date et heure | Niveau | Tâche réalisée | Hash du commit | Jeu d'essai vérifié | Remarque |
|---|---|---|---|---|---|---|
| 1 | 18/12/2026 15h21 | 1 | R2 : disponibilité, chevauchements et fermetures. | `c571365` | Séjours adjacents, chevauchement, fermeture et réouverture. | Commit Manoina. |
| 2 | 18/12/2026 16h28 | 2 | Prérequis intégré depuis `dev` : calcul tarifaire R5-R7. | `e28927c` | Bornes de saison, vendredi, arrondi et minimum de nuits. | Dépendance nécessaire au calcul des remises et du sous-total. |
| 3 | 18/12/2026 15h36 / 16h28 | 2 | R8 : remise longue durée. | `ed61ea8`, `86deca9` | 7 nuits : 10 % ; 14 nuits : 15 %. | Logique puis intégration au devis. |
| 4 | 18/12/2026 15h46 / 16h29 | 2 | R9 : remise de fidélité et exclusion en haute saison. | `e29794c`, `2213190` | 2 et 5 séjours terminés ; courriel normalisé ; nuit haute saison. | Logique puis intégration au devis. |
| 5 | 18/12/2026 15h51 / 16h30 | 2 | R10 : non-cumul et arrondi de la remise. | `6c1ede9`, `084f1eb` | Remise longue durée prioritaire ; 18,5 Ar arrondis à 19 Ar. | Logique puis intégration au devis. |
| 6 | 18/12/2026 16h30 | 2 | R11 : taxe par adulte, plafonnée à sept nuits. | `c263aee` | 14 nuits, 2 adultes : 28 000 Ar. | La taxe s'ajoute après la remise. |
| 7 | 18/12/2026 16h31 / 16h39 | 2 | R12 : acompte sur le net, arrondi et échéance de sept jours. | `134292d`, `54c60a2` | Arrivée dans moins de 7 jours : net entier ; exactement 7 jours : 30 % ; petit net plafonné. | 30 % arrondis au millier supérieur sinon. |
| 8 | 18/12/2026 16h33–16h39 | 3 | R15 : réservation recalculée et enregistrée dans `BEGIN IMMEDIATE`. | `b2a048e`, `3dbae4e`, `54c60a2` | Doublon refusé ; concurrence reproduite sur base temporaire ; exception d'insertion suivie d'un rollback. | Logique transactionnelle, refus clair si verrou occupé et tests de rollback. |

## Relectures croisées

À compléter après relecture effective du code de la personne A.

| Niveau | Hash relu | Remarque faite à l'autre | Suite donnée (hash) |
|---|---|---|---|
| 1 | À compléter | À compléter | À compléter |
| 2 | À compléter | À compléter | À compléter |
| 3 | À compléter | À compléter | À compléter |

## Étiquettes de fin de niveau posées par moi

À compléter après vérification des étiquettes réellement créées et poussées.

| Niveau | Étiquette Git | Hash |
|---|---|---|
| 1 | À compléter | À compléter |
| 2 | À compléter | À compléter |
| 3 | À compléter | À compléter |
