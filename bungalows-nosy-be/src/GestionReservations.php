<?php

declare(strict_types=1);

namespace Bungalows;

use PDO;

Class GestionReservations
{
    public function __construct(private PDO $db)
    {
    }

    public function devis(array $saisie, string $jour): array
    {

    }

    public function reserver(array $saisie, string $jour): array
    {

    }

    public function annuler(int $id, string $jour): array
    {

    }

}


