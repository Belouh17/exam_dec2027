<?php
declare(strict_types=1);

namespace Bungalows;

final class ValidationDemande
{
    public static function verifier(array $demande, string $jour, object $db): array
    {
        $erreurs = [];

        // R1 — dates
        $arrivee = Dates::lire($demande['arrivee']);
        $depart = Dates::lire($demande['depart']);

        if ($arrivee === null) {
            $erreurs[] = "Date d'arrivée invalide";
        }
        if ($depart === null) {
            $erreurs[] = "Date de départ invalide";
        }

        $dateDuJour = Dates::lire($jour);
        if ($dateDuJour === null) {
            $erreurs[] = "Date du formulaire invalide";
        }

        if ($arrivee !== null && $depart !== null && $dateDuJour !== null) {
            if ($arrivee < $dateDuJour) {
                $erreurs[] = "Date d'arrivée avant le jour du formulaire";
            }
            if ($depart <= $arrivee) {
                $erreurs[] = "Date de départ avant ou égale à la date d'arrivée";
            }
        }

        if ($erreurs !== []) {
            return $erreurs;
        }

        // R3 — capacité
        $adultes = $demande['adultes'];
        $enfants = $demande['enfants'];

        if ($enfants < 0) {
            $erreurs[] = "Le nombre d'enfants ne peut pas être négatif";
        }

        $stmt = $db->prepare('SELECT capacite FROM bungalow WHERE id = :id');
        $stmt->execute(['id' => $demande['id_bungalow']]);
        $capacite = $stmt->fetchColumn();

        if ($capacite === false) {
            $erreurs[] = "Bungalow introuvable";
        } elseif ($enfants >= 0 && $adultes + intdiv($enfants + 1, 2) > (int) $capacite) {
            $erreurs[] = "La capacité du bungalow est dépassée";
        }

        // R4 — durée et adulte
        if ($adultes < 1) {
            $erreurs[] = "Il doit y avoir au moins un adulte";
        }
        $nuits = Dates::ecartJours($demande['arrivee'], $demande['depart']);
        if ($nuits > 30) {
            $erreurs[] = "La durée du séjour ne peut pas dépasser 30 nuits";
        }

        return $erreurs;
    }
}