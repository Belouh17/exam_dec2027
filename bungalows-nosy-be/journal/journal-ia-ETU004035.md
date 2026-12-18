# Journal d'usage de l'IA individuel

**Nom et prénom :** ANDRIAMALALA Antsa Manoina
**Numéro étudiant :** ETU004035
**Binôme avec :** RAKOTONIRINA Tokiniaina Fabrice (ETU003991)

> **Brouillon à valider par l'étudiant.** Ce relevé résume les échanges connus
> dans cette conversation. Confirmez qu'ils correspondent à votre usage
> personnel, complétez les heures et vos modifications, puis vérifiez les
> déclarations avant livraison. Le modèle utilisé par l'assistant n'est pas
> exposé dans les éléments disponibles.

## Journal

| N° | Heure | Outil et modèle | Demande (résumé en une phrase) | Réponse : gardée, modifiée ou rejetée | Vos modifications | Vérification faite (jeu d'essai, relecture) | Hash du commit |
|---|---|---|---|---|---|---|---|
| 1 | 18/12/2026, heure à confirmer | Copilot SDK dans VS Code, modèle non communiqué | Signaler l'erreur HTTP 500 de `/devis`. | Correction appliquée : la route utilise le nom réel de la colonne `prix_base`. | Modifications manuelles de l'étudiant à préciser. | POST valide retournant HTTP 200 avec un devis ; vérifier le test dans l'environnement de livraison. | `e8cd4bd` |
| 2 | 18/12/2026, heure à confirmer | Copilot SDK dans VS Code, modèle non communiqué | Faire puis vérifier R1, R3 et R4. | Réponse corrigée après demande de vérification des règles. | Détails personnels à préciser. | Dates invalides/ordonnées, capacité et limite de 30 nuits testées. | `e8cd4bd` |
| 3 | 18/12/2026, heure à confirmer | Copilot SDK dans VS Code, modèle non communiqué | Implémenter R5, R6 et R7. | Réponse intégrée au calcul des nuits et vérifiée sur les limites. | Détails personnels à préciser. | Coefficients saison/week-end, arrondi et minimum de nuits testés. | `1610a3a`, `97cc55b`, `2444029` |
| 4 | 18/12/2026, heure à confirmer | Copilot SDK dans VS Code, modèle non communiqué | Créer la route d'annulation R13 et vérifier R14. | Réponse intégrée ; seuils haute saison ajoutés. | Détails personnels à préciser. | Réservation inconnue/déjà annulée et seuils 28/14/4 jours vérifiés. | `004ec83`, `a24d405` |
| 5 | 18/12/2026, heure à confirmer | Copilot SDK dans VS Code, modèle non communiqué | Compléter la disponibilité, le devis R8–R12 et le flux de réservation transactionnel. | Réponse intégrée aux routes ; devis recalculé avant insertion. | Détails personnels à préciser. | Exemples de devis, persistance des montants et refus de doublon vérifiés. | `e8cd4bd` |
| 6 | À compléter | Copilot SDK dans VS Code, modèle non communiqué | Compléter le README, NOTES et les journaux selon les livrables du TP ; sécuriser le script de concurrence. | Brouillon documentaire et correction locale préparés. | À confirmer par l'étudiant ; ces modifications locales n'ont pas encore de hash de commit. | `php -l concurrence.php` et `php concurrence.php` exécutés ; bases temporaires utilisées. | À compléter après commit |

## Bilan personnel (trois à cinq lignes)

1. Un cas où l'IA s'est trompée, et comment vous l'avez repéré : **à rédiger par l'étudiant**.
2. Une chose comprise grâce à elle : **à rédiger par l'étudiant**.
3. Une règle (R1 à R15) que vous savez maintenant expliquer sans elle : **à rédiger par l'étudiant**.

## Déclaration

- [ ] Ce journal est complet : tous les usages de l'IA qui ont influencé mon travail y figurent.
- [ ] Je peux expliquer l'ensemble du code livré.
