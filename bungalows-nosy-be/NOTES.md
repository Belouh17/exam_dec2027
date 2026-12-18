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

| Classe / fichier | Rôle |
|---|---|
| `Base` (`src/Base.php`) | Ouvre la connexion SQLite et prépare la base de l'application. |
| `Dates` (`src/Dates.php`) | Valide et manipule les dates, calcule les écarts et énumère les nuits. |
| `ValidationDemande` (`src/ValidationDemande.php`) | Vérifie R1, R3 et R4 ; détecte les chevauchements de réservations confirmées et les fermetures (R2). |
| `Tarification` (`src/Tarification.php`) | Calcule les coefficients saison/week-end et le minimum de nuits (R5-R7), puis remises, taxe et acompte (R8-R12). |
| `Annulation` (`src/Annulation.php`) | Calcule la pénalité et le remboursement selon le délai et la saison d'arrivée (R13-R14). |
| `GestionReservations` (`src/GestionReservations.php`) | Orchestre devis et réservation en réutilisant `ValidationDemande` et `Tarification` ; R15 protège vérification et insertion par `BEGIN IMMEDIATE`. |
| `public/index.php` | Relie les services aux routes `/devis`, `/reserver` et `/annuler/@id`. |
| `concurrence.php` | Compare deux connexions SQLite avec et sans verrou sur des bases temporaires isolées. |

## Cas limites repérés (au moins 5)

| N° | Exigence | Cas limite | Décision prise | Comment vérifié |
|---|---|---|---|---|
| 1 | R1 | Date impossible, par exemple `2027-02-30`. | Refus avant le calcul du devis. | Envoi POST `/devis` avec cette date ; le résultat contient `Refus : date invalide`. |
| 2 | R2 | Un séjour se termine le jour où le suivant commence : Ylang du 14 au 16 janvier, puis du 16 au 18 janvier. | Accepté : aucune nuit n'est commune. | Vérification avec les séjours de démonstration et contrôle des bornes strictes `<` / `>`. |
| 3 | R2 | Vanille pendant la fermeture du 1er au 8 mars 2027, puis arrivée le 8 mars. | Du 2 au 5 mars est refusé ; du 8 au 10 mars est accepté. | POST `/devis` pour les deux périodes : refus `Refus : occupé` pendant la fermeture et devis affiché à la réouverture. |
| 4 | R3 | Ylang (2 places), 1 adulte et 3 enfants : l'arrondi supérieur donne 3 places. | Refus ; 1 adulte et 2 enfants utilisent exactement 2 places et sont acceptés. | Vérification des cas de capacité avec `intdiv(enfants + 1, 2)`. |
| 5 | R4 | Séjour de 30 nuits puis de 31 nuits. | 30 nuits est la limite acceptée ; 31 nuits est refusé. | Cas limites de durée exécutés sur `ValidationDemande::verifier()`. |
| 6 | R7 | Séjour du 24 au 27 décembre (3 nuits) et séjour du 20 au 23 décembre. | Le premier est refusé (minimum 5 nuits) ; le second ne touche pas la période spéciale et respecte son minimum. | Tests ciblés sur les nuits incluses, avec le départ exclu. |
| 7 | R14 | Annulation 13 jours avant une arrivée le 14 juillet, puis le 15 juillet. | 30 % pour le 14 juillet ; 70 % pour le 15, car seule la saison de la nuit d'arrivée détermine les seuils. | Tests ciblés des seuils haute saison 28/14/4 jours. |
| 8 | R15 | Deux connexions vérifient puis insèrent la même période, avec puis sans verrou. | Sans verrou, deux insertions passent ; avec `BEGIN IMMEDIATE`, la seconde ne peut pas obtenir le verrou d'écriture. | `php concurrence.php` : deux réservations dans le scénario A ; refus de la seconde dans le scénario B. La démonstration utilise des bases temporaires. |

## Table de décision de l'annulation

Le délai est le nombre de jours calendaires avant l'arrivée. La haute saison
est déterminée par la nuit d'arrivée.

| Jours avant l'arrivée | Hors haute saison | Haute saison |
|---|---|---|
| 14 jours ou plus | 0 % | — |
| 28 jours ou plus | — | 0 % |
| 7 à 13 jours | 30 % | — |
| 14 à 27 jours | — | 30 % |
| 2 à 6 jours | 70 % | — |
| 4 à 13 jours | — | 70 % |
| 0 à 1 jour ou arrivée dépassée | 100 % | — |
| 0 à 3 jours ou arrivée dépassée | — | 100 % |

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
   prend le verrou d'écriture dès le début : B ne peut pas effectuer en parallèle
   sa vérification et son insertion pendant que A détient le verrou. B doit
   obtenir une nouvelle transaction et revérifier la disponibilité après le
   `COMMIT` de A. Le script `concurrence.php` illustre le risque sans verrou et
   le refus d'obtenir le verrou dans le second scénario ; il utilise une base
   temporaire, et non la base de l'application.

## Bogue le plus instructif

1. **Symptôme :** la soumission de `POST /devis` provoquait une erreur HTTP 500.
2. **Cause :** la route cherchait la colonne `prix`, absente de la table `bungalow`.
3. **Vérification :** le schéma SQLite déclare le tarif sous le nom `prix_base`.
4. **Correction :** la requête récupère `prix_base` et transmet ce montant au calcul du devis.
5. **Résultat / leçon :** un POST valide retourne un devis ; vérifier les noms de colonnes du schéma évite les erreurs SQL à l'exécution.

## État de cette livraison documentaire

Les journaux individuels résument les commits des branches réunies. Chaque
personne doit confirmer ses entrées, compléter les relectures et son bilan IA,
vérifier les étiquettes poussées et cocher ses déclarations seulement après
vérification. Les captures d'écran de devis, refus, réservation et annulation
restent à fournir.
