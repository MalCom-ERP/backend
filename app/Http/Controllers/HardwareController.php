<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;

class HardwareController extends Controller
{
    /**
     * Liste les imprimantes (locales et réseau) ainsi que les scanners / douchettes OS
     * uniquement lorsque l'API s'exécute sur un poste local (ou mode desktop standalone).
     */
    public function devices(Request $request)
    {
        $host = strtolower((string) $request->getHost());
        $isLocal = in_array($host, ['localhost', '127.0.0.1', '::1'], true)
            || str_starts_with($host, '192.168.')
            || str_starts_with($host, '10.')
            || env('DB_CONNECTION') === 'sqlite';

        if (!$isLocal || !function_exists('shell_exec')) {
            return response()->json([
                'is_local_host' => false,
                'printers' => [],
                'scanners' => [],
                'message' => 'Détection matérielle OS disponible uniquement en application Desktop ou sur serveur local.',
            ], 200);
        }

        return response()->json([
            'is_local_host' => true,
            'printers' => $this->detectPrinters(),
            'scanners' => $this->detectScanners(),
        ], 200);
    }

    private function detectPrinters(): array
    {
        $printers = [];
        $os = PHP_OS_FAMILY;

        if ($os === 'Darwin' || $os === 'Linux') {
            $raw = (string) @shell_exec('LC_ALL=C LANG=C lpstat -p -d -v 2>/dev/null');
            if (trim($raw) === '') {
                return [];
            }

            $defaultName = '';
            $uris = [];
            $lines = preg_split('/\r?\n/', $raw) ?: [];

            foreach ($lines as $line) {
                $t = trim($line);
                if (preg_match('/^(?:system default destination:|destination syst[èe]me par d[ée]faut\s*:)\s*(.+)$/iu', $t, $m)) {
                    $defaultName = trim($m[1]);
                } elseif (preg_match('/^(?:device for|mat[ée]riel pour)\s+([^:\s]+)\s*:\s*(.+)$/iu', $t, $m)) {
                    $uris[trim($m[1])] = trim($m[2]);
                }
            }

            foreach ($lines as $line) {
                $t = trim($line);
                $name = null;
                $rest = '';
                if (preg_match('/^printer\s+(\S+)\s*(.*)$/i', $t, $m)) {
                    $name = trim($m[1]);
                    $rest = strtolower($m[2] ?? '');
                } elseif (preg_match('/^l\'imprimante\s+(\S+)\s*(.*)$/iu', $t, $m)) {
                    $name = trim($m[1]);
                    $rest = strtolower($m[2] ?? '');
                }

                if ($name) {
                    $uri = $uris[$name] ?? '';
                    $isOffline = str_contains($rest, 'disabled')
                        || str_contains($rest, 'désactiv')
                        || str_contains($rest, 'desactiv')
                        || str_contains($rest, 'offline')
                        || str_contains($rest, 'unreachable')
                        || str_contains($rest, 'paused');
                    $isBusy = !$isOffline && (str_contains($rest, 'printing') || str_contains($rest, 'en cours'));

                    $status = $isOffline ? 'offline' : ($isBusy ? 'busy' : 'ready');
                    $statusLabel = $isOffline ? 'Hors ligne / Inactive' : ($isBusy ? 'En cours d\'impression' : 'Prête');
                    $connType = $this->classifyConnection($uri);

                    $printers[] = [
                        'name' => $name,
                        'display_name' => str_replace('_', ' ', $name),
                        'is_default' => ($defaultName !== '' && $name === $defaultName),
                        'status' => $status,
                        'status_label' => $statusLabel,
                        'is_ready' => !$isOffline,
                        'is_thermal_hint' => $this->isThermalHint($name . ' ' . $uri),
                        'connection_type' => $connType,
                        'uri' => $uri,
                    ];
                }
            }
        } elseif ($os === 'Windows') {
            $cmd = 'powershell -NoProfile -Command "Get-CimInstance Win32_Printer | Select-Object Name,Default,PrinterStatus,WorkOffline,Network,PortName | ConvertTo-Json -Compress" 2>NUL';
            $raw = trim((string) @shell_exec($cmd));
            if ($raw !== '') {
                $decoded = json_decode($raw, true);
                $items = isset($decoded['Name']) ? [$decoded] : (is_array($decoded) ? $decoded : []);
                foreach ($items as $it) {
                    $name = trim((string) ($it['Name'] ?? ''));
                    if ($name === '') continue;
                    $workOffline = !empty($it['WorkOffline']);
                    $code = (int) ($it['PrinterStatus'] ?? 3);
                    $isBusy = !$workOffline && $code === 4;
                    $status = $workOffline ? 'offline' : ($isBusy ? 'busy' : ($code === 3 || $code === 0 ? 'ready' : 'unknown'));
                    $statusLabel = $status === 'offline'
                        ? 'Hors ligne'
                        : ($status === 'busy' ? 'En cours d\'impression' : ($status === 'ready' ? 'Prête' : 'État inconnu'));

                    $port = (string) ($it['PortName'] ?? '');
                    $isNetwork = !empty($it['Network']) || preg_match('/^\d{1,3}(?:\.\d{1,3}){3}/', $port) || str_contains(strtolower($port), 'wsd') || str_contains(strtolower($port), 'ipp');
                    $isUsb = str_contains(strtolower($port), 'usb');
                    $connType = $isNetwork ? 'network' : ($isUsb ? 'usb' : 'local');

                    $printers[] = [
                        'name' => $name,
                        'display_name' => $name,
                        'is_default' => !empty($it['Default']),
                        'status' => $status,
                        'status_label' => $statusLabel,
                        'is_ready' => ($status === 'ready' || $status === 'busy'),
                        'is_thermal_hint' => $this->isThermalHint($name . ' ' . $port),
                        'connection_type' => $connType,
                        'uri' => $port,
                    ];
                }
            }
        }

        usort($printers, function ($a, $b) {
            if ($a['is_default'] !== $b['is_default']) {
                return $b['is_default'] <=> $a['is_default'];
            }
            return strcmp($a['display_name'], $b['display_name']);
        });

        return $printers;
    }

    private function detectScanners(): array
    {
        $scanners = [];
        $os = PHP_OS_FAMILY;
        $keywords = ['scan', 'barcode', 'douchette', 'honeywell', 'zebra', 'datalogic', 'symbol', 'netum', 'eyoyo', 'sunmi', 'qr', 'reader', 'pos'];

        if ($os === 'Darwin') {
            $raw = (string) @shell_exec('system_profiler SPUSBDataType -json 2>/dev/null');
            $root = json_decode($raw, true);
            if (isset($root['SPUSBDataType']) && is_array($root['SPUSBDataType'])) {
                $collect = function ($nodes) use (&$collect, &$scanners, $keywords) {
                    foreach ($nodes as $node) {
                        if (!is_array($node)) continue;
                        $name = trim((string) ($node['_name'] ?? ''));
                        $vendor = trim((string) ($node['manufacturer'] ?? ''));
                        $lower = strtolower($name . ' ' . $vendor);
                        if ($name !== '') {
                            foreach ($keywords as $kw) {
                                if (str_contains($lower, $kw)) {
                                    $scanners[] = [
                                        'name' => $name,
                                        'connection' => 'USB',
                                        'vendor' => $vendor !== '' ? $vendor : 'USB HID',
                                        'is_default' => false,
                                        'status' => 'ready',
                                        'is_ready' => true,
                                    ];
                                    break;
                                }
                            }
                        }
                        if (!empty($node['_items']) && is_array($node['_items'])) {
                            $collect($node['_items']);
                        }
                    }
                };
                $collect($root['SPUSBDataType']);
            }
        } elseif ($os === 'Windows') {
            $cmd = 'powershell -NoProfile -Command "Get-PnpDevice -Class HIDClass,Image -Status OK | Select-Object FriendlyName,Class | ConvertTo-Json -Compress" 2>NUL';
            $raw = trim((string) @shell_exec($cmd));
            if ($raw !== '') {
                $decoded = json_decode($raw, true);
                $items = isset($decoded['FriendlyName']) ? [$decoded] : (is_array($decoded) ? $decoded : []);
                foreach ($items as $it) {
                    $name = trim((string) ($it['FriendlyName'] ?? ''));
                    $lower = strtolower($name);
                    if ($name === '') continue;
                    foreach ($keywords as $kw) {
                        if (str_contains($lower, $kw)) {
                            $scanners[] = [
                                'name' => $name,
                                'connection' => (string) ($it['Class'] ?? 'HID'),
                                'vendor' => 'Windows PnP',
                                'is_default' => false,
                                'status' => 'ready',
                                'is_ready' => true,
                            ];
                            break;
                        }
                    }
                }
            }
        }

        return $scanners;
    }

    private function classifyConnection(string $uri): string
    {
        $u = strtolower($uri);
        foreach (['ipp://', 'ipps://', 'socket://', 'lpd://', 'smb://', 'dnssd://', 'http://', 'https://', 'bjnp://'] as $prefix) {
            if (str_contains($u, $prefix)) {
                return 'network';
            }
        }
        if (str_contains($u, 'usb://')) {
            return 'usb';
        }
        return 'local';
    }

    private function isThermalHint(string $text): bool
    {
        $l = strtolower($text);
        foreach (['thermal', 'pos', '80mm', '58mm', 'receipt', 'ticket', 'xprinter', 'epson tm', 'tm-t', 'tm-m', 'star', 'tsp', 'bixolon', 'rongta', 'citizen', 'munbyn', 'zywell'] as $kw) {
            if (str_contains($l, $kw)) {
                return true;
            }
        }
        return false;
    }
}
