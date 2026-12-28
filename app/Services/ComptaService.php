<?php

namespace App\Services;

use App\Models\Boutique;
use App\Models\CompteComptable;
use App\Models\JournalComptable;
use App\Models\EcritureComptable;
use App\Models\ExerciceComptable;
use App\Models\LigneEcriture;
use App\Models\Vente;
use App\Models\PaiementCredit;
use App\Models\Expense;
use App\Models\CommandeAchat;
use App\Models\Fournee;
use App\Models\PaiementFournisseur;
use App\Models\Transfert;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Carbon\Carbon;

class ComptaService
{
    protected static bool $seededChecked = false;

    /**
     * S'assurer que le plan comptable et les journaux SYSCOHADA sont initialisés en base
     */
    public function ensureSyscohadaSeeded(): void
    {
        if (self::$seededChecked) {
            return;
        }
        if (CompteComptable::whereNull('boutique_id')->count() === 0 || JournalComptable::whereNull('boutique_id')->count() === 0) {
            app(\Database\Seeders\SyscohadaPlanComptableSeeder::class)->run();
        }
        self::$seededChecked = true;
    }

    /**
     * Garantit l'existence d'un compte système OHADA requis pour les opérations avancées.
     */
    public function ensureCompteSystem(string $numero, string $libelle, int $classe, string $type, string $sensNormal = 'debit'): CompteComptable
    {
        $this->ensureSyscohadaSeeded();
        return CompteComptable::firstOrCreate(
            ['numero' => $numero, 'boutique_id' => null],
            [
                'libelle' => $libelle,
                'classe' => $classe,
                'type' => $type,
                'sens_normal' => $sensNormal,
                'is_system' => true,
                'is_active' => true,
            ]
        );
    }

    /**
     * Garantit l'existence d'un journal système (AN, PA, TR, etc.).
     */
    public function ensureJournalSystem(string $code, string $libelle): JournalComptable
    {
        $this->ensureSyscohadaSeeded();
        return JournalComptable::firstOrCreate(
            ['code' => strtoupper($code), 'boutique_id' => null],
            ['libelle' => $libelle]
        );
    }

    /**
     * Vérifie que la date d'écriture ne tombe pas dans un exercice clôturé ou une période verrouillée.
     */
    public function assertDateNonVerrouillee(int $boutiqueId, string $date): void
    {
        $d = Carbon::parse($date)->format('Y-m-d');
        $closed = ExerciceComptable::where('boutique_id', $boutiqueId)
            ->where('statut', 'cloture')
            ->where('date_debut', '<=', $d)
            ->where('date_fin', '>=', $d)
            ->first();

        if ($closed) {
            throw new \Exception("Période verrouillée : l'exercice {$closed->code} est clôturé.");
        }

        $locked = ExerciceComptable::where('boutique_id', $boutiqueId)
            ->where('statut', 'ouvert')
            ->whereNotNull('date_verrouillage')
            ->where('date_verrouillage', '>=', $d)
            ->where('date_debut', '<=', $d)
            ->first();

        if ($locked) {
            throw new \Exception("Période verrouillée jusqu'au {$locked->date_verrouillage->format('d/m/Y')} sur l'exercice {$locked->code}.");
        }
    }

    /**
     * Résout le compte de trésorerie SYSCOHADA et le journal selon le moyen de paiement :
     * - 558 : Instruments de monnaie électronique (Orange Money, Wave, Moov)
     * - 521 : Banque (Carte, Virement, Chèque)
     * - 571 : Caisse Espèces
     */
    public function resolveCompteTresorerie(?string $moyen): array
    {
        $m = mb_strtolower(trim($moyen ?? 'especes'));

        if (
            str_contains($m, 'orange') ||
            str_contains($m, 'wave') ||
            str_contains($m, 'moov') ||
            str_contains($m, 'mobile') ||
            str_contains($m, 'monnaie') ||
            str_contains($m, 'momo')
        ) {
            $numero = '558';
            $label = 'Mobile Money';
            $compteLibelle = 'Instruments de monnaie électronique (Mobile Money)';

            if (str_contains($m, 'orange')) {
                $numero = '5581';
                $label = 'Orange Money';
                $compteLibelle = 'Compte électronique Orange Money';
            } elseif (str_contains($m, 'wave')) {
                $numero = '5582';
                $label = 'Wave';
                $compteLibelle = 'Compte électronique Wave';
            } elseif (str_contains($m, 'moov')) {
                $numero = '5583';
                $label = 'Moov Money';
                $compteLibelle = 'Compte électronique Moov Money';
            }

            CompteComptable::firstOrCreate(
                ['numero' => $numero, 'boutique_id' => null],
                [
                    'libelle' => $compteLibelle,
                    'classe' => 5,
                    'type' => 'actif',
                    'sens_normal' => 'debit',
                    'is_system' => true,
                    'is_active' => true,
                ]
            );

            return ['numero' => $numero, 'journal' => 'CA', 'label' => $label];
        }

        if (
            str_contains($m, 'carte') ||
            str_contains($m, 'virement') ||
            str_contains($m, 'cheque') ||
            str_contains($m, 'chèque') ||
            str_contains($m, 'banque')
        ) {
            return ['numero' => '521', 'journal' => 'BQ', 'label' => 'Banque / Carte'];
        }

        return ['numero' => '571', 'journal' => 'CA', 'label' => 'Caisse Espèces'];
    }

    /**
     * Construit les lignes comptables de trésorerie (Débit ou Crédit) à partir d'un tableau details_paiement
     * en garantissant que la somme égale exactement $targetAmount.
     */
    protected function buildTreasuryLinesFromDetails(
        ?array $details,
        float $targetAmount,
        ?string $fallbackMoyen,
        string $libellePrefix,
        string $side = 'debit'
    ): array {
        $target = round($targetAmount, 2);
        if ($target <= 0) {
            return [];
        }

        $channels = [];
        if (is_array($details)) {
            $map = [
                'especes' => ['numero' => '571', 'label' => 'Espèces'],
                'orange_money' => ['numero' => '5581', 'label' => 'Orange Money'],
                'wave' => ['numero' => '5582', 'label' => 'Wave'],
                'moov_money' => ['numero' => '5583', 'label' => 'Moov Money'],
                'carte' => ['numero' => '521', 'label' => 'Carte / Banque'],
            ];

            foreach ($map as $key => $info) {
                $val = max(0, round((float) ($details[$key] ?? 0), 2));
                if ($val > 0) {
                    if (str_starts_with($info['numero'], '558')) {
                        $this->resolveCompteTresorerie($key);
                    }
                    $channels[] = [
                        'key' => $key,
                        'numero' => $info['numero'],
                        'label' => $info['label'],
                        'amount' => $val,
                    ];
                }
            }
        }

        $sum = array_sum(array_column($channels, 'amount'));
        if (count($channels) === 0 || $sum <= 0) {
            $treso = $this->resolveCompteTresorerie($fallbackMoyen);
            return [[
                'numero' => $treso['numero'],
                'debit' => $side === 'debit' ? $target : 0,
                'credit' => $side === 'credit' ? $target : 0,
                'libelle' => $libellePrefix . ' (' . $treso['label'] . ')',
            ]];
        }

        // Ajustement si le total saisi dans details dépasse $target (ex: monnaie rendue sur espèces)
        if ($sum > $target + 0.01) {
            $excess = round($sum - $target, 2);
            foreach ($channels as &$ch) {
                if ($ch['key'] === 'especes' && $excess > 0) {
                    $deduct = min($ch['amount'], $excess);
                    $ch['amount'] = round($ch['amount'] - $deduct, 2);
                    $excess = round($excess - $deduct, 2);
                }
            }
            unset($ch);

            for ($i = count($channels) - 1; $i >= 0 && $excess > 0; $i--) {
                $deduct = min($channels[$i]['amount'], $excess);
                $channels[$i]['amount'] = round($channels[$i]['amount'] - $deduct, 2);
                $excess = round($excess - $deduct, 2);
            }
        } elseif ($sum + 0.01 < $target) {
            // Compléter l'écart éventuel sur le compte par défaut
            $diff = round($target - $sum, 2);
            $treso = $this->resolveCompteTresorerie($fallbackMoyen === 'mixte' ? 'especes' : $fallbackMoyen);
            $channels[] = [
                'key' => 'complement',
                'numero' => $treso['numero'],
                'label' => $treso['label'],
                'amount' => $diff,
            ];
        } else {
            // Corriger un écart d'arrondi de <= 0.01 sur la dernière ligne non nulle
            $currentSum = array_sum(array_column($channels, 'amount'));
            $delta = round($target - $currentSum, 2);
            if (abs($delta) > 0 && count($channels) > 0) {
                $channels[count($channels) - 1]['amount'] = round($channels[count($channels) - 1]['amount'] + $delta, 2);
            }
        }

        $lignes = [];
        foreach ($channels as $ch) {
            if ($ch['amount'] <= 0) {
                continue;
            }
            $lignes[] = [
                'numero' => $ch['numero'],
                'debit' => $side === 'debit' ? $ch['amount'] : 0,
                'credit' => $side === 'credit' ? $ch['amount'] : 0,
                'libelle' => $libellePrefix . ' (' . $ch['label'] . ')',
            ];
        }

        return $lignes;
    }

    /**
     * Trouver ou récupérer un compte par son numéro (cherche d'abord en local, sinon compte système)
     */
    public function getCompte(string $numero, ?int $boutiqueId = null): ?CompteComptable
    {
        $this->ensureSyscohadaSeeded();
        $clean = rtrim($numero, '0');
        $candidates = array_unique(array_filter([
            $numero,
            $clean,
            $clean . '000',
            $clean . '100',
            strlen($numero) === 3 ? $numero . '1' : null,
            strlen($numero) === 3 ? $numero . '100' : null,
            substr($numero, 0, 4),
            substr($numero, 0, 3)
        ]));

        // 1. Rechercher d'abord une correspondance exacte (ou préfixe exact + zéros comme 701 -> 701000)
        $exactCandidates = array_unique(array_filter([
            $numero,
            $numero . '000',
            $numero . '00',
            $clean . '000',
        ]));

        $compte = null;
        if ($boutiqueId) {
            $compte = CompteComptable::whereIn('numero', $exactCandidates)
                ->where('boutique_id', $boutiqueId)
                ->where('is_active', true)
                ->orderByRaw('LENGTH(numero) ASC, numero ASC')
                ->first();
        }
        if (!$compte) {
            $compte = CompteComptable::whereIn('numero', $exactCandidates)
                ->whereNull('boutique_id')
                ->where('is_active', true)
                ->orderByRaw('LENGTH(numero) ASC, numero ASC')
                ->first();
        }

        // 2. Fallback sur les candidats élargis si non trouvé
        if (!$compte && $boutiqueId) {
            $compte = CompteComptable::whereIn('numero', $candidates)
                ->where('boutique_id', $boutiqueId)
                ->where('is_active', true)
                ->orderByRaw('numero ASC')
                ->first();
        }

        if (!$compte) {
            $compte = CompteComptable::whereIn('numero', $candidates)
                ->whereNull('boutique_id')
                ->where('is_active', true)
                ->orderByRaw('numero ASC')
                ->first();
        }

        return $compte;
    }

    /**
     * Trouver ou récupérer un journal par son code
     */
    public function getJournal(string $code, ?int $boutiqueId = null): ?JournalComptable
    {
        $this->ensureSyscohadaSeeded();
        $journal = null;
        $compte = null;
        if ($boutiqueId) {
            $journal = JournalComptable::where('code', $code)
                ->where('boutique_id', $boutiqueId)
                ->first();
        }

        if (!$journal) {
            $journal = JournalComptable::where('code', $code)
                ->whereNull('boutique_id')
                ->first();
        }

        return $journal;
    }

    /**
     * Générer le prochain numéro de pièce
     */
    public function generateNumeroPiece(string $journalCode, int $boutiqueId, ?string $date = null): string
    {
        $year = $date ? Carbon::parse($date)->format('Y') : date('Y');
        $journal = $this->getJournal($journalCode, $boutiqueId);
        $journalId = $journal ? $journal->id : 1;
        $prefix = sprintf('%s-%s-', strtoupper($journalCode), $year);

        $lastPiece = EcritureComptable::where('boutique_id', $boutiqueId)
            ->where('journal_id', $journalId)
            ->where('numero_piece', 'like', $prefix . '%')
            ->lockForUpdate()
            ->orderByDesc('numero_piece')
            ->value('numero_piece');

        $nextSeq = 1;
        if (is_string($lastPiece) && preg_match('/-(\d+)$/', $lastPiece, $m)) {
            $nextSeq = ((int) $m[1]) + 1;
        } else {
            $count = EcritureComptable::where('boutique_id', $boutiqueId)
                ->where('journal_id', $journalId)
                ->whereYear('date_ecriture', $year)
                ->lockForUpdate()
                ->count();
            $nextSeq = $count + 1;
        }

        return sprintf('%s-%s-%05d', strtoupper($journalCode), $year, $nextSeq);
    }

    /**
     * Créer une écriture comptable avec contrôle strict de la partie double (Débit = Crédit)
     */
    public function createEcriture(
        int $boutiqueId,
        string $journalCode,
        string $date,
        string $libelle,
        array $lignes,
        ?string $sourceType = null,
        ?int $sourceId = null,
        ?int $userId = null,
        bool $bypassLock = false
    ): EcritureComptable {
        if (!$bypassLock) {
            $this->assertDateNonVerrouillee($boutiqueId, $date);
        }

        $journal = $this->getJournal($journalCode, $boutiqueId);
        if (!$journal) {
            $defaults = [
                'AN' => 'Journal des À-Nouveaux',
                'PA' => 'Journal de Paie',
                'TR' => 'Journal de Trésorerie / Virements Internes',
                'OD' => 'Opérations Diverses',
            ];
            if (isset($defaults[strtoupper($journalCode)])) {
                $journal = $this->ensureJournalSystem($journalCode, $defaults[strtoupper($journalCode)]);
            }
        }
        if (!$journal) {
            throw new \Exception("Journal comptable '{$journalCode}' introuvable.");
        }

        // Vérifier l'équilibre Débit / Crédit et la validité des lignes
        $totalDebit = 0;
        $totalCredit = 0;
        foreach ($lignes as $idx => $ligne) {
            $deb = (float) ($ligne['debit'] ?? 0);
            $cred = (float) ($ligne['credit'] ?? 0);

            if ($deb < 0 || $cred < 0) {
                throw new \Exception("Ligne #" . ($idx + 1) . " : Les montants comptables ne peuvent pas être négatifs.");
            }
            if ($deb > 0 && $cred > 0) {
                throw new \Exception("Ligne #" . ($idx + 1) . " : Une ligne comptable doit être exclusivement au débit ou au crédit, jamais les deux.");
            }
            if ($deb == 0 && $cred == 0) {
                throw new \Exception("Ligne #" . ($idx + 1) . " : Le montant débit ou crédit doit être supérieur à zéro.");
            }

            $totalDebit += $deb;
            $totalCredit += $cred;
        }

        if (abs($totalDebit - $totalCredit) > 0.01) {
            throw new \Exception("Écriture déséquilibrée : Total Débit ({$totalDebit}) != Total Crédit ({$totalCredit}).");
        }

        if ($totalDebit <= 0) {
            throw new \Exception("Une écriture comptable doit avoir un montant supérieur à zéro.");
        }

        $dateYmd = Carbon::parse($date)->format('Y-m-d');
        $exercice = ExerciceComptable::where('boutique_id', $boutiqueId)
            ->where('date_debut', '<=', $dateYmd)
            ->where('date_fin', '>=', $dateYmd)
            ->first();

        return DB::transaction(function () use ($boutiqueId, $exercice, $journal, $journalCode, $date, $libelle, $sourceType, $sourceId, $userId, $lignes) {
            $numeroPiece = $this->generateNumeroPiece($journalCode, $boutiqueId, $date);
            $ecriture = EcritureComptable::create([
                'boutique_id' => $boutiqueId,
                'exercice_id' => $exercice?->id,
                'journal_id' => $journal->id,
                'user_id' => $userId,
                'date_ecriture' => $date,
                'numero_piece' => $numeroPiece,
                'libelle' => $libelle,
                'source_type' => $sourceType,
                'source_id' => $sourceId,
                'statut' => 'validee',
            ]);

            foreach ($lignes as $ligne) {
                $compte = null;
                if (!empty($ligne['compte_id'])) {
                    $compte = CompteComptable::find($ligne['compte_id']);
                } elseif (!empty($ligne['numero'])) {
                    $compte = $this->getCompte($ligne['numero'], $boutiqueId);
                }

                if (!$compte) {
                    throw new \Exception("Compte comptable introuvable pour la ligne : " . json_encode($ligne));
                }

                // Sécurité multi-tenant : vérifier que le compte appartient soit au plan système soit à la boutique
                if ($compte->boutique_id !== null && (int)$compte->boutique_id !== (int)$boutiqueId) {
                    throw new \Exception("Accès non autorisé : Le compte '{$compte->numero}' n'appartient pas à cette boutique.");
                }

                LigneEcriture::create([
                    'ecriture_id' => $ecriture->id,
                    'compte_id' => $compte->id,
                    'libelle' => $ligne['libelle'] ?? $libelle,
                    'debit' => (float) ($ligne['debit'] ?? 0),
                    'credit' => (float) ($ligne['credit'] ?? 0),
                ]);
            }

            return $ecriture->load(['journal', 'lignes.compte']);
        });
    }

    /**
     * Enregistrer l'écriture automatique pour une vente
     */
    public function enregistrerVente(Vente $vente): void
    {
        try {
            // Éviter les doublons
            $exists = EcritureComptable::where('source_type', 'Vente')
                ->where('source_id', $vente->id)
                ->exists();
            if ($exists) return;

            $montant = (float) $vente->montant_total;
            if ($montant <= 0) return;

            $surplus = (float) ($vente->surplus ?? 0);
            $baseVente = max(0, $montant - $surplus);

            $boutique = Boutique::find($vente->boutique_id);
            $tvaActive = (bool) ($boutique?->tva_active ?? false);
            $tauxTva = $tvaActive ? max(0, (float) ($boutique?->taux_tva ?? 0)) : 0.0;
            $tvaMontant = ($tvaActive && $tauxTva > 0)
                ? round($montant - ($montant / (1 + ($tauxTva / 100))), 2)
                : 0.0;

            if ($tvaMontant > 0) {
                $this->ensureCompteSystem('4431', 'État, TVA facturée sur ventes', 4, 'passif', 'credit');
            }

            $isVolee = (bool) ($vente->is_volee ?? false);
            $compteProduitVente = $isVolee ? '7019' : '701';
            if ($isVolee) {
                $this->ensureCompteSystem('7019', 'Ventes hors-stock / à la volée', 7, 'produit', 'credit');
            }

            $date = $vente->date_vente ? Carbon::parse($vente->date_vente)->format('Y-m-d') : date('Y-m-d');
            $libelle = ($isVolee ? "Vente à la volée #" : "Vente #") . $vente->id . ($vente->client ? " - " . $vente->client->nom : "");

            // Assurer l'existence du compte de surplus 7018 si besoin
            if ($surplus > 0) {
                CompteComptable::firstOrCreate(
                    ['numero' => '7018', 'boutique_id' => null],
                    [
                        'libelle' => 'Surplus et majorations sur ventes',
                        'classe' => 7,
                        'type' => 'produit',
                        'sens_normal' => 'credit',
                        'is_system' => true,
                        'is_active' => true,
                    ]
                );
            }

            $appendVenteCreditLines = function (array &$lignes) use ($montant, $baseVente, $surplus, $tvaMontant, $tauxTva, $libelle, $compteProduitVente) {
                if ($tvaMontant > 0) {
                    $htTotal = round($montant - $tvaMontant, 2);
                    $htSurplus = ($surplus > 0 && $htTotal > $surplus) ? round($surplus / (1 + ($tauxTva / 100)), 2) : 0.0;
                    $htBase = round($htTotal - $htSurplus, 2);
                    if ($htBase > 0) {
                        $lignes[] = [
                            'numero' => $compteProduitVente,
                            'debit' => 0,
                            'credit' => $htBase,
                            'libelle' => $libelle . " (HT)",
                        ];
                    }
                    if ($htSurplus > 0) {
                        $lignes[] = [
                            'numero' => '7018',
                            'debit' => 0,
                            'credit' => $htSurplus,
                            'libelle' => $libelle . " [Surplus HT]",
                        ];
                    }
                    $lignes[] = [
                        'numero' => '4431',
                        'debit' => 0,
                        'credit' => $tvaMontant,
                        'libelle' => $libelle . " (TVA {$tauxTva}%)",
                    ];
                } elseif ($surplus > 0) {
                    $lignes[] = [
                        'numero' => $compteProduitVente,
                        'debit' => 0,
                        'credit' => $baseVente,
                        'libelle' => $libelle . " (Prix de base)",
                    ];
                    $lignes[] = [
                        'numero' => '7018',
                        'debit' => 0,
                        'credit' => $surplus,
                        'libelle' => $libelle . " [Surplus: +" . number_format($surplus, 0, ',', ' ') . " FCFA]",
                    ];
                } else {
                    $lignes[] = [
                        'numero' => $compteProduitVente,
                        'debit' => 0,
                        'credit' => $montant,
                        'libelle' => $libelle,
                    ];
                }
            };

            if ($vente->type_paiement === 'credit') {
                // Vente à crédit : Débit 411 (Client), Crédit 701 (+ 7018 / 4431 éventuels)
                $lignes = [
                    [
                        'numero' => '411', // Clients
                        'debit' => $montant,
                        'credit' => 0,
                        'libelle' => $libelle . " (Créance)",
                    ],
                ];
                $appendVenteCreditLines($lignes);

                $this->createEcriture(
                    $vente->boutique_id,
                    'VT',
                    $date,
                    $libelle . " [Crédit]" . ($surplus > 0 ? " (avec surplus)" : ""),
                    $lignes,
                    'Vente',
                    $vente->id,
                    $vente->user_id
                );

                // Si un acompte / avance a été versé immédiatement (simple ou paiement mixte partiel)
                $avance = (float) ($vente->montant_avance ?? 0);
                if ($avance > 0) {
                    $dp = is_array($vente->details_paiement) ? $vente->details_paiement : null;
                    $lignesAvance = $this->buildTreasuryLinesFromDetails(
                        $dp,
                        $avance,
                        $vente->moyen_paiement,
                        "Avance/Acompte Vente #" . $vente->id,
                        'debit'
                    );
                    $lignesAvance[] = [
                        'numero' => '411', // Clients
                        'debit' => 0,
                        'credit' => $avance,
                        'libelle' => "Règlement acompte Vente #" . $vente->id,
                    ];

                    $onlyBank = count($lignesAvance) === 2 && ($lignesAvance[0]['numero'] ?? '') === '521';
                    $journalAvance = $onlyBank ? 'BQ' : 'CA';

                    $this->createEcriture(
                        $vente->boutique_id,
                        $journalAvance,
                        $date,
                        "Acompte sur Vente #" . $vente->id,
                        $lignesAvance,
                        'VenteAvance',
                        $vente->id,
                        $vente->user_id
                    );
                }
            } elseif ($vente->type_paiement !== 'proforma') {
                // Vente au comptant (simple ou mixte) : Débit 571/558x/521, Crédit 701 (+ 7018 / 4431 éventuels)
                $dp = is_array($vente->details_paiement) ? $vente->details_paiement : null;
                $lignes = $this->buildTreasuryLinesFromDetails(
                    $dp,
                    $montant,
                    $vente->moyen_paiement,
                    $libelle,
                    'debit'
                );
                $appendVenteCreditLines($lignes);

                $this->createEcriture(
                    $vente->boutique_id,
                    'VT',
                    $date,
                    $libelle . ($surplus > 0 ? " (avec surplus)" : ""),
                    $lignes,
                    'Vente',
                    $vente->id,
                    $vente->user_id
                );
            }

            // Vente à la volée : si le coût d'achat a été décaissé depuis la caisse/banque (opt-in explicite)
            if ($isVolee && $vente->type_paiement !== 'proforma' && !empty($vente->details_paiement['cout_sorti_caisse'])) {
                $coutExists = EcritureComptable::where('source_type', 'VenteVoleeCout')
                    ->where('source_id', $vente->id)
                    ->exists();
                if (!$coutExists) {
                    $vente->loadMissing('detailVentes');
                    $coutVolee = 0.0;
                    foreach ($vente->detailVentes as $dv) {
                        $coutVolee += round((float) $dv->quantite * max(0, (float) ($dv->prix_achat_unitaire ?? 0)), 2);
                    }
                    $coutVolee = round($coutVolee, 2);
                    if ($coutVolee > 0) {
                        $tresoCout = $this->resolveCompteTresorerie($vente->details_paiement['cout_moyen'] ?? 'especes');
                        $this->ensureCompteSystem('6019', 'Achats directs hors-stock / à la volée', 6, 'charge', 'debit');
                        $this->createEcriture(
                            $vente->boutique_id,
                            'AC',
                            $date,
                            "Coût d'achat direct — Vente à la volée #{$vente->id}",
                            [
                                ['numero' => '6019', 'debit' => $coutVolee, 'credit' => 0, 'libelle' => "Coût d'achat direct hors-stock (Vente #{$vente->id})"],
                                ['numero' => $tresoCout['numero'], 'debit' => 0, 'credit' => $coutVolee, 'libelle' => "Décaissement achat hors-stock ({$tresoCout['label']})"],
                            ],
                            'VenteVoleeCout',
                            $vente->id,
                            $vente->user_id
                        );
                    }
                }
            }

            // Inventaire permanent optionnel : sortie de stock CAMV (D 6031 / C 311) au CUMP (ignoré pour vente à la volée)
            if (!$isVolee && $vente->type_paiement !== 'proforma' && $boutique && $boutique->inventaire_permanent) {
                $camvExists = EcritureComptable::where('source_type', 'VenteCAMV')
                    ->where('source_id', $vente->id)
                    ->exists();

                if (!$camvExists) {
                    $vente->loadMissing('detailVentes');
                    $coutTotal = 0.0;
                    foreach ($vente->detailVentes as $dv) {
                        $qteBase = round((float) $dv->quantite * max(0.001, (float) ($dv->quantite_conditionnement ?: 1)), 3);
                        $pa = (float) (\App\Models\Stock::where('produit_id', $dv->produit_id)
                            ->where('boutique_id', $vente->boutique_id)
                            ->value('prix_achat') ?? 0);
                        if ($pa <= 0 && !empty($dv->cout_achat)) {
                            $pa = (float) $dv->cout_achat;
                        }
                        $coutTotal += round($qteBase * max(0, $pa), 2);
                    }

                    $coutTotal = round($coutTotal, 2);
                    if ($coutTotal > 0) {
                        $this->ensureCompteSystem('6031', 'Variation des stocks de marchandises', 6, 'charge', 'debit');
                        $this->ensureCompteSystem('311', 'Stocks de marchandises', 3, 'actif', 'debit');
                        $this->createEcriture(
                            $vente->boutique_id,
                            'OD',
                            $date,
                            "Sortie de stock CAMV — Vente #{$vente->id}",
                            [
                                ['numero' => '6031', 'debit' => $coutTotal, 'credit' => 0, 'libelle' => "Coût d'achat marchandises vendues (Vente #{$vente->id})"],
                                ['numero' => '311', 'debit' => 0, 'credit' => $coutTotal, 'libelle' => "Sortie stock CUMP (Vente #{$vente->id})"],
                            ],
                            'VenteCAMV',
                            $vente->id,
                            $vente->user_id
                        );
                    }
                }
            }
        } catch (\Exception $e) {
            Log::error("Erreur ComptaService::enregistrerVente: " . $e->getMessage(), [
                'vente_id' => $vente->id,
            ]);
        }
    }

    /**
     * Enregistrer la contre-passation (annulation) d'une vente
     */
    public function enregistrerAnnulationVente(Vente $vente): void
    {
        try {
            $exists = EcritureComptable::where('source_type', 'AnnulationVente')
                ->where('source_id', $vente->id)
                ->exists();
            if ($exists) return;

            // Récupérer l'écriture d'origine de la vente
            $origEcriture = EcritureComptable::where('source_type', 'Vente')
                ->where('source_id', $vente->id)
                ->with('lignes.compte')
                ->first();

            $date = date('Y-m-d');
            $libelle = "Annulation Vente #" . $vente->id . ($vente->client ? " - " . $vente->client->nom : "");

            if ($origEcriture && $origEcriture->lignes->count() > 0) {
                // Inversion exacte de toutes les lignes de l'écriture initiale (Débit <-> Crédit)
                $lignes = [];
                foreach ($origEcriture->lignes as $ligne) {
                    $debit = (float)$ligne->debit;
                    $credit = (float)$ligne->credit;
                    $lignes[] = [
                        'compte_id' => $ligne->compte_id,
                        'debit' => $credit,
                        'credit' => $debit,
                        'libelle' => "Annulation : " . $ligne->libelle,
                    ];
                }

                $this->createEcriture(
                    $vente->boutique_id,
                    'VT',
                    $date,
                    $libelle,
                    $lignes,
                    'AnnulationVente',
                    $vente->id,
                    $vente->user_id
                );

                // Contre-passation éventuelle de l'écriture de coût d'achat vente à la volée (6019/571)
                $origVoleeCout = EcritureComptable::where('source_type', 'VenteVoleeCout')
                    ->where('source_id', $vente->id)
                    ->with('lignes')
                    ->first();
                if ($origVoleeCout && $origVoleeCout->lignes->count() > 0) {
                    $lignesCoutRev = [];
                    foreach ($origVoleeCout->lignes as $lc) {
                        $lignesCoutRev[] = [
                            'compte_id' => $lc->compte_id,
                            'debit' => (float) $lc->credit,
                            'credit' => (float) $lc->debit,
                            'libelle' => "Annulation coût direct : Vente à la volée #{$vente->id}",
                        ];
                    }
                    $this->createEcriture(
                        $vente->boutique_id,
                        'AC',
                        $date,
                        "Annulation coût d'achat — Vente à la volée #{$vente->id}",
                        $lignesCoutRev,
                        'AnnulationVenteVoleeCout',
                        $vente->id,
                        $vente->user_id
                    );
                }

                // Contre-passation éventuelle de l'écriture CAMV (Inventaire permanent 6031/311)
                $origCamv = EcritureComptable::where('source_type', 'VenteCAMV')
                    ->where('source_id', $vente->id)
                    ->with('lignes')
                    ->first();
                if ($origCamv && $origCamv->lignes->count() > 0) {
                    $lignesCamvRev = [];
                    foreach ($origCamv->lignes as $lc) {
                        $lignesCamvRev[] = [
                            'compte_id' => $lc->compte_id,
                            'debit' => (float) $lc->credit,
                            'credit' => (float) $lc->debit,
                            'libelle' => "Réintégration CAMV : Annulation Vente #{$vente->id}",
                        ];
                    }
                    $this->createEcriture(
                        $vente->boutique_id,
                        'OD',
                        $date,
                        "Réintégration stock CAMV — Annulation Vente #{$vente->id}",
                        $lignesCamvRev,
                        'AnnulationVenteCAMV',
                        $vente->id,
                        $vente->user_id
                    );
                }
                return;
            }

            // Fallback si l'écriture initiale n'est pas trouvée
            $montant = (float) $vente->montant_total;
            if ($montant <= 0) {
                return;
            }

            $surplus = (float) ($vente->surplus ?? 0);
            $baseVente = max(0, $montant - $surplus);

            $tresoAnnul = $this->resolveCompteTresorerie($vente->moyen_paiement === 'mixte' ? 'especes' : $vente->moyen_paiement);
            $compteTiersOuTresorerie = ($vente->type_paiement === 'credit') ? '411' : $tresoAnnul['numero'];

            $lignes = [];
            if ($baseVente > 0) {
                $lignes[] = [
                    'numero' => $vente->is_volee ? '7019' : '701', // Ventes (ou hors-stock / à la volée)
                    'debit' => $baseVente,
                    'credit' => 0,
                    'libelle' => $libelle . " (Annulation base)",
                ];
            }
            if ($surplus > 0) {
                $lignes[] = [
                    'numero' => '7018', // Surplus
                    'debit' => $surplus,
                    'credit' => 0,
                    'libelle' => $libelle . " (Annulation surplus)",
                ];
            }
            $lignes[] = [
                'numero' => $compteTiersOuTresorerie,
                'debit' => 0,
                'credit' => $montant,
                'libelle' => $libelle . ($vente->type_paiement === 'credit' ? " (Créance annulée)" : " (Remboursement caisse)"),
            ];

            $this->createEcriture(
                $vente->boutique_id,
                'VT',
                $date,
                $libelle,
                $lignes,
                'AnnulationVente',
                $vente->id,
                $vente->user_id
            );
        } catch (\Exception $e) {
            Log::error("Erreur ComptaService::enregistrerAnnulationVente: " . $e->getMessage(), [
                'vente_id' => $vente->id,
            ]);
        }
    }

    /**
     * Enregistrer l'écriture de régularisation comptable lors d'une Correction Transactionnelle (Retour/Ajustement)
     */
    public function enregistrerCorrectionVente(
        Vente $vente,
        float $ancienMontant,
        float $nouveauMontant,
        float $ancienSurplus = 0,
        float $nouveauSurplus = 0
    ): void {
        try {
            $difference = $ancienMontant - $nouveauMontant;
            if (abs($difference) < 0.01) {
                return; // Aucun écart financier
            }

            // Vérifier si la vente originale a été comptabilisée
            $origEcriture = EcritureComptable::where('source_type', 'Vente')
                ->where('source_id', $vente->id)
                ->first();

            if (!$origEcriture) {
                // Si la vente initiale n'avait pas encore d'écriture dans le journal, on l'enregistre avec son montant actuel
                $this->enregistrerVente($vente);
                return;
            }

            $date = date('Y-m-d');
            $libelle = "Correction/Retour Vente #" . $vente->id . ($vente->client ? " - " . $vente->client->nom : "");

            $diffSurplus = $ancienSurplus - $nouveauSurplus;

            // S'assurer que le compte 7018 existe si surplus
            if ($ancienSurplus > 0 || $nouveauSurplus > 0 || abs($diffSurplus) > 0.01) {
                CompteComptable::firstOrCreate(
                    ['numero' => '7018', 'boutique_id' => null],
                    [
                        'libelle' => 'Surplus et majorations sur ventes',
                        'classe' => 7,
                        'type' => 'produit',
                        'sens_normal' => 'credit',
                        'is_system' => true,
                        'is_active' => true,
                    ]
                );
            }

            $tresoAnnul = $this->resolveCompteTresorerie($vente->moyen_paiement === 'mixte' ? 'especes' : $vente->moyen_paiement);
            $compteTiersOuTresorerie = ($vente->type_paiement === 'credit') ? '411' : $tresoAnnul['numero'];

            if ($difference > 0) {
                // Diminution du montant (Retour d'articles en stock, baisse de prix, augmentation de remise)
                $diffSurplusReduction = max(0, min($difference, $diffSurplus));
                $diffBaseReduction = max(0, $difference - $diffSurplusReduction);

                $lignes = [];

                if ($diffBaseReduction > 0) {
                    $lignes[] = [
                        'numero' => '701', // Ventes de marchandises
                        'debit' => $diffBaseReduction,
                        'credit' => 0,
                        'libelle' => $libelle . " (Réintégration stock base)",
                    ];
                }

                if ($diffSurplusReduction > 0) {
                    $lignes[] = [
                        'numero' => '7018', // Surplus sur ventes
                        'debit' => $diffSurplusReduction,
                        'credit' => 0,
                        'libelle' => $libelle . " (Annulation surplus)",
                    ];
                }

                $lignes[] = [
                    'numero' => $compteTiersOuTresorerie,
                    'debit' => 0,
                    'credit' => $difference,
                    'libelle' => $libelle . ($vente->type_paiement === 'credit' ? " (Diminution créance)" : " (Restitution fonds caisse)"),
                ];

                $this->createEcriture(
                    $vente->boutique_id,
                    'VT',
                    $date,
                    $libelle . " [Régularisation]",
                    $lignes,
                    'CorrectionVente',
                    $vente->id,
                    Auth::id() ?? $vente->user_id
                );
            } else {
                // Augmentation du montant (Ajustement à la hausse)
                $montantAugmentation = abs($difference);
                $augSurplus = max(0, -$diffSurplus);
                $augBase = max(0, $montantAugmentation - $augSurplus);

                $lignes = [
                    [
                        'numero' => $compteTiersOuTresorerie,
                        'debit' => $montantAugmentation,
                        'credit' => 0,
                        'libelle' => $libelle . ($vente->type_paiement === 'credit' ? " (Hausse créance)" : " (Encaissement complément)"),
                    ],
                ];

                if ($augBase > 0) {
                    $lignes[] = [
                        'numero' => '701',
                        'debit' => 0,
                        'credit' => $augBase,
                        'libelle' => $libelle . " (Complément base)",
                    ];
                }

                if ($augSurplus > 0) {
                    $lignes[] = [
                        'numero' => '7018',
                        'debit' => 0,
                        'credit' => $augSurplus,
                        'libelle' => $libelle . " (Complément surplus)",
                    ];
                }

                $this->createEcriture(
                    $vente->boutique_id,
                    'VT',
                    $date,
                    $libelle . " [Complément]",
                    $lignes,
                    'CorrectionVente',
                    $vente->id,
                    Auth::id() ?? $vente->user_id
                );
            }
        } catch (\Exception $e) {
            Log::error("Erreur ComptaService::enregistrerCorrectionVente: " . $e->getMessage(), [
                'vente_id' => $vente->id,
            ]);
        }
    }

    /**
     * Enregistrer l'écriture automatique pour un règlement de crédit
     */
    public function enregistrerPaiementCredit(PaiementCredit $paiement): void
    {
        try {
            $exists = EcritureComptable::where('source_type', 'PaiementCredit')
                ->where('source_id', $paiement->id)
                ->exists();
            if ($exists) return;

            $montant = (float) $paiement->montant;
            if ($montant <= 0) return;

            $date = $paiement->created_at ? Carbon::parse($paiement->created_at)->format('Y-m-d') : date('Y-m-d');
            $treso = $this->resolveCompteTresorerie($paiement->mode_paiement ?? 'especes');
            $libelle = "Règlement dette Vente #" . $paiement->vente_id . " (" . $treso['label'] . ")";

            $lignes = [
                [
                    'numero' => $treso['numero'], // 571, 558 (Mobile Money) ou 521 (Banque)
                    'debit' => $montant,
                    'credit' => 0,
                    'libelle' => $libelle,
                ],
                [
                    'numero' => '411', // Clients
                    'debit' => 0,
                    'credit' => $montant,
                    'libelle' => $libelle,
                ],
            ];

            $this->createEcriture(
                $paiement->boutique_id,
                $treso['journal'],
                $date,
                $libelle,
                $lignes,
                'PaiementCredit',
                $paiement->id,
                $paiement->user_id
            );
        } catch (\Exception $e) {
            Log::error("Erreur ComptaService::enregistrerPaiementCredit: " . $e->getMessage(), [
                'paiement_id' => $paiement->id,
            ]);
        }
    }

    /**
     * Enregistrer l'écriture automatique pour une dépense
     */
    public function enregistrerDepense(Expense $expense): void
    {
        try {
            $exists = EcritureComptable::where('source_type', 'Expense')
                ->where('source_id', $expense->id)
                ->exists();
            if ($exists) return;

            $montant = (float) $expense->montant;
            if ($montant <= 0) return;

            $date = $expense->date ? Carbon::parse($expense->date)->format('Y-m-d') : date('Y-m-d');

            // Déterminer le compte de charge SYSCOHADA approprié selon le type
            $typeClean = mb_strtolower($expense->type ?? '');
            $compteCharge = '658'; // Par défaut : Autres charges d'exploitation

            if (str_contains($typeClean, 'loyer')) {
                $compteCharge = '622'; // Locations et charges locatives
            } elseif (str_contains($typeClean, 'eau') || str_contains($typeClean, 'electr') || str_contains($typeClean, 'carburant')) {
                $compteCharge = '605'; // Électricité, eau, carburant
            } elseif (str_contains($typeClean, 'salaire') || str_contains($typeClean, 'personnel')) {
                $compteCharge = '661'; // Salaires du personnel
            } elseif (str_contains($typeClean, 'transport') || str_contains($typeClean, 'livraison')) {
                $compteCharge = '612'; // Transports
            } elseif (str_contains($typeClean, 'entretien') || str_contains($typeClean, 'repar')) {
                $compteCharge = '624'; // Entretien et réparations
            } elseif (str_contains($typeClean, 'internet') || str_contains($typeClean, 'telephon')) {
                $compteCharge = '628'; // Téléphone et Internet
            } elseif (str_contains($typeClean, 'fourniture')) {
                $compteCharge = '6052'; // Fournitures de bureau
            } elseif (str_contains($typeClean, 'remboursement') || str_contains($typeClean, 'retour')) {
                $compteCharge = '411'; // Remboursement trop-perçu client
            }
            $libelle = "Dépense : " . ($expense->type ?? 'Générale') . ($expense->description ? " - " . $expense->description : "");
            $treso = $this->resolveCompteTresorerie($expense->mode_paiement ?? 'especes');

            $lignes = [
                [
                    'numero' => $compteCharge,
                    'debit' => $montant,
                    'credit' => 0,
                    'libelle' => $libelle,
                ],
                [
                    'numero' => $treso['numero'],
                    'debit' => 0,
                    'credit' => $montant,
                    'libelle' => $libelle . " (" . $treso['label'] . ")",
                ],
            ];

            $this->createEcriture(
                $expense->boutique_id,
                $treso['journal'],
                $date,
                $libelle,
                $lignes,
                'Expense',
                $expense->id,
                $expense->user_id
            );
        } catch (\Exception $e) {
            Log::error("Erreur ComptaService::enregistrerDepense: " . $e->getMessage(), [
                'expense_id' => $expense->id,
            ]);
        }
    }

    /**
     * Enregistrer l'écriture automatique pour l'annulation d'une dépense
     */
    public function enregistrerAnnulationDepense(Expense $expense): void
    {
        try {
            $exists = EcritureComptable::where('source_type', 'AnnulationExpense')
                ->where('source_id', $expense->id)
                ->exists();
            if ($exists) return;

            $montant = (float) $expense->montant;
            if ($montant <= 0) return;

            $date = date('Y-m-d');
            $typeClean = mb_strtolower($expense->type ?? '');
            $compteCharge = '658'; // Par défaut : Autres charges d'exploitation

            if (str_contains($typeClean, 'loyer')) {
                $compteCharge = '622';
            } elseif (str_contains($typeClean, 'eau') || str_contains($typeClean, 'electr') || str_contains($typeClean, 'carburant')) {
                $compteCharge = '605';
            } elseif (str_contains($typeClean, 'salaire') || str_contains($typeClean, 'personnel')) {
                $compteCharge = '661';
            } elseif (str_contains($typeClean, 'transport') || str_contains($typeClean, 'livraison')) {
                $compteCharge = '612';
            } elseif (str_contains($typeClean, 'entretien') || str_contains($typeClean, 'repar')) {
                $compteCharge = '624';
            } elseif (str_contains($typeClean, 'internet') || str_contains($typeClean, 'telephon')) {
                $compteCharge = '628';
            } elseif (str_contains($typeClean, 'fourniture')) {
                $compteCharge = '6052';
            }
            $libelle = "Annulation Dépense : " . ($expense->type ?? 'Générale');
            $treso = $this->resolveCompteTresorerie($expense->mode_paiement ?? 'especes');

            $lignes = [
                [
                    'numero' => $treso['numero'],
                    'debit' => $montant,
                    'credit' => 0,
                    'libelle' => $libelle . " (" . $treso['label'] . ")",
                ],
                [
                    'numero' => $compteCharge, // On annule la charge
                    'debit' => 0,
                    'credit' => $montant,
                    'libelle' => $libelle,
                ],
            ];

            $this->createEcriture(
                $expense->boutique_id,
                $treso['journal'],
                $date,
                $libelle,
                $lignes,
                'AnnulationExpense',
                $expense->id,
                $expense->user_id
            );
        } catch (\Exception $e) {
            Log::error("Erreur ComptaService::enregistrerAnnulationDepense: " . $e->getMessage(), [
                'expense_id' => $expense->id,
            ]);
        }
    }

    /**
     * Enregistrer l'écriture automatique pour un réapprovisionnement (Achats de marchandises)
     */
    public function enregistrerReappro(array $produits, int $boutiqueId, ?int $userId = null): void
    {
        try {
            $totalAchats = 0;
            $itemsNames = [];
            foreach ($produits as $item) {
                $qte = (float)($item['quantite'] ?? 0);
                $prixAchat = (float)($item['prix_achat'] ?? 0);
                $totalAchats += ($qte * $prixAchat);
                if (!empty($item['produit'])) {
                    $itemsNames[] = $item['produit'] . " (x" . $qte . ")";
                }
            }

            if ($totalAchats <= 0) return;

            $date = date('Y-m-d');
            $detailStr = count($itemsNames) > 0 ? ": " . implode(', ', array_slice($itemsNames, 0, 3)) : "";
            $libelle = "Réapprovisionnement stock" . $detailStr;

            // Débit 601 (Achats de marchandises), Crédit 571 (Caisse)
            $lignes = [
                [
                    'numero' => '601', // Achats de marchandises
                    'debit' => $totalAchats,
                    'credit' => 0,
                    'libelle' => $libelle,
                ],
                [
                    'numero' => '571', // Caisse
                    'debit' => 0,
                    'credit' => $totalAchats,
                    'libelle' => $libelle,
                ],
            ];

            $this->createEcriture(
                $boutiqueId,
                'AC',
                $date,
                $libelle,
                $lignes,
                'Reappro',
                null,
                $userId
            );
        } catch (\Exception $e) {
            Log::error("Erreur ComptaService::enregistrerReappro: " . $e->getMessage(), [
                'boutique_id' => $boutiqueId,
                'total' => $totalAchats ?? 0,
            ]);
        }
    }

    /**
     * Enregistrer un ajustement d'inventaire ou écart de stock
     */
    public function enregistrerAjustementStock(int $boutiqueId, string $libelle, float $montant, string $sens = 'perte', ?int $userId = null): void
    {
        try {
            if ($montant <= 0) return;

            $date = date('Y-m-d');

            if ($sens === 'perte' || $sens === 'manquant') {
                // Perte / Manquant sur stock : Débit 603 (Variation stocks) / Crédit 311 (Marchandises)
                $lignes = [
                    [
                        'numero' => '603', // Variation des stocks de marchandises
                        'debit' => $montant,
                        'credit' => 0,
                        'libelle' => $libelle . " (Perte/Manquant)",
                    ],
                    [
                        'numero' => '311', // Marchandises
                        'debit' => 0,
                        'credit' => $montant,
                        'libelle' => $libelle,
                    ],
                ];
            } else {
                // Surplus d'inventaire : Débit 311 (Marchandises) / Crédit 603 (Variation stocks)
                $lignes = [
                    [
                        'numero' => '311', // Marchandises
                        'debit' => $montant,
                        'credit' => 0,
                        'libelle' => $libelle,
                    ],
                    [
                        'numero' => '603', // Variation des stocks de marchandises
                        'debit' => 0,
                        'credit' => $montant,
                        'libelle' => $libelle . " (Surplus)",
                    ],
                ];
            }

            $this->createEcriture(
                $boutiqueId,
                'OD',
                $date,
                $libelle,
                $lignes,
                'InventaireAjustement',
                null,
                $userId
            );
        } catch (\Exception $e) {
            Log::error("Erreur ComptaService::enregistrerAjustementStock: " . $e->getMessage(), [
                'boutique_id' => $boutiqueId,
                'montant' => $montant,
            ]);
        }
    }

    /**
     * Synchroniser tout l'historique non comptabilisé d'une boutique (Ventes, Dépenses, Règlements)
     */
    public function synchroniserHistorique(int $boutiqueId): array
    {
        $ventesSync = 0;
        $depensesSync = 0;
        $paiementsSync = 0;

        // 1. Ventes non encore comptabilisées
        $ventes = Vente::where('boutique_id', $boutiqueId)
            ->whereIn('statut', ['validee', 'payee', 'credit', 'terminee'])
            ->whereNotIn('id', function($q) {
                $q->select('source_id')
                  ->from('ecritures_comptables')
                  ->where('source_type', 'Vente')
                  ->whereNotNull('source_id');
            })
            ->get();

        foreach ($ventes as $v) {
            $this->enregistrerVente($v);
            $ventesSync++;
        }

        // 2. Dépenses non encore comptabilisées
        $depenses = Expense::where('boutique_id', $boutiqueId)
            ->whereNotIn('id', function($q) {
                $q->select('source_id')
                  ->from('ecritures_comptables')
                  ->where('source_type', 'Expense')
                  ->whereNotNull('source_id');
            })
            ->get();

        foreach ($depenses as $d) {
            $this->enregistrerDepense($d);
            $depensesSync++;
        }

        // 3. Paiements de crédits non encore comptabilisés
        $paiements = PaiementCredit::where('boutique_id', $boutiqueId)
            ->whereNotIn('id', function($q) {
                $q->select('source_id')
                  ->from('ecritures_comptables')
                  ->where('source_type', 'PaiementCredit')
                  ->whereNotNull('source_id');
            })
            ->get();

        foreach ($paiements as $p) {
            $this->enregistrerPaiementCredit($p);
            $paiementsSync++;
        }

        return [
            'ventes_synchronisees' => $ventesSync,
            'depenses_synchronisees' => $depensesSync,
            'paiements_credits_synchronises' => $paiementsSync,
            'total_synchronise' => ($ventesSync + $depensesSync + $paiementsSync),
            'message' => 'Toutes les opérations ont été synchronisées avec succès dans les journaux SYSCOHADA.'
        ];
    }

    /**
     * Générer la Balance Générale SYSCOHADA (6 colonnes : Cumul Débit, Cumul Crédit, Solde Débiteur, Solde Créditeur)
     * Supporte un établissement (int) ou un périmètre groupe (array) avec élimination optionnelle des comptes interco (185).
     */
    public function getBalanceGenerale(int|array $boutiqueScope, ?string $dateDebut = null, ?string $dateFin = null, bool $eliminerInterco = false): array
    {
        $isArrayScope = is_array($boutiqueScope);
        $ids = $isArrayScope
            ? array_values(array_unique(array_filter(array_map('intval', $boutiqueScope))))
            : [(int) $boutiqueScope];

        if (empty($ids)) {
            $ids = [0];
        }

        $mouvementsQuery = DB::table('lignes_ecritures as l')
            ->join('ecritures_comptables as e', 'e.id', '=', 'l.ecriture_id')
            ->join('comptes_comptables as c', 'c.id', '=', 'l.compte_id')
            ->whereIn('e.boutique_id', $ids)
            ->where('e.statut', '=', 'validee');

        if ($eliminerInterco) {
            $mouvementsQuery->where('c.numero', 'not like', '185%');
        }
        if ($dateDebut) {
            $mouvementsQuery->where('e.date_ecriture', '>=', $dateDebut);
        }
        if ($dateFin) {
            $mouvementsQuery->where('e.date_ecriture', '<=', $dateFin);
        }

        $rows = $mouvementsQuery
            ->select(
                'c.numero',
                DB::raw('MIN(c.id) as compte_id'),
                DB::raw('MAX(c.libelle) as libelle'),
                DB::raw('MAX(c.classe) as classe'),
                DB::raw('MAX(c.type) as type'),
                DB::raw('COALESCE(SUM(l.debit), 0) as total_debit'),
                DB::raw('COALESCE(SUM(l.credit), 0) as total_credit')
            )
            ->groupBy('c.numero')
            ->orderBy('c.numero', 'asc')
            ->get();

        $balance = [];
        $sumDebit = 0;
        $sumCredit = 0;
        $sumSoldeDebiteur = 0;
        $sumSoldeCrediteur = 0;

        foreach ($rows as $row) {
            $debit = (float) $row->total_debit;
            $credit = (float) $row->total_credit;

            if ($debit > 0 || $credit > 0) {
                $diff = $debit - $credit;
                $soldeDebiteur = $diff > 0 ? $diff : 0;
                $soldeCrediteur = $diff < 0 ? abs($diff) : 0;

                $balance[] = [
                    'compte_id' => (int) $row->compte_id,
                    'numero' => $row->numero,
                    'libelle' => $row->libelle,
                    'classe' => (int) $row->classe,
                    'type' => $row->type,
                    'total_debit' => $debit,
                    'total_credit' => $credit,
                    'solde_debiteur' => $soldeDebiteur,
                    'solde_crediteur' => $soldeCrediteur,
                ];

                $sumDebit += $debit;
                $sumCredit += $credit;
                $sumSoldeDebiteur += $soldeDebiteur;
                $sumSoldeCrediteur += $soldeCrediteur;
            }
        }

        return [
            'comptes' => $balance,
            'totaux' => [
                'total_debit' => $sumDebit,
                'total_credit' => $sumCredit,
                'total_solde_debiteur' => $sumSoldeDebiteur,
                'total_solde_crediteur' => $sumSoldeCrediteur,
                'is_equilibree' => abs($sumDebit - $sumCredit) < 0.01 && abs($sumSoldeDebiteur - $sumSoldeCrediteur) < 0.01,
            ],
            'periode' => [
                'debut' => $dateDebut,
                'fin' => $dateFin,
            ],
            'scope' => $isArrayScope ? 'groupe' : 'boutique',
            'eliminer_interco' => $eliminerInterco,
        ];
    }

    /**
     * Générer le Grand Livre SYSCOHADA (mouvements compte par compte avec solde progressif et report à nouveau)
     */
    public function getGrandLivre(int|array $boutiqueScope, ?string $dateDebut = null, ?string $dateFin = null, ?int $compteId = null, bool $eliminerInterco = false): array
    {
        $isArrayScope = is_array($boutiqueScope);
        $ids = $isArrayScope
            ? array_values(array_unique(array_filter(array_map('intval', $boutiqueScope))))
            : [(int) $boutiqueScope];

        if (empty($ids)) {
            $ids = [0];
        }

        $targetNumero = null;
        if ($compteId) {
            $refCompte = CompteComptable::find($compteId);
            $targetNumero = $refCompte?->numero;
        }

        $query = LigneEcriture::with(['ecriture.journal', 'ecriture.boutique:id,nom', 'compte'])
            ->join('ecritures_comptables', 'ecritures_comptables.id', '=', 'lignes_ecritures.ecriture_id')
            ->join('comptes_comptables', 'comptes_comptables.id', '=', 'lignes_ecritures.compte_id')
            ->whereIn('ecritures_comptables.boutique_id', $ids)
            ->where('ecritures_comptables.statut', 'validee');

        if ($dateDebut) {
            $query->where('ecritures_comptables.date_ecriture', '>=', $dateDebut);
        }
        if ($dateFin) {
            $query->where('ecritures_comptables.date_ecriture', '<=', $dateFin);
        }
        if ($eliminerInterco) {
            $query->where('comptes_comptables.numero', 'not like', '185%');
        }
        if ($targetNumero) {
            $query->where('comptes_comptables.numero', $targetNumero);
        } elseif ($compteId) {
            $query->where('lignes_ecritures.compte_id', $compteId);
        }

        $lignes = $query
            ->orderBy('comptes_comptables.numero', 'asc')
            ->orderBy('ecritures_comptables.date_ecriture', 'asc')
            ->orderBy('ecritures_comptables.id', 'asc')
            ->select('lignes_ecritures.*')
            ->get();

        $grandLivre = [];
        $grouped = $lignes->groupBy(fn ($m) => $m->compte?->numero ?? ('#' . $m->compte_id));

        foreach ($grouped as $numero => $mouvements) {
            $compte = $mouvements->first()->compte;
            if (!$compte) {
                continue;
            }

            // Calcul du Solde Initial / Report à nouveau si un filtre date_debut est appliqué
            $soldeInitial = 0;
            if ($dateDebut) {
                $mvtAvant = DB::table('lignes_ecritures as l')
                    ->join('ecritures_comptables as e', 'e.id', '=', 'l.ecriture_id')
                    ->join('comptes_comptables as c', 'c.id', '=', 'l.compte_id')
                    ->whereIn('e.boutique_id', $ids)
                    ->where('e.statut', '=', 'validee')
                    ->where('e.date_ecriture', '<', $dateDebut)
                    ->where('c.numero', '=', $compte->numero)
                    ->select(
                        DB::raw('COALESCE(SUM(l.debit), 0) as total_deb'),
                        DB::raw('COALESCE(SUM(l.credit), 0) as total_cred')
                    )
                    ->first();

                if ($mvtAvant) {
                    $soldeInitial = (float) ($mvtAvant->total_deb - $mvtAvant->total_cred);
                }
            }

            $solde = $soldeInitial;
            $mouvementsArray = [];

            if ($soldeInitial != 0) {
                $mouvementsArray[] = [
                    'id' => 0,
                    'date' => $dateDebut,
                    'numero_piece' => 'RAN',
                    'journal' => 'RAN',
                    'libelle' => 'Report à nouveau (Solde initial)',
                    'debit' => $soldeInitial > 0 ? $soldeInitial : 0,
                    'credit' => $soldeInitial < 0 ? abs($soldeInitial) : 0,
                    'solde_progressif' => $solde,
                ];
            }

            foreach ($mouvements as $m) {
                $debit = (float) $m->debit;
                $credit = (float) $m->credit;
                $solde += ($debit - $credit);

                $dateEcr = $m->ecriture->date_ecriture ? Carbon::parse($m->ecriture->date_ecriture)->format('Y-m-d') : date('Y-m-d');
                $etabSuffix = ($isArrayScope && $m->ecriture->boutique) ? ' [' . $m->ecriture->boutique->nom . ']' : '';

                $mouvementsArray[] = [
                    'id' => $m->id,
                    'date' => $dateEcr,
                    'numero_piece' => $m->ecriture->numero_piece,
                    'journal' => $m->ecriture->journal->code ?? 'OD',
                    'libelle' => ($m->libelle ?: $m->ecriture->libelle) . $etabSuffix,
                    'lettrage_code' => $m->lettrage_code,
                    'rapprochee' => (bool) $m->rapprochee,
                    'debit' => $debit,
                    'credit' => $credit,
                    'solde_progressif' => $solde,
                ];
            }

            $grandLivre[] = [
                'compte' => [
                    'id' => $compte->id,
                    'numero' => $compte->numero,
                    'libelle' => $compte->libelle,
                    'classe' => $compte->classe,
                ],
                'solde_initial' => $soldeInitial,
                'total_debit' => $mouvements->sum('debit') + ($soldeInitial > 0 ? $soldeInitial : 0),
                'total_credit' => $mouvements->sum('credit') + ($soldeInitial < 0 ? abs($soldeInitial) : 0),
                'solde_final' => $solde,
                'mouvements' => $mouvementsArray,
            ];
        }

        return $grandLivre;
    }

    /**
     * Calcul des Soldes Intermédiaires de Gestion (SIG) SYSCOHADA à partir de la Balance.
     */
    public function computeSigFromBalance(array $balance): array
    {
        $ventesMarchandises = 0.0; // 701
        $autresVentes = 0.0; // 70x != 701
        $achatsMarchandises = 0.0; // 601, 611
        $variationStocks = 0.0; // 603 (solde débiteur - créditeur)
        $autresAchatsServices = 0.0; // 60x(!601,603), 61x(!611), 62x, 63x
        $impotsTaxes = 0.0; // 64x
        $autresProduitsExpl = 0.0; // 71x-75x, 781
        $autresChargesExpl = 0.0; // 65x
        $chargesPersonnel = 0.0; // 66x
        $dotationsAmort = 0.0; // 68x, 69x
        $produitsFinanciers = 0.0; // 77x
        $chargesFinancieres = 0.0; // 67x
        $produitsHao = 0.0; // 82, 84, 86, 88
        $chargesHao = 0.0; // 81, 83, 85, 87, 89

        foreach ($balance['comptes'] ?? [] as $c) {
            $num = (string) ($c['numero'] ?? '');
            $soldeCred = (float) ($c['solde_crediteur'] ?? 0) - (float) ($c['solde_debiteur'] ?? 0);
            $soldeDeb = -$soldeCred;

            if (str_starts_with($num, '701')) {
                $ventesMarchandises += $soldeCred;
            } elseif (str_starts_with($num, '70')) {
                $autresVentes += $soldeCred;
            } elseif (str_starts_with($num, '601') || str_starts_with($num, '611')) {
                $achatsMarchandises += $soldeDeb;
            } elseif (str_starts_with($num, '603')) {
                $variationStocks += $soldeDeb;
            } elseif (str_starts_with($num, '60') || str_starts_with($num, '61') || str_starts_with($num, '62') || str_starts_with($num, '63')) {
                $autresAchatsServices += $soldeDeb;
            } elseif (str_starts_with($num, '64')) {
                $impotsTaxes += $soldeDeb;
            } elseif (str_starts_with($num, '65')) {
                $autresChargesExpl += $soldeDeb;
            } elseif (str_starts_with($num, '66')) {
                $chargesPersonnel += $soldeDeb;
            } elseif (str_starts_with($num, '68') || str_starts_with($num, '69')) {
                $dotationsAmort += $soldeDeb;
            } elseif (str_starts_with($num, '77')) {
                $produitsFinanciers += $soldeCred;
            } elseif (str_starts_with($num, '67')) {
                $chargesFinancieres += $soldeDeb;
            } elseif (preg_match('/^7[1-689]/', $num)) {
                $autresProduitsExpl += $soldeCred;
            } elseif (preg_match('/^8[2468]/', $num)) {
                $produitsHao += $soldeCred;
            } elseif (preg_match('/^8[13579]/', $num)) {
                $chargesHao += $soldeDeb;
            }
        }

        $caTotal = round($ventesMarchandises + $autresVentes, 2);
        $coutAchatMarchandisesVendues = round($achatsMarchandises + $variationStocks, 2);
        $margeCommerciale = round($ventesMarchandises - $coutAchatMarchandisesVendues, 2);
        $valeurAjoutee = round($margeCommerciale + $autresVentes + $autresProduitsExpl - $autresAchatsServices - $impotsTaxes - $autresChargesExpl, 2);
        $ebe = round($valeurAjoutee - $chargesPersonnel, 2);
        $resultatExploitation = round($ebe - $dotationsAmort, 2);
        $resultatFinancier = round($produitsFinanciers - $chargesFinancieres, 2);
        $resultatActivitesOrdinaires = round($resultatExploitation + $resultatFinancier, 2);
        $resultatHao = round($produitsHao - $chargesHao, 2);
        $resultatNet = round($resultatActivitesOrdinaires + $resultatHao, 2);

        return [
            'chiffre_affaires' => $caTotal,
            'ventes_marchandises' => round($ventesMarchandises, 2),
            'cout_achat_marchandises_vendues' => $coutAchatMarchandisesVendues,
            'marge_commerciale' => $margeCommerciale,
            'taux_marge_commerciale' => $ventesMarchandises > 0 ? round(($margeCommerciale / $ventesMarchandises) * 100, 2) : 0,
            'consommations_intermediaires' => round($autresAchatsServices + $impotsTaxes + $autresChargesExpl, 2),
            'valeur_ajoutee' => $valeurAjoutee,
            'charges_personnel' => round($chargesPersonnel, 2),
            'ebe' => $ebe,
            'taux_ebe' => $caTotal > 0 ? round(($ebe / $caTotal) * 100, 2) : 0,
            'dotations_amortissements' => round($dotationsAmort, 2),
            'resultat_exploitation' => $resultatExploitation,
            'resultat_financier' => $resultatFinancier,
            'resultat_activites_ordinaires' => $resultatActivitesOrdinaires,
            'resultat_hao' => $resultatHao,
            'resultat_net' => $resultatNet,
            'taux_marge_nette' => $caTotal > 0 ? round(($resultatNet / $caTotal) * 100, 2) : 0,
        ];
    }

    /**
     * Générer le Compte de Résultat SYSCOHADA (Produits Classe 7 - Charges Classe 6 + SIG)
     */
    public function getCompteResultat(int|array $boutiqueScope, ?string $dateDebut = null, ?string $dateFin = null, bool $eliminerInterco = false): array
    {
        $balance = $this->getBalanceGenerale($boutiqueScope, $dateDebut, $dateFin, $eliminerInterco);

        $charges = [];
        $produits = [];
        $totalCharges = 0;
        $totalProduits = 0;

        foreach ($balance['comptes'] as $c) {
            if ($c['classe'] == 6) { // Charges
                $montant = $c['solde_debiteur'] - $c['solde_crediteur'];
                if ($montant != 0) {
                    $charges[] = [
                        'numero' => $c['numero'],
                        'libelle' => $c['libelle'],
                        'montant' => $montant,
                    ];
                    $totalCharges += $montant;
                }
            } elseif ($c['classe'] == 7) { // Produits
                $montant = $c['solde_crediteur'] - $c['solde_debiteur'];
                if ($montant != 0) {
                    $produits[] = [
                        'numero' => $c['numero'],
                        'libelle' => $c['libelle'],
                        'montant' => $montant,
                    ];
                    $totalProduits += $montant;
                }
            }
        }

        $resultatNet = $totalProduits - $totalCharges;
        $sig = $this->computeSigFromBalance($balance);

        return [
            'periode' => [
                'debut' => $dateDebut,
                'fin' => $dateFin,
            ],
            'charges' => $charges,
            'produits' => $produits,
            'total_charges' => $totalCharges,
            'total_produits' => $totalProduits,
            'resultat_net' => $resultatNet,
            'statut_resultat' => $resultatNet >= 0 ? 'Bénéfice' : 'Perte',
            'sig' => $sig,
        ];
    }

    /**
     * Récupérer la liste des écritures pour le journal général avec filtres
     */
    public function getJournalEcritures(int|array $boutiqueScope, ?int $journalId = null, ?string $dateDebut = null, ?string $dateFin = null, ?string $search = null)
    {
        $ids = is_array($boutiqueScope)
            ? array_values(array_unique(array_filter(array_map('intval', $boutiqueScope))))
            : [(int) $boutiqueScope];

        $query = EcritureComptable::with(['journal', 'lignes.compte', 'user', 'boutique:id,nom'])
            ->whereIn('boutique_id', !empty($ids) ? $ids : [0]);

        if ($journalId) {
            $query->where('journal_id', $journalId);
        }

        if ($dateDebut) {
            $query->where('date_ecriture', '>=', $dateDebut);
        }

        if ($dateFin) {
            $query->where('date_ecriture', '<=', $dateFin);
        }

        if ($search) {
            $query->where(function ($q) use ($search) {
                $q->where('numero_piece', 'like', "%{$search}%")
                  ->orWhere('libelle', 'like', "%{$search}%");
            });
        }

        return $query->orderBy('date_ecriture', 'asc')
            ->orderBy('id', 'asc')
            ->get();
    }

    /**
     * Générer le Bilan Comptable SYSCOHADA (Actif / Passif)
     */
    public function getBilan(int|array $boutiqueScope, ?string $dateDebut = null, ?string $dateFin = null, bool $eliminerInterco = false): array
    {
        $balance = $this->getBalanceGenerale($boutiqueScope, $dateDebut, $dateFin, $eliminerInterco);
        $compteResultat = $this->getCompteResultat($boutiqueScope, $dateDebut, $dateFin, $eliminerInterco);

        $actifImmobilise = [];
        $actifCirculant = [];
        $tresorerieActif = [];
        $capitauxPropres = [];
        $passifCirculant = [];
        $tresoreriePassif = [];

        $totalActif = 0;
        $totalPassif = 0;

        foreach ($balance['comptes'] as $c) {
            $classe = (int) $c['classe'];
            $soldeDeb = $c['solde_debiteur'];
            $soldeCred = $c['solde_crediteur'];
            $soldeNet = $soldeDeb - $soldeCred;

            if ($classe === 2) { // Immobilisations (brutes ou amortissements en déduction)
                if ($soldeNet != 0) {
                    $actifImmobilise[] = ['numero' => $c['numero'], 'libelle' => $c['libelle'], 'net' => $soldeNet];
                    $totalActif += $soldeNet;
                }
            } elseif ($classe === 3) { // Stocks
                if ($soldeNet > 0) {
                    $actifCirculant[] = ['numero' => $c['numero'], 'libelle' => $c['libelle'], 'net' => $soldeNet];
                    $totalActif += $soldeNet;
                }
            } elseif ($classe === 4) { // Tiers
                if ($soldeNet > 0) {
                    $actifCirculant[] = ['numero' => $c['numero'], 'libelle' => $c['libelle'], 'net' => $soldeNet];
                    $totalActif += $soldeNet;
                } elseif ($soldeNet < 0) {
                    $passifCirculant[] = ['numero' => $c['numero'], 'libelle' => $c['libelle'], 'net' => abs($soldeNet)];
                    $totalPassif += abs($soldeNet);
                }
            } elseif ($classe === 5) { // Trésorerie
                if ($soldeNet > 0) {
                    $tresorerieActif[] = ['numero' => $c['numero'], 'libelle' => $c['libelle'], 'net' => $soldeNet];
                    $totalActif += $soldeNet;
                } elseif ($soldeNet < 0) {
                    $tresoreriePassif[] = ['numero' => $c['numero'], 'libelle' => $c['libelle'], 'net' => abs($soldeNet)];
                    $totalPassif += abs($soldeNet);
                }
            } elseif ($classe === 1) { // Capitaux propres
                $soldeCap = $soldeCred - $soldeDeb;
                if ($soldeCap != 0) {
                    $capitauxPropres[] = ['numero' => $c['numero'], 'libelle' => $c['libelle'], 'net' => $soldeCap];
                    $totalPassif += $soldeCap;
                }
            }
        }

        // Ajouter le résultat net dans les capitaux propres
        $resultatNet = $compteResultat['resultat_net'];
        $capitauxPropres[] = [
            'numero' => '13',
            'libelle' => 'Résultat Net de l\'exercice (' . $compteResultat['statut_resultat'] . ')',
            'net' => $resultatNet,
        ];
        $totalPassif += $resultatNet;

        return [
            'periode' => ['debut' => $dateDebut, 'fin' => $dateFin],
            'actif' => [
                'immobilise' => $actifImmobilise,
                'circulant' => $actifCirculant,
                'tresorerie' => $tresorerieActif,
                'total' => $totalActif,
            ],
            'passif' => [
                'capitaux' => $capitauxPropres,
                'circulant' => $passifCirculant,
                'tresorerie' => $tresoreriePassif,
                'total' => $totalPassif,
            ],
            'equilibre' => abs(round($totalActif, 2) - round($totalPassif, 2)) < 0.05,
        ];
    }

    /**
     * Enregistrer l'écriture comptable SYSCOHADA pour un achat fournisseur reçu
     * (Achats 601 + Frais d'approche 611 -> Caisse 571 / Banque 521 / Dette Fournisseur 401)
     */
    public function enregistrerAchatFournisseur(CommandeAchat $achat): void
    {
        try {
            if ((float) $achat->montant_total <= 0) {
                return;
            }

            $boutiqueId = (int) $achat->boutique_id;
            $this->ensureSyscohadaSeeded();

            // Éviter les doublons lors d'une réception déjà comptabilisée
            $dejaComptabilise = EcritureComptable::where('boutique_id', $boutiqueId)
                ->where('source_type', 'achat_fournisseur')
                ->where('source_id', $achat->id)
                ->exists();
            if ($dejaComptabilise) {
                return;
            }

            $achatsMarchandises = max(0, round((float) $achat->sous_total_ht - (float) $achat->remise, 2));
            $fraisApproche = max(0, round(
                (float) $achat->frais_transport + (float) $achat->frais_douane + (float) $achat->frais_manutention,
                2
            ));

            // Si la remise dépasse le sous-total HT (cas rarissime), absorber sur les frais d'approche
            if ((float) $achat->sous_total_ht < (float) $achat->remise && $fraisApproche > 0) {
                $excedentRemise = (float) $achat->remise - (float) $achat->sous_total_ht;
                $fraisApproche = max(0, round($fraisApproche - $excedentRemise, 2));
            }

            $totalFacture = round($achatsMarchandises + $fraisApproche, 2);
            if ($totalFacture <= 0) {
                return;
            }

            $fournisseurNom = $achat->fournisseur
                ? ($achat->fournisseur->entreprise ?: $achat->fournisseur->nom)
                : 'Fournisseur divers';

            $date = $achat->date_reception
                ? Carbon::parse($achat->date_reception)->format('Y-m-d')
                : ($achat->date_commande ? Carbon::parse($achat->date_commande)->format('Y-m-d') : date('Y-m-d'));

            $libelleBase = "Achat {$achat->reference} - {$fournisseurNom}";
            if (!empty($achat->numero_facture_fournisseur)) {
                $libelleBase .= " (Fact. {$achat->numero_facture_fournisseur})";
            }

            $lignes = [];
            if ($achatsMarchandises > 0) {
                $lignes[] = [
                    'numero' => '601', // Achats de marchandises
                    'debit' => $achatsMarchandises,
                    'credit' => 0,
                    'libelle' => $libelleBase,
                ];
            }
            if ($fraisApproche > 0) {
                $lignes[] = [
                    'numero' => '611', // Transports sur achats (transport, douane, manutention)
                    'debit' => $fraisApproche,
                    'credit' => 0,
                    'libelle' => "Frais d'approche - {$achat->reference}",
                ];
            }

            $treso = $this->resolveCompteTresorerie($achat->moyen_paiement === 'credit' ? 'especes' : $achat->moyen_paiement);
            $compteTreso = $treso['numero'];

            if ((float) $achat->montant_restant <= 0.01) {
                // Achat comptant soldé
                $lignes[] = [
                    'numero' => $compteTreso,
                    'debit' => 0,
                    'credit' => $totalFacture,
                    'libelle' => "Règlement comptant {$achat->reference} ({$treso['label']})",
                ];
            } else {
                // Achat à crédit ou mixte : constatation de la dette fournisseur (401)
                $lignes[] = [
                    'numero' => '401',
                    'debit' => 0,
                    'credit' => $totalFacture,
                    'libelle' => "Dette fournisseur - {$libelleBase}",
                ];
            }

            $this->createEcriture(
                $boutiqueId,
                'AC',
                $date,
                $libelleBase,
                $lignes,
                'achat_fournisseur',
                $achat->id,
                $achat->user_id
            );

            // Si un acompte initial a été versé sur un achat à crédit/mixte
            $montantPaye = min($totalFacture, max(0, round((float) $achat->montant_paye, 2)));
            if ((float) $achat->montant_restant > 0.01 && $montantPaye > 0) {
                $dejaAcompte = EcritureComptable::where('boutique_id', $boutiqueId)
                    ->where('source_type', 'acompte_fournisseur')
                    ->where('source_id', $achat->id)
                    ->exists();

                if (!$dejaAcompte) {
                    $journalTreso = $treso['journal'];
                    $libAcompte = "Acompte fournisseur {$achat->reference} ({$fournisseurNom} · {$treso['label']})";
                    $this->createEcriture(
                        $boutiqueId,
                        $journalTreso,
                        $date,
                        $libAcompte,
                        [
                            [
                                'numero' => '401',
                                'debit' => $montantPaye,
                                'credit' => 0,
                                'libelle' => $libAcompte,
                            ],
                            [
                                'numero' => $compteTreso,
                                'debit' => 0,
                                'credit' => $montantPaye,
                                'libelle' => $libAcompte,
                            ],
                        ],
                        'acompte_fournisseur',
                        $achat->id,
                        $achat->user_id
                    );
                }
            }
        } catch (\Exception $e) {
            Log::error("Erreur ComptaService::enregistrerAchatFournisseur: " . $e->getMessage(), [
                'commande_achat_id' => $achat->id,
            ]);
        }
    }

    /**
     * Enregistrer le règlement d'une dette fournisseur (Débit 401 / Crédit 571 ou 521)
     */
    public function enregistrerPaiementFournisseur(PaiementFournisseur $paiement, ?CommandeAchat $achat = null): void
    {
        try {
            $montant = round((float) $paiement->montant, 2);
            if ($montant <= 0) {
                return;
            }

            $boutiqueId = (int) $paiement->boutique_id;
            $this->ensureSyscohadaSeeded();

            $achatModel = $achat ?: $paiement->commandeAchat;
            $fournisseur = $paiement->fournisseur ?: $achatModel?->fournisseur;
            $fournisseurNom = $fournisseur
                ? ($fournisseur->entreprise ?: $fournisseur->nom)
                : 'Fournisseur';
            $refAchat = $achatModel?->reference ?? ('#' . $paiement->commande_achat_id);

            $treso = $this->resolveCompteTresorerie($paiement->moyen_paiement);
            $journalCode = $treso['journal'];
            $compteTreso = $treso['numero'];

            $date = $paiement->date_paiement
                ? Carbon::parse($paiement->date_paiement)->format('Y-m-d')
                : date('Y-m-d');

            $libelle = "Règlement dette fournisseur {$fournisseurNom} ({$refAchat} · {$treso['label']})";

            $this->createEcriture(
                $boutiqueId,
                $journalCode,
                $date,
                $libelle,
                [
                    [
                        'numero' => '401',
                        'debit' => $montant,
                        'credit' => 0,
                        'libelle' => $libelle,
                    ],
                    [
                        'numero' => $compteTreso,
                        'debit' => 0,
                        'credit' => $montant,
                        'libelle' => $libelle,
                    ],
                ],
                'paiement_fournisseur',
                $paiement->id,
                $paiement->user_id
            );
        } catch (\Exception $e) {
            Log::error("Erreur ComptaService::enregistrerPaiementFournisseur: " . $e->getMessage(), [
                'paiement_fournisseur_id' => $paiement->id,
            ]);
        }
    }

    /**
     * Resynchronise de façon idempotente toutes les écritures SYSCOHADA liées à un achat fournisseur
     * (601 / 611 / 401 / Trésorerie) et à l'ensemble de ses règlements après réajustement.
     *
     * @param  array<int>  $deletedPaiementIds
     */
    public function synchroniserComptaAchat(CommandeAchat $achat, array $deletedPaiementIds = []): void
    {
        $achat->loadMissing(['fournisseur', 'paiements']);
        $boutiqueId = (int) $achat->boutique_id;
        $this->ensureSyscohadaSeeded();

        $paiementsActifs = $achat->paiements
            ->filter(fn ($p) => round((float) $p->montant, 2) > 0)
            ->sortBy('id')
            ->values();

        $allPaiementIds = array_values(array_unique(array_filter(array_map(
            'intval',
            array_merge($achat->paiements->pluck('id')->all(), $deletedPaiementIds)
        ))));

        $ecritures = EcritureComptable::where('boutique_id', $boutiqueId)
            ->where(function ($q) use ($achat, $allPaiementIds) {
                $q->where(function ($sub) use ($achat) {
                    $sub->whereIn('source_type', ['achat_fournisseur', 'acompte_fournisseur'])
                        ->where('source_id', $achat->id);
                });
                if (!empty($allPaiementIds)) {
                    $q->orWhere(function ($sub) use ($allPaiementIds) {
                        $sub->where('source_type', 'paiement_fournisseur')
                            ->whereIn('source_id', $allPaiementIds);
                    });
                }
            })
            ->get();

        // Vérifier le verrouillage comptable avant toute suppression / recréation
        $dateOp = $achat->date_reception
            ? Carbon::parse($achat->date_reception)->format('Y-m-d')
            : ($achat->date_commande ? Carbon::parse($achat->date_commande)->format('Y-m-d') : date('Y-m-d'));

        try {
            $this->assertDateNonVerrouillee($boutiqueId, $dateOp);
            foreach ($ecritures as $ecriture) {
                $this->assertDateNonVerrouillee($boutiqueId, Carbon::parse($ecriture->date_ecriture)->format('Y-m-d'));
            }
            foreach ($paiementsActifs as $paiement) {
                $dp = $paiement->date_paiement
                    ? Carbon::parse($paiement->date_paiement)->format('Y-m-d')
                    : $dateOp;
                $this->assertDateNonVerrouillee($boutiqueId, $dp);
            }
        } catch (\Exception $e) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'compta' => [$e->getMessage()],
            ]);
        }

        $ecritureIds = $ecritures->pluck('id')->all();
        if (!empty($ecritureIds)) {
            LigneEcriture::whereIn('ecriture_id', $ecritureIds)->delete();
            EcritureComptable::whereIn('id', $ecritureIds)->delete();
        }

        if ($achat->statut !== 'recu') {
            return;
        }

        $achatsMarchandises = max(0, round((float) $achat->sous_total_ht - (float) $achat->remise, 2));
        $fraisApproche = max(0, round(
            (float) $achat->frais_transport + (float) $achat->frais_douane + (float) $achat->frais_manutention,
            2
        ));
        if ((float) $achat->sous_total_ht < (float) $achat->remise && $fraisApproche > 0) {
            $excedentRemise = (float) $achat->remise - (float) $achat->sous_total_ht;
            $fraisApproche = max(0, round($fraisApproche - $excedentRemise, 2));
        }

        $totalFacture = round($achatsMarchandises + $fraisApproche, 2);
        if ($totalFacture <= 0) {
            return;
        }

        $fournisseurNom = $achat->fournisseur
            ? ($achat->fournisseur->entreprise ?: $achat->fournisseur->nom)
            : 'Fournisseur divers';

        $libelleBase = "Achat {$achat->reference} - {$fournisseurNom}";
        if (!empty($achat->numero_facture_fournisseur)) {
            $libelleBase .= " (Fact. {$achat->numero_facture_fournisseur})";
        }

        $lignes = [];
        if ($achatsMarchandises > 0) {
            $lignes[] = [
                'numero' => '601',
                'debit' => $achatsMarchandises,
                'credit' => 0,
                'libelle' => $libelleBase,
            ];
        }
        if ($fraisApproche > 0) {
            $lignes[] = [
                'numero' => '611',
                'debit' => $fraisApproche,
                'credit' => 0,
                'libelle' => "Frais d'approche - {$achat->reference}",
            ];
        }

        $isSingleCashPurchase = $achat->type_paiement === 'comptant'
            && $paiementsActifs->count() <= 1
            && (float) $achat->montant_restant <= 0.01;

        if ($isSingleCashPurchase) {
            $moyen = $paiementsActifs->first()?->moyen_paiement
                ?: ($achat->moyen_paiement === 'credit' ? 'especes' : $achat->moyen_paiement);
            $treso = $this->resolveCompteTresorerie($moyen);
            $lignes[] = [
                'numero' => $treso['numero'],
                'debit' => 0,
                'credit' => $totalFacture,
                'libelle' => "Règlement comptant {$achat->reference} ({$treso['label']})",
            ];

            $this->createEcriture(
                $boutiqueId,
                'AC',
                $dateOp,
                $libelleBase,
                $lignes,
                'achat_fournisseur',
                $achat->id,
                $achat->user_id
            );
            return;
        }

        // Cas crédit, mixte ou paiements multiples : constatation dette 401 puis chaque règlement individuel
        $lignes[] = [
            'numero' => '401',
            'debit' => 0,
            'credit' => $totalFacture,
            'libelle' => "Dette fournisseur - {$libelleBase}",
        ];

        $this->createEcriture(
            $boutiqueId,
            'AC',
            $dateOp,
            $libelleBase,
            $lignes,
            'achat_fournisseur',
            $achat->id,
            $achat->user_id
        );

        foreach ($paiementsActifs as $paiement) {
            $this->enregistrerPaiementFournisseur($paiement, $achat);
        }
    }

    /**
     * Enregistrer les écritures comptables SYSCOHADA d'une fournée de boulangerie ou d'une déclaration de rassis.
     */
    public function enregistrerFournee(Fournee $fournee): void
    {
        try {
            if ($fournee->statut === 'annulee') {
                return;
            }

            $exists = EcritureComptable::where('source_type', 'Fournee')
                ->where('source_id', $fournee->id)
                ->exists();
            if ($exists) {
                return;
            }

            $boutiqueId = (int) $fournee->boutique_id;
            $this->ensureSyscohadaSeeded();
            $fournee->loadMissing('lignes.produit');

            $date = $fournee->date_fournee
                ? Carbon::parse($fournee->date_fournee)->format('Y-m-d')
                : date('Y-m-d');

            if ($fournee->type_operation === 'production') {
                $coutProduction = 0.0;
                foreach ($fournee->lignes as $ligne) {
                    $coutProduction += ((float) $ligne->quantite * (float) $ligne->cout_unitaire);
                }
                $coutProduction = round($coutProduction, 2);
                $coutMatieres = round((float) ($fournee->cout_matieres ?? 0), 2);
                if ($coutProduction <= 0 && $coutMatieres > 0) {
                    $coutProduction = $coutMatieres;
                }

                if ($coutProduction > 0) {
                    $libelleProd = "Production fournil {$fournee->reference} ({$fournee->creneau})";
                    $this->createEcriture(
                        $boutiqueId,
                        'OD',
                        $date,
                        $libelleProd,
                        [
                            [
                                'numero' => '311',
                                'debit' => $coutProduction,
                                'credit' => 0,
                                'libelle' => $libelleProd,
                            ],
                            [
                                'numero' => '603',
                                'debit' => 0,
                                'credit' => $coutProduction,
                                'libelle' => $libelleProd,
                            ],
                        ],
                        'Fournee',
                        $fournee->id,
                        $fournee->user_id
                    );
                }

                if ($coutMatieres > 0) {
                    $libelleMat = "Matières premières fournée {$fournee->reference}";
                    $this->createEcriture(
                        $boutiqueId,
                        'AC',
                        $date,
                        $libelleMat,
                        [
                            [
                                'numero' => '601',
                                'debit' => $coutMatieres,
                                'credit' => 0,
                                'libelle' => $libelleMat,
                            ],
                            [
                                'numero' => '571',
                                'debit' => 0,
                                'credit' => $coutMatieres,
                                'libelle' => $libelleMat,
                            ],
                        ],
                        'FourneeMatieres',
                        $fournee->id,
                        $fournee->user_id
                    );
                }
            } else {
                $montantPerte = 0.0;
                foreach ($fournee->lignes as $ligne) {
                    $pu = (float) $ligne->cout_unitaire > 0
                        ? (float) $ligne->cout_unitaire
                        : (float) $ligne->prix_vente_unitaire;
                    $montantPerte += ((float) $ligne->quantite * $pu);
                }
                $montantPerte = round($montantPerte, 2);

                if ($montantPerte > 0) {
                    $libelleRassis = "Rassis / Invendus {$fournee->reference} ({$fournee->creneau})";
                    $this->createEcriture(
                        $boutiqueId,
                        'OD',
                        $date,
                        $libelleRassis,
                        [
                            [
                                'numero' => '603',
                                'debit' => $montantPerte,
                                'credit' => 0,
                                'libelle' => $libelleRassis,
                            ],
                            [
                                'numero' => '311',
                                'debit' => 0,
                                'credit' => $montantPerte,
                                'libelle' => $libelleRassis,
                            ],
                        ],
                        'Fournee',
                        $fournee->id,
                        $fournee->user_id
                    );
                }
            }
        } catch (\Exception $e) {
            Log::error("Erreur ComptaService::enregistrerFournee: " . $e->getMessage(), [
                'fournee_id' => $fournee->id,
            ]);
        }
    }

    /**
     * Contre-passe automatiquement les écritures comptables lors de l'annulation d'une fournée.
     */
    public function enregistrerAnnulationFournee(Fournee $fournee): void
    {
        try {
            $already = EcritureComptable::where('source_type', 'AnnulationFournee')
                ->where('source_id', $fournee->id)
                ->exists();
            if ($already) {
                return;
            }

            $originals = EcritureComptable::with(['lignes.compte', 'journal'])
                ->where('boutique_id', $fournee->boutique_id)
                ->whereIn('source_type', ['Fournee', 'FourneeMatieres'])
                ->where('source_id', $fournee->id)
                ->get();

            if ($originals->isEmpty()) {
                return;
            }

            $date = date('Y-m-d');
            foreach ($originals as $orig) {
                $lignes = [];
                foreach ($orig->lignes as $l) {
                    $numero = $l->compte?->numero;
                    if (!$numero) {
                        continue;
                    }
                    $lignes[] = [
                        'numero' => $numero,
                        'debit' => round((float) $l->credit, 2),
                        'credit' => round((float) $l->debit, 2),
                        'libelle' => "Extourne " . $l->libelle,
                    ];
                }

                if (empty($lignes)) {
                    continue;
                }

                $journalCode = $orig->journal?->code ?: 'OD';
                $this->createEcriture(
                    (int) $fournee->boutique_id,
                    $journalCode,
                    $date,
                    "Extourne / Annulation " . $orig->libelle,
                    $lignes,
                    'AnnulationFournee',
                    $fournee->id,
                    $fournee->annulee_par ?? $fournee->user_id
                );
            }
        } catch (\Exception $e) {
            Log::error("Erreur ComptaService::enregistrerAnnulationFournee: " . $e->getMessage(), [
                'fournee_id' => $fournee->id,
            ]);
        }
    }

    /**
     * S'assure que le compte de liaison inter-établissements SYSCOHADA (185)
     * et le compte Variation de stocks (6031) existent.
     */
    protected function ensureCompteInterEtablissement(): void
    {
        $this->ensureSyscohadaSeeded();

        CompteComptable::firstOrCreate(
            ['numero' => '185', 'boutique_id' => null],
            [
                'libelle' => 'Comptes permanents non bloqués des établissements et succursales',
                'classe' => 1,
                'type' => 'passif',
                'sens_normal' => 'credit',
                'is_system' => true,
                'is_active' => true,
            ]
        );

        CompteComptable::firstOrCreate(
            ['numero' => '6031', 'boutique_id' => null],
            [
                'libelle' => 'Variations des stocks de marchandises',
                'classe' => 6,
                'type' => 'charge',
                'sens_normal' => 'debit',
                'is_system' => true,
                'is_active' => true,
            ]
        );
    }

    /**
     * Comptabilise l'expédition de marchandises vers un autre établissement du groupe :
     * Côté expéditeur : Débit 185 (Liaison) / Crédit 311 (Marchandises).
     */
    public function enregistrerTransfertSortant(Transfert $transfert): void
    {
        try {
            $valeur = round((float) $transfert->valeur_totale, 2);
            if ($valeur <= 0) {
                return;
            }

            $already = EcritureComptable::where('boutique_id', $transfert->boutique_source_id)
                ->where('source_type', 'TransfertSortant')
                ->where('source_id', $transfert->id)
                ->exists();
            if ($already) {
                return;
            }

            $this->ensureCompteInterEtablissement();
            $transfert->loadMissing('boutiqueDest');
            $destNom = $transfert->boutiqueDest?->nom ?: ('Établissement #' . $transfert->boutique_dest_id);
            $date = $transfert->date_expedition?->format('Y-m-d') ?: ($transfert->date_transfert?->format('Y-m-d') ?: date('Y-m-d'));

            $this->createEcriture(
                (int) $transfert->boutique_source_id,
                'OD',
                $date,
                "Transfert sortant {$transfert->numero_transfert} vers {$destNom}",
                [
                    [
                        'numero' => '185',
                        'debit' => $valeur,
                        'credit' => 0,
                        'libelle' => "Créance liaison inter-établissement ({$destNom})",
                    ],
                    [
                        'numero' => '311',
                        'debit' => 0,
                        'credit' => $valeur,
                        'libelle' => "Sortie stock marchandises ({$transfert->numero_transfert})",
                    ],
                ],
                'TransfertSortant',
                $transfert->id,
                $transfert->valide_expedition_user_id ?? $transfert->user_id
            );
        } catch (\Exception $e) {
            Log::error("Erreur ComptaService::enregistrerTransfertSortant: " . $e->getMessage(), [
                'transfert_id' => $transfert->id,
            ]);
        }
    }

    /**
     * Comptabilise la réception de marchandises par l'établissement destinataire :
     * Débit 311 (valeur reçue) [+ Débit 6031 si écart/perte en transit] / Crédit 185 (valeur expédiée).
     */
    public function enregistrerTransfertEntrant(Transfert $transfert, float $valeurRecue, float $valeurEcart = 0): void
    {
        try {
            $recu = max(0, round($valeurRecue, 2));
            $ecart = max(0, round($valeurEcart, 2));
            $totalCredit = round($recu + $ecart, 2);
            if ($totalCredit <= 0) {
                return;
            }

            $already = EcritureComptable::where('boutique_id', $transfert->boutique_dest_id)
                ->where('source_type', 'TransfertEntrant')
                ->where('source_id', $transfert->id)
                ->exists();
            if ($already) {
                return;
            }

            $this->ensureCompteInterEtablissement();
            $transfert->loadMissing('boutiqueSource');
            $sourceNom = $transfert->boutiqueSource?->nom ?: ('Établissement #' . $transfert->boutique_source_id);
            $date = $transfert->date_reception?->format('Y-m-d') ?: date('Y-m-d');

            $lignes = [];
            if ($recu > 0) {
                $lignes[] = [
                    'numero' => '311',
                    'debit' => $recu,
                    'credit' => 0,
                    'libelle' => "Entrée stock marchandises ({$transfert->numero_transfert})",
                ];
            }
            if ($ecart > 0) {
                $lignes[] = [
                    'numero' => '6031',
                    'debit' => $ecart,
                    'credit' => 0,
                    'libelle' => "Écart / manquant en transit ({$transfert->numero_transfert})",
                ];
            }
            $lignes[] = [
                'numero' => '185',
                'debit' => 0,
                'credit' => $totalCredit,
                'libelle' => "Dette liaison inter-établissement ({$sourceNom})",
            ];

            $this->createEcriture(
                (int) $transfert->boutique_dest_id,
                'OD',
                $date,
                "Réception transfert {$transfert->numero_transfert} depuis {$sourceNom}",
                $lignes,
                'TransfertEntrant',
                $transfert->id,
                $transfert->recepteur_user_id ?? $transfert->user_id
            );
        } catch (\Exception $e) {
            Log::error("Erreur ComptaService::enregistrerTransfertEntrant: " . $e->getMessage(), [
                'transfert_id' => $transfert->id,
            ]);
        }
    }

    /**
     * Contre-passe l'écriture sortante côté source lorsqu'un transfert en transit est annulé.
     */
    public function enregistrerAnnulationTransfertSortant(Transfert $transfert): void
    {
        try {
            $valeur = round((float) $transfert->valeur_totale, 2);
            if ($valeur <= 0) {
                return;
            }

            $already = EcritureComptable::where('boutique_id', $transfert->boutique_source_id)
                ->where('source_type', 'AnnulationTransfertSortant')
                ->where('source_id', $transfert->id)
                ->exists();
            if ($already) {
                return;
            }

            $this->ensureCompteInterEtablissement();
            $date = date('Y-m-d');

            $this->createEcriture(
                (int) $transfert->boutique_source_id,
                'OD',
                $date,
                "Annulation transfert en transit {$transfert->numero_transfert}",
                [
                    [
                        'numero' => '311',
                        'debit' => $valeur,
                        'credit' => 0,
                        'libelle' => "Réintégration stock marchandises ({$transfert->numero_transfert})",
                    ],
                    [
                        'numero' => '185',
                        'debit' => 0,
                        'credit' => $valeur,
                        'libelle' => "Extourne liaison inter-établissement ({$transfert->numero_transfert})",
                    ],
                ],
                'AnnulationTransfertSortant',
                $transfert->id,
                Auth::id() ?? $transfert->user_id
            );
        } catch (\Exception $e) {
            Log::error("Erreur ComptaService::enregistrerAnnulationTransfertSortant: " . $e->getMessage(), [
                'transfert_id' => $transfert->id,
            ]);
        }
    }
}