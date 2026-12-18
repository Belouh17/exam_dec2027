<?php
declare(strict_types=1);

namespace Bungalows;

final class Annulation
{
    public static function calculer(int $net, int $verse, int $joursAvant, bool $arriveeHauteSaison = false): array
    {
        if ($arriveeHauteSaison) {
            if ($joursAvant >= 28) {
                $pourcentage = 0;
            } elseif ($joursAvant >= 14) {
                $pourcentage = 30;
            } elseif ($joursAvant >= 4) {
                $pourcentage = 70;
            } else {
                $pourcentage = 100;
            }
        } else {
            if ($joursAvant >= 14) {
                $pourcentage = 0;
            } elseif ($joursAvant >= 7) {
                $pourcentage = 30;
            } elseif ($joursAvant >= 2) {
                $pourcentage = 70;
            } else {
                $pourcentage = 100;
            }
        }

        $penalite = intdiv($net * $pourcentage + 50, 100);

        return [
            'pourcentage' => $pourcentage,
            'penalite' => $penalite,
            'remboursement' => max(0, $verse - $penalite),
            'reste_du' => max(0, $penalite - $verse),
        ];
    }
}