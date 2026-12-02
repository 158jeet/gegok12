<?php

namespace App\Services\Tagore;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schema;
use Throwable;

class PlatformHealthService
{
    public function snapshot(): array
    {
        $checks = [];

        try {
            DB::connection()->select('SELECT 1');
            $checks['database'] = ['label' => 'Database', 'status' => 'healthy', 'detail' => 'Connection and read probe succeeded.'];
        } catch (Throwable $exception) {
            Log::warning('Tagore platform health database probe failed.', ['exception' => $exception::class]);
            $checks['database'] = ['label' => 'Database', 'status' => 'critical', 'detail' => 'Database connection or read probe failed.'];
        }

        try {
            Cache::store()->get('tagore.platform.health.probe');
            $checks['cache'] = ['label' => 'Cache', 'status' => 'healthy', 'detail' => 'Configured cache store responded.'];
        } catch (Throwable $exception) {
            Log::warning('Tagore platform health cache probe failed.', ['exception' => $exception::class]);
            $checks['cache'] = ['label' => 'Cache', 'status' => 'critical', 'detail' => 'Configured cache store did not respond.'];
        }

        $pendingJobs = null;
        try {
            $pendingJobs = (int) Queue::size();
            $checks['queue'] = [
                'label' => 'Queue',
                'status' => $pendingJobs > 1000 ? 'warning' : 'healthy',
                'detail' => number_format($pendingJobs).' pending jobs on the configured queue.',
            ];
        } catch (Throwable $exception) {
            Log::warning('Tagore platform health queue probe failed.', ['exception' => $exception::class]);
            $checks['queue'] = ['label' => 'Queue', 'status' => 'critical', 'detail' => 'Queue backend did not respond.'];
        }

        $storageWritable = is_dir(storage_path('app'))
            && is_writable(storage_path('app'))
            && is_dir(storage_path('framework'))
            && is_writable(storage_path('framework'));
        $freeBytes = @disk_free_space(storage_path());
        $totalBytes = @disk_total_space(storage_path());
        $lowDisk = $freeBytes !== false && $totalBytes !== false && $totalBytes > 0 && ($freeBytes / $totalBytes) < 0.10;
        $checks['storage'] = [
            'label' => 'Application storage',
            'status' => !$storageWritable ? 'critical' : ($lowDisk ? 'warning' : 'healthy'),
            'detail' => !$storageWritable
                ? 'Required Laravel storage paths are missing or not writable.'
                : ($freeBytes === false ? 'Storage is writable; free-space telemetry is unavailable.' : number_format($freeBytes / 1073741824, 1).' GB free.'),
        ];

        $failedJobs = null;
        try {
            $failedJobs = Schema::hasTable('failed_jobs') ? (int) DB::table('failed_jobs')->count() : 0;
            $checks['failed_jobs'] = [
                'label' => 'Failed jobs',
                'status' => $failedJobs > 0 ? 'warning' : 'healthy',
                'detail' => number_format($failedJobs).' failed jobs recorded.',
            ];
        } catch (Throwable $exception) {
            Log::warning('Tagore platform health failed-job query failed.', ['exception' => $exception::class]);
            $checks['failed_jobs'] = ['label' => 'Failed jobs', 'status' => 'warning', 'detail' => 'Failed-job telemetry could not be read.'];
        }

        $backupManifest = trim((string) env('TAGORE_BACKUP_MANIFEST_PATH', storage_path('app/ops/backup-manifest.json')));
        $restoreManifest = storage_path('app/ops/restore-verification.json');
        if ($backupManifest !== '' && is_file($backupManifest) && is_readable($backupManifest)) {
            $backupData = json_decode(ltrim((string) file_get_contents($backupManifest), "\xEF\xBB\xBF"), true);
            $createdAt = is_array($backupData) ? ($backupData['created_at_utc'] ?? null) : null;
            $databaseHash = is_array($backupData) ? ($backupData['database_sha256'] ?? null) : null;
            $archiveHash = is_array($backupData) ? ($backupData['archive_sha256'] ?? null) : null;
            $offsiteCopy = is_array($backupData) && ($backupData['offsite_encrypted_copy'] ?? false) === true;
            $ageHours = null;

            try {
                if (is_string($createdAt) && $createdAt !== '') {
                    $ageHours = max(0, (time() - (new \DateTimeImmutable($createdAt))->getTimestamp()) / 3600);
                }
            } catch (Throwable) {
                $ageHours = null;
            }

            $restoreVerified = false;
            $restoreDetail = 'No successful disposable restore rehearsal is recorded.';
            if (is_file($restoreManifest) && is_readable($restoreManifest)) {
                $restoreData = json_decode(ltrim((string) file_get_contents($restoreManifest), "\xEF\xBB\xBF"), true);
                try {
                    $verifiedAt = is_array($restoreData) ? ($restoreData['verified_at_utc'] ?? null) : null;
                    $restoreAgeDays = is_string($verifiedAt) && $verifiedAt !== ''
                        ? max(0, (time() - (new \DateTimeImmutable($verifiedAt))->getTimestamp()) / 86400)
                        : null;
                    $restoreVerified = is_array($restoreData)
                        && ($restoreData['restore_status'] ?? null) === 'PASS'
                        && $restoreAgeDays !== null
                        && $restoreAgeDays <= 90
                        && is_string($archiveHash)
                        && hash_equals(strtolower($archiveHash), strtolower((string) ($restoreData['archive_sha256'] ?? '')));
                    if ($restoreVerified) {
                        $restoreDetail = 'Disposable restore rehearsal passed '.number_format($restoreAgeDays, 1).' days ago.';
                    }
                } catch (Throwable) {
                    $restoreVerified = false;
                }
            }

            $hashesValid = is_string($databaseHash)
                && preg_match('/^[a-f0-9]{64}$/i', $databaseHash) === 1
                && is_string($archiveHash)
                && preg_match('/^[a-f0-9]{64}$/i', $archiveHash) === 1;
            $backupHealthy = $ageHours !== null && $ageHours <= 30 && $hashesValid && $offsiteCopy && $restoreVerified;
            $checks['backup'] = [
                'label' => 'Backup & restore',
                'status' => $backupHealthy ? 'healthy' : 'warning',
                'detail' => $ageHours === null
                    ? 'Backup manifest is invalid; verify the archive and manifest.'
                    : 'Backup is '.number_format($ageHours, 1).' hours old; encrypted offsite copy '.($offsiteCopy ? 'confirmed' : 'not confirmed').'; '.($hashesValid ? 'checksums present' : 'checksum evidence incomplete').'; '.$restoreDetail,
            ];
        } else {
            $checks['backup'] = [
                'label' => 'Backup & restore',
                'status' => 'not_configured',
                'detail' => 'No backup manifest has been published to application storage yet.',
            ];
        }

        $certificatePath = trim((string) env('TAGORE_TLS_CERT_PATH', ''));
        if ($certificatePath !== '' && is_file($certificatePath) && is_readable($certificatePath) && function_exists('openssl_x509_parse')) {
            $certificate = @openssl_x509_parse((string) file_get_contents($certificatePath));
            $expiry = (int) ($certificate['validTo_time_t'] ?? 0);
            $daysRemaining = $expiry > 0 ? (int) floor(($expiry - time()) / 86400) : -1;
            $checks['tls'] = [
                'label' => 'TLS certificate',
                'status' => $daysRemaining < 0 ? 'critical' : ($daysRemaining <= 14 ? 'warning' : 'healthy'),
                'detail' => $daysRemaining < 0 ? 'Certificate expiry could not be verified.' : $daysRemaining.' days until certificate expiry.',
            ];
        } else {
            $checks['tls'] = [
                'label' => 'TLS certificate',
                'status' => 'not_configured',
                'detail' => 'The host certificate path is not exposed to the application container.',
            ];
        }

        $checks['container'] = [
            'label' => 'Container health',
            'status' => 'not_configured',
            'detail' => 'Docker engine health telemetry is not exposed to the application container.',
        ];

        $debugEnabled = (bool) config('app.debug');
        $productionDebug = app()->environment('production') && $debugEnabled;
        $checks['debug_mode'] = [
            'label' => 'Debug mode',
            'status' => $productionDebug ? 'critical' : 'healthy',
            'detail' => $productionDebug ? 'APP_DEBUG is enabled in production.' : 'No production debug-mode exposure detected.',
        ];

        $statuses = array_column($checks, 'status');
        $overall = in_array('critical', $statuses, true)
            ? 'critical'
            : ((in_array('warning', $statuses, true) || in_array('not_configured', $statuses, true)) ? 'warning' : 'healthy');

        return [
            'overall_status' => $overall,
            'database' => $checks['database']['status'] === 'healthy' ? 'Connected' : 'Unavailable',
            'checks' => $checks,
            'pending_jobs' => $pendingJobs,
            'failed_jobs' => $failedJobs,
            'disk_free_gb' => $freeBytes === false ? null : round($freeBytes / 1073741824, 1),
        ];
    }
}
