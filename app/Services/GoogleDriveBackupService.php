<?php

namespace App\Services;

use Carbon\Carbon;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;

/**
 * Service de synchronisation des sauvegardes compressées (.sql.gz) vers Google Drive.
 * Utilise exclusivement les APIs HTTP/cURL natives (aucun package externe requis)
 * et conserve uniquement la dernière archive par portée sur Google Drive.
 */
class GoogleDriveBackupService
{
    private const AUTH_URL = 'https://accounts.google.com/o/oauth2/v2/auth';
    private const TOKEN_URL = 'https://oauth2.googleapis.com/token';
    private const DRIVE_FILES_URL = 'https://www.googleapis.com/drive/v3/files';
    private const DRIVE_UPLOAD_URL = 'https://www.googleapis.com/upload/drive/v3/files';
    private const SCOPE = 'https://www.googleapis.com/auth/drive.file';
    private const DEFAULT_FOLDER_NAME = 'MalCom-Backups';

    public function configPath(): string
    {
        return storage_path('app/backups/google_drive_config.json');
    }

    public function getConfig(): array
    {
        $defaults = [
            'client_id' => trim((string) env('GOOGLE_DRIVE_CLIENT_ID', '')),
            'client_secret' => trim((string) env('GOOGLE_DRIVE_CLIENT_SECRET', '')),
            'refresh_token' => trim((string) env('GOOGLE_DRIVE_REFRESH_TOKEN', '')),
            'folder_id' => trim((string) env('GOOGLE_DRIVE_FOLDER_ID', '')),
            'folder_name' => self::DEFAULT_FOLDER_NAME,
            'include_accounts' => filter_var(env('GOOGLE_DRIVE_INCLUDE_ACCOUNTS', true), FILTER_VALIDATE_BOOLEAN),
            'connected_email' => null,
            'connected_at' => null,
            'last_sync_at' => null,
            'last_sync_status' => null,
            'last_error' => null,
            'last_uploaded_files' => [],
            'pruned_drive_files' => 0,
        ];

        $path = $this->configPath();
        if (File::exists($path)) {
            $decoded = json_decode(File::get($path), true);
            if (is_array($decoded)) {
                return array_merge($defaults, $decoded);
            }
        }

        return $defaults;
    }

    public function saveConfig(array $partial): array
    {
        $path = $this->configPath();
        File::ensureDirectoryExists(dirname($path));

        $merged = array_merge($this->getConfig(), $partial);
        File::put($path, json_encode($merged, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
        @chmod($path, 0600);

        return $merged;
    }

    public function isConfigured(): bool
    {
        $cfg = $this->getConfig();
        return !empty($cfg['client_id']) && !empty($cfg['client_secret']);
    }

    public function isConnected(): bool
    {
        $cfg = $this->getConfig();
        return $this->isConfigured() && !empty($cfg['refresh_token']);
    }

    public function getAuthorizationUrl(string $redirectUri, string $state): string
    {
        $cfg = $this->getConfig();

        return self::AUTH_URL . '?' . http_build_query([
            'client_id' => $cfg['client_id'],
            'redirect_uri' => $redirectUri,
            'response_type' => 'code',
            'scope' => self::SCOPE,
            'access_type' => 'offline',
            'prompt' => 'consent',
            'include_granted_scopes' => 'true',
            'state' => $state,
        ]);
    }

    public function exchangeCode(string $code, string $redirectUri): array
    {
        $cfg = $this->getConfig();
        if (!$this->isConfigured()) {
            throw new \RuntimeException('Client ID ou Client Secret Google Drive manquant.');
        }

        $resp = Http::asForm()->timeout(30)->post(self::TOKEN_URL, [
            'code' => $code,
            'client_id' => $cfg['client_id'],
            'client_secret' => $cfg['client_secret'],
            'redirect_uri' => $redirectUri,
            'grant_type' => 'authorization_code',
        ]);

        if (!$resp->successful()) {
            $err = $resp->json('error_description') ?: $resp->json('error') ?: $resp->body();
            throw new \RuntimeException('Échec OAuth Google Drive : ' . $err);
        }

        $data = $resp->json();
        $refreshToken = $data['refresh_token'] ?? $cfg['refresh_token'];
        if (empty($refreshToken)) {
            throw new \RuntimeException('Google n\'a pas renvoyé de refresh_token. Révoquez l\'accès existant ou réessayez avec prompt=consent.');
        }

        $email = $cfg['connected_email'];
        $accessToken = $data['access_token'] ?? null;
        if ($accessToken) {
            $about = Http::withToken($accessToken)->timeout(15)->get('https://www.googleapis.com/drive/v3/about', [
                'fields' => 'user(emailAddress,displayName)',
            ]);
            if ($about->successful()) {
                $email = $about->json('user.emailAddress') ?: $email;
            }
        }

        return $this->saveConfig([
            'refresh_token' => $refreshToken,
            'connected_email' => $email,
            'connected_at' => Carbon::now()->toIso8601String(),
            'last_error' => null,
        ]);
    }

    public function disconnect(): void
    {
        $this->saveConfig([
            'refresh_token' => '',
            'connected_email' => null,
            'connected_at' => null,
            'last_error' => null,
        ]);
    }

    /**
     * Envoie la dernière sauvegarde globale (et éventuellement celles des comptes) sur Google Drive,
     * puis supprime les versions précédentes sur Drive pour ne garder que la dernière copie.
     */
    public function syncLatestBackups(?string $globalGzPath, array $accountGzPaths = []): array
    {
        $cfg = $this->getConfig();
        if (!$this->isConnected()) {
            return [
                'synced' => false,
                'reason' => 'Google Drive non connecté.',
                'uploaded' => [],
                'pruned' => 0,
            ];
        }

        try {
            $accessToken = $this->refreshAccessToken($cfg['client_id'], $cfg['client_secret'], $cfg['refresh_token']);
            $folderId = $this->ensureTargetFolder($accessToken, $cfg);

            $uploaded = [];
            $prunedTotal = 0;

            if ($globalGzPath && is_file($globalGzPath) && filesize($globalGzPath) > 0) {
                $fileId = $this->resumableUpload($accessToken, $folderId, $globalGzPath);
                $uploaded[] = [
                    'name' => basename($globalGzPath),
                    'id' => $fileId,
                    'size' => filesize($globalGzPath),
                ];
                $prunedTotal += $this->prunePreviousByPrefix($accessToken, $folderId, 'backup_global_', $fileId);
            }

            if (!empty($cfg['include_accounts'])) {
                foreach ($accountGzPaths as $item) {
                    $path = $item['path'] ?? null;
                    $prefix = $item['prefix'] ?? null;
                    if (!$path || !$prefix || !is_file($path) || filesize($path) <= 0) {
                        continue;
                    }
                    $fileId = $this->resumableUpload($accessToken, $folderId, $path);
                    $uploaded[] = [
                        'name' => basename($path),
                        'id' => $fileId,
                        'size' => filesize($path),
                    ];
                    $prunedTotal += $this->prunePreviousByPrefix($accessToken, $folderId, $prefix, $fileId);
                }
            }

            $now = Carbon::now()->toIso8601String();
            $this->saveConfig([
                'folder_id' => $folderId,
                'last_sync_at' => $now,
                'last_sync_status' => 'ok',
                'last_error' => null,
                'last_uploaded_files' => $uploaded,
                'pruned_drive_files' => $prunedTotal,
            ]);

            return [
                'synced' => true,
                'folder_id' => $folderId,
                'last_sync_at' => $now,
                'uploaded' => $uploaded,
                'pruned' => $prunedTotal,
            ];
        } catch (\Throwable $e) {
            $this->saveConfig([
                'last_sync_at' => Carbon::now()->toIso8601String(),
                'last_sync_status' => 'error',
                'last_error' => $e->getMessage(),
            ]);
            throw $e;
        }
    }

    private function refreshAccessToken(string $clientId, string $clientSecret, string $refreshToken): string
    {
        $resp = Http::asForm()->timeout(25)->post(self::TOKEN_URL, [
            'client_id' => $clientId,
            'client_secret' => $clientSecret,
            'refresh_token' => $refreshToken,
            'grant_type' => 'refresh_token',
        ]);

        if (!$resp->successful() || !$resp->json('access_token')) {
            $err = $resp->json('error_description') ?: $resp->json('error') ?: $resp->body();
            throw new \RuntimeException('Impossible de rafraîchir le jeton Google Drive : ' . $err);
        }

        return (string) $resp->json('access_token');
    }

    private function ensureTargetFolder(string $accessToken, array $cfg): string
    {
        $configuredId = trim((string) ($cfg['folder_id'] ?? ''));
        if ($configuredId !== '') {
            $check = Http::withToken($accessToken)->timeout(15)->get(self::DRIVE_FILES_URL . '/' . $configuredId, [
                'fields' => 'id,name,trashed',
            ]);
            if ($check->successful() && !$check->json('trashed')) {
                return $configuredId;
            }
        }

        $folderName = trim((string) ($cfg['folder_name'] ?? self::DEFAULT_FOLDER_NAME)) ?: self::DEFAULT_FOLDER_NAME;
        $safeName = str_replace("'", "\\'", $folderName);

        $search = Http::withToken($accessToken)->timeout(15)->get(self::DRIVE_FILES_URL, [
            'q' => "name='{$safeName}' and mimeType='application/vnd.google-apps.folder' and trashed=false",
            'fields' => 'files(id,name)',
            'pageSize' => 5,
        ]);

        if ($search->successful()) {
            $existing = $search->json('files.0.id');
            if ($existing) {
                $this->saveConfig(['folder_id' => $existing]);
                return $existing;
            }
        }

        $create = Http::withToken($accessToken)->timeout(15)->post(self::DRIVE_FILES_URL, [
            'name' => $folderName,
            'mimeType' => 'application/vnd.google-apps.folder',
        ]);

        if (!$create->successful() || !$create->json('id')) {
            throw new \RuntimeException('Impossible de créer le dossier Google Drive : ' . $create->body());
        }

        $newId = (string) $create->json('id');
        $this->saveConfig(['folder_id' => $newId]);
        return $newId;
    }

    private function resumableUpload(string $accessToken, string $folderId, string $filePath): string
    {
        $fileSize = filesize($filePath);
        $fileName = basename($filePath);

        $initResp = Http::withToken($accessToken)
            ->withHeaders([
                'X-Upload-Content-Type' => 'application/gzip',
                'X-Upload-Content-Length' => (string) $fileSize,
            ])
            ->timeout(25)
            ->post(self::DRIVE_UPLOAD_URL . '?uploadType=resumable&fields=id,name,size', [
                'name' => $fileName,
                'parents' => [$folderId],
            ]);

        if (!$initResp->successful()) {
            throw new \RuntimeException("Initialisation upload Drive échouée ({$fileName}) : " . $initResp->body());
        }

        $uploadUrl = $initResp->header('Location') ?: $initResp->header('location');
        if (!$uploadUrl) {
            throw new \RuntimeException("En-tête Location manquant lors de l'upload Drive ({$fileName}).");
        }

        $fh = fopen($filePath, 'rb');
        if (!$fh) {
            throw new \RuntimeException("Impossible d'ouvrir le fichier {$filePath}.");
        }

        $ch = curl_init($uploadUrl);
        curl_setopt_array($ch, [
            CURLOPT_CUSTOMREQUEST => 'PUT',
            CURLOPT_UPLOAD => true,
            CURLOPT_INFILE => $fh,
            CURLOPT_INFILESIZE => $fileSize,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 600,
            CURLOPT_HTTPHEADER => [
                'Authorization: Bearer ' . $accessToken,
                'Content-Type: application/gzip',
                'Content-Length: ' . $fileSize,
            ],
        ]);

        $raw = curl_exec($ch);
        $httpCode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $curlErr = curl_error($ch);
        curl_close($ch);
        fclose($fh);

        if ($curlErr || $httpCode < 200 || $httpCode >= 300) {
            throw new \RuntimeException("Échec transfert Google Drive ({$fileName}, HTTP {$httpCode}) : " . ($curlErr ?: $raw));
        }

        $decoded = json_decode((string) $raw, true);
        $fileId = $decoded['id'] ?? null;
        if (!$fileId) {
            throw new \RuntimeException("Identifiant Drive absent après upload ({$fileName}).");
        }

        return (string) $fileId;
    }

    private function prunePreviousByPrefix(string $accessToken, string $folderId, string $prefix, string $keepFileId): int
    {
        $safePrefix = str_replace("'", "\\'", $prefix);
        $list = Http::withToken($accessToken)->timeout(20)->get(self::DRIVE_FILES_URL, [
            'q' => "'{$folderId}' in parents and name contains '{$safePrefix}' and trashed=false",
            'fields' => 'files(id,name)',
            'pageSize' => 100,
        ]);

        if (!$list->successful()) {
            return 0;
        }

        $deleted = 0;
        foreach ((array) $list->json('files') as $file) {
            $id = (string) ($file['id'] ?? '');
            $name = (string) ($file['name'] ?? '');
            if ($id !== '' && $id !== $keepFileId && str_starts_with($name, $prefix)) {
                $del = Http::withToken($accessToken)->timeout(15)->delete(self::DRIVE_FILES_URL . '/' . $id);
                if ($del->successful() || $del->status() === 404) {
                    $deleted++;
                }
            }
        }

        return $deleted;
    }
}
