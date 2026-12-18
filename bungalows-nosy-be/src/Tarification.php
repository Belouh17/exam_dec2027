<?php
declare(strict_types=1);

namespace Bungalows;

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
}