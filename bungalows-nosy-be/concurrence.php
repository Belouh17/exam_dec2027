<?php
declare(strict_types=1);

require __DIR__ . '/vendor/autoload.php';

use Bungalows\GestionReservations;

function ouvrirConnexionTemporaire(string $chemin): PDO
{
    $db = new PDO('sqlite:' . $chemin);
    $db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $db->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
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
        $db = ouvrirConnexionTemporaire($chemin);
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

function insererSansProtection(PDO $db, array $demande): void
{
    $stmt = $db->prepare(
        'INSERT INTO reservation
            (id_bungalow, nom_client, email, arrivee, depart, adultes, enfants,
             net, taxe, verse, cree_le)
         VALUES
            (:id_bungalow, :nom_client, :email, :arrivee, :depart, :adultes, :enfants,
             360000, 12000, 108000, :cree_le)'
    );
    $stmt->execute([
        'id_bungalow' => $demande['id_bungalow'],
        'nom_client' => $demande['nom_client'],
        'email' => $demande['email'],
        'arrivee' => $demande['arrivee'],
        'depart' => $demande['depart'],
        'adultes' => $demande['adultes'],
        'enfants' => $demande['enfants'],
        'cree_le' => $demande['jour'],
    ]);
}

function supprimerBaseTemporaire(string $chemin): void
{
    if (file_exists($chemin) && !unlink($chemin)) {
        throw new RuntimeException("Impossible de supprimer la base temporaire {$chemin}.");
    }
}

$demande = [
    'id_bungalow' => 1,
    'nom_client' => 'Test concurrence',
    'email' => 'concurrence@exemple.mg',
    'arrivee' => '2027-04-10',
    'depart' => '2027-04-13',
    'adultes' => 2,
    'enfants' => 0,
    'jour' => '2026-12-18',
];

$baseSansVerrou = creerBaseTemporaire();
try {
    echo "A) Vérification et insertion sans verrou\n";
    $premiere = ouvrirConnexionTemporaire($baseSansVerrou);
    $seconde = ouvrirConnexionTemporaire($baseSansVerrou);
    $gestionPremiere = new GestionReservations($premiere);
    $gestionSeconde = new GestionReservations($seconde);

    $libreA = $gestionPremiere->estDisponible(1, $demande['arrivee'], $demande['depart']);
    $libreB = $gestionSeconde->estDisponible(1, $demande['arrivee'], $demande['depart']);
    if (!$libreA || !$libreB) {
        throw new RuntimeException('Le scénario sans verrou doit commencer avec un bungalow libre.');
    }

    insererSansProtection($premiere, $demande);
    insererSansProtection($seconde, $demande);
    $nombre = (int) $premiere->query(
        "SELECT COUNT(*) FROM reservation
         WHERE id_bungalow = 1 AND arrivee = '2027-04-10' AND depart = '2027-04-13'"
    )->fetchColumn();
    if ($nombre !== 2) {
        throw new RuntimeException('Le scénario sans verrou devait produire deux réservations.');
    }
    echo "Deux vérifications libres ont abouti à {$nombre} réservations.\n";
    unset($premiere, $seconde, $gestionPremiere, $gestionSeconde);
} finally {
    supprimerBaseTemporaire($baseSansVerrou);
}

$baseAvecVerrou = creerBaseTemporaire();
try {
    echo "\nB) Réservation protégée par BEGIN IMMEDIATE\n";
    $premiere = ouvrirConnexionTemporaire($baseAvecVerrou);
    $seconde = ouvrirConnexionTemporaire($baseAvecVerrou);
    $gestionPremiere = new GestionReservations($premiere);
    $gestionSeconde = new GestionReservations($seconde);

    $premiere->exec('BEGIN IMMEDIATE');
    $transactionDemarree = true;
    try {
        $devisPremiere = $gestionPremiere->devis($demande, $demande['jour']);
        if ($devisPremiere['erreurs'] !== []) {
            throw new RuntimeException('La première demande aurait dû être disponible.');
        }
        insererSansProtection($premiere, $demande);

        try {
            $gestionSeconde->reserver($demande, $demande['jour']);
            throw new RuntimeException('La seconde connexion aurait dû attendre le verrou SQLite.');
        } catch (PDOException $erreur) {
            if (!in_array((int) ($erreur->errorInfo[1] ?? 0), [5, 6], true)) {
                throw $erreur;
            }
            echo "La seconde demande est bloquée pendant la transaction de la première.\n";
        }

        $premiere->exec('COMMIT');
        $transactionDemarree = false;
    } catch (Throwable $erreur) {
        if ($transactionDemarree) {
            $premiere->exec('ROLLBACK');
        }
        throw $erreur;
    }

    $resultatSeconde = $gestionSeconde->reserver($demande, $demande['jour']);
    if ($resultatSeconde['erreurs'] === []) {
        throw new RuntimeException('La seconde réservation aurait dû être refusée après le COMMIT.');
    }
    echo "Après le COMMIT, la seconde tentative est refusée : "
        . implode('; ', $resultatSeconde['erreurs']) . "\n";

    unset($premiere, $seconde, $gestionPremiere, $gestionSeconde);
} finally {
    supprimerBaseTemporaire($baseAvecVerrou);
}
