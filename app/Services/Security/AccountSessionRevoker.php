<?php

namespace App\Services\Security;

use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;

class AccountSessionRevoker
{
    /** Revoke server-side sessions for one account; return the number removed. */
    public function revoke(int $userId, ?string $exceptSessionId = null): int
    {
        $driver = (string) config('session.driver', 'file');

        if ($driver === 'database') {
            $table = (string) config('session.table', 'sessions');
            if (!Schema::hasTable($table)) {
                return 0;
            }
            $query = DB::table($table)->where('user_id', $userId);
            if ($exceptSessionId !== null) {
                $query->where('id', '<>', $exceptSessionId);
            }
            return $query->delete();
        }

        // Cookie, Redis and encrypted file sessions cannot be safely enumerated here.
        // EnforceAccountSessionVersion remains the revocation backstop for those drivers.
        if ($driver !== 'file' || (bool) config('session.encrypt', false)) {
            return 0;
        }

        $directory = (string) config('session.files', storage_path('framework/sessions'));
        if (!File::isDirectory($directory)) {
            return 0;
        }

        $guardKey = Auth::guard('web')->getName();
        $deleted = 0;
        foreach (File::files($directory) as $file) {
            if ($exceptSessionId !== null && $file->getFilename() === $exceptSessionId) {
                continue;
            }

            try {
                $payload = @unserialize(File::get($file->getPathname()), ['allowed_classes' => false]);
            } catch (\Throwable) {
                continue;
            }

            if (!is_array($payload) || !isset($payload[$guardKey]) || (int) $payload[$guardKey] !== $userId) {
                continue;
            }

            if (File::delete($file->getPathname())) {
                $deleted++;
            }
        }

        return $deleted;
    }
}