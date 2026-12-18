<?php
declare(strict_types=1);

// Lancer : php -S localhost:8000 -t public   (depuis le dossier du projet)
require __DIR__ . '/../vendor/autoload.php';

use Bungalows\Base;
use Bungalows\Annulation;
use Bungalows\Dates;
use Bungalows\GestionReservations;
use Bungalows\Tarification;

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

Flight::route('GET /', fn () => page());

// À AJOUTER PAR VOUS (voir tp-etudiant.md) :
//   POST /devis          calcule et affiche le devis, ou les refus
//   POST /reserver       enregistre la réservation
//   POST /annuler/@id    annule une réservation

Flight::route('POST /devis', function () {
    $demande = demande();
    $jour = jourDuFormulaire();
    $gestion = new GestionReservations(Base::ouvrir());
    $resultat = $gestion->devis($demande, $jour);

    page([
        'saisie' => $demande,
        'jour' => $jour,
        'resultat' => $resultat,
    ]);
});

Flight::route('POST /reserver', function () {
    $demande = demande();
    $jour = jourDuFormulaire();
    $gestion = new GestionReservations(Base::ouvrir());
    $resultat = $gestion->reserver($demande, $jour);

    page($resultat['erreurs'] === []
        ? [
            'jour' => $jour,
            'message' => [
                'type' => 'ok',
                'texte' => sprintf(
                    'Réservation n° %d enregistrée. Acompte versé : %s Ar.',
                    $resultat['id_reservation'],
                    number_format($resultat['acompte'], 0, ',', ' ')
                ),
            ],
        ]
        : [
            'saisie' => $demande,
            'jour' => $jour,
            'resultat' => $resultat,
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
