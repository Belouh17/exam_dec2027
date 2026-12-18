<?php
declare(strict_types=1);

namespace Bungalows;

use PDO;

final class Tarification
{
    public static function coefficientSaison(string $nuit): int
    {
        $date = Dates::lire($nuit);
        if ($date === null) {
            throw new \InvalidArgumentException('La nuit doit être une date valide au format AAAA-MM-JJ.');
        }

        $moisJour = $date->format('m-d');

        if (
            ($moisJour >= '07-15' && $moisJour <= '09-15')
            || $moisJour >= '12-15'
            || $moisJour <= '01-05'
        ) {
            return 150;
        }

        if (
            ($moisJour >= '05-01' && $moisJour <= '07-14')
            || ($moisJour >= '09-16' && $moisJour <= '11-30')
        ) {
            return 120;
        }

        return 100;
    }

    public static function prixNuit(int $prixBase, string $nuit, int $coefficientSaison): int
    {
        $date = Dates::lire($nuit);
        if ($date === null) {
            throw new \InvalidArgumentException('La nuit doit être une date valide au format AAAA-MM-JJ.');
        }

        if ($coefficientSaison !== self::coefficientSaison($nuit)) {
            throw new \InvalidArgumentException('Le coefficient saison ne correspond pas à la date de la nuit.');
        }

        $jourSemaine = (int) $date->format('N');
        $coefficientWeekend = in_array($jourSemaine, [5, 6], true) ? 120 : 100;

        return intdiv($prixBase * $coefficientSaison * $coefficientWeekend + 5000, 10000);
    }

    public static function nuitsMinimum(string $arrivee, string $depart): int
    {
        $dateArrivee = Dates::lire($arrivee);
        $dateDepart = Dates::lire($depart);
        if ($dateArrivee === null || $dateDepart === null || $dateDepart <= $dateArrivee) {
            throw new \InvalidArgumentException('Le séjour doit avoir des dates valides et un départ après l’arrivée.');
        }

        $hauteSaison = false;
        foreach (Dates::nuits($arrivee, $depart) as $nuit) {
            $moisJour = substr($nuit, 5);
            if ($moisJour >= '12-24' || $moisJour <= '01-01') {
                return 5;
            }
            if (self::coefficientSaison($nuit) === 150) {
                $hauteSaison = true;
            }
        }

        return $hauteSaison ? 3 : 1;
    }

    public static function calculerDevis(PDO $db, array $demande, string $jour, int $prixBase): array
    {
        $nuits = Dates::nuits($demande['arrivee'], $demande['depart']);
        $nbNuits = count($nuits);
        $detail = [];
        $sousTotal = 0;
        $hauteSaison = false;

        foreach ($nuits as $nuit) {
            $coefficientSaison = self::coefficientSaison($nuit);
            $prix = self::prixNuit($prixBase, $nuit, $coefficientSaison);
            $detail[] = [$nuit, $prix];
            $sousTotal += $prix;
            $hauteSaison = $hauteSaison || $coefficientSaison === 150;
        }

        $pourcentageLongueDuree = $nbNuits >= 14 ? 15 : ($nbNuits >= 7 ? 10 : 0);
        $stmt = $db->prepare(
            "SELECT COUNT(*) FROM reservation
             WHERE statut = 'CONFIRMEE'
               AND depart <= :jour
               AND LOWER(TRIM(email)) = :email"
        );
        $stmt->execute([
            'jour' => $jour,
            'email' => strtolower(trim($demande['email'])),
        ]);
        $sejoursTermines = (int) $stmt->fetchColumn();
        $pourcentageFidelite = 0;
        if (!$hauteSaison) {
            $pourcentageFidelite = $sejoursTermines >= 5 ? 8 : ($sejoursTermines >= 2 ? 5 : 0);
        }

        if ($pourcentageLongueDuree >= $pourcentageFidelite && $pourcentageLongueDuree > 0) {
            $pourcentageRemise = $pourcentageLongueDuree;
            $typeRemise = 'Longue durée';
        } elseif ($pourcentageFidelite > 0) {
            $pourcentageRemise = $pourcentageFidelite;
            $typeRemise = 'Fidélité';
        } else {
            $pourcentageRemise = 0;
            $typeRemise = 'Aucune';
        }

        $remise = intdiv($sousTotal * $pourcentageRemise + 50, 100);
        $net = $sousTotal - $remise;
        $taxe = 2000 * $demande['adultes'] * min($nbNuits, 7);
        $total = $net + $taxe;
        $joursAvantArrivee = Dates::ecartJours($jour, $demande['arrivee']);
        $acompte = $joursAvantArrivee < 7
            ? $net
            : min($net, intdiv($net * 30 + 99999, 100000) * 1000);

        return [
            'nuits' => $nbNuits,
            'sous_total' => $sousTotal,
            'type_remise' => $typeRemise,
            'pourcentage_remise' => $pourcentageRemise,
            'remise' => $remise,
            'net' => $net,
            'taxe' => $taxe,
            'total' => $total,
            'acompte' => $acompte,
            'detail' => $detail,
        ];
    }
}