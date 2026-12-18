<?php
declare(strict_types=1);

require __DIR__ . '/vendor/autoload.php';

use Bungalows\Base;

final class Demande
{
    public static function conflit(PDO $db, int $idBungalow, string $arrivee, string $depart): bool
    {
        $stmt = $db->prepare(
            "SELECT COUNT(*)
             FROM reservation
             WHERE id_bungalow = :id_bungalow
               AND statut = 'CONFIRMEE'
               AND arrivee < :depart
               AND depart > :arrivee"
        );
        $stmt->execute([
            'id_bungalow' => $idBungalow,
            'depart' => $depart,
            'arrivee' => $arrivee,
        ]);

        return (int) $stmt->fetchColumn() > 0;
    }

    public static function inserer(PDO $db, int $idBungalow, string $arrivee, string $depart): int
    {
        $stmt = $db->prepare(
            "INSERT INTO reservation
                (id_bungalow, nom_client, email, arrivee, depart, adultes, enfants,
                 net, taxe, verse, cree_le)
             VALUES
                (:id_bungalow, 'Test concurrence', 'test@exemple.mg',
                 :arrivee, :depart, 2, 0, 360000, 8000, 108000, '2026-12-18')"
        );
        $stmt->execute([
            'id_bungalow' => $idBungalow,
            'arrivee' => $arrivee,
            'depart' => $depart,
        ]);

        return (int) $db->lastInsertId();
    }
}

$base = __DIR__ . '/data/bungalows.sqlite';
if (file_exists($base)) {
    unlink($base);
}

$departArrivee = '2027-04-10';
$depart = '2027-04-13';

echo "A) Sans verrou\n";
$premiere = Base::ouvrir();
$seconde = Base::ouvrir();

$estLibrePremiere = !Demande::conflit($premiere, 1, $departArrivee, $depart);
$estLibreSeconde = !Demande::conflit($seconde, 1, $departArrivee, $depart);
$idPremiere = $estLibrePremiere
    ? Demande::inserer($premiere, 1, $departArrivee, $depart)
    : 0;
$idSeconde = $estLibreSeconde
    ? Demande::inserer($seconde, 1, $departArrivee, $depart)
    : 0;

echo "Premier client réserve : " . ($idPremiere > 0 ? "réservation {$idPremiere}" : 'refus') . "\n";
echo "Second client réserve : " . ($idSeconde > 0 ? "réservation {$idSeconde}" : 'refus') . "\n";

echo "\nB) Avec BEGIN IMMEDIATE\n";
unlink($base);
$premiere = Base::ouvrir();
$seconde = Base::ouvrir();
$premiere->setAttribute(PDO::ATTR_TIMEOUT, 1);
$seconde->setAttribute(PDO::ATTR_TIMEOUT, 1);

$premiere->exec('BEGIN IMMEDIATE');
try {
    if (Demande::conflit($premiere, 1, '2027-05-10', '2027-05-13')) {
        echo "Premier client refusé : bungalow occupé\n";
        $premiere->exec('ROLLBACK');
    } else {
        $idPremiere = Demande::inserer($premiere, 1, '2027-05-10', '2027-05-13');
        echo "Premier client réservé : réservation {$idPremiere}\n";

        try {
            $seconde->exec('BEGIN IMMEDIATE');
            if (Demande::conflit($seconde, 1, '2027-05-10', '2027-05-13')) {
                echo "Second client refusé : bungalow occupé\n";
            } else {
                $idSeconde = Demande::inserer($seconde, 1, '2027-05-10', '2027-05-13');
                echo "Second client réservé : réservation {$idSeconde}\n";
            }
            $seconde->exec('ROLLBACK');
        } catch (Throwable $erreur) {
            echo "Second client refusé : verrou SQLite actif\n";
        }
    }

    if ($premiere->inTransaction()) {
        $premiere->exec('COMMIT');
    }
} catch (Throwable $erreur) {
    if ($premiere->inTransaction()) {
        $premiere->exec('ROLLBACK');
    }
    throw $erreur;
}
