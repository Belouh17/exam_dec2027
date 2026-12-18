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

        if ($arrivee !== null && $depart !== null) {
            $dateDuJour = Dates::lire($jour);
            if ($arrivee < $dateDuJour) {
                $erreurs[] = "Date d'arrivée avant le jour du formulaire";
            }
            if ($depart <= $arrivee) {
                $erreurs[] = "Date de départ avant ou égale à la date d'arrivée";
            }
        }

        // R3 — capacité
        // R4 — durée et adulte

        return $erreurs;
    }
}