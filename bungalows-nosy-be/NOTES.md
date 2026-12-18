# Notes du binôme

**Binôme :** RAKOTONIRINA Tokiniaina Fabrice et ANDRIAMALALA Antsa Manoina
**Groupe / classe :** P18A

## Répartition du travail

| Niveau | Personne A | Personne B |
|---|---|---|
| 1 | Validation R1, R3, R4 | Disponibilité R2 |
| 2 | Saisons, week-end, séjour minimal R5 à R7 | Remises, taxe, acompte R8 à R12 |
| 3 | Annulation R13, R14 | Réservation sûre R9, R15 |

## Architecture choisie

Classes créées dans `src/` et rôle de chacune (une ligne par classe).

## Cas limites repérés (au moins 5)

| N° | Exigence | Cas limite | Décision prise | Comment vérifié |
|---|---|---|---|---|
| 1 | | | | |

## Table de décision de l'annulation

| Jours avant l'arrivée | Hors haute saison | Haute saison |
|---|---|---|
| 14+ ou 28+ en haute saison | 0 % | 0 % |
| 7 à 13 ou 14 à 27 en haute saison | 30 % | 30 % |
| 2 à 6 ou 4 à 13 en haute saison | 70 % | 70 % |
| 0 à 1 ou 0 à 3 en haute saison, ou arrivée dépassée | 100 % | 100 % |

## Réponses aux questions

1. Condition de chevauchement : deux périodes se chevauchent si
   `arrivée1 < départ2 ET arrivée2 < départ1`.
   Cette condition couvre les cas avec une nuit commune. Elle refuse les chevauchements
   complets ou partiels, mais pas les deux séjours qui se terminent/commencent le même jour,
   puisque l'arrivée du second n'est pas strictement avant le départ du premier.
   Exemples : 10→14 avec 14→16 ne se chevauche pas ; 10→14 avec 13→15 se chevauche ;
   10→20 avec 12→13 se chevauche ; 10→12 avec 10→12 se chevauche.
2. La disponibilité accepte une arrivée le jour d'un départ parce qu'une nuit appartient
   à la date du soir et que le séjour 10→14 libère le bungalow dès le jour 14.
   Ainsi, deux clients peuvent utiliser la chambre consécutivement : un départ le matin
   du 14 janvier permet une arrivée dans l'après-midi de ce même jour.
3. « Non cumulable » signifie que deux remises existantes ne s'ajoutent pas : dans
   l'exemple C, la remise de fidélité de 8 % existe mais la remise de longue durée
   de 10 % est retenue. « Non applicable » signifie que la remise n'est pas prise en
   compte du tout : dans l'exemple E, au moins une nuit est de haute saison, donc
   la remise de fidélité est interdite par R9.
4. La taxe est de 2 000 Ar par adulte et par nuit pour les sept premières nuits
   seulement. Dans l'exemple F, il y a deux adultes et 14 nuits : 2 × 2 000 × 7
   = 28 000 Ar. Les nuits 8 à 14 n'ajoutent pas de taxe.
5. Le seuil 14 jours annoncé pour l'arrivée hors haute saison devient 28 jours
   dans une arrivée en haute saison. À l'arrivée du 14 juillet, 13 jours avant
   l'arrivée correspondent encore à la moyenne saison : le palier est 30 %.
   À l'arrivée du 15 juillet, la nuit d'arrivée est en haute saison : 13 jours
   avant se trouve dans le palier 70 %. R14 ne regarde que la nuit d'arrivée.
6. Un DELETE supprimerait aussi l'historique client et les montants utiles au
   suivi comptable : le net, la taxe, l'acompte versé, la pénalité, le
   remboursement, les noms et les dates. L'annulation logique conserve cette
   preuve tout en libérant le bungalow grâce au statut ANNULEE.
7. Entre la vérification et l'insertion, le client A vérifie la disponibilité,
   puis le client B fait la même vérification avant qu'A insère. Tous deux
   peuvent ensuite insérer le même bungalow et la même période. `BEGIN IMMEDIATE`
   prend le verrou d'écriture dès le début : le second client attend ou reçoit
   un refus tant que la transaction A n'est pas terminée. A vérifie puis insère
   dans sa transaction, puis A rend le verrou avec COMMIT ; B peut ensuite
   vérifier l'absence de place et refuser.

## Bogue le plus instructif

Cinq lignes : le symptôme, la cause, la correction.
