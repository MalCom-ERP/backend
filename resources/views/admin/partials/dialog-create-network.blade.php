@php
    $dialogNatures = $natures ?? \App\Models\Nature::where('is_active', true)->orderBy('name')->get();
@endphp
<dialog id="create-network" class="modal" aria-labelledby="create-network-title" closedby="any">
    <div class="modal-head">
        <div>
            <h1 id="create-network-title" class="text-base font-extrabold">Nouveau réseau de boutique</h1>
            <p class="text-xs text-slate-500">Crée la boutique principale et son administrateur propriétaire.</p>
        </div>
        <form method="dialog"><button class="btn btn-ghost btn-sm" value="cancel" aria-label="Fermer"><i class="bi bi-x-lg"></i></button></form>
    </div>
    <form method="POST" action="{{ route('admin.boutiques.store') }}" class="flex min-h-0 flex-1 flex-col">
        @csrf
        <div class="modal-body space-y-4">
            <div class="grid gap-3 sm:grid-cols-2">
                <div class="sm:col-span-2">
                    <label for="cn-nom" class="label">Nom de la boutique principale *</label>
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
                    <label for="cn-tel" class="label">Téléphone *</label>
                    <input id="cn-tel" type="text" name="telephone" required class="field" placeholder="ex: 77 000 00 00">
                </div>
                <div>
                    <label for="cn-adr" class="label">Adresse *</label>
                    <input id="cn-adr" type="text" name="adresse" required class="field" placeholder="ex: Quartier Centre">
                </div>
            </div>

            <div class="border-t border-slate-200 pt-4">
                <div class="mb-3 text-xs font-extrabold uppercase tracking-wider text-brand-600">Administrateur principal</div>
                <div class="grid gap-3 sm:grid-cols-2">
                    <div class="sm:col-span-2">
                        <label for="cn-admin" class="label">Nom complet *</label>
                        <input id="cn-admin" type="text" name="nom_admin" required class="field" placeholder="ex: Mamadou Diallo">
                    </div>
                    <div>
                        <label for="cn-email" class="label">Adresse e-mail *</label>
                        <input id="cn-email" type="email" name="email_admin" required class="field" placeholder="admin@boutique.com">
                    </div>
                    <div>
                        <label for="cn-pass" class="label">Mot de passe (min. 6) *</label>
                        <input id="cn-pass" type="password" name="password_admin" required minlength="6" class="field" placeholder="••••••••">
                    </div>
                </div>
            </div>
        </div>
        <div class="modal-foot">
            <button type="button" class="btn btn-ghost" onclick="this.closest('dialog').close()">Annuler</button>
            <button type="submit" class="btn btn-primary"><i class="bi bi-check-lg"></i> Créer le réseau</button>
        </div>
    </form>
</dialog>
