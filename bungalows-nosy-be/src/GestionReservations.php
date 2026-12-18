<?php

declare(strict_types=1);

namespace Bungalows;

use DateTimeImmutable;
use PDO;
use Throwable;

final class GestionReservations
{
    public function __construct(private PDO $db)
    {
    }

    public function devis(array $saisie, string $jour): array
    {
        $erreurs = [];

        $arrivee = (string) ($saisie['arrivee'] ?? '');
        $depart = (string) ($saisie['depart'] ?? '');

        // Si une date du séjour est invalide, on affiche uniquement ce refus.
        if (Dates::lire($arrivee) === null || Dates::lire($depart) === null) {
            return $this->resultat(['Les dates saisies sont invalides.']);
        }

        if (Dates::lire($jour) === null) {
            return $this->resultat(['La date du jour est invalide.']);
        }

        if ($arrivee < $jour) {
            $erreurs[] = 'La date d’arrivée ne peut pas être dans le passé.';
        }

        if ($depart <= $arrivee) {
            $erreurs[] = 'La date de départ doit être après la date d’arrivée.';
        }

        $nuits = Dates::ecartJours($arrivee, $depart);

        if ($nuits > 30) {
            $erreurs[] = 'Un séjour ne peut pas dépasser 30 nuits.';
        }

        $idBungalow = (int) ($saisie['id_bungalow'] ?? 0);
        $stmt = $this->db->prepare(
            'SELECT * FROM bungalow WHERE id = :id'
        );
        $stmt->execute(['id' => $idBungalow]);
        $bungalow = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$bungalow) {
            $erreurs[] = 'Le bungalow demandé n’existe pas.';
        }

        $adultes = (int) ($saisie['adultes'] ?? 0);
        $enfants = (int) ($saisie['enfants'] ?? 0);

        if ($adultes < 1) {
            $erreurs[] = 'Il faut au moins un adulte.';
        }

        if ($enfants < 0) {
            $erreurs[] = 'Le nombre d’enfants ne peut pas être négatif.';
        }

        if ($bungalow && $adultes >= 0 && $enfants >= 0) {
            $placesUtilisees = $adultes + intdiv($enfants + 1, 2);

            if ($placesUtilisees > (int) $bungalow['capacite']) {
                $erreurs[] = 'La capacité du bungalow est dépassée.';
            }
        }

        // Les vérifications de séjour minimal et de disponibilité
        // ne se font que si les contrôles précédents sont valides.
        if ($erreurs !== []) {
            return $this->resultat($erreurs);
        }

        $nuitsListe = Dates::nuits($arrivee, $depart);

        $nuitsNoel = 0;
        $aUneNuitHauteSaison = false;

        foreach ($nuitsListe as $nuit) {
            $moisJour = substr($nuit, 5);

            if ($moisJour >= '12-24' || $moisJour <= '01-01') {
                $nuitsNoel++;
            }

            if ($this->estHauteSaison($nuit)) {
                $aUneNuitHauteSaison = true;
            }
        }

        if ($nuitsNoel > 0 && $nuits < 5) {
            $erreurs[] = 'Un séjour incluant Noël doit durer au moins 5 nuits.';
        } elseif ($aUneNuitHauteSaison && $nuits < 3) {
            $erreurs[] = 'Un séjour incluant la haute saison doit durer au moins 3 nuits.';
        }

        if (!$this->estDisponible($idBungalow, $arrivee, $depart)) {
            $erreurs[] = 'Le bungalow n’est pas disponible pour ces dates.';
        }

        if ($erreurs !== []) {
            return $this->resultat($erreurs);
        }

        // Calcul du prix de chaque nuit.
        $detail = [];
        $sousTotal = 0;

        foreach ($nuitsListe as $nuit) {
            $saison = $this->pourcentageSaison($nuit);
            $jourSemaine = (int) (new DateTimeImmutable($nuit))->format('N');
            $weekEnd = ($jourSemaine === 5 || $jourSemaine === 6) ? 120 : 100;

            // Arrondi à l’ariary le plus proche.
            $prixNuit = intdiv(
                (int) $bungalow['prix_base'] * $saison * $weekEnd + 5000,
                10000
            );

            $detail[] = [$nuit, $prixNuit];
            $sousTotal += $prixNuit;
        }

        // Remise de durée.
        $remiseDuree = 0;

        if ($nuits >= 14) {
            $remiseDuree = 15;
        } elseif ($nuits >= 7) {
            $remiseDuree = 10;
        }

        // Remise de fidélité, sauf si le séjour contient une nuit de haute saison.
        $remiseFidelite = 0;

        if (!$aUneNuitHauteSaison) {
            $email = strtolower(trim((string) ($saisie['email'] ?? '')));

            $stmt = $this->db->prepare(
                "SELECT COUNT(*)
                 FROM reservation
                 WHERE LOWER(TRIM(email)) = :email
                   AND statut = 'CONFIRMEE'
                   AND depart <= :jour"
            );
            $stmt->execute([
                'email' => $email,
                'jour' => $jour,
            ]);

            $sejoursTermines = (int) $stmt->fetchColumn();

            if ($sejoursTermines >= 5) {
                $remiseFidelite = 8;
            } elseif ($sejoursTermines >= 2) {
                $remiseFidelite = 5;
            }
        }

        // Les remises ne se cumulent pas.
        // En cas d’égalité, la remise de durée est retenue.
        if ($remiseDuree >= $remiseFidelite && $remiseDuree > 0) {
            $pourcentageRemise = $remiseDuree;
            $typeRemise = 'longue durée';
        } elseif ($remiseFidelite > 0) {
            $pourcentageRemise = $remiseFidelite;
            $typeRemise = 'fidélité';
        } else {
            $pourcentageRemise = 0;
            $typeRemise = 'aucune';
        }

        $montantRemise = intdiv(
            $sousTotal * $pourcentageRemise + 50,
            100
        );
        $net = $sousTotal - $montantRemise;

        // Taxe : adultes × 2 000 Ar × au plus 7 nuits.
        $taxe = $adultes * 2000 * min($nuits, 7);
        $total = $net + $taxe;

        // Si l’arrivée est dans moins de 7 jours, le net entier est dû.
        $joursAvantArrivee = Dates::ecartJours($jour, $arrivee);

        if ($joursAvantArrivee < 7) {
            $acompte = $net;
        } else {
            // 30 % du net, arrondi au millier supérieur, sans dépasser le net.
            $acompte = min(
                $net,
                intdiv($net * 30 + 99999, 100000) * 1000
            );
        }

        return [
            'erreurs' => [],
            'lignes' => [
                ['Nombre de nuits', $nuits],
                ['Sous-total', $sousTotal],
                ['Remise (' . $typeRemise . ', ' . $pourcentageRemise . ' %)', $montantRemise],
                ['Net', $net],
                ['Taxe de séjour (à payer sur place)', $taxe],
                ['Total', $total],
                ['Acompte à verser', $acompte],
            ],
            'detail' => $detail,
            'reservable' => true,
            // Ces valeurs sont réutilisées par reserver().
            'net' => $net,
            'taxe' => $taxe,
            'acompte' => $acompte,
        ];
    }

    /**
     * Revérifie la demande et l’enregistre dans une transaction verrouillée.
     */
    public function reserver(array $saisie, string $jour): array
    {
        // BEGIN IMMEDIATE prend le verrou SQLite dès le début de la transaction.
        $this->db->exec('BEGIN IMMEDIATE');

        try {
            // Le devis et la disponibilité sont recalculés sous le verrou.
            $resultat = $this->devis($saisie, $jour);

            if ($resultat['erreurs'] !== []) {
                $this->db->exec('ROLLBACK');
                return $resultat;
            }

            $stmt = $this->db->prepare(
                "INSERT INTO reservation (
                    id_bungalow, nom_client, email, arrivee, depart,
                    adultes, enfants, statut, net, taxe, verse, cree_le
                ) VALUES (
                    :id_bungalow, :nom_client, :email, :arrivee, :depart,
                    :adultes, :enfants, 'CONFIRMEE', :net, :taxe, :verse, :cree_le
                )"
            );

            $stmt->execute([
                'id_bungalow' => (int) $saisie['id_bungalow'],
                'nom_client' => trim((string) $saisie['nom_client']),
                'email' => trim((string) $saisie['email']),
                'arrivee' => (string) $saisie['arrivee'],
                'depart' => (string) $saisie['depart'],
                'adultes' => (int) $saisie['adultes'],
                'enfants' => (int) $saisie['enfants'],
                'net' => $resultat['net'],
                'taxe' => $resultat['taxe'],
                'verse' => $resultat['acompte'],
                'cree_le' => $jour,
            ]);

            $id = (int) $this->db->lastInsertId();
            $this->db->exec('COMMIT');

            $resultat['lignes'][] = ['Numéro de réservation', $id];
            $resultat['reservable'] = false;

            return $resultat;
        } catch (Throwable $e) {
            $this->db->exec('ROLLBACK');
            throw $e;
        }
    }

    /**
     * Annule logiquement une réservation et calcule pénalité et remboursement.
     */
    public function annuler(int $id, string $jour): array
    {
        if (Dates::lire($jour) === null) {
            return $this->resultat(['La date d’annulation est invalide.']);
        }

        $stmt = $this->db->prepare(
            'SELECT * FROM reservation WHERE id = :id'
        );
        $stmt->execute(['id' => $id]);
        $reservation = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$reservation) {
            return $this->resultat(['Cette réservation n’existe pas.']);
        }

        if ($reservation['statut'] === 'ANNULEE') {
            return $this->resultat(['Cette réservation est déjà annulée.']);
        }

        if ($jour >= $reservation['depart']) {
            return $this->resultat([
                'Une réservation ne peut pas être annulée le jour du départ ou après.'
            ]);
        }

        $joursAvantArrivee = Dates::ecartJours($jour, $reservation['arrivee']);

        $hauteSaison = $this->estHauteSaison($reservation['arrivee']);

        if ($hauteSaison) {
            if ($joursAvantArrivee >= 28) {
                $pourcentagePenalite = 0;
            } elseif ($joursAvantArrivee >= 14) {
                $pourcentagePenalite = 30;
            } elseif ($joursAvantArrivee >= 4) {
                $pourcentagePenalite = 70;
            } else {
                $pourcentagePenalite = 100;
            }
        } else {
            if ($joursAvantArrivee >= 14) {
                $pourcentagePenalite = 0;
            } elseif ($joursAvantArrivee >= 7) {
                $pourcentagePenalite = 30;
            } elseif ($joursAvantArrivee >= 2) {
                $pourcentagePenalite = 70;
            } else {
                $pourcentagePenalite = 100;
            }
        }

        $penalite = intdiv(
            (int) $reservation['net'] * $pourcentagePenalite + 50,
            100
        );
        $remboursement = max(0, (int) $reservation['verse'] - $penalite);
        $resteDu = max(0, $penalite - (int) $reservation['verse']);

        $stmt = $this->db->prepare(
            "UPDATE reservation
             SET statut = 'ANNULEE',
                 penalite = :penalite,
                 remboursement = :remboursement,
                 annulee_le = :annulee_le
             WHERE id = :id"
        );
        $stmt->execute([
            'penalite' => $penalite,
            'remboursement' => $remboursement,
            'annulee_le' => $jour,
            'id' => $id,
        ]);

        return [
            'erreurs' => [],
            'lignes' => [
                ['Pénalité (' . $pourcentagePenalite . ' %)', $penalite],
                ['Remboursement', $remboursement],
                ['Reste dû', $resteDu],
            ],
            'detail' => [],
            'reservable' => false,
        ];
    }

    /** Indique si une date est en haute saison. */
    private function estHauteSaison(string $date): bool
    {
        $moisJour = substr($date, 5);

        return ($moisJour >= '07-15' && $moisJour <= '09-15')
            || $moisJour >= '12-15'
            || $moisJour <= '01-05';
    }

    /** Renvoie le pourcentage de saison applicable à une nuit. */
    private function pourcentageSaison(string $date): int
    {
        $moisJour = substr($date, 5);

        if ($this->estHauteSaison($date)) {
            return 150;
        }

        if (
            ($moisJour >= '05-01' && $moisJour <= '07-14')
            || ($moisJour >= '09-16' && $moisJour <= '11-30')
        ) {
            return 120;
        }

        return 100;
    }

    /**
     * Vérifie les réservations confirmées et les périodes de fermeture.
     * Le départ le jour d’une nouvelle arrivée est permis.
     */
    private function estDisponible(
        int $idBungalow,
        string $arrivee,
        string $depart,
        ?int $ignorerId = null
    ): bool {
        $sqlReservations = "
            SELECT COUNT(*)
            FROM reservation
            WHERE id_bungalow = :id_reservation
              AND statut = 'CONFIRMEE'
              AND arrivee < :depart_reservation
              AND depart > :arrivee_reservation
        ";

        if ($ignorerId !== null) {
            $sqlReservations .= ' AND id <> :ignorer_id';
        }

        $sql = "
            SELECT
                ($sqlReservations)
                +
                (
                    SELECT COUNT(*)
                    FROM fermeture
                    WHERE id_bungalow = :id_fermeture
                      AND debut < :depart_fermeture
                      AND fin > :arrivee_fermeture
                ) AS conflits
        ";

        $stmt = $this->db->prepare($sql);
        $parametres = [
            'id_reservation' => $idBungalow,
            'depart_reservation' => $depart,
            'arrivee_reservation' => $arrivee,
            'id_fermeture' => $idBungalow,
            'depart_fermeture' => $depart,
            'arrivee_fermeture' => $arrivee,
        ];

        if ($ignorerId !== null) {
            $parametres['ignorer_id'] = $ignorerId;
        }

        $stmt->execute($parametres);

        return (int) $stmt->fetchColumn() === 0;
    }

    /** Construit un résultat d’erreur compatible avec la vue. */
    private function resultat(array $erreurs): array
    {
        return [
            'erreurs' => $erreurs,
            'lignes' => [],
            'detail' => [],
            'reservable' => false,
        ];
    }
}


