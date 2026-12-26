<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Boutique;
use App\Models\Licence;
use App\Models\Nature;
use App\Models\User;
use App\Services\BoutiqueCacheService;
use App\Services\GoogleDriveBackupService;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Console SuperAdmin MalCom.
 *
 * Principes :
 *  - AUCUN chiffre d'activité (ventes, CA, stocks) des boutiques n'est exposé ici.
 *  - Le réseau est présenté par « boutique principale » classée par nature ;
 *    les filiales n'apparaissent qu'à l'intérieur de leur boutique principale.
 *  - Quotas et licences ne concernent que les administrateurs / boutiques principales.
 */
class SuperAdminController extends Controller
{
    private const ROLES_BOUTIQUE = ['vendeur', 'comptable', 'gestionnaire', 'admin'];
    private const SANS_NATURE = 'Non classée';

    /* ------------------------------------------------------------------ */
    /*  Authentification                                                   */
    /* ------------------------------------------------------------------ */

    public function login(Request $request)
    {
        $credentials = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required'],
        ]);

        if (Auth::attempt($credentials, $request->boolean('remember'))) {
            $user = Auth::user();

            if (!$user->is_active || !$user->isSuperAdmin()) {
                Auth::logout();
                $request->session()->invalidate();
                $request->session()->regenerateToken();

                return back()->withErrors([
                    'email' => 'Accès réservé au SuperAdmin.',
                ])->onlyInput('email');
            }

            $request->session()->regenerate();

            try {
                $tg = app(\App\Services\TelegramAlertService::class);
                if ($tg->getConfig()['notify_admin_login'] ?? false) {
                    $tg->sendCustomAlert('admin_login', 'Connexion SuperAdmin détectée', [
                        'Compte' => "{$user->name} ({$user->email})",
                        'IP' => $request->ip() ?? '—',
                        'Navigateur' => mb_substr((string) $request->userAgent(), 0, 120),
                    ], 'info');
                }
            } catch (\Throwable) {}

            return redirect()->intended(route('admin.dashboard'));
        }

        return back()->withErrors([
            'email' => 'Les identifiants fournis ne correspondent pas à nos enregistrements.',
        ])->onlyInput('email');
    }

    public function logout(Request $request)
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('admin.loginPage');
    }

    /* ------------------------------------------------------------------ */
    /*  Vue d'ensemble (sans aucun chiffre de vente)                       */
    /* ------------------------------------------------------------------ */

    public function dashboard()
    {
        $roots = Boutique::with(['nature', 'creator', 'licences'])
            ->whereNull('parent_id')
            ->orderBy('nom')
            ->get();

        $filialesCount = Boutique::whereNotNull('parent_id')->count();
        $usersCount = User::whereNotNull('boutique_id')->count();

        $states = $roots->mapWithKeys(fn (Boutique $b) => [$b->id => $b->licenceState()]);

        $kpis = [
            'reseaux' => $roots->count(),
            'filiales' => $filialesCount,
            'utilisateurs' => $usersCount,
            'actives' => $states->filter(fn ($s) => in_array($s['key'], ['active', 'illimitee', 'bientot'], true))->count(),
            'bientot' => $states->where('key', 'bientot')->count(),
            'critiques_j3' => $states->filter(fn ($s) => $s['key'] === 'bientot' && ($s['days'] ?? 99) <= 3)->count(),
            'alertes_j7' => $states->filter(fn ($s) => $s['key'] === 'bientot' && ($s['days'] ?? 99) > 3 && ($s['days'] ?? 99) <= 7)->count(),
            'expirees' => $states->where('key', 'expiree')->count(),
            'suspendues' => $states->where('key', 'suspendue')->count(),
        ];

        $ordre = ['expiree' => 0, 'bientot' => 1, 'suspendue' => 2];
        $aSurveiller = $roots
            ->filter(fn (Boutique $b) => isset($ordre[$states[$b->id]['key']]))
            ->sortBy(fn (Boutique $b) => $ordre[$states[$b->id]['key']])
            ->take(8)
            ->values();

        $filialesParRoot = Boutique::whereNotNull('parent_id')
            ->select('parent_id', DB::raw('COUNT(*) as total'))
            ->groupBy('parent_id')
            ->pluck('total', 'parent_id');

        $parNature = $roots->groupBy(fn (Boutique $b) => $b->nature?->name ?? self::SANS_NATURE)
            ->map(fn ($group) => [
                'reseaux' => $group->count(),
                'filiales' => $group->sum(fn (Boutique $b) => $filialesParRoot[$b->id] ?? 0),
            ])
            ->sortByDesc('reseaux');

        $derniers = $roots->sortByDesc('created_at')->take(5)->values();
        $systemHealth = $this->collectSystemHealth();
        $telemetry = app(\App\Services\ServerTelemetryService::class)->getLiveSnapshot();

        return view('admin.dashboard', compact('kpis', 'aSurveiller', 'states', 'parNature', 'derniers', 'filialesParRoot', 'systemHealth', 'telemetry'));
    }

    private function collectSystemHealth(): array
    {
        $diskTotal = @disk_total_space('/') ?: 0;
        $diskFree = @disk_free_space('/') ?: 0;
        $diskUsed = max(0, $diskTotal - $diskFree);
        $usedPct = $diskTotal > 0 ? round(($diskUsed / $diskTotal) * 100, 1) : 0.0;

        $backupsDir = storage_path('app/backups');
        $backupsBytes = 0;
        if (File::isDirectory($backupsDir)) {
            foreach (File::allFiles($backupsDir) as $f) {
                $backupsBytes += $f->getSize();
            }
        }

        $lastBackupMeta = null;
        $metaPath = "{$backupsDir}/last_backup.json";
        if (File::exists($metaPath)) {
            $lastBackupMeta = json_decode(File::get($metaPath), true);
        }

        $lastRunAt = !empty($lastBackupMeta['last_run_at']) ? Carbon::parse($lastBackupMeta['last_run_at']) : null;
        $backupFresh = $lastRunAt ? $lastRunAt->greaterThanOrEqualTo(Carbon::now()->subHours(26)) : false;

        $driveService = app(GoogleDriveBackupService::class);
        $driveCfg = $driveService->getConfig();

        $errorsToday = 0;
        $logPath = storage_path('logs/laravel.log');
        if (File::isFile($logPath) && File::size($logPath) > 0) {
            $size = File::size($logPath);
            $fh = @fopen($logPath, 'rb');
            if ($fh) {
                $readBytes = min($size, 524288);
                fseek($fh, -$readBytes, SEEK_END);
                $chunk = fread($fh, $readBytes) ?: '';
                fclose($fh);
                $today = Carbon::now()->format('Y-m-d');
                $errorsToday = preg_match_all('/\[' . preg_quote($today, '/') . '[^\]]*\]\s+\w+\.ERROR:/', $chunk) ?: 0;
            }
        }

        return [
            'disk_total_gb' => round($diskTotal / 1073741824, 1),
            'disk_free_gb' => round($diskFree / 1073741824, 1),
            'disk_used_gb' => round($diskUsed / 1073741824, 1),
            'disk_used_pct' => $usedPct,
            'backups_mb' => round($backupsBytes / 1048576, 2),
            'last_backup_formatted' => $lastBackupMeta['last_run_formatted'] ?? null,
            'backup_fresh' => $backupFresh,
            'drive_connected' => $driveService->isConnected(),
            'drive_email' => $driveCfg['connected_email'] ?? null,
            'drive_last_sync' => !empty($driveCfg['last_sync_at'])
                ? Carbon::parse($driveCfg['last_sync_at'])->format('d/m/Y H:i')
                : null,
            'drive_last_status' => $driveCfg['last_sync_status'] ?? null,
            'drive_last_error' => $driveCfg['last_error'] ?? null,
            'errors_today' => $errorsToday,
        ];
    }

    /* ------------------------------------------------------------------ */
    /*  Réseau de boutiques (principales uniquement, classées par nature)  */
    /* ------------------------------------------------------------------ */

    public function boutiquesIndex(Request $request)
    {
        $natures = Nature::where('is_active', true)->orderBy('name')->get();

        $query = Boutique::with(['nature', 'creator', 'licences'])
            ->withCount('filiales')
            ->whereNull('parent_id');

        if ($request->filled('q')) {
            $q = trim($request->q);
            $query->where(function ($w) use ($q) {
                $w->where('nom', 'like', "%{$q}%")
                    ->orWhere('telephone', 'like', "%{$q}%")
                    ->orWhere('email', 'like', "%{$q}%")
                    ->orWhereHas('creator', fn ($c) => $c->where('name', 'like', "%{$q}%")->orWhere('email', 'like', "%{$q}%"));
            });
        }

        if ($request->filled('nature_id')) {
            $query->where('nature_id', $request->nature_id);
        }

        $roots = $query->orderBy('nom')->get();

        if ($request->filled('statut')) {
            $roots = $roots->filter(fn (Boutique $b) => $b->licenceState()['key'] === $request->statut)->values();
        }

        $parNature = $roots->groupBy(fn (Boutique $b) => $b->nature?->name ?? self::SANS_NATURE);

        return view('admin.boutiques.index', compact('roots', 'parNature', 'natures'));
    }

    public function boutiqueShow(Boutique $boutique)
    {
        $boutique->load(['nature', 'creator', 'parent.nature', 'licences.creator']);

        $isFiliale = $boutique->isFiliale();
        $root = $boutique->getRootBoutique();

        $filiales = $isFiliale
            ? collect()
            : $boutique->filiales()->withCount('users')->orderBy('nom')->get();

        $groupIds = $isFiliale ? [$boutique->id] : $boutique->getGroupBoutiqueIds();
        $users = User::with('boutique')
            ->whereIn('boutique_id', $groupIds)
            ->orderByRaw("CASE role WHEN 'admin' THEN 0 WHEN 'gestionnaire' THEN 1 WHEN 'comptable' THEN 2 ELSE 3 END")
            ->orderBy('name')
            ->get();

        $owner = $root->creator;
        $quota = $owner ? [
            'used' => Boutique::where('user_id', $owner->id)->count(),
            'limit' => (int) $owner->boutique_limit,
        ] : null;

        $state = $root->licenceState();
        $groupBoutiques = $isFiliale ? collect([$boutique]) : collect([$boutique])->concat($filiales);
        $resetSections = $this->getResettableSections();
        $natures = Nature::where('is_active', true)->orderBy('name')->get();

        return view('admin.boutiques.show', compact(
            'boutique', 'isFiliale', 'root', 'filiales', 'users', 'owner', 'quota', 'state', 'groupBoutiques', 'resetSections', 'natures'
        ));
    }

    public function boutiqueStore(Request $request)
    {
        $request->validate([
            'nom' => 'required|string|max:255',
            'adresse' => 'required|string|max:255',
            'telephone' => 'required|string|max:40',
            'email' => 'nullable|email|max:255',
            'nom_admin' => 'required|string|max:255',
            'email_admin' => 'required|email|unique:users,email',
            'password_admin' => 'required|string|min:6',
            'nature_id' => 'required|exists:natures,id',
            'type_etablissement' => 'nullable|in:boutique,entrepot,hybride',
            'boutique_limit' => 'nullable|integer|min:1|max:500',
            'format_facture' => 'nullable|in:A4,A5,80mm',
            'modele_facture' => 'nullable|in:default,carnet_uemoa,corporate_bandeau,minimal_swiss,industriel_grille,prestige_or,dima_distribution',
            'devise' => 'nullable|string|max:16',
            'numero_nif' => 'nullable|string|max:80',
            'numero_rccm' => 'nullable|string|max:120',
            'compte_bancaire' => 'nullable|string|max:180',
            'couleur_principale' => 'nullable|string|max:20',
            'couleur_secondaire' => 'nullable|string|max:20',
            'description_facture' => 'nullable|string|max:500',
            'footer_facture' => 'nullable|string|max:1000',
            'logo' => 'nullable|image|max:3072',
        ]);

        $logoUrl = null;
        if ($request->hasFile('logo')) {
            $path = $request->file('logo')->store('logos', 'public');
            $logoUrl = '/storage/' . ltrim($path, '/');
        }

        $boutique = DB::transaction(function () use ($request, $logoUrl) {
            $user = User::create([
                'name' => $request->nom_admin,
                'email' => $request->email_admin,
                'password' => $request->password_admin,
                'role' => 'admin',
                'boutique_id' => null,
                'is_active' => true,
                'boutique_limit' => max(1, (int) ($request->input('boutique_limit') ?: 2)),
            ]);

            $boutique = Boutique::create([
                'nom' => $request->nom,
                'adresse' => $request->adresse,
                'telephone' => $request->telephone,
                'email' => $request->filled('email') ? $request->email : $request->email_admin,
                'is_active' => true,
                'user_id' => $user->id,
                'nature_id' => $request->nature_id,
                'type_etablissement' => $request->input('type_etablissement') ?: 'boutique',
                'format_facture' => $request->input('format_facture') ?: 'A4',
                'modele_facture' => $request->input('modele_facture') ?: 'default',
                'devise' => trim((string) ($request->input('devise') ?: 'FCFA')) ?: 'FCFA',
                'numero_nif' => $request->filled('numero_nif') ? trim((string) $request->numero_nif) : null,
                'numero_rccm' => $request->filled('numero_rccm') ? trim((string) $request->numero_rccm) : null,
                'compte_bancaire' => $request->filled('compte_bancaire') ? trim((string) $request->compte_bancaire) : null,
                'couleur_principale' => $request->filled('couleur_principale') ? trim((string) $request->couleur_principale) : '#6b3afd',
                'couleur_secondaire' => $request->filled('couleur_secondaire') ? trim((string) $request->couleur_secondaire) : '#10b981',
                'description_facture' => $request->filled('description_facture') ? trim((string) $request->description_facture) : null,
                'footer_facture' => $request->filled('footer_facture') ? trim((string) $request->footer_facture) : null,
                'logo' => $logoUrl,
            ]);

            $user->boutique_id = $boutique->id;
            $user->save();

            return $boutique;
        });

        return redirect()->route('admin.boutiques.show', $boutique)
            ->with('success', "Réseau « {$boutique->nom} » créé. Générez maintenant sa clé de licence.");
    }

    public function filialeStore(Request $request, Boutique $boutique)
    {
        if ($boutique->isFiliale()) {
            return back()->withErrors(['error' => 'Une filiale ne peut pas avoir de filiale.']);
        }

        $request->validate([
            'nom' => 'required|string|max:255',
            'adresse' => 'nullable|string|max:255',
            'telephone' => 'nullable|string|max:20',
            'nature_id' => 'nullable|exists:natures,id',
        ]);

        $owner = $boutique->creator;
        if (!$owner) {
            return back()->withErrors(['error' => "Cette boutique n'a pas d'administrateur principal."]);
        }

        $used = Boutique::where('user_id', $owner->id)->count();
        if ($used >= (int) $owner->boutique_limit) {
            return back()->withErrors([
                'error' => "Quota atteint ({$used}/{$owner->boutique_limit}). Augmentez-le dans « Comptes & quotas » avant d'ajouter une filiale.",
            ]);
        }

        Boutique::create([
            'nom' => $request->nom,
            'adresse' => $request->adresse ?: $boutique->adresse,
            'telephone' => $request->telephone ?: $boutique->telephone,
            'email' => $boutique->email,
            'is_active' => $boutique->is_active,
            'user_id' => $owner->id,
            'parent_id' => $boutique->id,
            'nature_id' => $request->input('nature_id') ?: $boutique->nature_id,
            'type_etablissement' => $boutique->type_etablissement ?? 'boutique',
            'date_expiration_licence' => $boutique->date_expiration_licence,
            'devise' => $boutique->devise,
        ]);

        return back()->with('success', "Filiale « {$request->nom} » ajoutée à {$boutique->nom}.");
    }

    public function toggleBoutiqueStatus(Boutique $boutique)
    {
        $boutique->is_active = !$boutique->is_active;
        $boutique->save();

        $extra = '';
        if (!$boutique->isFiliale()) {
            $count = $boutique->filiales()->count();
            if ($count > 0) {
                $boutique->filiales()->update(['is_active' => $boutique->is_active]);
                $extra = " ainsi que ses {$count} filiale(s)";
            }
        }

        $status = $boutique->is_active ? 'activée' : 'suspendue';

        return back()->with('success', "« {$boutique->nom} » a été {$status}{$extra}.");
    }

    public function boutiqueDestroy(Boutique $boutique)
    {
        if (!$boutique->isFiliale() && $boutique->filiales()->exists()) {
            return back()->withErrors(['error' => 'Supprimez d\'abord les filiales de cette boutique principale.']);
        }

        $parent = $boutique->parent_id;
        $boutique->delete();

        return $parent
            ? redirect()->route('admin.boutiques.show', $parent)->with('success', 'Filiale supprimée avec succès.')
            : redirect()->route('admin.boutiques.index')->with('success', 'Boutique supprimée avec succès.');
    }

    /* ------------------------------------------------------------------ */
    /*  Utilisateurs d'une boutique                                        */
    /* ------------------------------------------------------------------ */

    public function boutiqueUsers(Boutique $boutique)
    {
        return redirect()->to(route('admin.boutiques.show', $boutique) . '#utilisateurs');
    }

    public function userStore(Request $request, Boutique $boutique)
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'email', 'max:255', 'unique:users,email'],
            'password' => ['required', 'string', 'min:6'],
            'role' => ['required', 'string', 'in:' . implode(',', self::ROLES_BOUTIQUE)],
            'boutique_id' => ['nullable', 'integer', 'exists:boutiques,id'],
        ]);

        // L'utilisateur ne peut être rattaché qu'à la boutique courante ou à son groupe.
        $targetId = $boutique->id;
        if (!empty($data['boutique_id']) && in_array((int) $data['boutique_id'], $boutique->getGroupBoutiqueIds(), true)) {
            $targetId = (int) $data['boutique_id'];
        }

        User::create([
            'name' => $data['name'],
            'email' => $data['email'],
            'password' => $data['password'],
            'role' => $data['role'],
            'boutique_id' => $targetId,
            'is_active' => true,
        ]);

        return back()->with('success', "L'utilisateur {$data['name']} a été ajouté.");
    }

    public function toggleUserStatus(User $user)
    {
        if ($guard = $this->guardManagedUser($user)) {
            return $guard;
        }

        $user->is_active = !$user->is_active;
        $user->save();

        $status = $user->is_active ? 'activé' : 'désactivé';

        return back()->with('success', "Le compte de {$user->name} a été {$status}.");
    }

    public function updateUserPassword(Request $request, User $user)
    {
        if ($guard = $this->guardManagedUser($user, false)) {
            return $guard;
        }

        $request->validate([
            'password' => ['required', 'string', 'min:6', 'confirmed'],
        ]);

        $user->password = $request->password;
        $user->save();

        return back()->with('success', "Le mot de passe de {$user->name} a été mis à jour.");
    }

    public function userDestroy(User $user)
    {
        if ($guard = $this->guardManagedUser($user)) {
            return $guard;
        }

        if (Boutique::where('user_id', $user->id)->exists()) {
            return back()->withErrors(['error' => 'Cet utilisateur est propriétaire d\'une boutique : il ne peut pas être supprimé ici.']);
        }

        $user->delete();

        return back()->with('success', 'Utilisateur supprimé avec succès.');
    }

    /**
     * Empêche de modifier son propre compte / un autre SuperAdmin depuis la console.
     */
    private function guardManagedUser(User $user, bool $blockSelf = true)
    {
        if ($user->isSuperAdmin()) {
            return back()->withErrors(['error' => 'Les comptes SuperAdmin ne sont pas gérables depuis cette page.']);
        }

        if ($blockSelf && $user->id === Auth::id()) {
            return back()->withErrors(['error' => 'Vous ne pouvez pas modifier votre propre compte.']);
        }

        return null;
    }

    /* ------------------------------------------------------------------ */
    /*  Comptes & quotas (administrateurs principaux uniquement)           */
    /* ------------------------------------------------------------------ */

    public function adminsIndex(Request $request)
    {
        $natures = Nature::where('is_active', true)->orderBy('name')->get();

        $ownerIds = Boutique::whereNull('parent_id')->whereNotNull('user_id')->pluck('user_id')->unique();

        $query = User::whereIn('id', $ownerIds);

        if ($request->filled('q')) {
            $q = trim($request->q);
            $query->where(fn ($w) => $w->where('name', 'like', "%{$q}%")->orWhere('email', 'like', "%{$q}%"));
        }

        $owners = $query->orderBy('name')->get();

        $roots = Boutique::with('nature')
            ->withCount('filiales')
            ->whereNull('parent_id')
            ->whereIn('user_id', $owners->pluck('id'))
            ->get()
            ->groupBy('user_id');

        $usedByOwner = Boutique::whereIn('user_id', $owners->pluck('id'))
            ->select('user_id', DB::raw('COUNT(*) as total'))
            ->groupBy('user_id')
            ->pluck('total', 'user_id');

        $comptes = $owners->map(function (User $u) use ($roots, $usedByOwner) {
            $principales = $roots->get($u->id, collect());

            return (object) [
                'user' => $u,
                'principales' => $principales,
                'nature' => $principales->first()?->nature,
                'used' => (int) ($usedByOwner[$u->id] ?? 0),
                'limit' => (int) $u->boutique_limit,
            ];
        });

        if ($request->filled('nature_id')) {
            $comptes = $comptes->filter(fn ($c) => $c->principales->contains('nature_id', (int) $request->nature_id));
        }

        $comptes = $comptes->values();
        $parNature = $comptes->groupBy(fn ($c) => $c->nature?->name ?? self::SANS_NATURE);

        return view('admin.admins.index', compact('comptes', 'parNature', 'natures'));
    }

    public function updateBoutiqueLimit(Request $request, User $user)
    {
        $isOwner = Boutique::whereNull('parent_id')->where('user_id', $user->id)->exists();
        if (!$isOwner) {
            return back()->withErrors(['error' => 'Le quota ne concerne que les administrateurs principaux de boutique.']);
        }

        $request->validate([
            'boutique_limit' => 'required|integer|min:1|max:500',
        ]);

        $used = Boutique::where('user_id', $user->id)->count();
        if ((int) $request->boutique_limit < $used) {
            return back()->withErrors([
                'error' => "Impossible : {$user->name} possède déjà {$used} établissement(s). Le quota doit être au moins égal.",
            ]);
        }

        $user->boutique_limit = (int) $request->boutique_limit;
        $user->save();

        return back()->with('success', "Quota de {$user->name} fixé à {$user->boutique_limit} établissement(s).");
    }

    public function adminDestroy(User $admin)
    {
        if ($guard = $this->guardManagedUser($admin)) {
            return $guard;
        }

        if (Boutique::where('user_id', $admin->id)->exists()) {
            return back()->withErrors(['error' => 'Ce compte possède encore des boutiques. Supprimez d\'abord son réseau.']);
        }

        $admin->delete();

        return redirect()->route('admin.admins.index')->with('success', 'Compte supprimé avec succès.');
    }

    /* ------------------------------------------------------------------ */
    /*  Licences (boutiques principales : la licence couvre tout le groupe) */
    /* ------------------------------------------------------------------ */

    public function licencesIndex(Request $request)
    {
        $query = Licence::with(['boutique.nature', 'creator'])->latest();

        if ($request->filled('boutique_id')) {
            $query->where('boutique_id', $request->boutique_id);
        }

        if ($request->filled('statut')) {
            $query->where('statut', $request->statut);
        }

        if ($request->filled('nature_id')) {
            $query->whereHas('boutique', fn ($b) => $b->where('nature_id', $request->nature_id));
        }

        $licences = $query->paginate(15)->withQueryString();

        $roots = Boutique::with('nature')->whereNull('parent_id')->orderBy('nom')->get();
        $rootsParNature = $roots->groupBy(fn (Boutique $b) => $b->nature?->name ?? self::SANS_NATURE);
        $natures = Nature::where('is_active', true)->orderBy('name')->get();

        $stats = [
            'total' => Licence::count(),
            'inutilisees' => Licence::where('statut', 'inutilisee')->count(),
            'actives' => Licence::where('statut', 'active')->count(),
            'expirees' => Licence::where('statut', 'expiree')->count(),
            'revoquees' => Licence::where('statut', 'revoquee')->count(),
        ];

        return view('admin.licences.index', compact('licences', 'rootsParNature', 'natures', 'stats'));
    }

    public function licenceStore(Request $request)
    {
        $this->mergeCustomDuration($request);

        $request->validate([
            'boutique_id' => 'required|exists:boutiques,id',
            'duree_jours' => 'required|integer|min:1',
            'note' => 'nullable|string|max:255',
        ]);

        $root = Boutique::findOrFail($request->boutique_id)->getRootBoutique();
        $cle = Licence::generateKey();

        Licence::create([
            'boutique_id' => $root->id,
            'cle_licence' => $cle,
            'duree_jours' => $request->duree_jours,
            'statut' => 'inutilisee',
            'created_by' => Auth::id(),
            'note' => $request->note,
        ]);

        $dureeLabel = $request->duree_jours >= 90000 ? 'À vie (Illimité)' : "{$request->duree_jours} jours";
        $filialesCount = $root->filiales()->count();
        $groupeMsg = $filialesCount > 0 ? " (valable pour la boutique principale et ses {$filialesCount} filiale(s))" : '';

        return back()->with('success_cle', [
            'cle' => $cle,
            'boutique' => $root->nom,
            'duree' => $dureeLabel,
            'message' => "Clé générée pour « {$root->nom} »{$groupeMsg}.",
        ]);
    }

    public function licenceProlongerDirect(Request $request, Boutique $boutique)
    {
        $this->mergeCustomDuration($request);

        $request->validate([
            'duree_jours' => 'required|integer|min:1',
            'note' => 'nullable|string|max:255',
        ]);

        $root = $boutique->getRootBoutique();
        $duree = (int) $request->duree_jours;
        $isUnlimited = $duree >= 90000;

        // Rechercher la licence existante du réseau à prolonger sur place (sans créer de doublon)
        $existingLicence = $root->licences()
            ->where('statut', 'active')
            ->orderByDesc('date_expiration')
            ->orderByDesc('id')
            ->first()
            ?? $root->licences()
                ->where('statut', 'expiree')
                ->orderByDesc('date_expiration')
                ->orderByDesc('id')
                ->first()
            ?? $root->licences()
                ->where('statut', 'inutilisee')
                ->orderByDesc('id')
                ->first();

        if ($isUnlimited) {
            $newExpiration = null;
        } else {
            $candidates = [Carbon::now()];
            if ($root->date_expiration_licence && Carbon::parse($root->date_expiration_licence)->isFuture()) {
                $candidates[] = Carbon::parse($root->date_expiration_licence);
            }
            if ($existingLicence?->date_expiration && Carbon::parse($existingLicence->date_expiration)->isFuture()) {
                $candidates[] = Carbon::parse($existingLicence->date_expiration);
            }
            $base = collect($candidates)->sortByDesc(fn (Carbon $c) => $c->getTimestamp())->first();
            $newExpiration = $base->copy()->addDays($duree);
        }

        $targetCle = null;
        $createdNew = false;

        DB::transaction(function () use ($root, $existingLicence, $newExpiration, $duree, $isUnlimited, $request, &$targetCle, &$createdNew) {
            if ($existingLicence) {
                $existingLicence->statut = 'active';
                $existingLicence->date_activation = $existingLicence->date_activation ?: Carbon::now();
                $existingLicence->date_expiration = $newExpiration;
                $existingLicence->duree_jours = $isUnlimited ? $duree : ((int) $existingLicence->duree_jours + $duree);

                if ($request->filled('note')) {
                    $newNote = trim((string) $request->note);
                    $existingNote = trim((string) ($existingLicence->note ?? ''));
                    $combined = $existingNote !== '' ? "{$existingNote} | {$newNote}" : $newNote;
                    $existingLicence->note = Str::limit($combined, 255, '');
                }

                $existingLicence->save();
                $targetCle = $existingLicence->cle_licence;
            } else {
                $created = Licence::create([
                    'boutique_id' => $root->id,
                    'cle_licence' => Licence::generateKey(),
                    'duree_jours' => $duree,
                    'statut' => 'active',
                    'date_activation' => Carbon::now(),
                    'date_expiration' => $newExpiration,
                    'created_by' => Auth::id(),
                    'note' => $request->note ?: 'Activation initiale par le SuperAdmin',
                ]);
                $targetCle = $created->cle_licence;
                $createdNew = true;
            }

            $root->date_expiration_licence = $newExpiration;
            $root->is_active = true;
            $root->save();
            $root->syncLicenceToFiliales();
        });

        $filialesCount = $root->filiales()->count();
        $groupeMsg = $filialesCount > 0 ? " (et ses {$filialesCount} filiale(s))" : '';
        $cleMsg = $targetCle ? " [clé {$targetCle}]" : '';

        if ($isUnlimited) {
            $msg = "« {$root->nom} »{$groupeMsg} est activé à vie{$cleMsg}" . ($createdNew ? '.' : ' (licence existante mise à jour).');
        } else {
            $msg = "« {$root->nom} »{$groupeMsg} est prolongé jusqu'au " . $newExpiration->format('d/m/Y') . " (+{$duree} jours){$cleMsg}" . ($createdNew ? '.' : ' — aucune nouvelle clé créée.');
        }

        return back()->with('success', $msg);
    }

    /**
     * Sections sélectionnables pour la réinitialisation des données d'une boutique.
     * Les comptes personnels (users), boutiques, filiales, licences et le plan comptable sont toujours préservés.
     */
    private function getResettableSections(): array
    {
        return [
            'ventes' => [
                'label' => 'Ventes, Factures & Crédits',
                'desc' => 'Ventes, détails, factures, pro-formas, paiements crédit et bons d\'enlèvement.',
                'icon' => 'bi-receipt-cutoff',
            ],
            'depenses' => [
                'label' => 'Dépenses & Clôtures de caisse',
                'desc' => 'Toutes les dépenses enregistrées et les rapports journaliers (Tickets Z).',
                'icon' => 'bi-wallet2',
            ],
            'clients' => [
                'label' => 'Clients de la boutique',
                'desc' => 'Fiches clients (hors ANONYME et hors clients liés à une autre boutique ou vente conservée).',
                'icon' => 'bi-people',
            ],
            'produits_stocks' => [
                'label' => 'Produits, Stocks & Inventaires',
                'desc' => 'Stocks, lots, mouvements d\'inventaire, inventaires physiques, fournées, approvisionnements et produits exclusifs.',
                'icon' => 'bi-box-seam',
            ],
            'categories' => [
                'label' => 'Catégories de produits',
                'desc' => 'Catégories de la boutique n\'ayant plus aucun produit rattaché.',
                'icon' => 'bi-tags',
            ],
            'fournisseurs_achats' => [
                'label' => 'Fournisseurs & Achats (401)',
                'desc' => 'Fournisseurs, bons de commande d\'achat, lignes et règlements fournisseurs.',
                'icon' => 'bi-truck',
            ],
            'transferts' => [
                'label' => 'Transferts inter-dépôts',
                'desc' => 'Transferts de stock émis ou reçus par le périmètre sélectionné.',
                'icon' => 'bi-arrow-left-right',
            ],
            'comptabilite' => [
                'label' => 'Écritures comptables & Paie',
                'desc' => 'Écritures SYSCOHADA, immobilisations, dotations, salaires et audits (plan comptable conservé).',
                'icon' => 'bi-journal-bookmark',
            ],
        ];
    }

    /**
     * Réinitialise complètement ou sélectivement les données métier d'une boutique (ou de son groupe),
     * en préservant strictement tous les comptes du personnel, licences, boutique(s) et plan comptable.
     */
    public function boutiqueResetData(Request $request, Boutique $boutique)
    {
        $validKeys = array_keys($this->getResettableSections());

        $request->validate([
            'sections' => 'required|array|min:1',
            'sections.*' => 'required|string|in:' . implode(',', $validKeys),
            'scope' => 'nullable|in:single,group',
            'confirm_text' => 'required|string|max:255',
            'confirm_understood' => 'accepted',
        ], [
            'sections.required' => 'Veuillez sélectionner au moins une section à réinitialiser.',
            'sections.min' => 'Veuillez sélectionner au moins une section à réinitialiser.',
            'confirm_understood.accepted' => 'Veuillez cocher la case de confirmation avant de poursuivre.',
        ]);

        $typed = mb_strtoupper(trim((string) $request->input('confirm_text')), 'UTF-8');
        $expectedName = mb_strtoupper(trim((string) $boutique->nom), 'UTF-8');
        if ($typed !== 'REINITIALISER' && $typed !== $expectedName) {
            return back()->withErrors([
                'confirm_text' => "Confirmation invalide. Tapez exactement « REINITIALISER » ou le nom de la boutique (« {$boutique->nom} »).",
            ]);
        }

        $sections = array_values(array_unique($request->input('sections', [])));
        $has = fn (string $key): bool => in_array($key, $sections, true);

        $scope = ($request->input('scope') === 'group' && !$boutique->isFiliale()) ? 'group' : 'single';
        $targetBoutiqueIds = $scope === 'group' ? $boutique->getGroupBoutiqueIds() : [$boutique->id];

        $deletedCounts = [];
        $track = function (string $table, int $count) use (&$deletedCounts): void {
            if ($count > 0) {
                $deletedCounts[$table] = ($deletedCounts[$table] ?? 0) + $count;
            }
        };

        $deleteWhereIn = function (string $table, string $column, array $ids) use ($track): void {
            if (empty($ids) || !Schema::hasTable($table) || !Schema::hasColumn($table, $column)) {
                return;
            }
            $total = 0;
            foreach (array_chunk(array_values(array_unique($ids)), 500) as $chunk) {
                $total += DB::table($table)->whereIn($column, $chunk)->delete();
            }
            $track($table, $total);
        };

        DB::transaction(function () use ($targetBoutiqueIds, $has, $deleteWhereIn, $track) {
            $venteIds = (Schema::hasTable('ventes') && Schema::hasColumn('ventes', 'boutique_id'))
                ? DB::table('ventes')->whereIn('boutique_id', $targetBoutiqueIds)->pluck('id')->all()
                : [];
            $factureIds = (Schema::hasTable('factures') && Schema::hasColumn('factures', 'boutique_id'))
                ? DB::table('factures')->whereIn('boutique_id', $targetBoutiqueIds)->pluck('id')->all()
                : [];

            // Capturer les produit_ids liés à cette boutique avant suppression des stocks/ventes/inventaires
            $candidateProduitIds = [];
            if ($has('produits_stocks')) {
                if (Schema::hasTable('stocks') && Schema::hasColumn('stocks', 'boutique_id')) {
                    $candidateProduitIds = array_merge(
                        $candidateProduitIds,
                        DB::table('stocks')->whereIn('boutique_id', $targetBoutiqueIds)->pluck('produit_id')->all()
                    );
                }
                if (Schema::hasTable('inventaires') && Schema::hasColumn('inventaires', 'boutique_id')) {
                    $candidateProduitIds = array_merge(
                        $candidateProduitIds,
                        DB::table('inventaires')->whereIn('boutique_id', $targetBoutiqueIds)->whereNotNull('produit_id')->pluck('produit_id')->all()
                    );
                }
                if (Schema::hasTable('produits') && Schema::hasColumn('produits', 'boutique_id')) {
                    $candidateProduitIds = array_merge(
                        $candidateProduitIds,
                        DB::table('produits')->whereIn('boutique_id', $targetBoutiqueIds)->pluck('id')->all()
                    );
                }
                $candidateProduitIds = array_values(array_unique(array_filter(array_map('intval', $candidateProduitIds))));
            }

            // Capturer les client_ids liés avant suppression des ventes/factures
            $candidateClientIds = [];
            if ($has('clients') && Schema::hasTable('clients')) {
                if (Schema::hasColumn('clients', 'boutique_id')) {
                    $candidateClientIds = array_merge(
                        $candidateClientIds,
                        DB::table('clients')->whereIn('boutique_id', $targetBoutiqueIds)->pluck('id')->all()
                    );
                }
                if (!empty($venteIds) && Schema::hasColumn('ventes', 'client_id')) {
                    $candidateClientIds = array_merge(
                        $candidateClientIds,
                        DB::table('ventes')->whereIn('id', $venteIds)->whereNotNull('client_id')->pluck('client_id')->all()
                    );
                }
                if (!empty($factureIds) && Schema::hasColumn('factures', 'client_id')) {
                    $candidateClientIds = array_merge(
                        $candidateClientIds,
                        DB::table('factures')->whereIn('id', $factureIds)->whereNotNull('client_id')->pluck('client_id')->all()
                    );
                }
                $candidateClientIds = array_values(array_unique(array_filter(array_map('intval', $candidateClientIds))));
            }

            // 1. VENTES, FACTURES, CRÉDITS, PRO-FORMAS & BONS D'ENLÈVEMENT
            if ($has('ventes')) {
                $deleteWhereIn('paiements_credit', 'boutique_id', $targetBoutiqueIds);
                $deleteWhereIn('paiements_credit', 'vente_id', $venteIds);

                $deleteWhereIn('facture_ventes', 'vente_id', $venteIds);
                $deleteWhereIn('facture_ventes', 'facture_id', $factureIds);
                $deleteWhereIn('factures', 'boutique_id', $targetBoutiqueIds);

                if (Schema::hasTable('bons_enlevement')) {
                    $bonIdsQuery = DB::table('bons_enlevement')->where(function ($q) use ($targetBoutiqueIds, $venteIds) {
                        $hasCond = false;
                        if (Schema::hasColumn('bons_enlevement', 'boutique_emettrice_id')) {
                            $q->whereIn('boutique_emettrice_id', $targetBoutiqueIds);
                            $hasCond = true;
                        }
                        if (Schema::hasColumn('bons_enlevement', 'entrepot_id')) {
                            $hasCond ? $q->orWhereIn('entrepot_id', $targetBoutiqueIds) : $q->whereIn('entrepot_id', $targetBoutiqueIds);
                            $hasCond = true;
                        }
                        if (!empty($venteIds) && Schema::hasColumn('bons_enlevement', 'vente_id')) {
                            $hasCond ? $q->orWhereIn('vente_id', $venteIds) : $q->whereIn('vente_id', $venteIds);
                            $hasCond = true;
                        }
                        if (!$hasCond) {
                            $q->whereRaw('1 = 0');
                        }
                    });
                    $bonIds = $bonIdsQuery->pluck('id')->all();
                    $deleteWhereIn('bon_enlevement_details', 'bon_enlevement_id', $bonIds);
                    $deleteWhereIn('bons_enlevement', 'id', $bonIds);
                }

                $deleteWhereIn('detail_ventes', 'vente_id', $venteIds);
                $deleteWhereIn('ventes', 'boutique_id', $targetBoutiqueIds);
                $deleteWhereIn('ventes_temp', 'boutique_id', $targetBoutiqueIds);
            }

            // 2. DÉPENSES & CLÔTURES DE CAISSE
            if ($has('depenses')) {
                $deleteWhereIn('expenses', 'boutique_id', $targetBoutiqueIds);
                $deleteWhereIn('daily_reports', 'boutique_id', $targetBoutiqueIds);
            }

            // 3. TRANSFERTS INTER-DÉPÔTS
            if ($has('transferts') && Schema::hasTable('transferts')) {
                $transfertIds = DB::table('transferts')
                    ->where(function ($q) use ($targetBoutiqueIds) {
                        $hasCond = false;
                        if (Schema::hasColumn('transferts', 'boutique_source_id')) {
                            $q->whereIn('boutique_source_id', $targetBoutiqueIds);
                            $hasCond = true;
                        }
                        if (Schema::hasColumn('transferts', 'boutique_dest_id')) {
                            $hasCond ? $q->orWhereIn('boutique_dest_id', $targetBoutiqueIds) : $q->whereIn('boutique_dest_id', $targetBoutiqueIds);
                            $hasCond = true;
                        }
                        if (!$hasCond) {
                            $q->whereRaw('1 = 0');
                        }
                    })
                    ->pluck('id')
                    ->all();
                $deleteWhereIn('transfert_details', 'transfert_id', $transfertIds);
                $deleteWhereIn('transferts', 'id', $transfertIds);
            }

            // 4. FOURNISSEURS & ACHATS (401)
            if ($has('fournisseurs_achats')) {
                $achatIds = (Schema::hasTable('commandes_achats') && Schema::hasColumn('commandes_achats', 'boutique_id'))
                    ? DB::table('commandes_achats')->whereIn('boutique_id', $targetBoutiqueIds)->pluck('id')->all()
                    : [];
                $deleteWhereIn('paiements_fournisseurs', 'boutique_id', $targetBoutiqueIds);
                $deleteWhereIn('paiements_fournisseurs', 'commande_achat_id', $achatIds);
                $deleteWhereIn('commande_achat_details', 'commande_achat_id', $achatIds);
                $deleteWhereIn('commandes_achats', 'boutique_id', $targetBoutiqueIds);

                // Détacher les approvisionnements éventuels avant suppression des fournisseurs
                $fournisseurIds = (Schema::hasTable('fournisseurs') && Schema::hasColumn('fournisseurs', 'boutique_id'))
                    ? DB::table('fournisseurs')->whereIn('boutique_id', $targetBoutiqueIds)->pluck('id')->all()
                    : [];
                if (!empty($fournisseurIds) && Schema::hasTable('approvisionnements') && Schema::hasColumn('approvisionnements', 'fournisseur_id')) {
                    DB::table('approvisionnements')->whereIn('fournisseur_id', $fournisseurIds)->update(['fournisseur_id' => null]);
                }
                $deleteWhereIn('fournisseurs', 'boutique_id', $targetBoutiqueIds);
            }

            // 5. PRODUITS, STOCKS, LOTS, INVENTAIRES, FOURNÉES & APPROVISIONNEMENTS
            if ($has('produits_stocks')) {
                $deleteWhereIn('stock_lots', 'boutique_id', $targetBoutiqueIds);

                $invPhysIds = (Schema::hasTable('inventaires_physiques') && Schema::hasColumn('inventaires_physiques', 'boutique_id'))
                    ? DB::table('inventaires_physiques')->whereIn('boutique_id', $targetBoutiqueIds)->pluck('id')->all()
                    : [];
                $deleteWhereIn('inventaire_physique_lignes', 'inventaire_physique_id', $invPhysIds);
                $deleteWhereIn('inventaires_physiques', 'boutique_id', $targetBoutiqueIds);

                $fourneeIds = (Schema::hasTable('fournees') && Schema::hasColumn('fournees', 'boutique_id'))
                    ? DB::table('fournees')->whereIn('boutique_id', $targetBoutiqueIds)->pluck('id')->all()
                    : [];
                $deleteWhereIn('fournee_lignes', 'fournee_id', $fourneeIds);
                $deleteWhereIn('fournees', 'boutique_id', $targetBoutiqueIds);

                $deleteWhereIn('inventaires', 'boutique_id', $targetBoutiqueIds);
                if (Schema::hasTable('approvisionnements') && Schema::hasColumn('approvisionnements', 'boutique_id')) {
                    $deleteWhereIn('approvisionnements', 'boutique_id', $targetBoutiqueIds);
                }

                $deleteWhereIn('stocks', 'boutique_id', $targetBoutiqueIds);

                // Supprimer uniquement les produits devenus exclusifs / orphelins (non référencés ailleurs)
                if (!empty($candidateProduitIds) && Schema::hasTable('produits')) {
                    $refsToKeep = [];
                    foreach ([
                        ['stocks', 'produit_id'],
                        ['detail_ventes', 'produit_id'],
                        ['inventaires', 'produit_id'],
                        ['commande_achat_details', 'produit_id'],
                        ['transfert_details', 'produit_id'],
                        ['bon_enlevement_details', 'produit_id'],
                        ['fournee_lignes', 'produit_id'],
                        ['inventaire_physique_lignes', 'produit_id'],
                        ['detail_commandes', 'produit_id'],
                    ] as [$refTable, $refCol]) {
                        if (Schema::hasTable($refTable) && Schema::hasColumn($refTable, $refCol)) {
                            foreach (array_chunk($candidateProduitIds, 500) as $chunk) {
                                $refsToKeep = array_merge(
                                    $refsToKeep,
                                    DB::table($refTable)->whereIn($refCol, $chunk)->whereNotNull($refCol)->pluck($refCol)->all()
                                );
                            }
                        }
                    }
                    $refsToKeep = array_flip(array_map('intval', array_unique($refsToKeep)));
                    $orphanProduitIds = array_values(array_filter(
                        $candidateProduitIds,
                        fn (int $pid) => !isset($refsToKeep[$pid])
                    ));

                    $deleteWhereIn('approvisionnements', 'produit_id', $orphanProduitIds);
                    $deleteWhereIn('produits', 'id', $orphanProduitIds);
                }
            }

            // 6. CATÉGORIES DE PRODUITS (uniquement celles sans produit restant)
            if ($has('categories') && Schema::hasTable('categories') && Schema::hasColumn('categories', 'boutique_id')) {
                $catIds = DB::table('categories')->whereIn('boutique_id', $targetBoutiqueIds)->pluck('id')->all();
                if (!empty($catIds)) {
                    $usedCatIds = (Schema::hasTable('produits') && Schema::hasColumn('produits', 'categorie_id'))
                        ? DB::table('produits')->whereIn('categorie_id', $catIds)->pluck('categorie_id')->map(fn ($v) => (int) $v)->all()
                        : [];
                    $usedMap = array_flip(array_unique($usedCatIds));
                    $deletableCatIds = array_values(array_filter(
                        array_map('intval', $catIds),
                        fn (int $cid) => !isset($usedMap[$cid])
                    ));
                    $deleteWhereIn('categories', 'id', $deletableCatIds);
                }
            }

            // 7. CLIENTS (toujours préserver ANONYME et les clients encore liés à une vente/facture existante)
            if ($has('clients') && Schema::hasTable('clients') && !empty($candidateClientIds)) {
                $keepClientIds = [];
                if (Schema::hasTable('ventes') && Schema::hasColumn('ventes', 'client_id')) {
                    foreach (array_chunk($candidateClientIds, 500) as $chunk) {
                        $keepClientIds = array_merge(
                            $keepClientIds,
                            DB::table('ventes')->whereIn('client_id', $chunk)->pluck('client_id')->all()
                        );
                    }
                }
                if (Schema::hasTable('factures') && Schema::hasColumn('factures', 'client_id')) {
                    foreach (array_chunk($candidateClientIds, 500) as $chunk) {
                        $keepClientIds = array_merge(
                            $keepClientIds,
                            DB::table('factures')->whereIn('client_id', $chunk)->pluck('client_id')->all()
                        );
                    }
                }
                $keepMap = array_flip(array_map('intval', array_unique($keepClientIds)));
                $deletableClientIds = array_values(array_filter(
                    $candidateClientIds,
                    fn (int $cid) => !isset($keepMap[$cid])
                ));

                if (!empty($deletableClientIds)) {
                    $deletedClients = 0;
                    foreach (array_chunk($deletableClientIds, 500) as $chunk) {
                        $deletedClients += DB::table('clients')
                            ->whereIn('id', $chunk)
                            ->whereRaw("UPPER(TRIM(COALESCE(nom, ''))) <> 'ANONYME'")
                            ->delete();
                    }
                    $track('clients', $deletedClients);
                }
            }

            // 8. COMPTABILITÉ SYSCOHADA, SALAIRES, IMMOBILISATIONS & AUDITS (plan comptable/journaux/exercices conservés)
            if ($has('comptabilite')) {
                $ecritureIds = (Schema::hasTable('ecritures_comptables') && Schema::hasColumn('ecritures_comptables', 'boutique_id'))
                    ? DB::table('ecritures_comptables')->whereIn('boutique_id', $targetBoutiqueIds)->pluck('id')->all()
                    : [];
                $deleteWhereIn('lignes_ecritures', 'ecriture_id', $ecritureIds);
                $deleteWhereIn('dotations_amortissements', 'boutique_id', $targetBoutiqueIds);
                $deleteWhereIn('immobilisations', 'boutique_id', $targetBoutiqueIds);
                $deleteWhereIn('salaires_comptables', 'boutique_id', $targetBoutiqueIds);
                $deleteWhereIn('ecritures_comptables', 'boutique_id', $targetBoutiqueIds);
                $deleteWhereIn('compta_audit_logs', 'boutique_id', $targetBoutiqueIds);
            }
        });

        // Invalidation du cache API pour chaque boutique concernée
        foreach ($targetBoutiqueIds as $bid) {
            BoutiqueCacheService::bump((int) $bid, ['ventes', 'produits', 'dashboard', 'clients', 'fournisseurs', 'compta']);
        }

        $totalRows = array_sum($deletedCounts);
        $catalog = $this->getResettableSections();
        $labels = array_map(fn (string $k) => $catalog[$k]['label'] ?? $k, $sections);

        Log::warning('[SuperAdmin Reset Boutique]', [
            'superadmin_id' => Auth::id(),
            'boutique_id' => $boutique->id,
            'boutique_nom' => $boutique->nom,
            'scope' => $scope,
            'target_boutique_ids' => $targetBoutiqueIds,
            'sections' => $sections,
            'deleted_counts' => $deletedCounts,
            'total_rows_deleted' => $totalRows,
        ]);

        $scopeLabel = $scope === 'group'
            ? "« {$boutique->nom} » et ses filiales"
            : "« {$boutique->nom} »";

        return back()->with(
            'success',
            "Réinitialisation effectuée pour {$scopeLabel} ({$totalRows} enregistrement(s) supprimé(s)). "
            . "Sections traitées : " . implode(', ', $labels) . ". "
            . "Tous les comptes du personnel, licences et paramètres boutique ont été préservés."
        );
    }

    public function licenceRevoquer(Licence $licence)
    {
        $boutique = $licence->boutique;
        $licence->statut = 'revoquee';
        $licence->save();

        $boutique?->recalculerLicence();

        return back()->with('success', "La clé « {$licence->cle_licence} » a été révoquée.");
    }

    public function licenceDestroy(Licence $licence)
    {
        $boutique = $licence->boutique;
        $cle = $licence->cle_licence;
        $licence->delete();

        $boutique?->recalculerLicence();

        return back()->with('success', "La clé « {$cle} » a été supprimée.");
    }

    private function mergeCustomDuration(Request $request): void
    {
        if ($request->input('duree_mode') === 'custom' && $request->filled('duree_jours_custom')) {
            $request->merge(['duree_jours' => (int) $request->input('duree_jours_custom')]);
        }
    }

    /* ------------------------------------------------------------------ */
    /*  Sauvegardes (aucun chiffre de vente / stock affiché)               */
    /* ------------------------------------------------------------------ */

    public function backupsIndex()
    {
        $backupController = app(\App\Http\Controllers\BackupController::class);

        $ownerIds = Boutique::whereNull('parent_id')->whereNotNull('user_id')->pluck('user_id')->unique();

        $principalAccounts = User::whereIn('id', $ownerIds)
            ->orderBy('name')
            ->get()
            ->map(function (User $user) use ($backupController) {
                $boutiqueIds = $backupController->getBoutiqueIdsForAccount($user);
                $boutiques = Boutique::with('nature')->whereIn('id', $boutiqueIds)->get();
                $principale = $boutiques->first(fn ($b) => empty($b->parent_id));

                $slug = Str::slug($user->name ?: 'compte-' . $user->id);
                $accountDir = storage_path("app/backups/accounts/account_{$user->id}_{$slug}");
                $savedBackups = [];
                if (File::isDirectory($accountDir)) {
                    foreach (File::files($accountDir) as $f) {
                        $savedBackups[] = [
                            'filename' => $f->getFilename(),
                            'relative_path' => "accounts/account_{$user->id}_{$slug}/" . $f->getFilename(),
                            'size_kb' => round($f->getSize() / 1024, 1),
                            'date' => Carbon::createFromTimestamp($f->getMTime())->format('d/m/Y H:i'),
                            'timestamp' => $f->getMTime(),
                        ];
                    }
                    usort($savedBackups, fn ($a, $b) => $b['timestamp'] <=> $a['timestamp']);
                }

                return (object) [
                    'user' => $user,
                    'principale' => $principale,
                    'nature' => $principale?->nature,
                    'filiales_count' => $boutiques->filter(fn ($b) => !empty($b->parent_id))->count(),
                    'saved_backups' => $savedBackups,
                    'latest_backup' => $savedBackups[0] ?? null,
                ];
            })
            ->filter(fn ($acc) => $acc->principale !== null)
            ->values();

        $parNature = $principalAccounts->groupBy(fn ($a) => $a->nature?->name ?? self::SANS_NATURE);

        $globalDir = storage_path('app/backups/global');
        $globalBackups = [];
        if (File::isDirectory($globalDir)) {
            foreach (File::files($globalDir) as $f) {
                $globalBackups[] = [
                    'filename' => $f->getFilename(),
                    'relative_path' => 'global/' . $f->getFilename(),
                    'size_kb' => round($f->getSize() / 1024, 1),
                    'date' => Carbon::createFromTimestamp($f->getMTime())->format('d/m/Y H:i'),
                    'timestamp' => $f->getMTime(),
                ];
            }
            usort($globalBackups, fn ($a, $b) => $b['timestamp'] <=> $a['timestamp']);
        }

        $lastBackupMeta = null;
        $metaPath = storage_path('app/backups/last_backup.json');
        if (File::exists($metaPath)) {
            $lastBackupMeta = json_decode(File::get($metaPath), true);
        }

        $driveService = app(GoogleDriveBackupService::class);
        $driveConfig = $driveService->getConfig();
        $driveConnected = $driveService->isConnected();
        $driveConfigured = $driveService->isConfigured();
        $driveRedirectUri = route('admin.backups.gdrive.callback');

        return view('admin.backups.index', compact(
            'parNature',
            'principalAccounts',
            'globalBackups',
            'lastBackupMeta',
            'driveConfig',
            'driveConnected',
            'driveConfigured',
            'driveRedirectUri'
        ));
    }

    public function backupsRunNow()
    {
        \Illuminate\Support\Facades\Artisan::call('backup:accounts', ['--retention' => 0]);

        return back()->with('success', 'Sauvegarde compressée (.sql.gz) de tous les comptes principaux et de la base globale générée.');
    }

    public function dumpGlobal(Request $request)
    {
        @ini_set('memory_limit', '512M');
        @set_time_limit(300);

        $backupController = app(\App\Http\Controllers\BackupController::class);
        $dbName = config('database.connections.mysql.database') ?: 'malcom_prod';
        $baseName = "dump_global_malcom_{$dbName}_" . Carbon::now()->format('Y-m-d_H-i-s');

        if ($request->boolean('gzip')) {
            return $this->streamCompressedDump("{$baseName}.sql.gz", fn ($out) => $backupController->writeFullDatabaseSqlDump($out));
        }

        return response()->stream(function () use ($backupController) {
            $out = fopen('php://output', 'w');
            $backupController->writeFullDatabaseSqlDump($out);
            fclose($out);
        }, 200, $this->sqlHeaders("{$baseName}.sql"));
    }

    public function dumpAccount(Request $request, User $user)
    {
        @ini_set('memory_limit', '512M');
        @set_time_limit(300);

        $backupController = app(\App\Http\Controllers\BackupController::class);
        $boutiqueIds = $backupController->getBoutiqueIdsForAccount($user);
        $slug = Str::slug($user->name ?: 'compte-' . $user->id);
        $baseName = "dump_compte_principal_{$slug}_" . Carbon::now()->format('Y-m-d_H-i-s');

        $writer = function ($out) use ($backupController, $user, $boutiqueIds) {
            $backupController->writeScopedBoutiquesSqlDump(
                $out,
                $boutiqueIds,
                "COMPTE PRINCIPAL #{$user->id} : {$user->name} ({$user->email})",
                $user->id
            );
        };

        if ($request->boolean('gzip')) {
            return $this->streamCompressedDump("{$baseName}.sql.gz", $writer);
        }

        return response()->stream(function () use ($writer) {
            $out = fopen('php://output', 'w');
            $writer($out);
            fclose($out);
        }, 200, $this->sqlHeaders("{$baseName}.sql"));
    }

    public function dumpBoutique(Request $request, Boutique $boutique)
    {
        @ini_set('memory_limit', '512M');
        @set_time_limit(300);

        $includeGroup = $request->boolean('groupe', false);
        $boutiqueIds = $includeGroup ? $boutique->getGroupBoutiqueIds() : [$boutique->id];
        $backupController = app(\App\Http\Controllers\BackupController::class);

        $slug = Str::slug($boutique->nom ?: 'boutique-' . $boutique->id);
        $prefix = $includeGroup ? 'dump_groupe_boutiques' : 'dump_boutique';
        $filename = "{$prefix}_{$slug}_" . Carbon::now()->format('Y-m-d_H-i-s') . '.sql';

        $scopeTitle = $includeGroup
            ? "GROUPE BOUTIQUE : {$boutique->nom} + Filiales"
            : "BOUTIQUE INDIVIDUELLE #{$boutique->id} : {$boutique->nom}";

        return response()->stream(function () use ($backupController, $boutiqueIds, $scopeTitle, $boutique) {
            $out = fopen('php://output', 'w');
            $backupController->writeScopedBoutiquesSqlDump($out, $boutiqueIds, $scopeTitle, $boutique->user_id);
            fclose($out);
        }, 200, $this->sqlHeaders($filename));
    }

    public function downloadBackupFile(Request $request)
    {
        $fullPath = $this->resolveBackupPath((string) $request->query('file', ''));

        if (!$fullPath) {
            return back()->withErrors(['error' => 'Le fichier de sauvegarde demandé est introuvable.']);
        }

        $headers = str_ends_with(strtolower($fullPath), '.gz')
            ? ['Content-Type' => 'application/gzip']
            : ['Content-Type' => 'application/sql; charset=utf-8'];

        return response()->download($fullPath, basename($fullPath), $headers);
    }

    public function googleDriveSaveConfig(Request $request, GoogleDriveBackupService $driveService)
    {
        $validated = $request->validate([
            'client_id' => 'required|string|max:255',
            'client_secret' => 'nullable|string|max:255',
            'folder_id' => 'nullable|string|max:120',
            'folder_name' => 'nullable|string|max:80',
        ]);

        $current = $driveService->getConfig();
        $secret = trim((string) ($validated['client_secret'] ?? ''));
        if ($secret === '' && !empty($current['client_secret'])) {
            $secret = $current['client_secret'];
        }

        if ($secret === '') {
            return back()->withErrors(['error' => 'Le Client Secret OAuth est requis lors de la configuration initiale.']);
        }

        $driveService->saveConfig([
            'client_id' => trim($validated['client_id']),
            'client_secret' => $secret,
            'folder_id' => trim((string) ($validated['folder_id'] ?? '')),
            'folder_name' => trim((string) ($validated['folder_name'] ?? '')) ?: 'MalCom-Backups',
            'include_accounts' => $request->boolean('include_accounts'),
        ]);

        return back()->with('success', 'Configuration Google Drive enregistrée. Cliquez sur « Connecter mon Google Drive » pour autoriser l\'envoi.');
    }

    public function googleDriveConnect(Request $request, GoogleDriveBackupService $driveService)
    {
        if (!$driveService->isConfigured()) {
            return back()->withErrors(['error' => 'Enregistrez d\'abord votre Client ID et Client Secret Google Cloud.']);
        }

        $state = Str::random(32);
        $request->session()->put('gdrive_oauth_state', $state);
        $redirectUri = route('admin.backups.gdrive.callback');

        return redirect()->away($driveService->getAuthorizationUrl($redirectUri, $state));
    }

    public function googleDriveCallback(Request $request, GoogleDriveBackupService $driveService)
    {
        if ($request->filled('error')) {
            return redirect()->route('admin.backups.index')
                ->withErrors(['error' => 'Autorisation Google Drive annulée : ' . $request->query('error')]);
        }

        $expectedState = $request->session()->pull('gdrive_oauth_state');
        if (!$expectedState || !hash_equals((string) $expectedState, (string) $request->query('state'))) {
            return redirect()->route('admin.backups.index')
                ->withErrors(['error' => 'Jeton de sécurité OAuth invalide. Veuillez relancer la connexion.']);
        }

        $code = (string) $request->query('code', '');
        if ($code === '') {
            return redirect()->route('admin.backups.index')
                ->withErrors(['error' => 'Code d\'autorisation manquant dans la réponse Google.']);
        }

        try {
            $cfg = $driveService->exchangeCode($code, route('admin.backups.gdrive.callback'));
            $email = $cfg['connected_email'] ? " ({$cfg['connected_email']})" : '';
            return redirect()->route('admin.backups.index')
                ->with('success', "Google Drive connecté avec succès{$email}. Les sauvegardes quotidiennes .sql.gz y seront envoyées.");
        } catch (\Throwable $e) {
            return redirect()->route('admin.backups.index')
                ->withErrors(['error' => $e->getMessage()]);
        }
    }

    public function googleDriveSyncNow(GoogleDriveBackupService $driveService)
    {
        if (!$driveService->isConnected()) {
            return back()->withErrors(['error' => 'Connectez d\'abord votre compte Google Drive.']);
        }

        try {
            // Génère une sauvegarde fraîche .sql.gz + lance la rotation locale & Google Drive.
            \Illuminate\Support\Facades\Artisan::call('backup:accounts', ['--retention' => 0]);
            $cfg = $driveService->getConfig();
            if (($cfg['last_sync_status'] ?? '') === 'error') {
                return back()->withErrors(['error' => 'Sauvegarde locale créée, mais échec Google Drive : ' . ($cfg['last_error'] ?? 'erreur inconnue')]);
            }

            $count = count($cfg['last_uploaded_files'] ?? []);
            return back()->with('success', "Sauvegarde compressée (.sql.gz) synchronisée sur Google Drive ({$count} fichier(s), anciennes copies purgées).");
        } catch (\Throwable $e) {
            return back()->withErrors(['error' => 'Erreur lors de la synchronisation Google Drive : ' . $e->getMessage()]);
        }
    }

    public function googleDriveDisconnect(GoogleDriveBackupService $driveService)
    {
        $driveService->disconnect();

        return back()->with('success', 'Compte Google Drive déconnecté.');
    }

    private function streamCompressedDump(string $downloadFilename, callable $writer)
    {
        $tmpPath = tempnam(sys_get_temp_dir(), 'malcom_gz_');
        if ($tmpPath === false) {
            abort(500, 'Impossible de créer le fichier temporaire de compression.');
        }

        $gzPath = $tmpPath . '.sql.gz';
        @unlink($tmpPath);

        $out = fopen("compress.zlib://{$gzPath}", 'wb');
        if (!$out) {
            abort(500, 'Impossible d\'ouvrir le flux de compression gzip.');
        }

        $writer($out);
        fclose($out);

        return response()->download($gzPath, $downloadFilename, [
            'Content-Type' => 'application/gzip',
            'Pragma' => 'no-cache',
        ])->deleteFileAfterSend(true);
    }

    public function deleteBackupFile(Request $request)
    {
        $fullPath = $this->resolveBackupPath((string) $request->input('file', ''));

        if ($fullPath) {
            File::delete($fullPath);

            return back()->with('success', 'Archive de sauvegarde supprimée.');
        }

        return back()->withErrors(['error' => 'Fichier introuvable.']);
    }

    /* ------------------------------------------------------------------ */
    /*  Supervision support (connexion 1-clic dans une boutique client)   */
    /* ------------------------------------------------------------------ */

    public function superviserBoutique(Request $request, Boutique $boutique)
    {
        $boutique->loadMissing(['nature', 'creator', 'parent']);
        $root = $boutique->getRootBoutique();
        $root->loadMissing('creator');
        $groupIds = $root->getGroupBoutiqueIds();

        $targetUser = null;
        if ($request->filled('user_id')) {
            $candidate = User::find($request->integer('user_id'));
            if ($candidate && !$candidate->isSuperAdmin() &&
                (in_array((int) $candidate->boutique_id, $groupIds, true) || (int) $root->user_id === (int) $candidate->id)) {
                $targetUser = $candidate;
            }
        }

        if (!$targetUser) {
            $owner = $root->creator;
            if ($owner && !$owner->isSuperAdmin()) {
                $targetUser = $owner;
            } else {
                $targetUser = User::whereIn('boutique_id', array_unique(array_merge([$boutique->id], $groupIds)))
                    ->orderByRaw("CASE role WHEN 'admin' THEN 0 WHEN 'admin1' THEN 1 WHEN 'gestionnaire' THEN 2 WHEN 'comptable' THEN 3 ELSE 4 END")
                    ->orderByDesc('is_active')
                    ->get()
                    ->first(fn (User $u) => !$u->isSuperAdmin());
            }
        }

        if (!$targetUser) {
            return back()->withErrors([
                'error' => "Aucun compte utilisateur exploitable n'est rattaché à « {$boutique->nom} ». Créez d'abord un utilisateur sur cette boutique.",
            ]);
        }

        $expiresAt = Carbon::now()->addHours(2);
        $tokenObj = $targetUser->createToken('supervision_support', ['supervision'], $expiresAt);
        $ticket = Str::random(48);

        Cache::put('supervision_ticket:' . $ticket, [
            'access_token' => $tokenObj->plainTextToken,
            'expires_at_ms' => $expiresAt->getTimestamp() * 1000,
            'boutique_id' => $boutique->id,
            'boutique_nom' => $boutique->nom,
            'nature_slug' => $boutique->nature?->slug ?: 'default',
            'is_filiale' => $boutique->isFiliale(),
            'root_nom' => $root->nom,
            'licence_state' => $boutique->licenceState(),
            'user' => [
                'id' => $targetUser->id,
                'name' => $targetUser->name,
                'email' => $targetUser->email,
                'role' => $targetUser->role,
                'permissions' => $targetUser->getEffectivePermissions(),
            ],
            'superadmin_name' => Auth::user()?->name ?: 'SuperAdmin',
            'return_url' => route('admin.boutiques.show', $boutique),
        ], Carbon::now()->addSeconds(90));

        Log::info('[SuperAdmin Supervision] Ouverture session support', [
            'superadmin_id' => Auth::id(),
            'boutique_id' => $boutique->id,
            'boutique_nom' => $boutique->nom,
            'simulated_user_id' => $targetUser->id,
            'simulated_role' => $targetUser->role,
        ]);

        $isLocalHost = in_array($request->getHost(), ['localhost', '127.0.0.1'], true);
        $frontUrl = $isLocalHost
            ? 'http://localhost:4200'
            : rtrim((string) config('app.frontend_url', 'https://app.malcom-lgc.com'), '/');

        return redirect()->away("{$frontUrl}/#/supervision-handshake?ticket={$ticket}");
    }

    /* ------------------------------------------------------------------ */
    /*  Diagnostic système & Journal d'erreurs Laravel                     */
    /* ------------------------------------------------------------------ */

    public function diagnosticsIndex(Request $request)
    {
        $levelFilter = strtoupper(trim((string) $request->query('level', '')));
        $search = trim((string) $request->query('q', ''));
        $logPath = storage_path('logs/laravel.log');

        $logSizeMb = File::isFile($logPath) ? round(File::size($logPath) / 1048576, 2) : 0.0;
        $entries = [];
        $errorsToday = 0;

        if (File::isFile($logPath) && File::size($logPath) > 0) {
            $size = File::size($logPath);
            $fh = @fopen($logPath, 'rb');
            $raw = '';
            if ($fh) {
                $readBytes = min($size, 524288);
                fseek($fh, -$readBytes, SEEK_END);
                $raw = fread($fh, $readBytes) ?: '';
                fclose($fh);
            }

            $today = Carbon::now()->format('Y-m-d');
            $errorsToday = preg_match_all('/\[' . preg_quote($today, '/') . '[^\]]*\]\s+\w+\.ERROR:/', $raw) ?: 0;

            $parts = preg_split('/^(?=\[\d{4}-\d{2}-\d{2}\s+\d{2}:\d{2}:\d{2}\]\s+\w+\.[A-Z]+:)/m', $raw, -1, PREG_SPLIT_NO_EMPTY);
            foreach (array_reverse($parts) as $block) {
                if (!preg_match('/^\[(\d{4}-\d{2}-\d{2}\s+\d{2}:\d{2}:\d{2})\]\s+\w+\.([A-Z]+):\s*(.*)$/s', trim($block), $m)) {
                    continue;
                }
                $level = strtoupper($m[2]);
                $body = trim($m[3]);
                $lines = preg_split("/\r\n|\r|\n/", $body, 2);
                $headline = $lines[0] ?? $body;
                $trace = trim($lines[1] ?? '');

                if ($levelFilter !== '' && $level !== $levelFilter) {
                    continue;
                }
                if ($search !== '' && stripos($block, $search) === false) {
                    continue;
                }

                $entries[] = [
                    'timestamp' => $m[1],
                    'level' => $level,
                    'headline' => Str::limit($headline, 240),
                    'full' => $headline,
                    'trace' => Str::limit($trace, 4000),
                ];

                if (count($entries) >= 60) {
                    break;
                }
            }
        }

        $systemHealth = $this->collectSystemHealth();
        $rootsParNature = Boutique::with('nature')
            ->withCount(['filiales', 'users'])
            ->whereNull('parent_id')
            ->orderBy('nom')
            ->get()
            ->groupBy(fn (Boutique $b) => $b->nature?->name ?? self::SANS_NATURE);

        return view('admin.diagnostics.index', compact(
            'entries',
            'logSizeMb',
            'errorsToday',
            'levelFilter',
            'search',
            'systemHealth',
            'rootsParNature'
        ));
    }

    public function diagnosticsClearCache()
    {
        Artisan::call('optimize:clear');

        return back()->with('success', 'Caches applicatifs (vues, routes, configuration) vidés avec succès.');
    }

    public function diagnosticsClearLog()
    {
        $logPath = storage_path('logs/laravel.log');
        if (File::isFile($logPath)) {
            File::put($logPath, '');
        }

        return back()->with('success', 'Journal d\'erreurs laravel.log réinitialisé.');
    }

    /* ------------------------------------------------------------------ */
    /*  Monitoring Trafic Serveur & Alertes Telegram (Style n8n)           */
    /* ------------------------------------------------------------------ */

    public function monitoringIndex()
    {
        $telemetry = app(\App\Services\ServerTelemetryService::class)->getLiveSnapshot();
        $telegramCfg = app(\App\Services\TelegramAlertService::class)->getConfig();
        $rootsParNature = Boutique::with('nature')
            ->whereNull('parent_id')
            ->orderBy('nom')
            ->get()
            ->groupBy(fn (Boutique $b) => $b->nature?->name ?? self::SANS_NATURE);

        return view('admin.monitoring.index', compact('telemetry', 'telegramCfg', 'rootsParNature'));
    }

    public function telemetryLive()
    {
        return response()->json(app(\App\Services\ServerTelemetryService::class)->getLiveSnapshot(), 200);
    }

    public function saveTelegramConfig(Request $request)
    {
        $validated = $request->validate([
            'telegram_bot_token' => ['nullable', 'string', 'max:200'],
            'telegram_chat_id' => ['nullable', 'string', 'max:60'],
        ]);

        $userId = Auth::id();
        $rawToken = trim((string) ($validated['telegram_bot_token'] ?? ''));
        if ($rawToken !== '') {
            $cleanToken = app(\App\Services\TelegramAlertService::class)->normalizeToken($rawToken);
            if (!preg_match('/^\d+:[A-Za-z0-9_-]{20,}$/', $cleanToken)) {
                return redirect()->route('admin.monitoring.index')
                    ->withErrors([
                        'telegram_bot_token' => "Format du Bot Token Telegram invalide. Utilisez le jeton exact fourni par @BotFather au format 123456789:AAH... (sans préfixe 'bot').",
                    ]);
            }
            \App\Models\SystemSetting::setValue('telegram_bot_token', $cleanToken, true, $userId);
        }

        \App\Models\SystemSetting::setValue('telegram_chat_id', trim((string) ($validated['telegram_chat_id'] ?? '')), false, $userId);
        \App\Models\SystemSetting::setValue('telegram_enabled', $request->boolean('telegram_enabled') ? '1' : '0', false, $userId);
        \App\Models\SystemSetting::setValue('telegram_notify_500', $request->boolean('telegram_notify_500') ? '1' : '0', false, $userId);
        \App\Models\SystemSetting::setValue('telegram_notify_backup_fail', $request->boolean('telegram_notify_backup_fail') ? '1' : '0', false, $userId);
        \App\Models\SystemSetting::setValue('telegram_notify_admin_login', $request->boolean('telegram_notify_admin_login') ? '1' : '0', false, $userId);

        \App\Services\AuditLogService::record('superadmin', 'update', 'Mise à jour de la configuration des alertes Telegram');

        return redirect()->route('admin.monitoring.index')
            ->with('success', 'Configuration Telegram enregistrée (jeton chiffré en base de données).');
    }

    public function testTelegramAlert()
    {
        $res = app(\App\Services\TelegramAlertService::class)->sendTestAlert(Auth::user());
        if ($res['ok']) {
            return redirect()->route('admin.monitoring.index')->with('success', $res['message']);
        }
        return redirect()->route('admin.monitoring.index')->withErrors(['telegram' => $res['message']]);
    }

    private function resolveBackupPath(string $rel): ?string
    {
        $cleanRel = ltrim(str_replace(['..', '\\'], '', $rel), '/');
        if ($cleanRel === '') {
            return null;
        }

        $base = realpath(storage_path('app/backups'));
        $full = realpath(storage_path('app/backups/' . $cleanRel));

        if (!$base || !$full || !str_starts_with($full, $base) || !is_file($full)) {
            return null;
        }

        return $full;
    }

    private function sqlHeaders(string $filename): array
    {
        return [
            'Content-Type' => 'application/sql; charset=utf-8',
            'Content-Disposition' => "attachment; filename=\"{$filename}\"",
            'Pragma' => 'no-cache',
        ];
    }
}
