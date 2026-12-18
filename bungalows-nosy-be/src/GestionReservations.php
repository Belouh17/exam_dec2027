<?php

declare(strict_types=1);

namespace Bungalows;

use PDO;

class GestionReservations
{
    public function __construct(private PDO $db) {}

    public function devis(array $saisie, string $jour): array
    {
        $arrivee = (string) ($saisie['arrivee'] ?? '');
        $depart = (string) ($saisie['depart'] ?? '');
        $idBungalow = (int) ($saisie['id_bungalow'] ?? 0);

        if (
            Dates::lire($arrivee) === null
            || Dates::lire($depart) === null
            || Dates::lire($jour) === null
            || $depart <= $arrivee
        ) {
            return $this->resultat(['Les dates du séjour sont invalides.']);
        }

        $stmt = $this->db->prepare('SELECT nom, prix_base FROM bungalow WHERE id = :id');
        $stmt->execute(['id' => $idBungalow]);
        $bungalow = $stmt->fetch();

        if ($bungalow === false) {
            return $this->resultat(['Le bungalow demandé n’existe pas.']);
        }

        $erreurs = [];
        $nuits = Dates::nuits($arrivee, $depart);
        $nuitsMinimum = Tarification::nuitsMinimum($arrivee, $depart);
        if (count($nuits) < $nuitsMinimum) {
            $erreurs[] = "Séjour trop court : minimum de {$nuitsMinimum} nuits pour ces dates.";
        }
        if (!$this->estDisponible($idBungalow, $arrivee, $depart)) {
            $erreurs[] = 'Le bungalow n’est pas disponible pour ces dates.';
        }
        if ($erreurs !== []) {
            return $this->resultat($erreurs);
        }

        $detail = [];
        $sousTotal = 0;
        foreach ($nuits as $nuit) {
            $coefficientSaison = Tarification::coefficientSaison($nuit);
            $prix = Tarification::prixNuit((int) $bungalow['prix_base'], $nuit, $coefficientSaison);
            $detail[] = [$nuit, $prix];
            $sousTotal += $prix;
        }

        $pourcentageRemiseLongueDuree = $this->pourcentageRemiseLongueDuree(count($nuits));
        $pourcentageRemiseFidelite = $this->pourcentageRemiseFidelite(
            (string) ($saisie['email'] ?? ''),
            $arrivee,
            $depart,
            $jour
        );
        $remise = $this->appliquerRemise(
            $sousTotal,
            $pourcentageRemiseLongueDuree,
            $pourcentageRemiseFidelite
        );
        $typeRemise = ucfirst($remise['type']);
        $nombreAdultes = (int) ($saisie['adultes'] ?? 0);
        $taxe = 2000 * $nombreAdultes * min(count($nuits), 7);
        $total = $remise['net'] + $taxe;
        $joursAvantArrivee = Dates::ecartJours($jour, $arrivee);
        $acompte = $joursAvantArrivee < 7
            ? $remise['net']
            : min($remise['net'], intdiv($remise['net'] * 30 + 99999, 100000) * 1000);

        return [
            'erreurs' => [],
            'lignes' => [
                ['Bungalow', $bungalow['nom']],
                ['Arrivée', $arrivee],
                ['Départ', $depart],
                ['Nuits', count($nuits)],
                ['Sous-total', $sousTotal],
                ['Remise', $remise['pourcentage'] > 0 ? "{$typeRemise} ({$remise['pourcentage']} %)" : $typeRemise],
                ['Montant de la remise', $remise['montant']],
                ['Net', $remise['net']],
                ['Taxe de séjour', $taxe],
                ['Total', $total],
                ['Acompte', $acompte],
            ],
            'detail' => $detail,
            'reservable' => true,
            'nuits' => count($nuits),
            'sous_total' => $sousTotal,
            'type_remise' => $typeRemise,
            'pourcentage_remise' => $remise['pourcentage'],
            'remise' => $remise['montant'],
            'net' => $remise['net'],
            'taxe' => $taxe,
            'total' => $total,
            'acompte' => $acompte,
        ];
    }

    public function reserver(array $saisie, string $jour): array
    {
        $transactionDemarree = false;
        try {
            $this->db->exec('BEGIN IMMEDIATE');
            $transactionDemarree = true;

            $devis = $this->devis($saisie, $jour);
            if ($devis['erreurs'] !== [] || empty($devis['reservable'])) {
                $this->db->exec('ROLLBACK');
                $transactionDemarree = false;
                return $devis;
            }

            $stmt = $this->db->prepare(
                'INSERT INTO reservation
                    (id_bungalow, nom_client, email, arrivee, depart, adultes, enfants,
                     net, taxe, verse, cree_le)
                 VALUES
                    (:id_bungalow, :nom_client, :email, :arrivee, :depart, :adultes, :enfants,
                     :net, :taxe, :verse, :cree_le)'
            );
            $stmt->execute([
                'id_bungalow' => (int) $saisie['id_bungalow'],
                'nom_client' => trim((string) ($saisie['nom_client'] ?? '')),
                'email' => trim((string) ($saisie['email'] ?? '')),
                'arrivee' => (string) $saisie['arrivee'],
                'depart' => (string) $saisie['depart'],
                'adultes' => (int) ($saisie['adultes'] ?? 0),
                'enfants' => (int) ($saisie['enfants'] ?? 0),
                'net' => $devis['net'],
                'taxe' => $devis['taxe'],
                'verse' => $devis['acompte'],
                'cree_le' => $jour,
            ]);

            $devis['id_reservation'] = (int) $this->db->lastInsertId();
            $devis['reservable'] = false;
            $this->db->exec('COMMIT');
            $transactionDemarree = false;
            return $devis;
        } catch (\PDOException $erreur) {
            if ($transactionDemarree) {
                $this->db->exec('ROLLBACK');
                $transactionDemarree = false;
            }
            if (in_array((int) ($erreur->errorInfo[1] ?? 0), [5, 6], true)) {
                return $this->resultat([
                    'Une réservation concurrente est en cours. Veuillez réessayer.',
                ]);
            }
            throw $erreur;
        } catch (\Throwable $erreur) {
            if ($transactionDemarree) {
                $this->db->exec('ROLLBACK');
            }
            throw $erreur;
        }
    }

    public function annuler(int $id, string $jour): array
    {
        return $this->resultat(['L’annulation n’est pas encore implémentée.']);
    }

    /** Construit un résultat de refus compatible avec la vue. */
    private function resultat(array $erreurs): array
    {
        return [
            'erreurs' => $erreurs,
            'lignes' => [],
            'detail' => [],
            'reservable' => false,
        ];
    }

    private function pourcentageRemiseLongueDuree(int $nuits): int
    {
        if ($nuits >= 14) {
            return 15;
        }

        return $nuits >= 7 ? 10 : 0;
    }

    private function pourcentageRemiseFidelite(
        string $email,
        string $arrivee,
        string $depart,
        string $jour
    ): int {
        foreach (Dates::nuits($arrivee, $depart) as $nuit) {
            $moisJour = substr($nuit, 5);
            $hauteSaison = ($moisJour >= '07-15' && $moisJour <= '09-15')
                || $moisJour >= '12-15'
                || $moisJour <= '01-05';

            if ($hauteSaison) {
                return 0;
            }
        }

        $stmt = $this->db->prepare(
            "SELECT COUNT(*)
             FROM reservation
             WHERE LOWER(TRIM(email)) = :email
               AND statut = 'CONFIRMEE'
               AND depart <= :jour"
        );
        $stmt->execute([
            'email' => strtolower(trim($email)),
            'jour' => $jour,
        ]);

        $sejoursTermines = (int) $stmt->fetchColumn();

        if ($sejoursTermines >= 5) {
            return 8;
        }

        return $sejoursTermines >= 2 ? 5 : 0;
    }

    /** Applique les règles de cumul et d’arrondi des remises définies par R10. */
    private function appliquerRemise(
        int $sousTotal,
        int $remiseDuree,
        int $remiseFidelite
    ): array {
        if ($remiseDuree >= $remiseFidelite && $remiseDuree > 0) {
            $pourcentage = $remiseDuree;
            $type = 'longue durée';
        } elseif ($remiseFidelite > 0) {
            $pourcentage = $remiseFidelite;
            $type = 'fidélité';
        } else {
            $pourcentage = 0;
            $type = 'aucune';
        }

        // Arrondi à l’ariary le plus proche, avec les demi-ariary vers le haut.
        $montant = intdiv($sousTotal * $pourcentage + 50, 100);

        return [
            'type' => $type,
            'pourcentage' => $pourcentage,
            'montant' => $montant,
            'net' => $sousTotal - $montant,
        ];
    }

    public function estDisponible(
        int $idBungalow,
        string $arrivee,
        string $depart,
        ?int $ignorerId = null
    ): bool {
        $exclusion = $ignorerId !== null ? ' AND id <> :ignorer_id' : '';

        $sql = "
        SELECT
            (
                SELECT COUNT(*)
                FROM reservation
                WHERE id_bungalow = :id_reservation
                  AND statut = 'CONFIRMEE'
                  AND arrivee < :depart_reservation
                  AND depart > :arrivee_reservation
                  $exclusion
            )
            +
            (
                SELECT COUNT(*)
                FROM fermeture
                WHERE id_bungalow = :id_fermeture
                  AND debut < :depart_fermeture
                  AND fin > :arrivee_fermeture
            ) AS conflits
    ";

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

        $stmt = $this->db->prepare($sql);
        $stmt->execute($parametres);

        return (int) $stmt->fetchColumn() === 0;
    }
}
