<?php
declare(strict_types=1);

require __DIR__ . '/../vendor/autoload.php';

use Bungalows\Base;
use Bungalows\GestionReservations;
use Bungalows\Tarification;

function verifier(bool $condition, string $cas): void
{
    if (!$condition) {
        throw new RuntimeException("Échec du test : {$cas}");
    }
    echo "OK - {$cas}\n";
}

$db = Base::enMemoire();
$db->exec((string) file_get_contents(__DIR__ . '/../seed.sql'));
$gestion = new GestionReservations($db);

verifier(
    $gestion->estDisponible(1, '2027-01-16', '2027-01-19'),
    'R2 accepte un séjour qui commence le jour du départ précédent'
);
verifier(
    !$gestion->estDisponible(1, '2027-01-15', '2027-01-18'),
    'R2 refuse un séjour qui partage au moins une nuit'
);
verifier(
    !$gestion->estDisponible(2, '2027-03-02', '2027-03-05'),
    'R2 refuse une période de fermeture'
);
verifier(
    $gestion->estDisponible(2, '2027-03-08', '2027-03-10'),
    'R2 accepte une arrivée le jour de la réouverture'
);

verifier(Tarification::coefficientSaison('2027-07-15') === 150, 'R5 borne haute saison incluse');
verifier(Tarification::coefficientSaison('2027-07-14') === 120, 'R5 borne moyenne saison incluse');
verifier(Tarification::coefficientSaison('2027-01-06') === 100, 'R5 borne basse saison incluse');
verifier(Tarification::prixNuit(180000, '2027-02-05', 100) === 216000, 'R6 vendredi majoré de 20 %');
verifier(Tarification::prixNuit(1, '2027-07-15', 150) === 2, 'R6 arrondi du demi-ariary vers le haut');
verifier(Tarification::nuitsMinimum('2027-12-24', '2027-12-27') === 5, 'R7 minimum de cinq nuits pendant Noël');
verifier(Tarification::nuitsMinimum('2027-07-14', '2027-07-17') === 3, 'R7 minimum haute saison');
verifier(Tarification::nuitsMinimum('2027-02-04', '2027-02-05') === 1, 'R7 minimum hors haute saison');

$devis = $gestion->devis([
    'id_bungalow' => 2,
    'arrivee' => '2027-02-04',
    'depart' => '2027-02-07',
], '2026-12-18');
verifier($devis['reservable'] && $devis['sous_total'] === 612000, 'Devis affiche le sous-total calculé nuit par nuit');

$devisLong = $gestion->devis([
    'id_bungalow' => 2,
    'arrivee' => '2027-02-08',
    'depart' => '2027-02-15',
], '2026-12-18');
verifier(
    $devisLong['pourcentage_remise'] === 10
        && $devisLong['remise'] === 133200
        && $devisLong['net'] === 1198800,
    'R8 applique 10 % à partir de sept nuits'
);

$devisTresLong = $gestion->devis([
    'id_bungalow' => 3,
    'arrivee' => '2027-03-01',
    'depart' => '2027-03-15',
], '2026-12-18');
verifier(
    $devisTresLong['pourcentage_remise'] === 15
        && $devisTresLong['remise'] === 555000
        && $devisTresLong['net'] === 3145000,
    'R8 applique 15 % à partir de quatorze nuits'
);
