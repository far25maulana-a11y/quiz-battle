<?php
/**
 * Alat unggah ke hosting: daftar file, sambungan FTP, dan salinan database.
 * Dipakai hosting/index.php dan hosting/proses.php. Folder ini tidak ikut terunggah.
 */
declare(strict_types=1);

require_once __DIR__ . '/../includes/functions.php';

const HOSTING_FTP = 'ftpupload.net';

/** Kode curl yang tidak punya nama di PHP. */
const FTP_LOGIN_DENIED = 67;
const FTP_FILE_NOT_FOUND = 78;

/** Yang tetap tinggal di laptop. Foto siswa sengaja tidak ikut ke internet. */
const HOSTING_SKIP = '#^(hosting/|docs/|README\.md$|assets/js/hosting\.js$|assets/uploads/avatars/(?!\.gitkeep$)|\.git|\.vscode)|\.(zip|log|bak)$#';

/** Alat ini hanya untuk pemilik laptop: dari komputer ini dan lewat alamat localhost. */
function require_this_computer(): void
{
    $fromHere = in_array($_SERVER['REMOTE_ADDR'] ?? '', ['127.0.0.1', '::1'], true);
    $localName = (bool) preg_match('/^(localhost|127\.0\.0\.1|\[::1\])(:\d+)?$/i', (string) ($_SERVER['HTTP_HOST'] ?? ''));
    if (IS_HOSTING || !$fromHere || !$localName) {
        throw new UserError('Halaman ini hanya bisa dibuka di laptop, lewat http://localhost.', 'local', 403);
    }
}

// ---------------------------------------------------------------------
// Pengaturan di config/database.php
// ---------------------------------------------------------------------

/** Pola baris define(...) pertama untuk sebuah nama. Yang pertama selalu bagian HOSTING. */
function setting_pattern(string $name): string
{
    return "/(define\\('{$name}',\\s*)'((?:[^'\\\\]|\\\\.)*)'/";
}

/** Nilai bagian HOSTING yang sudah diisi. Contoh bawaan dianggap kosong. */
function hosting_settings(): array
{
    $code = (string) file_get_contents(APP_ROOT . '/config/database.php');
    $values = [];
    foreach (['DB_HOST', 'DB_NAME', 'DB_USER', 'DB_PASS'] as $name) {
        $value = preg_match(setting_pattern($name), $code, $match) ? str_replace(["\\'", '\\\\'], ["'", '\\'], $match[2]) : '';
        $values[$name] = str_contains($value, 'ISI_') ? '' : $value;
    }

    return $values;
}

/** Isi config/database.php dengan bagian HOSTING yang sudah diganti. */
function database_config_with(array $values): string
{
    $code = (string) file_get_contents(APP_ROOT . '/config/database.php');
    foreach ($values as $name => $value) {
        $code = (string) preg_replace_callback(setting_pattern($name), static fn (array $m): string => $m[1] . var_export($value, true), $code, 1, $count);
        if ($count !== 1) {
            throw new UserError("Baris {$name} di config/database.php tidak ditemukan.");
        }
    }

    return $code;
}

// ---------------------------------------------------------------------
// Daftar file
// ---------------------------------------------------------------------

/** Semua file yang dikirim, dengan pelindung folder (.htaccess) lebih dulu dan index.php terakhir. */
function files_to_upload(): array
{
    $root = str_replace('\\', '/', (string) realpath(APP_ROOT)) . '/';
    $files = [];
    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS)) as $file) {
        $path = substr(str_replace('\\', '/', $file->getPathname()), strlen($root));
        if ($file->isFile() && !preg_match(HOSTING_SKIP, $path)) {
            $files[] = $path;
        }
    }
    $rank = static fn (string $path): int => match (true) {
        str_ends_with($path, '.htaccess') => 0,
        $path === 'index.php'             => 2,
        default                           => 1,
    };
    usort($files, static fn (string $a, string $b): int => [$rank($a), $a] <=> [$rank($b), $b]);

    return $files;
}

// ---------------------------------------------------------------------
// FTP
// ---------------------------------------------------------------------

/** Satu sambungan FTP terenkripsi yang dipakai untuk semua file. */
final class HostingFtp
{
    private CurlHandle $curl;

    public function __construct(private readonly string $user, private readonly string $password)
    {
        $this->curl = curl_init();
    }

    /** Nama-nama di dalam folder, atau null bila foldernya tidak ada. */
    public function names(string $folder): ?array
    {
        $this->prepare($folder . '/');
        curl_setopt_array($this->curl, [CURLOPT_DIRLISTONLY => true, CURLOPT_RETURNTRANSFER => true]);
        $list = curl_exec($this->curl);
        if ($list === false) {
            if (in_array(curl_errno($this->curl), [CURLE_FTP_ACCESS_DENIED, FTP_FILE_NOT_FOUND], true)) {
                return null;
            }
            throw $this->failure();
        }

        return array_values(array_diff(array_map('trim', explode("\n", $list)), ['', '.', '..']));
    }

    /** Mengirim satu file, lalu mencocokkan ukurannya di server. Diulang sampai tiga kali. */
    public function put(string $path, string $content): void
    {
        for ($attempt = 1; ; $attempt++) {
            $stream = fopen('php://temp', 'w+b');
            fwrite($stream, $content);
            rewind($stream);
            $stored = null;
            $this->prepare($path);
            curl_setopt_array($this->curl, [
                CURLOPT_UPLOAD                  => true,
                CURLOPT_RETURNTRANSFER          => true,
                CURLOPT_INFILE                  => $stream,
                CURLOPT_INFILESIZE              => strlen($content),
                CURLOPT_FTP_CREATE_MISSING_DIRS => CURLFTP_CREATE_DIR_RETRY,
                CURLOPT_POSTQUOTE               => ['*SIZE ' . basename($path)],
                CURLOPT_HEADERFUNCTION          => static function ($curl, string $line) use (&$stored): int {
                    if (preg_match('/^213 (\d+)/', $line, $match)) {
                        $stored = (int) $match[1];
                    }

                    return strlen($line);
                },
            ]);
            $sent = curl_exec($this->curl) !== false;
            fclose($stream);
            if ($sent && ($stored === null || $stored === strlen($content))) {
                return;
            }
            if ($sent && $attempt === 3) {
                throw new UserError('File ' . basename($path) . ' tidak terkirim utuh. Tekan Coba lagi.', 'ftp', 502);
            }
            if ($attempt === 3 || curl_errno($this->curl) === FTP_LOGIN_DENIED) {
                throw $this->failure();
            }
            sleep($attempt);
        }
    }

    private function prepare(string $path): void
    {
        curl_reset($this->curl);
        curl_setopt_array($this->curl, [
            CURLOPT_URL              => 'ftp://' . HOSTING_FTP . '/' . implode('/', array_map('rawurlencode', explode('/', ltrim($path, '/')))),
            CURLOPT_USERNAME         => $this->user,
            CURLOPT_PASSWORD         => $this->password,
            CURLOPT_USE_SSL          => CURLUSESSL_ALL, // tanpa enkripsi, password tidak dikirim
            CURLOPT_SSL_OPTIONS      => defined('CURLSSLOPT_NATIVE_CA') ? CURLSSLOPT_NATIVE_CA : 0, // daftar sertifikat milik Windows
            CURLOPT_IPRESOLVE        => CURL_IPRESOLVE_V4,
            CURLOPT_FTP_USE_EPSV     => false,
            CURLOPT_FTP_SKIP_PASV_IP => true,
            CURLOPT_CONNECTTIMEOUT   => 20,
            CURLOPT_TIMEOUT          => 180,
        ]);
    }

    private function failure(): UserError
    {
        $code = curl_errno($this->curl);
        error_log('[hosting] FTP gagal (' . $code . '): ' . curl_error($this->curl));

        return new UserError(match (true) {
            $code === FTP_LOGIN_DENIED => 'Password hosting salah. Salin lagi dari dashboard InfinityFree, bagian FTP Details.',
            in_array($code, [CURLE_COULDNT_RESOLVE_HOST, CURLE_COULDNT_CONNECT, CURLE_OPERATION_TIMEDOUT], true)
                => 'Server InfinityFree tidak bisa dihubungi. Periksa internet laptop, lalu coba lagi.',
            default => 'Sambungan ke hosting terputus (kode ' . $code . '). Coba lagi.',
        }, 'ftp', 502);
    }
}

/** Folder htdocs milik domain ini. */
function find_web_folder(HostingFtp $ftp): string
{
    foreach (['/' . HOSTING_DOMAIN . '/htdocs', '/htdocs'] as $folder) {
        if ($ftp->names($folder) !== null) {
            return $folder;
        }
    }
    throw new UserError('Folder htdocs tidak ditemukan di hosting.', 'ftp', 502);
}

// ---------------------------------------------------------------------
// Salinan database laptop
// ---------------------------------------------------------------------

/** Satu perintah SQL per baris, masing-masing dalam bentuk JSON. */
function export_database(): string
{
    $pdo = db();
    $lines = [];
    foreach ($pdo->query("SHOW FULL TABLES WHERE Table_type = 'BASE TABLE'")->fetchAll(PDO::FETCH_COLUMN) as $table) {
        $create = $pdo->query("SHOW CREATE TABLE `{$table}`")->fetch(PDO::FETCH_NUM)[1];
        $lines[] = preg_replace('/^CREATE TABLE /', 'CREATE TABLE IF NOT EXISTS ', $create);
        if ($table === 'rate_limits') {
            continue; // catatan percobaan login hanya berlaku di laptop
        }
        $rows = $pdo->query("SELECT * FROM `{$table}`")->fetchAll();
        foreach (array_chunk($rows, 100) as $chunk) {
            $values = array_map(static function (array $row) use ($pdo, $table): string {
                if ($table === 'participant_avatars') {
                    $row['photo_path'] = null; // fotonya tinggal di laptop
                }

                return '(' . implode(',', array_map(static fn ($v): string => $v === null ? 'NULL' : $pdo->quote((string) $v), $row)) . ')';
            }, $chunk);
            $lines[] = "INSERT INTO `{$table}` (`" . implode('`,`', array_keys($chunk[0])) . '`) VALUES ' . implode(',', $values);
        }
    }

    return implode("\n", array_map(static fn (string $sql): string => json_encode($sql, JSON_THROW_ON_ERROR), $lines)) . "\n";
}
