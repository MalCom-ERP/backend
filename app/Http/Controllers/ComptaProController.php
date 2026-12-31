<?php

namespace App\Http\Controllers;

use App\Models\Annee;
use App\Models\Boutique;
use App\Models\ComptaAuditLog;
use App\Models\EcritureComptable;
use App\Models\ExerciceComptable;
use App\Models\Immobilisation;
use App\Models\SalaireComptable;
use App\Services\ComptaProService;
use App\Services\ComptaService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class ComptaProController extends Controller
{
    public function __construct(
        protected ComptaService $comptaService,
        protected ComptaProService $comptaPro
    ) {
    }

    protected function resolveScope(Request $request): array
    {
        $boutiqueId = (int) $this->getBoutiqueId();
        $scope = $request->input('scope', 'boutique');
        $eliminerInterco = $request->boolean('eliminer_interco', true);
        if ($scope === 'groupe' && $boutiqueId) {
            $b = Boutique::find($boutiqueId);
            $ids = $b ? $b->getRootBoutique()->getGroupBoutiqueIds() : [$boutiqueId];
            return ['scope' => $ids, 'boutique_id' => $boutiqueId, 'eliminer_interco' => $eliminerInterco];
        }
        return ['scope' => $boutiqueId, 'boutique_id' => $boutiqueId, 'eliminer_interco' => false];
    }

    public function sig(Request $request)
    {
        $r = $this->resolveScope($request);
        if (!$r['boutique_id']) return response()->json(['message' => 'Boutique non identifiée.'], 400);
        $bal = $this->comptaService->getBalanceGenerale($r['scope'], $request->input('date_debut'), $request->input('date_fin'), $r['eliminer_interco']);
        return response()->json($this->comptaService->computeSigFromBalance($bal), 200);
    }

    public function analytiqueGroupe(Request $request)
    {
        $boutiqueId = (int) $this->getBoutiqueId();
        if (!$boutiqueId) return response()->json(['message' => 'Boutique non identifiée.'], 400);
        $b = Boutique::findOrFail($boutiqueId);
        $ids = $b->getRootBoutique()->getGroupBoutiqueIds();
        return response()->json(
            $this->comptaPro->getAnalytiqueGroupe($ids, $request->input('date_debut'), $request->input('date_fin')),
            200
        );
    }

    public function extourner(Request $request, $id)
    {
        $boutiqueId = (int) $this->getBoutiqueId();
        if (!$boutiqueId) return response()->json(['message' => 'Boutique non identifiée.'], 400);

        $request->validate([
            'date_extourne' => 'nullable|date',
            'motif' => 'nullable|string|max:255',
        ]);

        try {
            $extourne = $this->comptaPro->extournerEcriture(
                $boutiqueId,
                (int) $id,
                $request->input('date_extourne'),
                $request->input('motif'),
                Auth::id()
            );
            return response()->json(['message' => 'Écriture extournée avec succès.', 'ecriture' => $extourne], 201);
        } catch (\Exception $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }
    }

    public function uploadPieceJointe(Request $request, $id)
    {
        $boutiqueId = (int) $this->getBoutiqueId();
        $ecriture = EcritureComptable::where('boutique_id', $boutiqueId)->findOrFail($id);

        $request->validate([
            'piece' => 'required|file|mimes:pdf,jpg,jpeg,png,webp|max:5120',
        ]);

        $path = $request->file('piece')->store("compta_pieces/{$boutiqueId}", 'public');
        $ecriture->piece_jointe_path = '/api/media/' . $path;
        $ecriture->save();

        $this->comptaPro->logAudit($boutiqueId, Auth::id(), 'UPLOAD_PIECE_JOINTE', 'EcritureComptable', $ecriture->id, ['path' => $ecriture->piece_jointe_path]);

        return response()->json(['message' => 'Pièce justificative attachée.', 'piece_jointe_path' => $ecriture->piece_jointe_path], 200);
    }

    // ─── Exercices Comptables & Clôture ──────────────────────────
    public function exercicesIndex()
    {
        $boutiqueId = (int) $this->getBoutiqueId();
        if (!$boutiqueId) return response()->json(['message' => 'Boutique non identifiée.'], 400);
        $activeYear = Annee::resolveActiveYear($boutiqueId);
        $this->comptaPro->ensureExerciceActif($boutiqueId, $activeYear);
        $exercices = ExerciceComptable::with('cloturePar:id,name')->where('boutique_id', $boutiqueId)->orderByDesc('code')->get();
        return response()->json($exercices, 200);
    }

    public function exerciceStore(Request $request)
    {
        $boutiqueId = (int) $this->getBoutiqueId();
        $data = $request->validate([
            'code' => 'required|string|max:20',
            'libelle' => 'required|string|max:120',
            'date_debut' => 'required|date',
            'date_fin' => 'required|date|after_or_equal:date_debut',
            'activer' => 'nullable|boolean',
        ]);

        $ex = ExerciceComptable::firstOrCreate(
            ['boutique_id' => $boutiqueId, 'code' => $data['code']],
            ['libelle' => $data['libelle'], 'date_debut' => $data['date_debut'], 'date_fin' => $data['date_fin'], 'statut' => 'ouvert']
        );

        $yr = (int) substr((string) $data['code'], 0, 4);
        if ($yr >= 2000 && $yr <= 2100) {
            if ($request->boolean('activer', false)) {
                Annee::activateForGroup($boutiqueId, $yr);
            } else {
                Annee::firstOrCreate(
                    ['annee' => $yr, 'boutique_id' => $boutiqueId],
                    ['is_active' => false]
                );
            }
        }

        return response()->json(['message' => 'Exercice prêt.', 'exercice' => $ex], 201);
    }

    public function verrouillerExercice(Request $request, $id)
    {
        $boutiqueId = (int) $this->getBoutiqueId();
        $request->validate(['date_verrouillage' => 'nullable|date']);
        try {
            $ex = $this->comptaPro->verrouillerPeriode($boutiqueId, (int) $id, $request->input('date_verrouillage'), Auth::id());
            return response()->json([
                'message' => $ex->date_verrouillage ? 'Période verrouillée.' : 'Période déverrouillée.',
                'exercice' => $ex,
            ], 200);
        } catch (\Exception $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }
    }

    public function cloturerExercice($id)
    {
        $boutiqueId = (int) $this->getBoutiqueId();
        try {
            $res = $this->comptaPro->cloturerExercice($boutiqueId, (int) $id, Auth::id());
            return response()->json(array_merge(['message' => 'Exercice clôturé et À-Nouveaux générés.'], $res), 200);
        } catch (\Exception $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }
    }

    // ─── Trésorerie : Virements Internes & Rapprochement ─────────
    public function virementInterne(Request $request)
    {
        $boutiqueId = (int) $this->getBoutiqueId();
        $data = $request->validate([
            'compte_source' => 'required|string|max:20',
            'compte_destination' => 'required|string|max:20',
            'montant' => 'required|numeric|min:1',
            'frais' => 'nullable|numeric|min:0',
            'date_ecriture' => 'nullable|date',
            'libelle' => 'nullable|string|max:255',
            'boutique_dest_id' => 'nullable|integer|exists:boutiques,id',
        ]);

        if (!empty($data['boutique_dest_id'])) {
            $allowed = Boutique::findOrFail($boutiqueId)->getRootBoutique()->getGroupBoutiqueIds();
            if (!in_array((int) $data['boutique_dest_id'], $allowed, true)) {
                return response()->json(['message' => "L'établissement destinataire n'appartient pas au groupe."], 422);
            }
        }

        try {
            $ecr = $this->comptaPro->enregistrerVirementInterne($boutiqueId, $data, Auth::id());
            return response()->json(['message' => 'Virement interne comptabilisé.', 'ecriture' => $ecr], 201);
        } catch (\Exception $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }
    }

    public function rapprochementIndex(Request $request)
    {
        $boutiqueId = (int) $this->getBoutiqueId();
        return response()->json(
            $this->comptaPro->getRapprochementTresorerie(
                $boutiqueId,
                $request->input('compte_prefix', '5'),
                $request->input('date_debut'),
                $request->input('date_fin'),
                $request->input('statut', 'tous')
            ),
            200
        );
    }

    public function rapprochementStore(Request $request)
    {
        $boutiqueId = (int) $this->getBoutiqueId();
        $data = $request->validate([
            'ligne_ids' => 'required|array|min:1',
            'ligne_ids.*' => 'integer',
            'rapprochee' => 'nullable|boolean',
            'reference_releve' => 'nullable|string|max:100',
        ]);
        $count = $this->comptaPro->marquerRapprochement($boutiqueId, $data['ligne_ids'], (bool) ($data['rapprochee'] ?? true), $data['reference_releve'] ?? null, Auth::id());
        return response()->json(['message' => "{$count} ligne(s) mise(s) à jour.", 'count' => $count], 200);
    }

    // ─── Lettrage & Balance Âgée Tiers ───────────────────────────
    public function lettrageIndex(Request $request)
    {
        $boutiqueId = (int) $this->getBoutiqueId();
        $lignes = $this->comptaPro->getLignesLettrage(
            $boutiqueId,
            $request->input('compte_prefix', '411'),
            $request->input('filtre', 'non_lettrees')
        );
        return response()->json($lignes, 200);
    }

    public function lettrer(Request $request)
    {
        $boutiqueId = (int) $this->getBoutiqueId();
        $data = $request->validate(['ligne_ids' => 'required|array|min:2', 'ligne_ids.*' => 'integer']);
        try {
            $code = $this->comptaPro->lettrerLignes($boutiqueId, $data['ligne_ids'], Auth::id());
            return response()->json(['message' => "Lignes lettrées sous le code {$code}.", 'lettrage_code' => $code], 200);
        } catch (\Exception $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }
    }

    public function delettrer(Request $request)
    {
        $boutiqueId = (int) $this->getBoutiqueId();
        $data = $request->validate(['lettrage_code' => 'required|string|max:20']);
        $count = $this->comptaPro->delettrer($boutiqueId, $data['lettrage_code'], Auth::id());
        return response()->json(['message' => "{$count} ligne(s) délettrée(s)."], 200);
    }

    public function balanceAgeeTiers(Request $request)
    {
        $r = $this->resolveScope($request);
        if (!$r['boutique_id']) return response()->json(['message' => 'Boutique non identifiée.'], 400);
        return response()->json($this->comptaPro->getBalanceAgeeTiers($r['scope'], $request->input('date_reference')), 200);
    }

    // ─── TVA Optionnelle ─────────────────────────────────────────
    public function getTvaParams()
    {
        $b = Boutique::findOrFail((int) $this->getBoutiqueId());
        return response()->json([
            'tva_active' => (bool) $b->tva_active,
            'taux_tva' => (float) ($b->taux_tva ?? 18),
            'numero_nif' => $b->numero_nif,
            'inventaire_permanent' => (bool) ($b->inventaire_permanent ?? false),
        ], 200);
    }

    public function updateTvaParams(Request $request)
    {
        $b = Boutique::findOrFail((int) $this->getBoutiqueId());
        $data = $request->validate([
            'tva_active' => 'required|boolean',
            'taux_tva' => 'required|numeric|min:0|max:50',
            'numero_nif' => 'nullable|string|max:80',
            'inventaire_permanent' => 'nullable|boolean',
        ]);
        $b->update($data);
        $this->comptaPro->logAudit((int) $b->id, Auth::id(), 'CONFIG_TVA', 'Boutique', (int) $b->id, $data);
        return response()->json(['message' => 'Paramètres fiscaux et comptables mis à jour.', 'boutique' => $b], 200);
    }

    public function declarationTva(Request $request)
    {
        $r = $this->resolveScope($request);
        return response()->json($this->comptaPro->getDeclarationTva($r['scope'], $request->input('date_debut'), $request->input('date_fin')), 200);
    }

    public function centraliserTva(Request $request)
    {
        $boutiqueId = (int) $this->getBoutiqueId();
        $data = $request->validate([
            'date_debut' => 'required|date',
            'date_fin' => 'required|date|after_or_equal:date_debut',
            'date_ecriture' => 'nullable|date',
        ]);
        try {
            $ecr = $this->comptaPro->centraliserTva($boutiqueId, $data['date_debut'], $data['date_fin'], $data['date_ecriture'] ?? $data['date_fin'], Auth::id());
            return response()->json(['message' => 'Centralisation TVA passée au journal OD.', 'ecriture' => $ecr], 201);
        } catch (\Exception $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }
    }

    // ─── Immobilisations & Amortissements ────────────────────────
    public function immobilisationsIndex()
    {
        $boutiqueId = (int) $this->getBoutiqueId();
        return response()->json(
            Immobilisation::with('dotations')->where('boutique_id', $boutiqueId)->orderByDesc('id')->get(),
            200
        );
    }

    public function immobilisationStore(Request $request)
    {
        $boutiqueId = (int) $this->getBoutiqueId();
        $data = $request->validate([
            'code' => 'nullable|string|max:40',
            'designation' => 'required|string|max:180',
            'categorie' => 'nullable|string|max:80',
            'compte_actif' => 'nullable|string|max:20',
            'compte_amortissement' => 'nullable|string|max:20',
            'compte_dotation' => 'nullable|string|max:20',
            'date_acquisition' => 'required|date',
            'date_mise_en_service' => 'nullable|date',
            'valeur_acquisition' => 'required|numeric|min:1',
            'valeur_residuelle' => 'nullable|numeric|min:0',
            'duree_annees' => 'required|integer|min:1|max:50',
            'comptabiliser_acquisition' => 'nullable|boolean',
            'moyen_paiement' => 'nullable|string|max:40',
            'note' => 'nullable|string',
        ]);
        try {
            $immo = $this->comptaPro->creerImmobilisation($boutiqueId, $data, Auth::id());
            return response()->json(['message' => 'Immobilisation enregistrée.', 'immobilisation' => $immo], 201);
        } catch (\Exception $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }
    }

    public function immobilisationDotation(Request $request, $id)
    {
        $boutiqueId = (int) $this->getBoutiqueId();
        try {
            $dot = $this->comptaPro->passerDotationAmortissement($boutiqueId, (int) $id, $request->input('exercice_code'), $request->input('date_dotation'), Auth::id());
            return response()->json(['message' => 'Dotation comptabilisée.', 'dotation' => $dot], 201);
        } catch (\Exception $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }
    }

    public function immobilisationsDoterExercice(Request $request)
    {
        $boutiqueId = (int) $this->getBoutiqueId();
        $exCode = $request->input('exercice_code', (string) Annee::resolveActiveYear($boutiqueId));
        $immos = Immobilisation::where('boutique_id', $boutiqueId)->where('statut', 'en_service')->get();
        $ok = 0;
        $skipped = 0;
        foreach ($immos as $im) {
            try {
                $this->comptaPro->passerDotationAmortissement($boutiqueId, (int) $im->id, $exCode, $request->input('date_dotation'), Auth::id());
                $ok++;
            } catch (\Exception $e) {
                $skipped++;
            }
        }
        return response()->json(['message' => "{$ok} dotation(s) générée(s) pour {$exCode} ({$skipped} ignorée(s)).", 'ok' => $ok, 'skipped' => $skipped], 200);
    }

    // ─── Salaires & Charges Sociales ─────────────────────────────
    public function salairesIndex(Request $request)
    {
        $boutiqueId = (int) $this->getBoutiqueId();
        $q = SalaireComptable::where('boutique_id', $boutiqueId);
        if ($request->filled('periode')) {
            $q->where('periode', $request->input('periode'));
        }
        return response()->json($q->orderByDesc('date_paiement')->orderByDesc('id')->get(), 200);
    }

    public function salaireStore(Request $request)
    {
        $boutiqueId = (int) $this->getBoutiqueId();
        $data = $request->validate([
            'employe_nom' => 'required|string|max:150',
            'poste' => 'nullable|string|max:120',
            'periode' => 'required|string|size:7',
            'date_paiement' => 'nullable|date',
            'salaire_brut' => 'required|numeric|min:1',
            'primes' => 'nullable|numeric|min:0',
            'avances_deduites' => 'nullable|numeric|min:0',
            'retenues_sociales' => 'nullable|numeric|min:0',
            'charges_patronales' => 'nullable|numeric|min:0',
            'moyen_paiement' => 'nullable|string|max:40',
            'statut' => 'nullable|in:paye,provisionne',
            'note' => 'nullable|string|max:255',
        ]);
        try {
            $sal = $this->comptaPro->enregistrerSalaire($boutiqueId, $data, Auth::id());
            return response()->json(['message' => 'Bulletin comptabilisé au journal PA.', 'salaire' => $sal], 201);
        } catch (\Exception $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }
    }

    public function payerSalaire(Request $request, $id)
    {
        $boutiqueId = (int) $this->getBoutiqueId();
        try {
            $sal = $this->comptaPro->payerSalaireProvisionne($boutiqueId, (int) $id, $request->input('moyen_paiement', 'especes'), $request->input('date_paiement'), Auth::id());
            return response()->json(['message' => 'Salaire réglé.', 'salaire' => $sal], 200);
        } catch (\Exception $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }
    }

    // ─── Exports FEC / CSV & Audit Logs ──────────────────────────
    public function exportFec(Request $request)
    {
        $r = $this->resolveScope($request);
        if (!$r['boutique_id']) return response()->json(['message' => 'Boutique non identifiée.'], 400);
        $scope = $r['scope'];
        $dateDebut = $request->input('date_debut');
        $dateFin = $request->input('date_fin');
        $filename = 'FEC-SYSCOHADA-' . date('Ymd') . '.csv';

        return response()->streamDownload(function () use ($scope, $dateDebut, $dateFin) {
            $this->comptaPro->streamFecCsv($scope, $dateDebut, $dateFin);
        }, $filename, [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }

    public function exportEtatCsv(Request $request)
    {
        $r = $this->resolveScope($request);
        if (!$r['boutique_id']) return response()->json(['message' => 'Boutique non identifiée.'], 400);
        $type = $request->input('type', 'balance');
        $csv = $this->comptaPro->buildEtatCsvContent($type, $r['scope'], $request->input('date_debut'), $request->input('date_fin'), $r['eliminer_interco']);
        return response($csv, 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="' . $type . '-' . date('Ymd') . '.csv"',
        ]);
    }

    public function auditLogs()
    {
        $boutiqueId = (int) $this->getBoutiqueId();
        return response()->json(
            ComptaAuditLog::with('user:id,name')->where('boutique_id', $boutiqueId)->orderByDesc('id')->limit(100)->get(),
            200
        );
    }
}
