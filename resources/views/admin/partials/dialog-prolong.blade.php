<dialog id="prolong-dialog" class="modal" aria-labelledby="prolong-title" closedby="any">
    <div class="modal-head">
        <div>
            <h1 id="prolong-title" class="text-base font-extrabold">Prolonger la licence</h1>
            <p class="text-xs text-slate-500">Réseau : <strong data-fill="nom">—</strong> — Prolonge la durée d'échéance de la licence existante sans créer de nouvelle clé (couvre aussi toutes ses filiales).</p>
        </div>
        <form method="dialog"><button class="btn btn-ghost btn-sm" value="cancel" aria-label="Fermer"><i class="bi bi-x-lg"></i></button></form>
    </div>
    <form method="POST" action="" data-dynamic-action class="flex min-h-0 flex-1 flex-col">
        @csrf
        <div class="modal-body space-y-4">
            <div>
                <label for="pd-duree" class="label">Durée d'abonnement *</label>
                <select id="pd-duree" name="duree_jours" class="field" onchange="toggleCustomDays(this, 'pd-custom-wrap')">
                    <option value="30">1 mois (30 jours)</option>
                    <option value="90">3 mois (90 jours)</option>
                    <option value="180">6 mois (180 jours)</option>
                    <option value="365" selected>1 an (365 jours)</option>
                    <option value="99999">À vie (Illimité)</option>
                    <option value="custom">Durée personnalisée...</option>
                </select>
            </div>
            <div id="pd-custom-wrap" class="hidden">
                <input type="hidden" name="duree_mode" value="preset" id="pd-custom-mode">
                <label for="pd-custom" class="label">Nombre de jours</label>
                <input id="pd-custom" type="number" name="duree_jours_custom" min="1" class="field" placeholder="ex: 45">
            </div>
            <div>
                <label for="pd-note" class="label">Note (optionnel)</label>
                <input id="pd-note" type="text" name="note" class="field" placeholder="ex: Paiement Orange Money reçu">
            </div>
        </div>
        <div class="modal-foot">
            <button type="button" class="btn btn-ghost" onclick="this.closest('dialog').close()">Annuler</button>
            <button type="submit" class="btn btn-success"><i class="bi bi-clock-history"></i> Prolonger maintenant</button>
        </div>
    </form>
</dialog>

<script>
    if (!window.toggleCustomDays) {
        window.toggleCustomDays = function(selectEl, wrapId) {
            const wrap = document.getElementById(wrapId);
            if (!wrap) return;
            const isCustom = selectEl.value === 'custom';
            wrap.classList.toggle('hidden', !isCustom);
            const modeInput = wrap.querySelector('input[name="duree_mode"]');
            const numInput = wrap.querySelector('input[name="duree_jours_custom"]');
            if (modeInput) modeInput.value = isCustom ? 'custom' : 'preset';
            if (numInput) numInput.required = isCustom;
        };
    }
</script>
