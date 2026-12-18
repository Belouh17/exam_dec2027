<?php
declare(strict_types=1);

require __DIR__ . '/vendor/autoload.php';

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

function ouvrirConnexion(string $chemin): PDO
{
    $db = new PDO('sqlite:' . $chemin);
    $db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $db->setAttribute(PDO::ATTR_TIMEOUT, 1);
    $db->exec('PRAGMA foreign_keys = ON');
    return $db;
}

function creerBaseTemporaire(): string
{
    $chemin = tempnam(sys_get_temp_dir(), 'bungalows-concurrence-');
    if ($chemin === false) {
        throw new RuntimeException('Impossible de créer la base temporaire.');
    }

    try {
        $db = ouvrirConnexion($chemin);
        $schema = file_get_contents(__DIR__ . '/schema.sql');
        $seed = file_get_contents(__DIR__ . '/seed.sql');
        if ($schema === false || $seed === false) {
            throw new RuntimeException('Impossible de lire schema.sql ou seed.sql.');
        }
        $db->exec($schema);
        $db->exec($seed);
        unset($db);
    } catch (Throwable $erreur) {
        unset($db);
        if (file_exists($chemin) && !unlink($chemin)) {
            throw new RuntimeException('Impossible de supprimer la base temporaire.', 0, $erreur);
        }
        throw $erreur;
    }

    return $chemin;
}

function supprimerBaseTemporaire(string $chemin): void
{
    if (file_exists($chemin) && !unlink($chemin)) {
        throw new RuntimeException("Impossible de supprimer la base temporaire {$chemin}.");
    }
}

$arrivee = '2027-04-10';
$depart = '2027-04-13';
$base = creerBaseTemporaire();

try {
    echo "A) Sans verrou\n";
    $premiere = ouvrirConnexion($base);
    $seconde = ouvrirConnexion($base);

    $estLibrePremiere = !Demande::conflit($premiere, 1, $arrivee, $depart);
    $estLibreSeconde = !Demande::conflit($seconde, 1, $arrivee, $depart);
    $idPremiere = $estLibrePremiere ? Demande::inserer($premiere, 1, $arrivee, $depart) : 0;
    $idSeconde = $estLibreSeconde ? Demande::inserer($seconde, 1, $arrivee, $depart) : 0;

    echo 'Premier client : ' . ($idPremiere > 0 ? "réservation {$idPremiere}" : 'refus') . "\n";
    echo 'Second client : ' . ($idSeconde > 0 ? "réservation {$idSeconde}" : 'refus') . "\n";

    unset($premiere, $seconde);
} finally {
    supprimerBaseTemporaire($base);
}

$base = creerBaseTemporaire();
try {
    echo "\nB) Avec BEGIN IMMEDIATE\n";
    $premiere = ouvrirConnexion($base);
    $seconde = ouvrirConnexion($base);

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
            } catch (PDOException $erreur) {
                if ($seconde->inTransaction()) {
                    $seconde->rollBack();
                }
                if (!in_array((int) ($erreur->errorInfo[1] ?? 0), [5, 6], true)) {
                    throw $erreur;
                }
                echo "Second client refusé : verrou SQLite actif\n";
            }
        }

        if ($premiere->inTransaction()) {
            $premiere->exec('COMMIT');
        }
    } catch (Throwable $erreur) {
        if ($premiere->inTransaction()) {
            $premiere->rollBack();
        }
        throw $erreur;
    } finally {
        unset($premiere, $seconde);
    }
} finally {
    supprimerBaseTemporaire($base);
}
