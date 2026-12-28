<?php
/**
 * POST {host, name, password} - mengunggah semua file, lalu menyiapkan pemindahan database.
 * Jawabannya mengalir: satu baris JSON untuk tiap file, supaya kemajuannya terlihat.
 */
declare(strict_types=1);

const IS_API = true;
require __DIR__ . '/fungsi.php';

require_this_computer();
if (!is_post()) {
    throw new UserError('Buka halaman unggah lebih dulu.', 'method', 405);
}
require_csrf();
session_write_close();
if (!function_exists('curl_init')) {
    throw new UserError('Ekstensi curl belum aktif. Aktifkan extension=curl di php.ini, lalu restart Apache.');
}

$saved = hosting_settings();
$host = strtolower(input_text($_POST, 'host', 100));
$name = input_text($_POST, 'name', 64);
$password = is_string($_POST['password'] ?? null) && $_POST['password'] !== '' ? $_POST['password'] : $saved['DB_PASS'];
if (!preg_match('/^sql\d+\.[a-z0-9.\-]+$/', $host)) {
    throw new UserError('MySQL Hostname bentuknya seperti sql123.infinityfree.com.');
}
if (!preg_match('/^' . preg_quote($saved['DB_USER'], '/') . '_\w+$/', $name)) {
    throw new UserError('Nama database harus diawali ' . $saved['DB_USER'] . '_');
}
if ($password === '') {
    throw new UserError('Isi password hosting dulu.');
}

set_time_limit(0);
ignore_user_abort(false);
header('Content-Type: application/x-ndjson; charset=utf-8');
header('Cache-Control: no-store');
while (ob_get_level() > 0) {
    ob_end_clean();
}
$tell = static function (array $line): void {
    echo json_encode($line, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), "\n";
    flush();
};

try {
    $files = files_to_upload();
    $installer = 'pasang-' . bin2hex(random_bytes(16));
    $total = count($files) + 2;
    $tell(['total' => $total, 'text' => 'Menyambung ke hosting...']);

    $ftp = new HostingFtp($saved['DB_USER'], $password);
    $folder = find_web_folder($ftp);
    $config = database_config_with(['DB_HOST' => $host, 'DB_NAME' => $name, 'DB_USER' => $saved['DB_USER'], 'DB_PASS' => $password]);
    $sums = [];
    foreach ($files as $i => $file) {
        $content = $file === 'config/database.php' ? $config : (string) file_get_contents(APP_ROOT . '/' . $file);
        $ftp->put("{$folder}/{$file}", $content);
        $sums[$file] = md5($content);
        $tell(['done' => $i + 1, 'text' => $file]);
    }
    $ftp->put("{$folder}/database/{$installer}.sql", json_encode($sums, JSON_THROW_ON_ERROR) . "\n" . export_database());
    $tell(['done' => $total - 1, 'text' => 'Salinan database']);
    $ftp->put("{$folder}/{$installer}.php", (string) file_get_contents(__DIR__ . '/pemasang.txt'));

    // Alamat dan nama database diingat untuk unggahan berikutnya. Password tidak disimpan.
    @file_put_contents(APP_ROOT . '/config/database.php', database_config_with(['DB_HOST' => $host, 'DB_NAME' => $name]));
    $tell(['done' => $total, 'text' => 'Selesai', 'open' => 'https://' . HOSTING_DOMAIN . "/{$installer}.php"]);
} catch (Throwable $e) {
    error_log('[hosting] ' . $e::class . ': ' . $e->getMessage());
    $tell(['error' => $e instanceof UserError ? $e->getMessage() : 'Unggahan berhenti karena kesalahan di laptop. Detailnya ada di log error Apache.']);
}
