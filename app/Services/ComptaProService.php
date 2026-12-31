<?php

namespace App\Services;

use App\Models\Annee;
use App\Models\Boutique;
use App\Models\CommandeAchat;
use App\Models\ComptaAuditLog;
use App\Models\DotationAmortissement;
use App\Models\EcritureComptable;
use App\Models\ExerciceComptable;
use App\Models\Immobilisation;
use App\Models\LigneEcriture;
use App\Models\SalaireComptable;
use App\Models\Vente;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

class ComptaProService
{
    public function __construct(protected ComptaService $comptaService)
    {
    }

    public function logAudit(int $boutiqueId, ?int $userId, string $action, ?string $cibleType = null, ?int $cibleId = null, array $details = []): void
    {
        try {
            ComptaAuditLog::create([
                'boutique_id' => $boutiqueId,
                'user_id' => $userId,
                'action' => $action,
                'cible_type' => $cibleType,
                'cible_id' => $cibleId,
                'details' => $details,
                'created_at' => now(),
            ]);
        } catch (\Throwable $e) {
            // Ne jamais bloquer l'opération métier si le log échoue
        }
    }

    public function getAnalytiqueGroupe(array $boutiqueIds, ?string $dateDebut = null, ?string $dateFin = null): array
    {
        $etabs = Boutique::whereIn('id', $boutiqueIds)
            ->orderByRaw("CASE type_etablissement WHEN 'entrepot' THEN 0 WHEN 'hybride' THEN 1 ELSE 2 END")
            ->orderBy('nom')
            ->get();

        $rows = [];
        $totalCa = 0.0;
        $totalResultat = 0.0;

        foreach ($etabs as $etab) {
            $bal = $this->comptaService->getBalanceGenerale((int) $etab->id, $dateDebut, $dateFin, false);
            $sig = $this->comptaService->computeSigFromBalance($bal);

            $tresorerie = 0.0;
            $creances411 = 0.0;
            $dettes401 = 0.0;
            foreach ($bal['comptes'] as $c) {
                $num = (string) $c['numero'];
                $net = (float) $c['solde_debiteur'] - (float) $c['solde_crediteur'];
                if (str_starts_with($num, '5')) {
                    $tresorerie += $net;
                } elseif (str_starts_with($num, '411')) {
                    $creances411 += max(0, $net);
                } elseif (str_starts_with($num, '401')) {
                    $dettes401 += max(0, -$net);
                }
            }

            $ca = (float) ($sig['chiffre_affaires'] ?? 0);
            $netRes = (float) ($sig['resultat_net'] ?? 0);
            $totalCa += $ca;
            $totalResultat += $netRes;

            $rows[] = [
                'boutique_id' => (int) $etab->id,
                'nom' => $etab->nom,
                'type_etablissement' => $etab->type_etablissement ?? 'boutique',
                'chiffre_affaires' => round($ca, 2),
                'camv' => round((float) ($sig['cout_achat_marchandises_vendues'] ?? 0), 2),
                'marge_commerciale' => round((float) ($sig['marge_commerciale'] ?? 0), 2),
                'ebe' => round((float) ($sig['ebe'] ?? 0), 2),
                'resultat_net' => round($netRes, 2),
                'tresorerie' => round($tresorerie, 2),
                'creances_clients' => round($creances411, 2),
                'dettes_fournisseurs' => round($dettes401, 2),
                'part_ca_pct' => 0,
            ];
        }

        foreach ($rows as &$r) {
            $r['part_ca_pct'] = $totalCa > 0 ? round(($r['chiffre_affaires'] / $totalCa) * 100, 1) : 0;
        }
        unset($r);

        $balanceConsolidee = $this->comptaService->getBalanceGenerale($boutiqueIds, $dateDebut, $dateFin, true);
        $sigConsolide = $this->comptaService->computeSigFromBalance($balanceConsolidee);

        return [
            'periode' => ['debut' => $dateDebut, 'fin' => $dateFin],
            'etablissements' => $rows,
            'totaux' => [
                'chiffre_affaires' => round($totalCa, 2),
                'resultat_net_cumule' => round($totalResultat, 2),
            ],
            'consolide_groupe' => [
                'sig' => $sigConsolide,
                'totaux_balance' => $balanceConsolidee['totaux'],
            ],
        ];
    }

    public function extournerEcriture(int $boutiqueId, int $ecritureId, ?string $dateExtourne = null, ?string $motif = null, ?int $userId = null): EcritureComptable
    {
        $orig = EcritureComptable::with(['journal', 'lignes.compte'])
            ->where('boutique_id', $boutiqueId)
            ->findOrFail($ecritureId);

        if ($orig->est_extournee) {
            throw new \Exception("Cette écriture ({$orig->numero_piece}) a déjà été extournée.");
        }

        $dateStr = $dateExtourne ? Carbon::parse($dateExtourne)->format('Y-m-d') : now()->format('Y-m-d');
        $lignesExtourne = [];
        foreach ($orig->lignes as $l) {
            $lignesExtourne[] = [
                'compte_id' => $l->compte_id,
                'debit' => round((float) $l->credit, 2),
                'credit' => round((float) $l->debit, 2),
                'libelle' => 'Extourne : ' . ($l->libelle ?: $orig->libelle),
            ];
        }

        $libelle = "Extourne {$orig->numero_piece}" . ($motif ? " — {$motif}" : '');
        $extourne = $this->comptaService->createEcriture(
            $boutiqueId,
            $orig->journal?->code ?? 'OD',
            $dateStr,
            $libelle,
            $lignesExtourne,
            'Extourne',
            $orig->id,
            $userId
        );

        $extourne->extourne_de_id = $orig->id;
        $extourne->save();

        $orig->est_extournee = true;
        $orig->save();

        $this->logAudit($boutiqueId, $userId, 'EXTOURNE_ECRITURE', 'EcritureComptable', $orig->id, [
            'piece_origine' => $orig->numero_piece,
            'piece_extourne' => $extourne->numero_piece,
            'motif' => $motif,
        ]);

        return $extourne;
    }

    public function ensureExerciceActif(int $boutiqueId, ?int $annee = null): ExerciceComptable
    {
        $yr = $annee ?: Annee::resolveActiveYear($boutiqueId);
        return ExerciceComptable::firstOrCreate(
            ['boutique_id' => $boutiqueId, 'code' => (string) $yr],
            [
                'libelle' => "Exercice Comptable {$yr}",
                'date_debut' => "{$yr}-01-01",
                'date_fin' => "{$yr}-12-31",
                'statut' => 'ouvert',
            ]
        );
    }

    public function verrouillerPeriode(int $boutiqueId, int $exerciceId, ?string $dateVerrouillage, ?int $userId = null): ExerciceComptable
    {
        $ex = ExerciceComptable::where('boutique_id', $boutiqueId)->findOrFail($exerciceId);
        if ($ex->statut === 'cloture') {
            throw new \Exception("L'exercice {$ex->code} est déjà clôturé.");
        }

        if ($dateVerrouillage === null || trim($dateVerrouillage) === '') {
            $ex->date_verrouillage = null;
            $ex->save();

            $this->logAudit($boutiqueId, $userId, 'DEVERROUILLAGE_PERIODE', 'ExerciceComptable', $ex->id, [
                'exercice' => $ex->code,
            ]);

            return $ex;
        }

        $parsedDate = Carbon::parse($dateVerrouillage)->format('Y-m-d');
        $ex->date_verrouillage = $parsedDate;
        $ex->save();

        $this->logAudit($boutiqueId, $userId, 'VERROUILLAGE_PERIODE', 'ExerciceComptable', $ex->id, [
            'exercice' => $ex->code,
            'date_verrouillage' => $parsedDate,
        ]);

        return $ex;
    }

    public function cloturerExercice(int $boutiqueId, int $exerciceId, ?int $userId = null): array
    {
        $ex = ExerciceComptable::where('boutique_id', $boutiqueId)->findOrFail($exerciceId);
        if ($ex->statut === 'cloture') {
            throw new \Exception("L'exercice {$ex->code} est déjà clôturé.");
        }

        $this->comptaService->ensureCompteSystem('131', 'Résultat net : Bénéfice', 1, 'passif', 'credit');
        $this->comptaService->ensureCompteSystem('139', 'Résultat net : Perte', 1, 'passif', 'debit');
        $this->comptaService->ensureJournalSystem('OD', 'Opérations Diverses');
        $this->comptaService->ensureJournalSystem('AN', 'Journal des À-Nouveaux');

        $dateDebut = $ex->date_debut->format('Y-m-d');
        $dateFin = $ex->date_fin->format('Y-m-d');

        return DB::transaction(function () use ($boutiqueId, $ex, $dateDebut, $dateFin, $userId) {
            $balance = $this->comptaService->getBalanceGenerale($boutiqueId, $dateDebut, $dateFin, false);

            // 1. Solde des classes 6 & 7 vers 131 / 139
            $lignesCloture = [];
            $lignesAn = [];
            $resultat = 0.0;

            foreach ($balance['comptes'] as $c) {
                $classe = (int) $c['classe'];
                $soldeDeb = round((float) $c['solde_debiteur'], 2);
                $soldeCred = round((float) $c['solde_crediteur'], 2);

                if (in_array($classe, [6, 7], true)) {
                    if ($soldeDeb > 0) {
                        $lignesCloture[] = [
                            'numero' => $c['numero'],
                            'debit' => 0,
                            'credit' => $soldeDeb,
                            'libelle' => "Solde de clôture {$ex->code} - {$c['libelle']}",
                        ];
                        $resultat -= $soldeDeb;
                    } elseif ($soldeCred > 0) {
                        $lignesCloture[] = [
                            'numero' => $c['numero'],
                            'debit' => $soldeCred,
                            'credit' => 0,
                            'libelle' => "Solde de clôture {$ex->code} - {$c['libelle']}",
                        ];
                        $resultat += $soldeCred;
                    }
                } elseif (in_array($classe, [1, 2, 3, 4, 5], true)) {
                    if ($soldeDeb > 0) {
                        $lignesAn[] = [
                            'numero' => $c['numero'],
                            'debit' => $soldeDeb,
                            'credit' => 0,
                            'libelle' => "À-Nouveau {$ex->code} - {$c['libelle']}",
                        ];
                    } elseif ($soldeCred > 0) {
                        $lignesAn[] = [
                            'numero' => $c['numero'],
                            'debit' => 0,
                            'credit' => $soldeCred,
                            'libelle' => "À-Nouveau {$ex->code} - {$c['libelle']}",
                        ];
                    }
                }
            }

            $resultat = round($resultat, 2);
            $ecritureCloture = null;
            if (!empty($lignesCloture) && abs($resultat) > 0.01) {
                if ($resultat >= 0) {
                    $lignesCloture[] = [
                        'numero' => '131',
                        'debit' => 0,
                        'credit' => abs($resultat),
                        'libelle' => "Résultat Net Bénéfice {$ex->code}",
                    ];
                    $lignesAn[] = [
                        'numero' => '131',
                        'debit' => 0,
                        'credit' => abs($resultat),
                        'libelle' => "Report Résultat {$ex->code}",
                    ];
                } else {
                    $lignesCloture[] = [
                        'numero' => '139',
                        'debit' => abs($resultat),
                        'credit' => 0,
                        'libelle' => "Résultat Net Perte {$ex->code}",
                    ];
                    $lignesAn[] = [
                        'numero' => '139',
                        'debit' => abs($resultat),
                        'credit' => 0,
                        'libelle' => "Report Perte {$ex->code}",
                    ];
                }

                $ecritureCloture = $this->comptaService->createEcriture(
                    $boutiqueId,
                    'OD',
                    $dateFin,
                    "Clôture de l'exercice {$ex->code} (Affectation 131/139)",
                    $lignesCloture,
                    'ClotureExercice',
                    $ex->id,
                    $userId,
                    true
                );
            }

            $ex->statut = 'cloture';
            $ex->date_verrouillage = $dateFin;
            $ex->cloture_par_user_id = $userId;
            $ex->cloture_at = now();
            $ex->resultat_cloture = $resultat;
            $ex->save();

            // 2. Créer l'exercice N+1, l'activer sur tout le groupe et passer le journal d'À-Nouveaux (AN)
            $nextYear = ((int) substr($ex->code, 0, 4)) + 1;
            $nextEx = $this->ensureExerciceActif($boutiqueId, $nextYear);
            Annee::activateForGroup($boutiqueId, $nextYear);
            $ecritureAn = null;

            if (!empty($lignesAn)) {
                $sumDebAn = round(array_sum(array_column($lignesAn, 'debit')), 2);
                $sumCredAn = round(array_sum(array_column($lignesAn, 'credit')), 2);
                if (abs($sumDebAn - $sumCredAn) <= 0.05 && abs($sumDebAn - $sumCredAn) > 0) {
                    $diff = round($sumDebAn - $sumCredAn, 2);
                    if ($diff > 0) {
                        $lignesAn[0]['credit'] += $diff;
                    } else {
                        $lignesAn[0]['debit'] += abs($diff);
                    }
                }
                if ($sumDebAn > 0 && abs($sumDebAn - $sumCredAn) <= 0.05) {
                    $ecritureAn = $this->comptaService->createEcriture(
                        $boutiqueId,
                        'AN',
                        "{$nextYear}-01-01",
                        "Reprise des soldes à nouveau de {$ex->code}",
                        $lignesAn,
                        'AN',
                        $nextEx->id,
                        $userId,
                        true
                    );
                }
            }

            $this->logAudit($boutiqueId, $userId, 'CLOTURE_EXERCICE', 'ExerciceComptable', $ex->id, [
                'exercice' => $ex->code,
                'resultat' => $resultat,
                'next_exercice' => $nextEx->code,
            ]);

            return [
                'exercice' => $ex,
                'next_exercice' => $nextEx,
                'ecriture_cloture' => $ecritureCloture,
                'ecriture_an' => $ecritureAn,
                'resultat' => $resultat,
            ];
        });
    }

    public function enregistrerVirementInterne(int $boutiqueId, array $data, ?int $userId = null): EcritureComptable
    {
        $this->comptaService->ensureCompteSystem('585', 'Virements de fonds internes', 5, 'actif', 'debit');
        $this->comptaService->ensureCompteSystem('631', 'Frais bancaires et commissions Mobile Money', 6, 'charge', 'debit');
        $this->comptaService->ensureJournalSystem('TR', 'Journal de Trésorerie / Virements Internes');

        $sourceCompte = $data['compte_source'];
        $destCompte = $data['compte_destination'];
        $montant = round((float) $data['montant'], 2);
        $frais = round((float) ($data['frais'] ?? 0), 2);
        $date = $data['date_ecriture'] ?? now()->format('Y-m-d');
        $libelle = $data['libelle'] ?? "Virement interne {$sourceCompte} -> {$destCompte}";
        $destBoutiqueId = !empty($data['boutique_dest_id']) ? (int) $data['boutique_dest_id'] : $boutiqueId;

        if ($montant <= 0) {
            throw new \Exception("Le montant du virement doit être strictement positif.");
        }

        if ($destBoutiqueId === $boutiqueId) {
            $lignes = [
                [
                    'numero' => $destCompte,
                    'debit' => $montant,
                    'credit' => 0,
                    'libelle' => $libelle . ' (Entrée)',
                ],
                [
                    'numero' => $sourceCompte,
                    'debit' => 0,
                    'credit' => round($montant + $frais, 2),
                    'libelle' => $libelle . ' (Sortie)',
                ],
            ];
            if ($frais > 0) {
                $lignes[] = [
                    'numero' => '631',
                    'debit' => $frais,
                    'credit' => 0,
                    'libelle' => "Frais sur virement — {$libelle}",
                ];
            }

            $ecr = $this->comptaService->createEcriture($boutiqueId, 'TR', $date, $libelle, $lignes, 'VirementInterne', null, $userId);
        } else {
            // Virement inter-établissements via compte de liaison 185
            $this->comptaService->ensureCompteSystem('185', 'Comptes de liaison des établissements', 1, 'actif', 'debit');

            $lignesSource = [
                [
                    'numero' => '185',
                    'debit' => $montant,
                    'credit' => 0,
                    'libelle' => "Transfert trésorerie vers établissement #{$destBoutiqueId}",
                ],
                [
                    'numero' => $sourceCompte,
                    'debit' => 0,
                    'credit' => round($montant + $frais, 2),
                    'libelle' => $libelle,
                ],
            ];
            if ($frais > 0) {
                $lignesSource[] = [
                    'numero' => '631',
                    'debit' => $frais,
                    'credit' => 0,
                    'libelle' => "Frais de transfert inter-établissements",
                ];
            }

            $ecr = $this->comptaService->createEcriture($boutiqueId, 'TR', $date, $libelle, $lignesSource, 'VirementInterEtab', $destBoutiqueId, $userId);

            $lignesDest = [
                [
                    'numero' => $destCompte,
                    'debit' => $montant,
                    'credit' => 0,
                    'libelle' => "Réception trésorerie depuis établissement #{$boutiqueId}",
                ],
                [
                    'numero' => '185',
                    'debit' => 0,
                    'credit' => $montant,
                    'libelle' => "Liaison établissement #{$boutiqueId}",
                ],
            ];
            $this->comptaService->createEcriture($destBoutiqueId, 'TR', $date, $libelle . ' (Réception)', $lignesDest, 'VirementInterEtab', $boutiqueId, $userId);
        }

        $this->logAudit($boutiqueId, $userId, 'VIREMENT_INTERNE', 'EcritureComptable', $ecr->id, $data);

        return $ecr;
    }

    public function getRapprochementTresorerie(int $boutiqueId, string $comptePrefix = '5', ?string $dateDebut = null, ?string $dateFin = null, string $statut = 'tous'): array
    {
        $query = LigneEcriture::with(['ecriture.journal', 'compte'])
            ->join('ecritures_comptables', 'ecritures_comptables.id', '=', 'lignes_ecritures.ecriture_id')
            ->join('comptes_comptables', 'comptes_comptables.id', '=', 'lignes_ecritures.compte_id')
            ->where('ecritures_comptables.boutique_id', $boutiqueId)
            ->where('ecritures_comptables.statut', 'validee')
            ->where('comptes_comptables.numero', 'like', $comptePrefix . '%');

        if ($dateDebut) {
            $query->where('ecritures_comptables.date_ecriture', '>=', $dateDebut);
        }
        if ($dateFin) {
            $query->where('ecritures_comptables.date_ecriture', '<=', $dateFin);
        }
        if ($statut === 'rapprochees') {
            $query->where('lignes_ecritures.rapprochee', true);
        } elseif ($statut === 'non_rapprochees') {
            $query->where('lignes_ecritures.rapprochee', false);
        }

        $lignes = $query->orderByDesc('ecritures_comptables.date_ecriture')
            ->orderByDesc('ecritures_comptables.id')
            ->select('lignes_ecritures.*')
            ->limit(250)
            ->get();

        $soldeComptable = 0.0;
        $soldeRapproche = 0.0;
        foreach ($lignes as $l) {
            $net = (float) $l->debit - (float) $l->credit;
            $soldeComptable += $net;
            if ($l->rapprochee) {
                $soldeRapproche += $net;
            }
        }

        return [
            'lignes' => $lignes,
            'totaux' => [
                'solde_comptable' => round($soldeComptable, 2),
                'solde_rapproche' => round($soldeRapproche, 2),
                'ecart_non_rapproche' => round($soldeComptable - $soldeRapproche, 2),
                'nb_rapprochees' => $lignes->where('rapprochee', true)->count(),
                'nb_non_rapprochees' => $lignes->where('rapprochee', false)->count(),
            ],
        ];
    }

    public function marquerRapprochement(int $boutiqueId, array $ligneIds, bool $rapprochee, ?string $referenceReleve = null, ?int $userId = null): int
    {
        $lignes = LigneEcriture::whereHas('ecriture', fn ($q) => $q->where('boutique_id', $boutiqueId))
            ->whereIn('id', $ligneIds)
            ->get();

        $count = 0;
        foreach ($lignes as $l) {
            $l->rapprochee = $rapprochee;
            $l->rapprochee_at = $rapprochee ? now() : null;
            $l->reference_releve = $rapprochee ? $referenceReleve : null;
            $l->save();
            $count++;
        }

        $this->logAudit($boutiqueId, $userId, $rapprochee ? 'RAPPROCHEMENT' : 'DERAPPROCHEMENT', 'LigneEcriture', null, [
            'ligne_ids' => $ligneIds,
            'reference_releve' => $referenceReleve,
        ]);

        return $count;
    }

    public function getLignesLettrage(int $boutiqueId, string $comptePrefix = '411', string $filtre = 'non_lettrees'): array
    {
        $query = LigneEcriture::with(['ecriture.journal', 'compte'])
            ->join('ecritures_comptables', 'ecritures_comptables.id', '=', 'lignes_ecritures.ecriture_id')
            ->join('comptes_comptables', 'comptes_comptables.id', '=', 'lignes_ecritures.compte_id')
            ->where('ecritures_comptables.boutique_id', $boutiqueId)
            ->where('ecritures_comptables.statut', 'validee')
            ->where('comptes_comptables.numero', 'like', $comptePrefix . '%');

        if ($filtre === 'non_lettrees') {
            $query->whereNull('lignes_ecritures.lettrage_code');
        } elseif ($filtre === 'lettrees') {
            $query->whereNotNull('lignes_ecritures.lettrage_code');
        }

        return $query->orderByDesc('ecritures_comptables.date_ecriture')
            ->orderByDesc('ecritures_comptables.id')
            ->select('lignes_ecritures.*')
            ->limit(250)
            ->get()
            ->all();
    }

    public function lettrerLignes(int $boutiqueId, array $ligneIds, ?int $userId = null): string
    {
        if (count($ligneIds) < 2) {
            throw new \Exception("Sélectionnez au moins 2 lignes à lettrer (facture et règlement).");
        }

        $lignes = LigneEcriture::with('ecriture')
            ->whereHas('ecriture', fn ($q) => $q->where('boutique_id', $boutiqueId))
            ->whereIn('id', $ligneIds)
            ->get();

        if ($lignes->count() !== count(array_unique($ligneIds))) {
            throw new \Exception("Certaines lignes n'appartiennent pas à cet établissement.");
        }

        $sumDebit = round((float) $lignes->sum('debit'), 2);
        $sumCredit = round((float) $lignes->sum('credit'), 2);

        if (abs($sumDebit - $sumCredit) > 0.01) {
            throw new \Exception("Impossible de lettrer : Total Débit ({$sumDebit}) != Total Crédit ({$sumCredit}).");
        }

        $code = 'L-' . strtoupper(substr(md5(uniqid((string) $boutiqueId, true)), 0, 6));
        foreach ($lignes as $l) {
            $l->lettrage_code = $code;
            $l->lettree_at = now();
            $l->save();
        }

        $this->logAudit($boutiqueId, $userId, 'LETTRAGE', 'LigneEcriture', null, [
            'code' => $code,
            'ligne_ids' => $ligneIds,
            'montant' => $sumDebit,
        ]);

        return $code;
    }

    public function delettrer(int $boutiqueId, string $code, ?int $userId = null): int
    {
        $lignes = LigneEcriture::whereHas('ecriture', fn ($q) => $q->where('boutique_id', $boutiqueId))
            ->where('lettrage_code', $code)
            ->get();

        foreach ($lignes as $l) {
            $l->lettrage_code = null;
            $l->lettree_at = null;
            $l->save();
        }

        $this->logAudit($boutiqueId, $userId, 'DELETTRAGE', 'LigneEcriture', null, ['code' => $code]);

        return $lignes->count();
    }

    public function getBalanceAgeeTiers(int|array $boutiqueScope, ?string $dateReference = null): array
    {
        $ids = is_array($boutiqueScope) ? array_map('intval', $boutiqueScope) : [(int) $boutiqueScope];
        $ref = $dateReference ? Carbon::parse($dateReference) : Carbon::today();

        // Clients 411 (ventes à crédit non soldées)
        $ventesCredit = Vente::with('client:id,nom,telephone')
            ->whereIn('boutique_id', $ids)
            ->where('type_paiement', 'credit')
            ->where('montant_restant', '>', 0)
            ->get();

        $clientsBuckets = ['0_30' => 0.0, '31_60' => 0.0, '61_90' => 0.0, 'plus_90' => 0.0, 'total' => 0.0];
        $clientsList = [];
        foreach ($ventesCredit as $v) {
            $restant = round((float) $v->montant_restant, 2);
            $d = $v->date_vente ? Carbon::parse($v->date_vente) : Carbon::parse($v->created_at);
            $age = max(0, $d->diffInDays($ref));
            $tranche = $age <= 30 ? '0_30' : ($age <= 60 ? '31_60' : ($age <= 90 ? '61_90' : 'plus_90'));
            $clientsBuckets[$tranche] += $restant;
            $clientsBuckets['total'] += $restant;

            $clientsList[] = [
                'id' => $v->id,
                'tiers_nom' => $v->client?->nom ?? 'Client #' . $v->id,
                'date' => $d->format('Y-m-d'),
                'age_jours' => $age,
                'tranche' => $tranche,
                'montant_total' => (float) $v->montant_total,
                'montant_restant' => $restant,
            ];
        }

        // Fournisseurs 401 (commandes achats non soldées)
        $achatsDette = CommandeAchat::with('fournisseur:id,nom,entreprise')
            ->whereIn('boutique_id', $ids)
            ->where('statut', '!=', 'annule')
            ->where('montant_restant', '>', 0)
            ->get();

        $fournBuckets = ['0_30' => 0.0, '31_60' => 0.0, '61_90' => 0.0, 'plus_90' => 0.0, 'total' => 0.0];
        $fournList = [];
        foreach ($achatsDette as $a) {
            $restant = round((float) $a->montant_restant, 2);
            $d = $a->date_commande ? Carbon::parse($a->date_commande) : Carbon::parse($a->created_at);
            $age = max(0, $d->diffInDays($ref));
            $tranche = $age <= 30 ? '0_30' : ($age <= 60 ? '31_60' : ($age <= 90 ? '61_90' : 'plus_90'));
            $fournBuckets[$tranche] += $restant;
            $fournBuckets['total'] += $restant;

            $fournList[] = [
                'id' => $a->id,
                'reference' => $a->reference,
                'tiers_nom' => $a->fournisseur?->entreprise ?: ($a->fournisseur?->nom ?? 'Fournisseur divers'),
                'date' => $d->format('Y-m-d'),
                'date_echeance' => $a->date_echeance ? Carbon::parse($a->date_echeance)->format('Y-m-d') : null,
                'age_jours' => $age,
                'tranche' => $tranche,
                'montant_total' => (float) $a->montant_total,
                'montant_restant' => $restant,
            ];
        }

        return [
            'date_reference' => $ref->format('Y-m-d'),
            'clients_411' => [
                'buckets' => array_map(fn ($v) => round($v, 2), $clientsBuckets),
                'details' => $clientsList,
            ],
            'fournisseurs_401' => [
                'buckets' => array_map(fn ($v) => round($v, 2), $fournBuckets),
                'details' => $fournList,
            ],
        ];
    }

    public function getDeclarationTva(int|array $boutiqueScope, ?string $dateDebut = null, ?string $dateFin = null): array
    {
        $bal = $this->comptaService->getBalanceGenerale($boutiqueScope, $dateDebut, $dateFin, false);
        $collectee = 0.0;
        $recuperable = 0.0;

        foreach ($bal['comptes'] as $c) {
            $num = (string) $c['numero'];
            if (str_starts_with($num, '443')) {
                $collectee += ((float) $c['total_credit'] - (float) $c['total_debit']);
            } elseif (str_starts_with($num, '445')) {
                $recuperable += ((float) $c['total_debit'] - (float) $c['total_credit']);
            }
        }

        $soldeNet = round($collectee - $recuperable, 2);

        return [
            'periode' => ['debut' => $dateDebut, 'fin' => $dateFin],
            'tva_collectee_443' => round($collectee, 2),
            'tva_recuperable_445' => round($recuperable, 2),
            'tva_a_payer_4441' => $soldeNet > 0 ? $soldeNet : 0.0,
            'credit_tva_4449' => $soldeNet < 0 ? abs($soldeNet) : 0.0,
        ];
    }

    public function centraliserTva(int $boutiqueId, string $dateDebut, string $dateFin, string $dateEcriture, ?int $userId = null): EcritureComptable
    {
        $decl = $this->getDeclarationTva($boutiqueId, $dateDebut, $dateFin);
        $collectee = $decl['tva_collectee_443'];
        $recup = $decl['tva_recuperable_445'];
        $aPayer = $decl['tva_a_payer_4441'];
        $creditTva = $decl['credit_tva_4449'];

        if ($collectee <= 0 && $recup <= 0) {
            throw new \Exception("Aucun solde de TVA collectée ou récupérable à centraliser sur cette période.");
        }

        $this->comptaService->ensureCompteSystem('4431', 'État, TVA facturée', 4, 'passif', 'credit');
        $this->comptaService->ensureCompteSystem('4452', 'État, TVA récupérable sur achats', 4, 'actif', 'debit');
        $this->comptaService->ensureCompteSystem('4441', 'État, TVA due', 4, 'passif', 'credit');
        $this->comptaService->ensureCompteSystem('4449', 'État, Crédit de TVA à reporter', 4, 'actif', 'debit');

        $lignes = [];
        if ($collectee > 0) {
            $lignes[] = ['numero' => '4431', 'debit' => $collectee, 'credit' => 0, 'libelle' => 'Solde TVA collectée'];
        }
        if ($recup > 0) {
            $lignes[] = ['numero' => '4452', 'debit' => 0, 'credit' => $recup, 'libelle' => 'Solde TVA récupérable'];
        }
        if ($aPayer > 0) {
            $lignes[] = ['numero' => '4441', 'debit' => 0, 'credit' => $aPayer, 'libelle' => 'TVA nette à décaisser'];
        } elseif ($creditTva > 0) {
            $lignes[] = ['numero' => '4449', 'debit' => $creditTva, 'credit' => 0, 'libelle' => 'Crédit de TVA à reporter'];
        }

        $ecr = $this->comptaService->createEcriture(
            $boutiqueId,
            'OD',
            $dateEcriture,
            "Centralisation TVA période {$dateDebut} au {$dateFin}",
            $lignes,
            'CentralisationTVA',
            null,
            $userId
        );

        $this->logAudit($boutiqueId, $userId, 'CENTRALISATION_TVA', 'EcritureComptable', $ecr->id, $decl);
        return $ecr;
    }

    public function creerImmobilisation(int $boutiqueId, array $data, ?int $userId = null): Immobilisation
    {
        $duree = max(1, (int) ($data['duree_annees'] ?? 5));
        $taux = round(100 / $duree, 2);
        $valeur = round((float) $data['valeur_acquisition'], 2);
        $compteActif = $data['compte_actif'] ?? '244';
        $compteAmort = $data['compte_amortissement'] ?? ('28' . substr($compteActif, 1));
        $code = $data['code'] ?? ('IMM-' . date('Ym') . '-' . rand(100, 999));

        return DB::transaction(function () use ($boutiqueId, $data, $duree, $taux, $valeur, $compteActif, $compteAmort, $code, $userId) {
            $immo = Immobilisation::create([
                'boutique_id' => $boutiqueId,
                'code' => $code,
                'designation' => $data['designation'],
                'categorie' => $data['categorie'] ?? 'materiel',
                'compte_actif' => $compteActif,
                'compte_amortissement' => $compteAmort,
                'compte_dotation' => $data['compte_dotation'] ?? '681',
                'date_acquisition' => $data['date_acquisition'],
                'date_mise_en_service' => $data['date_mise_en_service'] ?? $data['date_acquisition'],
                'valeur_acquisition' => $valeur,
                'valeur_residuelle' => round((float) ($data['valeur_residuelle'] ?? 0), 2),
                'duree_annees' => $duree,
                'taux_amortissement' => $taux,
                'amortissement_cumule' => 0,
                'statut' => 'en_service',
                'note' => $data['note'] ?? null,
                'user_id' => $userId,
            ]);

            if (!empty($data['comptabiliser_acquisition'])) {
                $this->comptaService->ensureCompteSystem($compteActif, 'Immobilisation corporelle - ' . $immo->designation, 2, 'actif', 'debit');
                $this->comptaService->ensureCompteSystem('481', "Fournisseurs d'investissements", 4, 'passif', 'credit');
                $moyen = $data['moyen_paiement'] ?? 'fournisseur_immo';
                $compteContrepartie = $moyen === 'fournisseur_immo'
                    ? '481'
                    : $this->comptaService->resolveCompteTresorerie($moyen)['numero'];
                $journalCode = $moyen === 'fournisseur_immo' ? 'AC' : $this->comptaService->resolveCompteTresorerie($moyen)['journal'];

                $this->comptaService->createEcriture(
                    $boutiqueId,
                    $journalCode,
                    $immo->date_acquisition->format('Y-m-d'),
                    "Acquisition immobilisation {$immo->code} : {$immo->designation}",
                    [
                        ['numero' => $compteActif, 'debit' => $valeur, 'credit' => 0, 'libelle' => $immo->designation],
                        ['numero' => $compteContrepartie, 'debit' => 0, 'credit' => $valeur, 'libelle' => "Règlement/Dette acquisition {$immo->code}"],
                    ],
                    'Immobilisation',
                    $immo->id,
                    $userId
                );
            }

            $this->logAudit($boutiqueId, $userId, 'CREATION_IMMOBILISATION', 'Immobilisation', $immo->id, ['code' => $immo->code, 'valeur' => $valeur]);

            return $immo;
        });
    }

    public function passerDotationAmortissement(int $boutiqueId, int $immoId, ?string $exerciceCode = null, ?string $dateDotation = null, ?int $userId = null): DotationAmortissement
    {
        $immo = Immobilisation::where('boutique_id', $boutiqueId)->findOrFail($immoId);
        if ($immo->statut !== 'en_service') {
            throw new \Exception("L'immobilisation {$immo->code} n'est plus en service (statut : {$immo->statut}).");
        }

        $exCode = $exerciceCode ?: date('Y');
        $already = DotationAmortissement::where('immobilisation_id', $immo->id)
            ->where('exercice_code', $exCode)
            ->exists();
        if ($already) {
            throw new \Exception("La dotation de l'exercice {$exCode} a déjà été comptabilisée pour {$immo->code}.");
        }

        $baseAmortissable = max(0, (float) $immo->valeur_acquisition - (float) $immo->valeur_residuelle);
        $resteAAmortir = max(0, round($baseAmortissable - (float) $immo->amortissement_cumule, 2));
        if ($resteAAmortir <= 0.01) {
            $immo->statut = 'amorti';
            $immo->save();
            throw new \Exception("L'immobilisation {$immo->code} est déjà totalement amortie.");
        }

        $annuite = round($baseAmortissable / max(1, (int) $immo->duree_annees), 2);
        $montant = min($annuite, $resteAAmortir);
        $dateStr = $dateDotation ? Carbon::parse($dateDotation)->format('Y-m-d') : "{$exCode}-12-31";
        if (Carbon::parse($dateStr)->gt(Carbon::today())) {
            $dateStr = Carbon::today()->format('Y-m-d');
        }

        $this->comptaService->ensureCompteSystem($immo->compte_dotation ?: '681', "Dotations aux amortissements d'exploitation", 6, 'charge', 'debit');
        $this->comptaService->ensureCompteSystem($immo->compte_amortissement ?: '2844', 'Amortissements des immobilisations', 2, 'actif', 'credit');

        return DB::transaction(function () use ($boutiqueId, $immo, $exCode, $dateStr, $montant, $baseAmortissable, $userId) {
            $ecr = $this->comptaService->createEcriture(
                $boutiqueId,
                'OD',
                $dateStr,
                "Dotation amortissement {$exCode} — {$immo->code} ({$immo->designation})",
                [
                    ['numero' => $immo->compte_dotation ?: '681', 'debit' => $montant, 'credit' => 0, 'libelle' => "Dotation {$immo->designation}"],
                    ['numero' => $immo->compte_amortissement ?: '2844', 'debit' => 0, 'credit' => $montant, 'libelle' => "Amort. {$immo->designation}"],
                ],
                'DotationAmortissement',
                $immo->id,
                $userId
            );

            $dot = DotationAmortissement::create([
                'immobilisation_id' => $immo->id,
                'boutique_id' => $boutiqueId,
                'exercice_code' => $exCode,
                'date_dotation' => $dateStr,
                'montant' => $montant,
                'ecriture_id' => $ecr->id,
                'user_id' => $userId,
            ]);

            $immo->amortissement_cumule = round((float) $immo->amortissement_cumule + $montant, 2);
            $immo->date_derniere_dotation = $dateStr;
            if ($immo->amortissement_cumule >= $baseAmortissable - 0.01) {
                $immo->statut = 'amorti';
            }
            $immo->save();

            $this->logAudit($boutiqueId, $userId, 'DOTATION_AMORTISSEMENT', 'Immobilisation', $immo->id, [
                'exercice' => $exCode,
                'montant' => $montant,
            ]);

            return $dot;
        });
    }

    public function enregistrerSalaire(int $boutiqueId, array $data, ?int $userId = null): SalaireComptable
    {
        $brut = round((float) $data['salaire_brut'], 2);
        $primes = round((float) ($data['primes'] ?? 0), 2);
        $avances = round((float) ($data['avances_deduites'] ?? 0), 2);
        $retenues = round((float) ($data['retenues_sociales'] ?? 0), 2);
        $patronales = round((float) ($data['charges_patronales'] ?? 0), 2);
        $netAPayer = max(0, round($brut + $primes - $avances - $retenues, 2));
        $statut = $data['statut'] ?? 'paye';
        $moyen = $data['moyen_paiement'] ?? 'especes';
        $date = $data['date_paiement'] ?? now()->format('Y-m-d');

        $this->comptaService->ensureCompteSystem('661', 'Rémunérations directes versées au personnel', 6, 'charge', 'debit');
        $this->comptaService->ensureCompteSystem('664', 'Charges sociales patronales', 6, 'charge', 'debit');
        $this->comptaService->ensureCompteSystem('421', 'Personnel, avances et acomptes', 4, 'actif', 'debit');
        $this->comptaService->ensureCompteSystem('422', 'Personnel, rémunérations dues', 4, 'passif', 'credit');
        $this->comptaService->ensureCompteSystem('431', 'Sécurité sociale / INPS / AMO', 4, 'passif', 'credit');
        $this->comptaService->ensureJournalSystem('PA', 'Journal de Paie');

        return DB::transaction(function () use ($boutiqueId, $data, $brut, $primes, $avances, $retenues, $patronales, $netAPayer, $statut, $moyen, $date, $userId) {
            $salaire = SalaireComptable::create([
                'boutique_id' => $boutiqueId,
                'employe_nom' => $data['employe_nom'],
                'poste' => $data['poste'] ?? null,
                'periode' => $data['periode'],
                'date_paiement' => $date,
                'salaire_brut' => $brut,
                'primes' => $primes,
                'avances_deduites' => $avances,
                'retenues_sociales' => $retenues,
                'charges_patronales' => $patronales,
                'net_a_payer' => $netAPayer,
                'moyen_paiement' => $moyen,
                'statut' => $statut,
                'user_id' => $userId,
                'note' => $data['note'] ?? null,
            ]);

            $totalBrut = round($brut + $primes, 2);
            $lignes = [
                ['numero' => '661', 'debit' => $totalBrut, 'credit' => 0, 'libelle' => "Salaire {$salaire->employe_nom} ({$salaire->periode})"],
            ];
            if ($patronales > 0) {
                $lignes[] = ['numero' => '664', 'debit' => $patronales, 'credit' => 0, 'libelle' => "Charges patronales {$salaire->employe_nom}"];
            }
            if ($avances > 0) {
                $lignes[] = ['numero' => '421', 'debit' => 0, 'credit' => $avances, 'libelle' => "Déduction avances {$salaire->employe_nom}"];
            }
            if ($retenues + $patronales > 0) {
                $lignes[] = ['numero' => '431', 'debit' => 0, 'credit' => round($retenues + $patronales, 2), 'libelle' => "Cotisations sociales {$salaire->periode}"];
            }
            if ($netAPayer > 0) {
                if ($statut === 'paye') {
                    $treso = $this->comptaService->resolveCompteTresorerie($moyen);
                    $lignes[] = ['numero' => $treso['numero'], 'debit' => 0, 'credit' => $netAPayer, 'libelle' => "Paiement salaire {$salaire->employe_nom}"];
                } else {
                    $lignes[] = ['numero' => '422', 'debit' => 0, 'credit' => $netAPayer, 'libelle' => "Salaire dû {$salaire->employe_nom}"];
                }
            }

            $ecr = $this->comptaService->createEcriture(
                $boutiqueId,
                'PA',
                $date,
                "Paie {$salaire->periode} — {$salaire->employe_nom}",
                $lignes,
                'SalaireComptable',
                $salaire->id,
                $userId
            );

            $salaire->ecriture_id = $ecr->id;
            $salaire->save();

            $this->logAudit($boutiqueId, $userId, 'PAIE_COMPTABILISEE', 'SalaireComptable', $salaire->id, [
                'employe' => $salaire->employe_nom,
                'periode' => $salaire->periode,
                'net' => $netAPayer,
            ]);

            return $salaire;
        });
    }

    public function payerSalaireProvisionne(int $boutiqueId, int $salaireId, string $moyen = 'especes', ?string $datePaiement = null, ?int $userId = null): SalaireComptable
    {
        $salaire = SalaireComptable::where('boutique_id', $boutiqueId)->findOrFail($salaireId);
        if ($salaire->statut === 'paye') {
            throw new \Exception("Ce bulletin de salaire a déjà été réglé.");
        }

        $date = $datePaiement ?: now()->format('Y-m-d');
        $treso = $this->comptaService->resolveCompteTresorerie($moyen);

        $this->comptaService->createEcriture(
            $boutiqueId,
            $treso['journal'],
            $date,
            "Règlement salaire dû {$salaire->periode} — {$salaire->employe_nom}",
            [
                ['numero' => '422', 'debit' => $salaire->net_a_payer, 'credit' => 0, 'libelle' => "Solde salaire {$salaire->employe_nom}"],
                ['numero' => $treso['numero'], 'debit' => 0, 'credit' => $salaire->net_a_payer, 'libelle' => "Paiement salaire ({$treso['label']})"],
            ],
            'PaiementSalaire',
            $salaire->id,
            $userId
        );

        $salaire->statut = 'paye';
        $salaire->moyen_paiement = $moyen;
        $salaire->date_paiement = $date;
        $salaire->save();

        return $salaire;
    }

    public function buildFecCsvContent(int|array $boutiqueScope, ?string $dateDebut = null, ?string $dateFin = null): string
    {
        $ecritures = $this->comptaService->getJournalEcritures($boutiqueScope, null, $dateDebut, $dateFin, null);

        $header = [
            'JournalCode', 'JournalLib', 'EcritureNum', 'EcritureDate',
            'CompteNum', 'CompteLib', 'CompAuxNum', 'CompAuxLib',
            'PieceRef', 'PieceDate', 'EcritureLib', 'Debit', 'Credit',
            'EcritureLet', 'DateLet', 'ValidDate', 'Etablissement',
        ];

        $lines = [implode(';', $header)];
        foreach ($ecritures as $e) {
            $jCode = $e->journal?->code ?? 'OD';
            $jLib = str_replace(';', ',', (string) ($e->journal?->libelle ?? ''));
            $dateEcr = $e->date_ecriture ? Carbon::parse($e->date_ecriture)->format('Ymd') : date('Ymd');
            $etabNom = str_replace(';', ',', (string) ($e->boutique?->nom ?? ''));

            foreach ($e->lignes as $l) {
                $row = [
                    $jCode,
                    $jLib,
                    $e->numero_piece,
                    $dateEcr,
                    $l->compte?->numero ?? '',
                    str_replace(';', ',', (string) ($l->compte?->libelle ?? '')),
                    '',
                    '',
                    $e->numero_piece,
                    $dateEcr,
                    str_replace(["\r", "\n", ';'], ' ', (string) ($l->libelle ?: $e->libelle)),
                    number_format((float) $l->debit, 2, '.', ''),
                    number_format((float) $l->credit, 2, '.', ''),
                    $l->lettrage_code ?? '',
                    $l->lettree_at ? Carbon::parse($l->lettree_at)->format('Ymd') : '',
                    $dateEcr,
                    $etabNom,
                ];
                $lines[] = implode(';', $row);
            }
        }

        return "\xEF\xBB\xBF" . implode("\r\n", $lines) . "\r\n";
    }

    public function buildEtatCsvContent(string $type, int|array $boutiqueScope, ?string $dateDebut = null, ?string $dateFin = null, bool $eliminerInterco = true): string
    {
        $lines = [];
        if ($type === 'balance') {
            $bal = $this->comptaService->getBalanceGenerale($boutiqueScope, $dateDebut, $dateFin, $eliminerInterco);
            $lines[] = 'Numero;Libelle;Classe;TotalDebit;TotalCredit;SoldeDebiteur;SoldeCrediteur';
            foreach ($bal['comptes'] as $c) {
                $lines[] = implode(';', [
                    $c['numero'],
                    str_replace(';', ',', $c['libelle']),
                    $c['classe'],
                    number_format((float) $c['total_debit'], 2, '.', ''),
                    number_format((float) $c['total_credit'], 2, '.', ''),
                    number_format((float) $c['solde_debiteur'], 2, '.', ''),
                    number_format((float) $c['solde_crediteur'], 2, '.', ''),
                ]);
            }
        } elseif ($type === 'compte_resultat') {
            $res = $this->comptaService->getCompteResultat($boutiqueScope, $dateDebut, $dateFin, $eliminerInterco);
            $lines[] = 'Section;Numero;Libelle;Montant';
            foreach ($res['charges'] as $ch) {
                $lines[] = 'CHARGE;' . $ch['numero'] . ';' . str_replace(';', ',', $ch['libelle']) . ';' . number_format((float) $ch['montant'], 2, '.', '');
            }
            foreach ($res['produits'] as $pr) {
                $lines[] = 'PRODUIT;' . $pr['numero'] . ';' . str_replace(';', ',', $pr['libelle']) . ';' . number_format((float) $pr['montant'], 2, '.', '');
            }
            $lines[] = 'RESULTAT_NET;;' . $res['statut_resultat'] . ';' . number_format((float) $res['resultat_net'], 2, '.', '');
        } elseif ($type === 'bilan') {
            $bil = $this->comptaService->getBilan($boutiqueScope, $dateDebut, $dateFin, $eliminerInterco);
            $lines[] = 'Masse;Rubrique;Numero;Libelle;MontantNet';
            foreach (['immobilise' => 'Actif Immobilise', 'circulant' => 'Actif Circulant', 'tresorerie' => 'Tresorerie Actif'] as $k => $lbl) {
                foreach ($bil['actif'][$k] as $r) {
                    $lines[] = "ACTIF;{$lbl};{$r['numero']};" . str_replace(';', ',', $r['libelle']) . ';' . number_format((float) $r['net'], 2, '.', '');
                }
            }
            foreach (['capitaux' => 'Capitaux Propres', 'circulant' => 'Passif Circulant', 'tresorerie' => 'Tresorerie Passif'] as $k => $lbl) {
                foreach ($bil['passif'][$k] as $r) {
                    $lines[] = "PASSIF;{$lbl};{$r['numero']};" . str_replace(';', ',', $r['libelle']) . ';' . number_format((float) $r['net'], 2, '.', '');
                }
            }
        } else {
            // grand_livre
            $gl = $this->comptaService->getGrandLivre($boutiqueScope, $dateDebut, $dateFin, null, $eliminerInterco);
            $lines[] = 'Compte;LibelleCompte;Date;Journal;Piece;Libelle;Debit;Credit;SoldeProgressif';
            foreach ($gl as $bloc) {
                foreach ($bloc['mouvements'] as $m) {
                    $lines[] = implode(';', [
                        $bloc['compte']['numero'],
                        str_replace(';', ',', $bloc['compte']['libelle']),
                        $m['date'],
                        $m['journal'],
                        $m['numero_piece'],
                        str_replace(';', ',', (string) $m['libelle']),
                        number_format((float) $m['debit'], 2, '.', ''),
                        number_format((float) $m['credit'], 2, '.', ''),
                        number_format((float) $m['solde_progressif'], 2, '.', ''),
                    ]);
                }
            }
        }

        return "\xEF\xBB\xBF" . implode("\r\n", $lines) . "\r\n";
    }

    /**
     * Exporte le FEC SYSCOHADA en streaming direct (cursor + php://output) pour les gros volumes (100k+ écritures).
     */
    public function streamFecCsv(int|array $boutiqueScope, ?string $dateDebut = null, ?string $dateFin = null, $output = null): void
    {
        $closeAfter = false;
        if ($output === null) {
            $output = fopen('php://output', 'w');
            $closeAfter = true;
        }
        fwrite($output, "\xEF\xBB\xBF");

        $header = [
            'JournalCode', 'JournalLib', 'EcritureNum', 'EcritureDate',
            'CompteNum', 'CompteLib', 'CompAuxNum', 'CompAuxLib',
            'PieceRef', 'PieceDate', 'EcritureLib', 'Debit', 'Credit',
            'EcritureLet', 'DateLet', 'ValidDate', 'Etablissement',
        ];
        fwrite($output, implode(';', $header) . "\r\n");

        $ids = is_array($boutiqueScope) ? array_values(array_unique(array_map('intval', $boutiqueScope))) : [(int) $boutiqueScope];

        $query = EcritureComptable::with(['journal:id,code,libelle', 'boutique:id,nom', 'lignes.compte:id,numero,libelle'])
            ->whereIn('boutique_id', $ids)
            ->orderBy('date_ecriture')
            ->orderBy('id');

        if ($dateDebut) {
            $query->whereDate('date_ecriture', '>=', $dateDebut);
        }
        if ($dateFin) {
            $query->whereDate('date_ecriture', '<=', $dateFin);
        }

        $query->chunk(250, function ($ecritures) use ($output) {
            foreach ($ecritures as $e) {
                $jCode = $e->journal?->code ?? 'OD';
                $jLib = str_replace(';', ',', (string) ($e->journal?->libelle ?? ''));
                $dateEcr = $e->date_ecriture ? Carbon::parse($e->date_ecriture)->format('Ymd') : date('Ymd');
                $etabNom = str_replace(';', ',', (string) ($e->boutique?->nom ?? ''));

                foreach ($e->lignes as $l) {
                    $row = [
                        $jCode,
                        $jLib,
                        $e->numero_piece,
                        $dateEcr,
                        $l->compte?->numero ?? '',
                        str_replace(';', ',', (string) ($l->compte?->libelle ?? '')),
                        '',
                        '',
                        $e->numero_piece,
                        $dateEcr,
                        str_replace(["\r", "\n", ';'], ' ', (string) ($l->libelle ?: $e->libelle)),
                        number_format((float) $l->debit, 2, '.', ''),
                        number_format((float) $l->credit, 2, '.', ''),
                        $l->lettrage_code ?? '',
                        $l->lettree_at ? Carbon::parse($l->lettree_at)->format('Ymd') : '',
                        $dateEcr,
                        $etabNom,
                    ];
                    fwrite($output, implode(';', $row) . "\r\n");
                }
            }
        });

        if ($closeAfter && is_resource($output)) {
            fclose($output);
        }
    }
}
