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

$devisFidelite8 = $gestion->devis([
    'id_bungalow' => 2,
    'email' => '  FALY@EXEMPLE.MG ',
    'arrivee' => '2027-02-08',
    'depart' => '2027-02-13',
], '2026-12-18');
verifier(
    $devisFidelite8['type_remise'] === 'Fidélité'
        && $devisFidelite8['pourcentage_remise'] === 8
        && $devisFidelite8['remise'] === 74880,
    'R9 normalise le courriel et applique 8 % après cinq séjours terminés'
);

$devisFidelite5 = $gestion->devis([
    'id_bungalow' => 2,
    'email' => 'RAKOTO@EXEMPLE.MG',
    'arrivee' => '2027-02-08',
    'depart' => '2027-02-13',
], '2026-12-18');
verifier(
    $devisFidelite5['pourcentage_remise'] === 5
        && $devisFidelite5['remise'] === 46800,
    'R9 applique 5 % après deux séjours terminés'
);

$devisHauteSaison = $gestion->devis([
    'id_bungalow' => 2,
    'email' => 'faly@exemple.mg',
    'arrivee' => '2027-07-13',
    'depart' => '2027-07-18',
], '2026-12-18');
verifier(
    $devisHauteSaison['type_remise'] === 'Aucune'
        && $devisHauteSaison['pourcentage_remise'] === 0,
    'R9 interdit la fidélité si une nuit est en haute saison'
);

$devisSansCumul = $gestion->devis([
    'id_bungalow' => 2,
    'email' => 'faly@exemple.mg',
    'arrivee' => '2027-02-08',
    'depart' => '2027-02-15',
], '2026-12-18');
verifier(
    $devisSansCumul['type_remise'] === 'Longue durée'
        && $devisSansCumul['pourcentage_remise'] === 10
        && $devisSansCumul['remise'] === 133200,
    'R10 ne cumule pas les remises et retient la plus forte'
);

$devisTaxe = $gestion->devis([
    'id_bungalow' => 3,
    'adultes' => 2,
    'arrivee' => '2027-03-01',
    'depart' => '2027-03-15',
], '2026-12-18');
verifier(
    $devisTaxe['taxe'] === 28000 && $devisTaxe['total'] === 3173000,
    'R11 plafonne la taxe à sept nuits et l’ajoute après remise'
);

$devisAcompte30 = $gestion->devis([
    'id_bungalow' => 2,
    'arrivee' => '2027-02-08',
    'depart' => '2027-02-15',
], '2026-12-18');
verifier($devisAcompte30['acompte'] === 360000, 'R12 arrondit 30 % au millier supérieur');

$devisExactementSeptJours = $gestion->devis([
    'id_bungalow' => 2,
    'arrivee' => '2027-02-08',
    'depart' => '2027-02-15',
], '2027-02-01');
verifier(
    $devisExactementSeptJours['acompte'] === 360000
        && $devisExactementSeptJours['acompte'] < $devisExactementSeptJours['net'],
    'R12 applique 30 % lorsque l’arrivée est exactement dans sept jours'
);

$devisAcompteComplet = $gestion->devis([
    'id_bungalow' => 3,
    'adultes' => 2,
    'arrivee' => '2027-03-01',
    'depart' => '2027-03-11',
], '2027-02-26');
verifier(
    $devisAcompteComplet['net'] === 2340000
        && $devisAcompteComplet['acompte'] === 2340000,
    'R12 exige le net entier si l’arrivée est à moins de sept jours'
);

$db->exec('UPDATE bungalow SET prix_base = 25 WHERE id = 2');
$devisArrondi = $gestion->devis([
    'id_bungalow' => 2,
    'arrivee' => '2027-02-08',
    'depart' => '2027-02-15',
], '2026-12-18');
verifier(
    $devisArrondi['sous_total'] === 185
        && $devisArrondi['remise'] === 19,
    'R10 arrondit une remise de 18,5 Ar vers le haut'
);
verifier(
    $devisArrondi['acompte'] === $devisArrondi['net'],
    'R12 plafonne l’acompte arrondi au net lorsque celui-ci est inférieur à 1 000 Ar'
);

$saisieReservation = [
    'id_bungalow' => 1,
    'nom_client' => 'Client Test',
    'email' => 'client-test@exemple.mg',
    'arrivee' => '2027-04-10',
    'depart' => '2027-04-13',
    'adultes' => 2,
    'enfants' => 0,
];
$reservation = $gestion->reserver($saisieReservation, '2026-12-18');
verifier(
    $reservation['erreurs'] === []
        && $reservation['id_reservation'] > 0
        && $reservation['reservable'] === false,
    'R15 enregistre la réservation dans une transaction'
);
$ligneReservation = $db->query(
    "SELECT net, taxe, verse FROM reservation WHERE id = " . (int) $reservation['id_reservation']
)->fetch();
verifier(
    $ligneReservation['net'] === $reservation['net']
        && $ligneReservation['taxe'] === $reservation['taxe']
        && $ligneReservation['verse'] === $reservation['acompte'],
    'La réservation conserve le net, la taxe et l’acompte recalculés'
);
$doublon = $gestion->reserver($saisieReservation, '2026-12-18');
verifier(
    $doublon['erreurs'] !== []
        && (int) $db->query('SELECT COUNT(*) FROM reservation WHERE id_bungalow = 1 AND arrivee = "2027-04-10"')->fetchColumn() === 1,
    'R15 refuse une seconde réservation du même séjour'
);

$db->exec(
    "CREATE TRIGGER refuser_reservation_test
     BEFORE INSERT ON reservation
     WHEN NEW.email = 'rollback@exemple.mg'
     BEGIN
         SELECT RAISE(ABORT, 'échec simulé de l’insertion');
     END"
);
$saisieEchec = $saisieReservation;
$saisieEchec['email'] = 'rollback@exemple.mg';
$saisieEchec['arrivee'] = '2027-04-20';
$saisieEchec['depart'] = '2027-04-23';
$echecInsertionObserve = false;
try {
    $gestion->reserver($saisieEchec, '2026-12-18');
} catch (PDOException) {
    $echecInsertionObserve = true;
}
$db->exec('DROP TRIGGER refuser_reservation_test');
verifier(
    $echecInsertionObserve
        && (int) $db->query(
            "SELECT COUNT(*) FROM reservation
             WHERE id_bungalow = 1 AND arrivee = '2027-04-20'"
        )->fetchColumn() === 0,
    'R15 annule la transaction si l’insertion échoue'
);
$apresEchec = $gestion->reserver($saisieEchec, '2026-12-18');
verifier($apresEchec['erreurs'] === [], 'R15 permet une nouvelle transaction après le rollback');
