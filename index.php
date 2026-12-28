<?php
// Pintu masuk. File ini sengaja memakai sintaks lama agar versi PHP yang
// terlalu tua tetap bisa menampilkan pesan yang jelas.
if (PHP_VERSION_ID < 80100) {
    header('Content-Type: text/plain; charset=utf-8');
    exit('FurqQuiz membutuhkan PHP 8.1 atau lebih baru. Versi Anda: ' . PHP_VERSION . '. Pasang XAMPP 8.2 dari apachefriends.org.');
}
require __DIR__ . '/student/index.php';
