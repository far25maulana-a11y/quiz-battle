<?php
/** Logout hanya lewat POST + CSRF, supaya tidak bisa dipicu dari tautan luar. */
declare(strict_types=1);

require __DIR__ . '/../includes/auth.php';

if (is_post()) {
    require_csrf();
    logout_user();
}
redirect('admin/login.php');
