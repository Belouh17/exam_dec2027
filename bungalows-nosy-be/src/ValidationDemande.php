<?php
declare(strict_types=1);

namespace Bungalows;

final class ValidationDemande
{
    public static function verifier(array $demande, string $jour, object $db): array
    {
        $erreurs = [];

        // R1 — dates
        Dates::lire($demande['arrivee']) ?: $erreurs[] = "Date d'arrivée invalide";
        Dates::lire($demande['depart']) ?: $erreurs[] = "Date de départ invalide";

        // R3 — capacité
        // R4 — durée et adulte

        return $erreurs;
    }
}