<?php
/**
 * Koneksi database (PDO).
 *
 * Aplikasi memilih sendiri: bagian HOSTING bila dibuka lewat alamat internet
 * (HOSTING_DOMAIN di config/app.php), bagian LAPTOP bila dibuka lewat XAMPP.
 */
declare(strict_types=1);

if (IS_HOSTING) {
    // HOSTING: salin dari halaman "MySQL Databases" dan "MySQL Details" di InfinityFree.
    define('DB_HOST', 'sql111.infinityfree.com');      // contoh: sql123.infinityfree.com
    define('DB_NAME', 'if0_43766729_kuis');   // contoh: if0_43766729_kuis
    define('DB_USER', 'if0_43766729');
    define('DB_PASS', 'ISI_MYSQL_PASSWORD');
} else {
    // LAPTOP: bawaan XAMPP, user "root" tanpa password.
    define('DB_HOST', '127.0.0.1');
    define('DB_NAME', 'quiz_battle');
    define('DB_USER', 'root');
    define('DB_PASS', '');
}
const DB_PORT = 3306;

/** Mengembalikan satu koneksi PDO yang dipakai bersama selama satu request. */
function db(): PDO
{
    static $pdo = null;

    if ($pdo === null) {
        $dsn = sprintf('mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4', DB_HOST, DB_PORT, DB_NAME);
        $pdo = new PDO($dsn, DB_USER, DB_PASS, [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false, // prepared statement asli dari MySQL
        ]);
        // Samakan jam MySQL dengan jam PHP supaya semua waktu konsisten.
        $pdo->exec("SET time_zone = '" . date('P') . "'");
    }

    return $pdo;
}
