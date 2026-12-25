@php
    $dialogNatures = $natures ?? \App\Models\Nature::where('is_active', true)->orderBy('name')->get();
    $cnCurPresets = ['FCFA', 'EUR', 'USD', 'GNF', 'XAF'];
@endphp
<dialog id="create-network" class="modal modal-lg" aria-labelledby="create-network-title" closedby="any">
    <div class="modal-head">
        <div>
            <h1 id="create-network-title" class="text-base font-extrabold">Nouveau réseau de boutique</h1>
            <p class="text-xs text-slate-500">Crée la boutique principale, son administrateur propriétaire et sa charte de facturation complète.</p>
        </div>
        <form method="dialog"><button class="btn btn-ghost btn-sm" value="cancel" aria-label="Fermer"><i class="bi bi-x-lg"></i></button></form>
    </div>

    <form method="POST" action="{{ route('admin.boutiques.store') }}" enctype="multipart/form-data" class="flex min-h-0 flex-1 flex-col" id="create-network-form">
        @csrf
        {{-- Onglets de navigation --}}
        <div class="flex items-center gap-2 border-b border-slate-200 bg-slate-50/80 px-5 pt-2.5">
            <button type="button" id="cn-tab-btn-general" onclick="switchCreateNetworkTab('general')"
                class="border-b-2 border-brand-600 bg-white px-3.5 py-2 text-xs font-extrabold text-brand-700 rounded-t-lg transition">
                <i class="bi bi-info-circle me-1"></i> 1. Coordonnées &amp; Admin
            </button>
            <button type="button" id="cn-tab-btn-style" onclick="switchCreateNetworkTab('style')"
                class="border-b-2 border-transparent px-3.5 py-2 text-xs font-bold text-slate-500 hover:text-slate-800 rounded-t-lg transition">
                <i class="bi bi-file-earmark-pdf me-1"></i> 2. Style, Fiscalité &amp; Facturation
            </button>
        </div>

        <div class="modal-body space-y-4">
            {{-- ONGLET 1 : COORDONNÉES, TYPE & ADMIN --}}
            <div id="cn-panel-general" class="space-y-4">
                <div>
                    <span class="label">Type d'établissement *</span>
                    <div class="grid gap-2 sm:grid-cols-3">
                        <label class="flex cursor-pointer items-start gap-2 rounded-xl border border-slate-200 bg-white p-2.5 text-xs transition hover:border-brand-500 has-[:checked]:border-emerald-500 has-[:checked]:bg-emerald-50">
                            <input type="radio" name="type_etablissement" value="boutique" checked class="mt-0.5">
                            <span>
                                <strong class="block text-slate-900"><i class="bi bi-shop me-1 text-emerald-600"></i>Boutique</strong>
                                <span class="text-[11px] text-slate-500">Point de vente / Caisse</span>
                            </span>
                        </label>
                        <label class="flex cursor-pointer items-start gap-2 rounded-xl border border-slate-200 bg-white p-2.5 text-xs transition hover:border-brand-500 has-[:checked]:border-amber-500 has-[:checked]:bg-amber-50">
                            <input type="radio" name="type_etablissement" value="entrepot" class="mt-0.5">
                            <span>
                                <strong class="block text-slate-900"><i class="bi bi-boxes me-1 text-amber-600"></i>Entrepôt / Dépôt</strong>
                                <span class="text-[11px] text-slate-500">Stockage &amp; Enlèvements</span>
                            </span>
                        </label>
                        <label class="flex cursor-pointer items-start gap-2 rounded-xl border border-slate-200 bg-white p-2.5 text-xs transition hover:border-brand-500 has-[:checked]:border-indigo-500 has-[:checked]:bg-indigo-50">
                            <input type="radio" name="type_etablissement" value="hybride" class="mt-0.5">
                            <span>
                                <strong class="block text-slate-900"><i class="bi bi-building-check me-1 text-indigo-600"></i>Hybride</strong>
                                <span class="text-[11px] text-slate-500">Vente &amp; Magasin</span>
                            </span>
                        </label>
                    </div>
                </div>

                <div class="grid gap-3 sm:grid-cols-2">
                    <div class="sm:col-span-2">
                        <label for="cn-nom" class="label">Nom commercial de la boutique principale *</label>
                        <input id="cn-nom" type="text" name="nom" required autofocus class="field" placeholder="ex: Alimentation Diallo">
                    </div>
                    <div class="sm:col-span-2">
                        <label for="cn-nature" class="label">Nature d'activité *</label>
                        <select id="cn-nature" name="nature_id" required class="field">
                            <option value="">Choisir une nature...</option>
                            @foreach ($dialogNatures as $n)
                                <option value="{{ $n->id }}">{{ $n->name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label for="cn-tel" class="label">Téléphone contact *</label>
                        <input id="cn-tel" type="text" name="telephone" required class="field" placeholder="ex: +223 77 00 00 00">
                    </div>
                    <div>
                        <label for="cn-email-b" class="label">E-mail professionnel boutique</label>
                        <input id="cn-email-b" type="email" name="email" class="field" placeholder="contact@boutique.com (optionnel)">
                    </div>
                    <div class="sm:col-span-2">
                        <label for="cn-adr" class="label">Adresse géographique / Localisation *</label>
                        <input id="cn-adr" type="text" name="adresse" required class="field" placeholder="ex: Quartier Centre, Rue, Ville...">
                    </div>
                </div>

                <div class="border-t border-slate-200 pt-4">
                    <div class="mb-3 text-xs font-extrabold uppercase tracking-wider text-brand-600">Administrateur principal &amp; Quota</div>
                    <div class="grid gap-3 sm:grid-cols-2">
                        <div>
                            <label for="cn-admin" class="label">Nom complet *</label>
                            <input id="cn-admin" type="text" name="nom_admin" required class="field" placeholder="ex: Mamadou Diallo">
                        </div>
                        <div>
                            <label for="cn-limit" class="label">Quota établissements</label>
                            <input id="cn-limit" type="number" name="boutique_limit" min="1" max="500" value="2" class="field font-mono">
                        </div>
                        <div>
                            <label for="cn-email" class="label">Adresse e-mail de connexion *</label>
                            <input id="cn-email" type="email" name="email_admin" required class="field" placeholder="admin@boutique.com">
                        </div>
                        <div>
                            <label for="cn-pass" class="label">Mot de passe (min. 6) *</label>
                            <input id="cn-pass" type="password" name="password_admin" required minlength="6" class="field" placeholder="••••••••">
                        </div>
                    </div>
                </div>
            </div>

            {{-- ONGLET 2 : STYLE, FISCALITÉ & FACTURATION --}}
            <div id="cn-panel-style" class="hidden space-y-4">
                <div class="grid gap-3 sm:grid-cols-2">
                    <div>
                        <label for="cn-format" class="label">Format d'impression</label>
                        <select id="cn-format" name="format_facture" class="field">
                            <option value="A4" selected>Facture A4 Standard</option>
                            <option value="A5">Format A5 Compact</option>
                            <option value="80mm">Ticket Caisse (80mm)</option>
                        </select>
                    </div>
                    <div>
                        <label for="cn-modele" class="label">Modèle de facturation (tous documents)</label>
                        <select id="cn-modele" name="modele_facture" class="field">
                            <option value="default" selected>Classique MalCom (Par défaut)</option>
                            <option value="carnet_uemoa">Carnet Facturier UEMOA (Souche)</option>
                            <option value="dima_distribution">Distribution &amp; Négoce (5 colonnes)</option>
                            <option value="corporate_bandeau">Zoho Modern &amp; Bandeau KPI</option>
                            <option value="minimal_swiss">Pennylane Fenêtre Droite</option>
                            <option value="industriel_grille">Sage 100 &amp; Grille B2B</option>
                            <option value="prestige_or">Odoo Prestige Centré</option>
                        </select>
                    </div>
                </div>

                <div class="grid gap-3 sm:grid-cols-2">
                    <div>
                        <label for="cn-devise" class="label">Devise monétaire</label>
                        <div class="mb-1.5 flex flex-wrap gap-1">
                            @foreach ($cnCurPresets as $cur)
                                <button type="button" onclick="document.getElementById('cn-devise').value='{{ $cur }}'"
                                    class="rounded-md border border-slate-200 bg-slate-100 px-2 py-0.5 text-[11px] font-bold text-slate-700 hover:bg-slate-200">
                                    {{ $cur }}
                                </button>
                            @endforeach
                        </div>
                        <input id="cn-devise" type="text" name="devise" value="FCFA" maxlength="16" class="field font-mono" placeholder="FCFA">
                    </div>
                    <div>
                        <label for="cn-logo" class="label">Logo de la boutique (PNG, JPG, WebP)</label>
                        <input id="cn-logo" type="file" name="logo" accept="image/*" class="field text-xs file:mr-2 file:rounded-lg file:border-0 file:bg-slate-100 file:px-2.5 file:py-1 file:text-xs file:font-bold file:text-slate-700">
                        <p class="mt-1 text-[11px] text-slate-500">Optionnel (max 3 Mo). Utilisé dans l'en-tête des factures et PDF.</p>
                    </div>
                </div>

                <div class="border-t border-slate-200 pt-3">
                    <div class="mb-2 text-xs font-extrabold uppercase tracking-wider text-slate-600">Mentions fiscales &amp; bancaires</div>
                    <div class="grid gap-3 sm:grid-cols-3">
                        <div>
                            <label for="cn-nif" class="label">N° NIF</label>
                            <input id="cn-nif" type="text" name="numero_nif" class="field font-mono" placeholder="081136259T">
                        </div>
                        <div>
                            <label for="cn-rccm" class="label">N° RCCM</label>
                            <input id="cn-rccm" type="text" name="numero_rccm" class="field font-mono" placeholder="MA-BKO-2026-...">
                        </div>
                        <div>
                            <label for="cn-rib" class="label">Compte bancaire / RIB</label>
                            <input id="cn-rib" type="text" name="compte_bancaire" class="field font-mono" placeholder="ML 016 ...">
                        </div>
                    </div>
                </div>

                <div class="border-t border-slate-200 pt-3">
                    <div class="mb-2 text-xs font-extrabold uppercase tracking-wider text-slate-600">Charte graphique des factures</div>
                    <div class="grid gap-3 sm:grid-cols-2">
                        <div>
                            <label for="cn-cp-txt" class="label">Couleur principale</label>
                            <div class="flex items-center gap-2">
                                <input id="cn-cp-col" type="color" value="#6b3afd" class="h-10 w-12 cursor-pointer rounded-lg border border-slate-200"
                                    oninput="document.getElementById('cn-cp-txt').value=this.value">
                                <input id="cn-cp-txt" type="text" name="couleur_principale" value="#6b3afd" maxlength="20" class="field font-mono uppercase"
                                    oninput="if(/^#[0-9a-fA-F]{6}$/.test(this.value)) document.getElementById('cn-cp-col').value=this.value">
                            </div>
                        </div>
                        <div>
                            <label for="cn-cs-txt" class="label">Couleur secondaire / Accent</label>
                            <div class="flex items-center gap-2">
                                <input id="cn-cs-col" type="color" value="#10b981" class="h-10 w-12 cursor-pointer rounded-lg border border-slate-200"
                                    oninput="document.getElementById('cn-cs-txt').value=this.value">
                                <input id="cn-cs-txt" type="text" name="couleur_secondaire" value="#10b981" maxlength="20" class="field font-mono uppercase"
                                    oninput="if(/^#[0-9a-fA-F]{6}$/.test(this.value)) document.getElementById('cn-cs-col').value=this.value">
                            </div>
                        </div>
                    </div>
                </div>

                <div class="grid gap-3 sm:grid-cols-2 border-t border-slate-200 pt-3">
                    <div>
                        <label for="cn-desc" class="label">Slogan / Sous-titre de l'en-tête</label>
                        <input id="cn-desc" type="text" name="description_facture" class="field" placeholder="ex: Commerce Général, Gros & Détail">
                    </div>
                    <div>
                        <label for="cn-footer" class="label">Mention légale de bas de page (Pied PDF)</label>
                        <input id="cn-footer" type="text" name="footer_facture" class="field" placeholder="ex: Merci de votre confiance !">
                    </div>
                </div>
            </div>
        </div>

        <div class="modal-foot flex items-center justify-between gap-2">
            <div class="text-[11px] text-slate-500">
                <button type="button" id="cn-next-btn" onclick="switchCreateNetworkTab('style')" class="font-bold text-brand-600 hover:underline">
                    Configurer le style &amp; la facturation →
                </button>
                <button type="button" id="cn-prev-btn" onclick="switchCreateNetworkTab('general')" class="hidden font-bold text-slate-600 hover:underline">
                    ← Retour aux coordonnées
                </button>
            </div>
            <div class="flex items-center gap-2">
                <button type="button" class="btn btn-ghost" onclick="this.closest('dialog').close()">Annuler</button>
                <button type="submit" class="btn btn-primary"><i class="bi bi-check-lg"></i> Créer le réseau</button>
            </div>
        </div>
    </form>
</dialog>

<script>
    if (!window.switchCreateNetworkTab) {
        window.switchCreateNetworkTab = function(tab) {
            const isStyle = tab === 'style';
            document.getElementById('cn-panel-general')?.classList.toggle('hidden', isStyle);
            document.getElementById('cn-panel-style')?.classList.toggle('hidden', !isStyle);
            const btnG = document.getElementById('cn-tab-btn-general');
            const btnS = document.getElementById('cn-tab-btn-style');
            if (btnG && btnS) {
                btnG.classList.toggle('border-brand-600', !isStyle);
                btnG.classList.toggle('bg-white', !isStyle);
                btnG.classList.toggle('text-brand-700', !isStyle);
                btnG.classList.toggle('font-extrabold', !isStyle);
                btnG.classList.toggle('border-transparent', isStyle);
                btnG.classList.toggle('text-slate-500', isStyle);
                btnS.classList.toggle('border-brand-600', isStyle);
                btnS.classList.toggle('bg-white', isStyle);
                btnS.classList.toggle('text-brand-700', isStyle);
                btnS.classList.toggle('font-extrabold', isStyle);
                btnS.classList.toggle('border-transparent', !isStyle);
                btnS.classList.toggle('text-slate-500', !isStyle);
            }
            document.getElementById('cn-next-btn')?.classList.toggle('hidden', isStyle);
            document.getElementById('cn-prev-btn')?.classList.toggle('hidden', !isStyle);
        };
    }
</script>
