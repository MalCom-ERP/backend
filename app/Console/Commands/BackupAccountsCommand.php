<?php

namespace App\Console\Commands;

use App\Http\Controllers\BackupController;
use App\Models\Boutique;
use App\Models\User;
use App\Services\GoogleDriveBackupService;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;

class BackupAccountsCommand extends Command
{
    /**
     * Signature de la commande Artisan.
     */
    protected $signature = 'backup:accounts {--retention=0 : Jours de conservation (0 = garder uniquement la dernière sauvegarde, les anciennes sont supprimées)} {--skip-drive : Ne pas synchroniser vers Google Drive}';

    /**
     * Description de la commande.
     */
    protected $description = 'Génère une sauvegarde automatique compressée (.sql.gz) par Compte Principal ainsi qu\'une sauvegarde globale, et synchronise sur Google Drive si connecté.';

    public function handle(): int
    {
        @ini_set('memory_limit', '512M');
        @set_time_limit(600);

        // Permet au groupe partagé www-data (web + cron) d'écrire/supprimer les archives sans blocage.
        $oldUmask = umask(0002);
        try {
        $retentionDays = max(0, (int)$this->option('retention'));
        // Fichiers créés lors de cette exécution (jamais supprimés par la rotation).
        $freshFiles = [];
        $timestamp = Carbon::now()->format('Y-m-d_H-i-s');
        $backupController = app(BackupController::class);

        $baseDir = storage_path('app/backups');
        $globalDir = "{$baseDir}/global";
        $accountsDir = "{$baseDir}/accounts";

        File::ensureDirectoryExists($globalDir);
        File::ensureDirectoryExists($accountsDir);
        @chmod($baseDir, 0775);
        @chmod($globalDir, 0775);
        @chmod($accountsDir, 0775);

        $this->info("🚀 Démarrage de la sauvegarde automatique MalCom ({$timestamp})...");

        // 1. Sauvegarde globale intégrale compressée (.sql.gz)
        $globalFile = "{$globalDir}/backup_global_{$timestamp}.sql.gz";
        $outGlobal = fopen("compress.zlib://{$globalFile}", 'wb');
        $globalOk = false;
        if ($outGlobal) {
            $backupController->writeFullDatabaseSqlDump($outGlobal);
            fclose($outGlobal);
            @chmod($globalFile, 0664);
            if (is_file($globalFile) && filesize($globalFile) > 0) {
                $freshFiles[] = realpath($globalFile);
                $globalOk = true;
            }
            $this->info("✅ Sauvegarde globale compressée créée : " . basename($globalFile));
        }

        // 2. Sauvegarde isolée compressée pour chaque Compte Principal possédant au moins une boutique
        $ownerIds = Boutique::whereNotNull('user_id')->pluck('user_id')->unique()->toArray();
        $principalUsers = User::whereIn('id', $ownerIds)
            ->orWhere('role', 'admin')
            ->get()
            ->unique('id');

        $accountCount = 0;
        $accountGzPaths = [];
        foreach ($principalUsers as $user) {
            $boutiqueIds = $backupController->getBoutiqueIdsForAccount($user);
            if (empty($boutiqueIds)) {
                continue;
            }

            $slug = Str::slug($user->name ?: 'compte-' . $user->id);
            $accountFolder = "{$accountsDir}/account_{$user->id}_{$slug}";
            File::ensureDirectoryExists($accountFolder);
            @chmod($accountFolder, 0775);

            $filePath = "{$accountFolder}/backup_compte_{$user->id}_{$slug}_{$timestamp}.sql.gz";
            $outAccount = fopen("compress.zlib://{$filePath}", 'wb');
            if ($outAccount) {
                $backupController->writeScopedBoutiquesSqlDump(
                    $outAccount,
                    $boutiqueIds,
                    "COMPTE PRINCIPAL #{$user->id} : {$user->name} ({$user->email})",
                    $user->id
                );
                fclose($outAccount);
                @chmod($filePath, 0664);
                if (is_file($filePath) && filesize($filePath) > 0) {
                    $freshFiles[] = realpath($filePath);
                    $accountGzPaths[] = [
                        'path' => $filePath,
                        'prefix' => "backup_compte_{$user->id}_",
                    ];
                }
                $accountCount++;
                $this->info("   ↳ Compte Principal [{$user->name}] (" . count($boutiqueIds) . " boutique(s)) sauvegardé (.sql.gz).");
            }
        }

        // 3. Rotation des sauvegardes
        //    - retention = 0 : on ne garde QUE la sauvegarde qui vient d'être créée (global + par compte),
        //      toutes les précédentes sont supprimées pour éviter de saturer le disque du serveur.
        //    - retention > 0 : suppression des fichiers plus vieux que X jours.
        $deletedCount = 0;
        $cutoff = Carbon::now()->subDays($retentionDays)->getTimestamp();

        // Sécurité : si aucune nouvelle sauvegarde n'a pu être écrite, on ne supprime rien.
        if ($retentionDays > 0 || !empty($freshFiles)) {
            foreach (File::allFiles($baseDir) as $file) {
                if (!Str::endsWith($file->getFilename(), ['.sql', '.gz'])) {
                    continue;
                }
                $isOld = $retentionDays <= 0
                    ? !in_array(realpath($file->getPathname()), $freshFiles, true)
                    : $file->getMTime() < $cutoff;
                if ($isOld) {
                    File::delete($file->getPathname());
                    $deletedCount++;
                }
            }

            // Suppression des dossiers de comptes devenus vides.
            foreach (File::directories($accountsDir) as $dir) {
                if (empty(File::allFiles($dir))) {
                    File::deleteDirectory($dir);
                }
            }
        }

        // 4. Synchronisation hors-site Google Drive (.sql.gz) si activée
        $driveMeta = ['synced' => false, 'reason' => $this->option('skip-drive') ? 'Ignorée (--skip-drive)' : 'Non configurée'];
        if (!$this->option('skip-drive')) {
            try {
                /** @var GoogleDriveBackupService $driveService */
                $driveService = app(GoogleDriveBackupService::class);
                if ($driveService->isConnected()) {
                    $driveMeta = $driveService->syncLatestBackups($globalOk ? $globalFile : null, $accountGzPaths);
                    $this->info("☁️  Google Drive synchronisé (" . count($driveMeta['uploaded'] ?? []) . " fichier(s), {$driveMeta['pruned']} ancien(s) supprimé(s)).");
                }
            } catch (\Throwable $e) {
                $driveMeta = ['synced' => false, 'error' => $e->getMessage()];
                $this->warn("⚠️  Erreur synchro Google Drive (la sauvegarde locale est conservée) : " . $e->getMessage());
                try {
                    $tg = app(\App\Services\TelegramAlertService::class);
                    if ($tg->getConfig()['notify_backup_fail'] ?? true) {
                        $tg->sendCustomAlert('backup_fail', 'Échec de synchronisation Google Drive', [
                            'Détail' => $e->getMessage(),
                            'Sauvegarde locale' => 'Conservée sur le VPS',
                        ], 'error');
                    }
                } catch (\Throwable) {}
            }
        }

        // Enregistrer les métadonnées de dernière exécution
        File::put("{$baseDir}/last_backup.json", json_encode([
            'last_run_at' => Carbon::now()->toIso8601String(),
            'last_run_formatted' => Carbon::now()->format('d/m/Y à H:i:s'),
            'accounts_backed_up' => $accountCount,
            'format' => 'sql.gz',
            'mode' => $retentionDays <= 0 ? 'latest_only' : 'days',
            'retention_days' => $retentionDays,
            'pruned_files' => $deletedCount,
            'google_drive' => $driveMeta,
        ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
        @chmod("{$baseDir}/last_backup.json", 0664);

        $this->info("🎉 Sauvegarde terminée avec succès ({$accountCount} compte(s) principal(aux), {$deletedCount} ancien(s) fichier(s) purgé(s)).");
        return self::SUCCESS;
        } finally {
            umask($oldUmask);
        }
    }
}

