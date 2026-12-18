<?php 
namespace Bungalows;

final class Annulation{
    public static function calculer (int $net , int $verse , int $joursAvant ): array {
        if ($joursAvant >= 14) {
            $pourcentage = 0;
        } elseif ($joursAvant >= 7) {
            $pourcentage = 30;
        } elseif ($joursAvant >= 2) {
            $pourcentage = 70;
        } else {
            $pourcentage = 100;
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
?>