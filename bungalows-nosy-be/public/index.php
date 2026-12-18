<?php
declare(strict_types=1);

// Lancer : php -S localhost:8000 -t public   (depuis le dossier du projet)
require __DIR__ . '/../vendor/autoload.php';

use Bungalows\Base;
use Bungalows\Annulation;
use Bungalows\Dates;
use Bungalows\Tarification;
use Bungalows\ValidationDemande;

Flight::set('flight.views.path', __DIR__ . '/../app/views');

/**
 * Affiche la page. Variables transmises à la vue (toutes facultatives) :
 *   saisie    : tableau des champs du formulaire, pour les réafficher
 *   resultat  : ['erreurs' => [textes], 'lignes' => [[libellé, valeur], ...],
 *                'detail' => [[nuit, prix], ...], 'reservable' => true|false]
 *   message   : ['type' => 'ok' | 'erreur', 'texte' => '...']
 */
function page(array $extra = []): void
{
    $db = Base::ouvrir();
    Flight::render('accueil', $extra + [
        'bungalows' => $db->query('SELECT * FROM bungalow ORDER BY id')->fetchAll(),
        'reservations' => $db->query('SELECT r.*, b.nom AS bungalow FROM reservation r JOIN bungalow b ON b.id = r.id_bungalow ORDER BY r.arrivee, r.id')->fetchAll(),
        'jour' => jourDuFormulaire(),
        'saisie' => [],
        'resultat' => null,
        'message' => null,
    ]);
}

/** Lit les champs du formulaire de demande de séjour. */
function demande(): array
{
    $d = Flight::request()->data;
    return [
        'id_bungalow' => (int) $d->id_bungalow,
        'nom_client' => trim((string) $d->nom_client),
        'email' => trim((string) $d->email),
        'arrivee' => (string) $d->arrivee,
        'depart' => (string) $d->depart,
        'adultes' => (int) $d->adultes,
        'enfants' => (int) $d->enfants,
    ];
}

/** Date du jour du formulaire (simulation). Par défaut : la vraie date du jour. */
function jourDuFormulaire(): string
{
    $jour = (string) (Flight::request()->data->jour ?: Flight::request()->query->jour);
    return $jour !== '' ? $jour : date('Y-m-d');
}

function resultatAvecErreurs(array $erreurs): array
{
    return [
        'erreurs' => $erreurs,
        'lignes' => [],
        'detail' => [],
        'reservable' => false,
    ];
}

function preparerDevis(PDO $db, array $demande, string $jour, bool $exigerIdentite = false): array
{
    $erreurs = ValidationDemande::verifier($demande, $jour, $db);
    if ($erreurs !== []) {
        return resultatAvecErreurs($erreurs);
    }
    if ($exigerIdentite && ($demande['nom_client'] === '' || $demande['email'] === '')) {
        return resultatAvecErreurs(['Veuillez remplir le nom et le courriel du client.']);
    }

    $nbNuits = Dates::ecartJours($demande['arrivee'], $demande['depart']);
    $nuitsMinimum = Tarification::nuitsMinimum($demande['arrivee'], $demande['depart']);
    if ($nbNuits < $nuitsMinimum) {
        $erreurs[] = "Séjour trop court : minimum de {$nuitsMinimum} nuits pour ces dates.";
    }
    if (!ValidationDemande::estDisponible(
        $db,
        $demande['id_bungalow'],
        $demande['arrivee'],
        $demande['depart']
    )) {
        $erreurs[] = 'Bungalow indisponible pour ces dates.';
    }
    if ($erreurs !== []) {
        return resultatAvecErreurs($erreurs);
    }

    $stmt = $db->prepare('SELECT nom, prix_base FROM bungalow WHERE id = :id');
    $stmt->execute(['id' => $demande['id_bungalow']]);
    $bungalow = $stmt->fetch();
    if ($bungalow === false) {
        return resultatAvecErreurs(['Bungalow introuvable']);
    }

    $devis = Tarification::calculerDevis($db, $demande, $jour, (int) $bungalow['prix_base']);

    return [
        'erreurs' => [],
        'lignes' => [
            ['Bungalow', $bungalow['nom']],
            ['Arrivée', $demande['arrivee']],
            ['Départ', $demande['depart']],
            ['Nuits', (string) $devis['nuits']],
            ['Sous-total', $devis['sous_total']],
            ['Remise', "{$devis['type_remise']} ({$devis['pourcentage_remise']} %)"],
            ['Montant de la remise', $devis['remise']],
            ['Net', $devis['net']],
            ['Taxe de séjour', $devis['taxe']],
            ['Total', $devis['total']],
            ['Acompte', $devis['acompte']],
        ],
        'detail' => $devis['detail'],
        'reservable' => true,
        'net' => $devis['net'],
        'taxe' => $devis['taxe'],
        'acompte' => $devis['acompte'],
    ];
}

Flight::route('GET /', fn () => page());

// À AJOUTER PAR VOUS (voir tp-etudiant.md) :
//   POST /devis          calcule et affiche le devis, ou les refus
//   POST /reserver       enregistre la réservation
//   POST /annuler/@id    annule une réservation

Flight::route('POST /devis', function () {
    $demande = demande();
    $jour = jourDuFormulaire();
    $db = Base::ouvrir();
    $resultat = preparerDevis($db, $demande, $jour);

    page([
        'saisie' => $demande,
        'jour' => $jour,
        'resultat' => $resultat,
    ]);
});

Flight::route('POST /reserver', function () {
    $demande = demande();
    $jour = jourDuFormulaire();
    $db = Base::ouvrir();

    $db->exec('BEGIN IMMEDIATE');
    try {
        $resultat = preparerDevis($db, $demande, $jour, true);

        if ($resultat['erreurs'] !== []) {
            $db->exec('ROLLBACK');
            page(['saisie' => $demande, 'jour' => $jour, 'resultat' => $resultat]);
            return;
        }

        $stmt = $db->prepare(
            'INSERT INTO reservation
                (id_bungalow, nom_client, email, arrivee, depart, adultes, enfants,
                 net, taxe, verse, cree_le)
             VALUES
                (:id_bungalow, :nom_client, :email, :arrivee, :depart, :adultes, :enfants,
                 :net, :taxe, :verse, :cree_le)'
        );
        $stmt->execute([
            'id_bungalow' => $demande['id_bungalow'],
            'nom_client' => $demande['nom_client'],
            'email' => $demande['email'],
            'arrivee' => $demande['arrivee'],
            'depart' => $demande['depart'],
            'adultes' => $demande['adultes'],
            'enfants' => $demande['enfants'],
            'net' => $resultat['net'],
            'taxe' => $resultat['taxe'],
            'verse' => $resultat['acompte'],
            'cree_le' => $jour,
        ]);
        $idReservation = (int) $db->lastInsertId();
        $db->exec('COMMIT');
    } catch (Throwable $erreur) {
        if ($db->inTransaction()) {
            $db->rollBack();
        }
        throw $erreur;
    }

    page([
        'jour' => $jour,
        'message' => [
            'type' => 'ok',
            'texte' => "Réservation n° {$idReservation} enregistrée. Acompte versé : {$resultat['acompte']} Ar.",
        ],
    ]);
});

Flight::route('POST /annuler/@id', function ($id) {
    $db = Base::ouvrir();
    $jour = jourDuFormulaire();
    $stmt = $db->prepare('SELECT * FROM reservation WHERE id = :id');
    $stmt->execute(['id' => (int) $id]);
    $reservation = $stmt->fetch();

    if ($reservation === false) {
        page(['jour' => $jour, 'message' => ['type' => 'erreur', 'texte' => 'Réservation inconnue.']]);
        return;
    }
    if ($reservation['statut'] === 'ANNULEE') {
        page(['jour' => $jour, 'message' => ['type' => 'erreur', 'texte' => 'Cette réservation est déjà annulée.']]);
        return;
    }

    $dateAnnulation = Dates::lire($jour);
    $dateArrivee = Dates::lire($reservation['arrivee']);
    $dateDepart = Dates::lire($reservation['depart']);
    if ($dateAnnulation === null || $dateArrivee === null || $dateDepart === null) {
        page(['jour' => $jour, 'message' => ['type' => 'erreur', 'texte' => "Date invalide pour l'annulation."]]);
        return;
    }
    if ($dateAnnulation >= $dateDepart) {
        page(['jour' => $jour, 'message' => ['type' => 'erreur', 'texte' => "Impossible d'annuler un séjour terminé."]]);
        return;
    }

    $calcul = Annulation::calculer(
        (int) $reservation['net'],
        (int) $reservation['verse'],
        Dates::ecartJours($jour, $reservation['arrivee']),
        Tarification::coefficientSaison($reservation['arrivee']) === 150
    );
    $stmt = $db->prepare(
        "UPDATE reservation
         SET statut = 'ANNULEE', penalite = :penalite,
             remboursement = :remboursement, annulee_le = :annulee_le
         WHERE id = :id AND statut = 'CONFIRMEE'"
    );
    $stmt->execute([
        'penalite' => $calcul['penalite'],
        'remboursement' => $calcul['remboursement'],
        'annulee_le' => $jour,
        'id' => (int) $id,
    ]);

    if ($stmt->rowCount() !== 1) {
        page(['jour' => $jour, 'message' => ['type' => 'erreur', 'texte' => 'La réservation a déjà été annulée.']]);
        return;
    }

    page([
        'jour' => $jour,
        'message' => [
            'type' => 'ok',
            'texte' => "Annulation enregistrée. Pénalité : {$calcul['penalite']} Ar, remboursement : {$calcul['remboursement']} Ar, reste dû : {$calcul['reste_du']} Ar.",
        ],
    ]);
});



Flight::start();
