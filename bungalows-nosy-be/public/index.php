<?php
declare(strict_types=1);

// Lancer : php -S localhost:8000 -t public   (depuis le dossier du projet)
require __DIR__ . '/../vendor/autoload.php';

use Bungalows\Base;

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
    $db = Base::ouvrir();
    $stmt = $db->prepare('SELECT * FROM bungalow WHERE id = :id');
    $stmt->execute(['id' => $demande['id_bungalow']]);
    $bungalow = $stmt->fetch();

    if (!$bungalow) {
        page(['message' => ['type' => 'erreur', 'texte' => 'Bungalow non trouvé.']]);
        return;
    }

    // Simuler le calcul du devis
    $prix_nuit = (int) $bungalow['prix_base'];
    $date_arrivee = new DateTime($demande['arrivee']);
    $date_depart = new DateTime($demande['depart']);
    $nb_nuits = $date_depart->diff($date_arrivee)->days;

    if ($nb_nuits <= 0) {
        page(['message' => ['type' => 'erreur', 'texte' => 'La date de départ doit être après la date d\'arrivée.']]);
        return;
    }

    $total = $prix_nuit * $nb_nuits;

    page(['resultat' => [
        'erreurs' => [],
        'lignes' => [
            ['Bungalow', $bungalow['nom']],
            ['Arrivée', $demande['arrivee']],
            ['Départ', $demande['depart']],
            ['Nuits', (string) $nb_nuits],
            ['Prix par nuit', (string) $prix_nuit],
            ['Total', (string) $total],
        ],
        'detail' => [],
        'reservable' => true,
    ]]);
});

Flight::route('POST /reserver', function () {
    $demande = demande();
    if (empty($demande['nom_client']) || empty($demande['email'])) {
        page(['message' => ['type' => 'erreur', 'texte' => 'Veuillez remplir tous les champs obligatoires.']]);
        return;
    }

    // Enregistrer la réservation
    $db = Base::ouvrir();
    $stmt = $db->prepare('INSERT INTO reservation (id_bungalow, nom_client, email, arrivee, depart, adultes, enfants) VALUES (:id_bungalow, :nom_client, :email, :arrivee, :depart, :adultes, :enfants)');
    $stmt->execute([
        'id_bungalow' => (int)$demande['id_bungalow'],
        'nom_client' => (string)$demande['nom_client'],
        'email' => (string)$demande['email'],
        'arrivee' => (string)$demande['arrivee'],
        'depart' => (string)$demande['depart'],
        'adultes' => (int)$demande['adultes'],
        'enfants' => (int)$demande['enfants'],
    ]);

    page(['message' => ['type' => 'ok', 'texte' => 'Réservation enregistrée.']]);
});

Flight::route('POST /annuler/@id', function ($id) {
    $db = Base::ouvrir();
    $stmt = $db->prepare('DELETE FROM reservation WHERE id = :id');
    $stmt->execute(['id' => (int)$id]);
    page(['message' => ['type' => 'ok', 'texte' => 'Réservation annulée.']]);
});

Flight::start();
