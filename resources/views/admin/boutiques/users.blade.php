@extends('layouts.admin')
@section('title', 'Utilisateurs · ' . $boutique->nom)

@section('content')
<div class="space-y-6">
    {{-- En-tête --}}
    <div class="flex flex-col gap-3 sm:flex-row sm:items-end sm:justify-between">
        <div>
            <a href="{{ route('admin.boutiques.show', $boutique) }}" class="inline-flex items-center gap-1.5 text-xs font-bold text-slate-500 hover:text-slate-900">
                <i class="bi bi-arrow-left"></i> Retour à {{ $boutique->nom }}
            </a>
            <h1 class="mt-2 text-2xl font-extrabold tracking-tight sm:text-3xl">Utilisateurs · {{ $boutique->nom }}</h1>
            <p class="mt-1 text-sm text-slate-500">
                {{ $boutique->nature->name ?? 'Boutique' }} · Gestion des comptes et simulation directe d'un rôle client.
            </p>
        </div>
        <div class="flex flex-wrap gap-2">
            <form method="POST" action="{{ route('admin.boutiques.superviser', $boutique) }}" target="_blank">
                @csrf
                <button type="submit" class="btn btn-supervise">
                    <i class="bi bi-eye"></i> Superviser en Admin
                </button>
            </form>
            <button type="button" data-open="user-create-dialog" class="btn btn-primary">
                <i class="bi bi-person-plus"></i> Ajouter un utilisateur
            </button>
        </div>
    </div>

    {{-- KPIs --}}
    <div class="grid grid-cols-1 gap-4 sm:grid-cols-3">
        <div class="kpi-card">
            <div class="flex items-start justify-between gap-3">
                <div>
                    <p class="label">Total comptes</p>
                    <p class="mt-2 text-3xl font-extrabold text-slate-900">{{ $users->count() }}</p>
                </div>
                <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-brand-50 text-brand-700">
                    <i class="bi bi-people-fill text-lg"></i>
                </span>
            </div>
        </div>
        <div class="kpi-card">
            <div class="flex items-start justify-between gap-3">
                <div>
                    <p class="label">Comptes actifs</p>
                    <p class="mt-2 text-3xl font-extrabold text-emerald-600">{{ $users->where('is_active', true)->count() }}</p>
                </div>
                <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-emerald-50 text-emerald-600">
                    <i class="bi bi-check-circle-fill text-lg"></i>
                </span>
            </div>
        </div>
        <div class="kpi-card">
            <div class="flex items-start justify-between gap-3">
                <div>
                    <p class="label">Suspendus</p>
                    <p class="mt-2 text-3xl font-extrabold text-rose-600">{{ $users->where('is_active', false)->count() }}</p>
                </div>
                <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-rose-50 text-rose-600">
                    <i class="bi bi-slash-circle-fill text-lg"></i>
                </span>
            </div>
        </div>
    </div>

    {{-- Liste --}}
    <section class="card overflow-hidden">
        <div class="flex flex-wrap items-center justify-between gap-3 border-b border-slate-200 bg-slate-50 px-4 py-3 sm:px-5">
            <div>
                <h2 class="text-sm font-extrabold text-slate-900">Comptes rattachés</h2>
                <p class="text-xs text-slate-500">Utilisez « Simuler » pour reproduire exactement l'interface et les permissions de l'utilisateur.</p>
            </div>
            <input type="search" id="searchUserInput" oninput="filterUsers()" placeholder="Filtrer par nom ou email..." class="field !min-h-[2.25rem] !w-full sm:!w-64 !text-xs">
        </div>

        <div class="table-wrapper" tabindex="0" role="region" aria-label="Utilisateurs de la boutique">
            <table class="rtable">
                <thead>
                    <tr>
                        <th>Utilisateur</th>
                        <th>Rôle</th>
                        <th>Statut</th>
                        <th class="text-right">Actions &amp; Support</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($users as $u)
                        <tr class="user-row">
                            <th>
                                <div class="flex items-center gap-3">
                                    <span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-xl bg-brand-50 text-xs font-extrabold text-brand-700">
                                        {{ strtoupper(substr($u->name, 0, 2)) }}
                                    </span>
                                    <div class="min-w-0">
                                        <p class="user-name truncate font-bold text-slate-900">{{ $u->name }}</p>
                                        <p class="user-email truncate text-xs font-normal text-slate-500">{{ $u->email }}</p>
                                    </div>
                                </div>
                            </th>
                            <td data-label="Rôle">
                                <span class="badge tone-slate uppercase">{{ $u->role }}</span>
                            </td>
                            <td data-label="Statut">
                                <span class="badge {{ $u->is_active ? 'tone-emerald' : 'tone-rose' }}">
                                    {{ $u->is_active ? 'Actif' : 'Suspendu' }}
                                </span>
                            </td>
                            <td class="cell-actions">
                                <div class="flex flex-wrap justify-end gap-1.5">
                                    <form method="POST" action="{{ route('admin.boutiques.superviser', $boutique) }}" target="_blank">
                                        @csrf
                                        <input type="hidden" name="user_id" value="{{ $u->id }}">
                                        <button type="submit" class="btn btn-supervise btn-sm" title="Ouvrir MalCom dans la session de {{ $u->name }}">
                                            <i class="bi bi-eye"></i> Simuler
                                        </button>
                                    </form>
                                    <button type="button" onclick="openPasswordModal({{ $u->id }}, @js($u->name))" class="btn btn-ghost btn-sm">
                                        <i class="bi bi-key"></i> Mot de passe
                                    </button>
                                    <form method="POST" action="{{ route('admin.users.toggle-status', $u) }}">
                                        @csrf
                                        <button type="submit" class="btn {{ $u->is_active ? 'btn-soft-danger' : 'btn-ghost text-emerald-700' }} btn-sm">
                                            {{ $u->is_active ? 'Suspendre' : 'Activer' }}
                                        </button>
                                    </form>
                                    <form method="POST" action="{{ route('admin.users.destroy', $u) }}"
                                        onsubmit="return confirmSubmit(event, 'Supprimer cet utilisateur ?', 'Le compte de {{ $u->name }} sera définitivement supprimé.', 'Supprimer')">
                                        @csrf @method('DELETE')
                                        <button type="submit" class="btn btn-soft-danger btn-sm" title="Supprimer"><i class="bi bi-trash3"></i></button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="4" class="py-10 text-center text-sm text-slate-500">Aucun utilisateur rattaché à cette boutique.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>
</div>

{{-- Dialog: Nouvel utilisateur --}}
<dialog id="user-create-dialog" class="modal" aria-labelledby="uc-title" closedby="any">
    <div class="modal-head">
        <div>
            <h2 id="uc-title" class="text-base font-extrabold">Nouvel utilisateur</h2>
            <p class="text-xs text-slate-500">Boutique : {{ $boutique->nom }}</p>
        </div>
        <form method="dialog"><button class="btn btn-ghost btn-sm" value="cancel" aria-label="Fermer"><i class="bi bi-x-lg"></i></button></form>
    </div>
    <form method="POST" action="{{ route('admin.boutiques.users.store', $boutique) }}" class="flex min-h-0 flex-1 flex-col">
        @csrf
        <div class="modal-body space-y-4">
            <div>
                <label class="label">Nom complet</label>
                <input type="text" name="name" required placeholder="Ex: Amadou Diallo" class="field">
            </div>
            <div>
                <label class="label">Adresse email</label>
                <input type="email" name="email" required placeholder="amadou@boutique.com" class="field">
            </div>
            <div>
                <label class="label">Rôle</label>
                <select name="role" required class="field">
                    <option value="vendeur">Vendeur / Caissier</option>
                    <option value="gestionnaire">Gestionnaire de Stock</option>
                    <option value="comptable">Comptable</option>
                    <option value="admin">Administrateur Boutique</option>
                </select>
            </div>
            <div>
                <label class="label">Mot de passe initial</label>
                <input type="password" name="password" required minlength="6" placeholder="Minimum 6 caractères" class="field">
            </div>
        </div>
        <div class="modal-foot">
            <button type="button" onclick="this.closest('dialog').close()" class="btn btn-ghost">Annuler</button>
            <button type="submit" class="btn btn-primary">Créer le compte</button>
        </div>
    </form>
</dialog>

{{-- Dialog: Modifier mot de passe --}}
<dialog id="user-password-dialog" class="modal" aria-labelledby="up-title" closedby="any">
    <div class="modal-head">
        <div>
            <h2 id="up-title" class="text-base font-extrabold">Réinitialiser le mot de passe</h2>
            <p id="passwordModalUserName" class="text-xs font-semibold text-brand-700"></p>
        </div>
        <form method="dialog"><button class="btn btn-ghost btn-sm" value="cancel" aria-label="Fermer"><i class="bi bi-x-lg"></i></button></form>
    </div>
    <form id="passwordForm" method="POST" action="" class="flex min-h-0 flex-1 flex-col">
        @csrf
        <div class="modal-body space-y-4">
            <div>
                <label class="label">Nouveau mot de passe</label>
                <input type="password" name="password" required minlength="6" placeholder="Minimum 6 caractères" class="field">
            </div>
        </div>
        <div class="modal-foot">
            <button type="button" onclick="this.closest('dialog').close()" class="btn btn-ghost">Annuler</button>
            <button type="submit" class="btn btn-primary">Enregistrer</button>
        </div>
    </form>
</dialog>

@push('scripts')
<script>
    function openPasswordModal(userId, userName) {
        document.getElementById('passwordModalUserName').textContent = userName;
        document.getElementById('passwordForm').action = "{{ url('/admin/users') }}/" + userId + "/update-password";
        document.getElementById('user-password-dialog').showModal();
    }

    function filterUsers() {
        const q = (document.getElementById('searchUserInput').value || '').toLowerCase();
        document.querySelectorAll('.user-row').forEach((row) => {
            const name = row.querySelector('.user-name')?.textContent.toLowerCase() || '';
            const email = row.querySelector('.user-email')?.textContent.toLowerCase() || '';
            row.style.display = (name.includes(q) || email.includes(q)) ? '' : 'none';
        });
    }
</script>
@endpush
@endsection
