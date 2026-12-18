<?php

declare(strict_types=1);

namespace Bungalows;

use PDO;

class GestionReservations
{
    public function __construct(private PDO $db) {}

    public function devis(array $saisie, string $jour, bool $exigerIdentite = false): array
    {
        $saisie = array_replace([
            'id_bungalow' => 0,
            'nom_client' => '',
            'email' => '',
            'arrivee' => '',
            'depart' => '',
            'adultes' => 2,
            'enfants' => 0,
        ], $saisie);
        $saisie['id_bungalow'] = (int) $saisie['id_bungalow'];
        $saisie['adultes'] = (int) $saisie['adultes'];
        $saisie['enfants'] = (int) $saisie['enfants'];

        $erreurs = ValidationDemande::verifier($saisie, $jour, $this->db);
        if ($erreurs !== []) {
            return $this->resultat($erreurs);
        }
        if ($exigerIdentite && (trim($saisie['nom_client']) === '' || trim($saisie['email']) === '')) {
            return $this->resultat(['Veuillez remplir le nom et le courriel du client.']);
        }

        $nuits = Dates::nuits($saisie['arrivee'], $saisie['depart']);
        $nuitsMinimum = Tarification::nuitsMinimum($saisie['arrivee'], $saisie['depart']);
        if (count($nuits) < $nuitsMinimum) {
            $erreurs[] = "Séjour trop court : minimum de {$nuitsMinimum} nuits pour ces dates.";
        }
        if (!$this->estDisponible(
            $saisie['id_bungalow'],
            $saisie['arrivee'],
            $saisie['depart']
        )) {
            $erreurs[] = 'Refus : occupé';
        }
        if ($erreurs !== []) {
            return $this->resultat($erreurs);
        }

        $stmt = $this->db->prepare('SELECT nom, prix_base FROM bungalow WHERE id = :id');
        $stmt->execute(['id' => $saisie['id_bungalow']]);
        $bungalow = $stmt->fetch();
        if ($bungalow === false) {
            return $this->resultat(['Bungalow introuvable']);
        }

        $devis = Tarification::calculerDevis(
            $this->db,
            $saisie,
            $jour,
            (int) $bungalow['prix_base']
        );

        return [
            'erreurs' => [],
            'lignes' => [
                ['Bungalow', $bungalow['nom']],
                ['Arrivée', $saisie['arrivee']],
                ['Départ', $saisie['depart']],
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
            'nuits' => $devis['nuits'],
            'sous_total' => $devis['sous_total'],
            'type_remise' => $devis['type_remise'],
            'pourcentage_remise' => $devis['pourcentage_remise'],
            'remise' => $devis['remise'],
            'net' => $devis['net'],
            'taxe' => $devis['taxe'],
            'total' => $devis['total'],
            'acompte' => $devis['acompte'],
        ];
    }

    public function reserver(array $saisie, string $jour): array
    {
        $transactionDemarree = false;
        try {
            $this->db->exec('BEGIN IMMEDIATE');
            $transactionDemarree = true;

            $devis = $this->devis($saisie, $jour, true);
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

    public function estDisponible(
        int $idBungalow,
        string $arrivee,
        string $depart,
        ?int $ignorerId = null
    ): bool {
        return ValidationDemande::estDisponible($this->db, $idBungalow, $arrivee, $depart, $ignorerId);
    }
}
