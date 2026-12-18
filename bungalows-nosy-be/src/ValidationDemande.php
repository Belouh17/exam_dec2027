<?php
declare(strict_types=1);

namespace Bungalows;

use PDO;

final class ValidationDemande
{
    public static function verifier(array $demande, string $jour, PDO $db): array
    {
        $erreurs = [];

        // R1 — dates
        $arrivee = Dates::lire($demande['arrivee']);
        $depart = Dates::lire($demande['depart']);

        $dateDuJour = Dates::lire($jour);
        if ($arrivee === null || $depart === null || $dateDuJour === null) {
            return ['Refus : date invalide'];
        }

        if ($arrivee < $dateDuJour) {
            $erreurs[] = "Refus : arrivée dans le passé";
        }
        if ($depart <= $arrivee) {
            $erreurs[] = "Refus : départ pas après l'arrivée";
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
            $erreurs[] = "Refus : capacité";
        }

        // R4 — durée et adulte
        if ($adultes < 1) {
            $erreurs[] = "Refus : au moins un adulte";
        }
        $nuits = Dates::ecartJours($demande['arrivee'], $demande['depart']);
        if ($nuits > 30) {
            $erreurs[] = "Refus : plus de 30 nuits";
        }

        return $erreurs;
    }

    public static function estDisponible(
        PDO $db,
        int $idBungalow,
        string $arrivee,
        string $depart,
        ?int $ignorerReservationId = null
    ): bool {
        $exclusion = $ignorerReservationId === null ? '' : ' AND id <> :ignorer_id';
        $stmt = $db->prepare(
            "SELECT COUNT(*) FROM (
                SELECT id
                FROM reservation
                WHERE id_bungalow = :id_reservation
                  AND statut = 'CONFIRMEE'
                  AND arrivee < :depart_reservation
                  AND depart > :arrivee_reservation
                  {$exclusion}
                UNION ALL
                SELECT id
                FROM fermeture
                WHERE id_bungalow = :id_fermeture
                  AND debut < :depart_fermeture
                  AND fin > :arrivee_fermeture
            ) AS conflits"
        );
        $parametres = [
            'id_reservation' => $idBungalow,
            'depart_reservation' => $depart,
            'arrivee_reservation' => $arrivee,
            'id_fermeture' => $idBungalow,
            'depart_fermeture' => $depart,
            'arrivee_fermeture' => $arrivee,
        ];
        if ($ignorerReservationId !== null) {
            $parametres['ignorer_id'] = $ignorerReservationId;
        }
        $stmt->execute($parametres);

        return (int) $stmt->fetchColumn() === 0;
    }
}