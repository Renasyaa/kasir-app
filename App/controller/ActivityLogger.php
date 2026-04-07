<?php
class ActivityLogger {
    protected static string $dir = __DIR__ . '/../../logs';

    protected static function ensureDir(): void {
        if (!is_dir(self::$dir)) {
            @mkdir(self::$dir, 0775, true);
        }
    }

    public static function log(string $action, array $data = []): void {
        self::ensureDir();
        $file = self::$dir . '/activity-' . date('Y-m-d') . '.log';
        $entry = [
            'ts' => date('c'),
            'action' => $action,
            'user_id' => $_SESSION['user_id'] ?? null,
            'ip' => $_SERVER['REMOTE_ADDR'] ?? null,
            'data' => $data
        ];
        $json = json_encode($entry, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $fh = @fopen($file, 'ab');
        if ($fh) {
            if (flock($fh, LOCK_EX)) {
                fwrite($fh, $json . PHP_EOL);
                flock($fh, LOCK_UN);
            }
            fclose($fh);
        }

        // MIRROR ke flat file logs/activity.log supaya format baru juga terisi
        $level = strtoupper($data['level'] ?? 'INFO');
        $message = '';
        if (isset($data['message']) && is_string($data['message']) && $data['message'] !== '') {
            $message = $data['message'];
        } else {
            $message = !empty($data)
                ? json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)
                : '-';
        }
        self::catatLog($level, null, $action, $message);
    }

    /**
     * Menulis log aktivitas ke logs/activity.log dengan format:
     * [YYYY-MM-DD HH:MM:SS] [LEVEL] [User: username] [ACTION] message
     *
     * @param string      $level   INFO|WARNING|ERROR
     * @param string|null $user    Username; jika null, ambil dari session
     * @param string      $action  Aksi singkat (LOGIN, TAMBAH_BARANG, dst.)
     * @param string      $message Deskripsi lengkap
     */
    public static function catatLog(string $level, ?string $user, string $action, string $message): void {
        self::ensureDir();
        $file = self::$dir . '/activity.log';

        $timestamp = date('Y-m-d H:i:s');
        $level = strtoupper($level);

        // Ambil user dari session jika tidak diberikan
        if ($user === null || $user === '') {
            $user = $_SESSION['username'] ?? (string)($_SESSION['user_id'] ?? 'SYSTEM');
        }

        // Sanitasi agar tidak merusak format baris
        $sanitize = static function (string $v): string {
            return str_replace(["\r", "\n"], ' ', $v);
        };
        $user = $sanitize((string)$user);
        $action = $sanitize($action);
        $message = $sanitize($message);

        $line = sprintf(
            '[%s] [%s] [User: %s] [%s] %s%s',
            $timestamp,
            $level,
            $user,
            $action,
            $message,
            PHP_EOL
        );

        // Tulis secara atomic dengan lock
        @file_put_contents($file, $line, FILE_APPEND | LOCK_EX);
    }

    // Convenience wrappers (opsional dipakai di aplikasi)
    public static function info(string $action, string $message, ?string $user = null): void {
        self::catatLog('INFO', $user, $action, $message);
    }
    public static function warning(string $action, string $message, ?string $user = null): void {
        self::catatLog('WARNING', $user, $action, $message);
    }
    public static function error(string $action, string $message, ?string $user = null): void {
        self::catatLog('ERROR', $user, $action, $message);
    }
}
