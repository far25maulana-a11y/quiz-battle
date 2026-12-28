<?php
/** Manajemen peserta: cari, saring per permainan, keluarkan, atau hapus data. */
declare(strict_types=1);

require __DIR__ . '/../includes/auth.php';
require __DIR__ . '/../includes/game_engine.php';

$user = require_login();
$userId = (int) $user['id'];
expire_old_sessions($userId);

$sessionId = input_id($_GET, 'session_id');
$search = input_text($_GET, 'q', 30);
$page = input_int($_GET, 'page', 1, 100000, 1);
$perPage = 50;

if (is_post()) {
    require_csrf();
    $stmt = db()->prepare(
        'SELECT p.*, s.status AS game_status FROM game_participants p JOIN game_sessions s ON s.id = p.session_id WHERE p.id = ? AND s.user_id = ?'
    );
    $stmt->execute([input_id($_POST, 'id'), $userId]);
    $participant = $stmt->fetch() ?: throw new UserError('Peserta tidak ditemukan.', 'not_found', 404);

    if (($_POST['action'] ?? '') === 'remove') {
        if (in_array($participant['game_status'], ['waiting', 'question', 'reveal'], true)) {
            kick_participant((int) $participant['session_id'], (int) $participant['id']);
            flash('success', $participant['name'] . ' dikeluarkan dari permainan.');
        } else {
            forget_photos((int) $participant['session_id'], (int) $participant['id']);
            in_transaction(static function (PDO $pdo) use ($participant): void {
                $pdo->prepare('DELETE FROM game_participants WHERE id = ?')->execute([$participant['id']]);
                // Rapikan nomor peringkat setelah satu nama hilang.
                $stmt = $pdo->prepare('SELECT id FROM game_results WHERE session_id = ? ORDER BY final_rank');
                $stmt->execute([$participant['session_id']]);
                $update = $pdo->prepare('UPDATE game_results SET final_rank = ? WHERE id = ?');
                foreach ($stmt->fetchAll(PDO::FETCH_COLUMN) as $i => $resultId) {
                    $update->execute([$i + 1, $resultId]);
                }
            });
            flash('success', 'Data ' . $participant['name'] . ' dihapus dari riwayat.');
        }
        log_activity('hapus_peserta', $participant['name'], $userId, (int) $participant['session_id']);
    }
    redirect('admin/participants.php', array_filter(['session_id' => $sessionId, 'q' => $search, 'page' => $page > 1 ? $page : null]));
}

$where = " FROM game_participants p JOIN game_sessions s ON s.id = p.session_id
          LEFT JOIN game_results r ON r.participant_id = p.id
          WHERE s.user_id = ? AND s.status <> 'cancelled'";
$params = [$userId];
if ($sessionId) {
    $where .= ' AND s.id = ?';
    $params[] = $sessionId;
}
if ($search !== '') {
    $where .= ' AND p.name LIKE ?';
    $params[] = '%' . addcslashes($search, '%_\\') . '%';
}
$stmt = db()->prepare('SELECT COUNT(*)' . $where);
$stmt->execute($params);
$total = (int) $stmt->fetchColumn();
$pages = max(1, (int) ceil($total / $perPage));
$page = min($page, $pages);

$stmt = db()->prepare(
    'SELECT p.*, s.quiz_title, s.code, s.status AS game_status, r.final_rank, p.last_seen_at > DATE_SUB(NOW(), INTERVAL 20 SECOND) AS online'
    . $where . ' ORDER BY s.id DESC, COALESCE(r.final_rank, 65535), p.score DESC, p.id LIMIT ' . $perPage . ' OFFSET ' . ($page - 1) * $perPage
);
$stmt->execute($params);
$participants = $stmt->fetchAll();

$stmt = db()->prepare("SELECT id, quiz_title, code, created_at FROM game_sessions WHERE user_id = ? AND status <> 'cancelled' ORDER BY id DESC LIMIT 100");
$stmt->execute([$userId]);
$sessions = $stmt->fetchAll();

$pageTitle = 'Peserta';
$layout = 'admin';
$activeMenu = 'participants';
require __DIR__ . '/../includes/header.php';
?>
<div class="page-head"><h1>Peserta</h1></div>
<form class="row g-2 mb-4">
    <div class="col-sm-5 col-lg-4">
        <select class="form-select" name="session_id" aria-label="Pilih permainan">
            <option value="0">Semua permainan</option>
            <?php foreach ($sessions as $session): ?><option value="<?= (int) $session['id'] ?>"<?= (int) $session['id'] === $sessionId ? ' selected' : '' ?>><?= e($session['quiz_title'] . ' (' . $session['code'] . ', ' . format_datetime($session['created_at']) . ')') ?></option><?php endforeach ?>
        </select>
    </div>
    <div class="col-sm-4 col-lg-3"><input class="form-control" type="search" name="q" value="<?= e($search) ?>" maxlength="30" placeholder="Cari nama siswa" aria-label="Cari nama siswa"></div>
    <div class="col-auto"><button class="btn btn-quiet">Tampilkan</button></div>
</form>
<div class="panel">
<?php if (!$participants): ?>
    <div class="empty"><i class="bi bi-people" aria-hidden="true"></i><p class="mt-2 mb-0"><?= $search !== '' || $sessionId ? 'Tidak ada peserta yang cocok dengan pencarian ini.' : 'Belum ada peserta. Nama siswa muncul di sini setelah mereka bergabung ke permainan.' ?></p></div>
<?php else: ?>
    <p class="soft"><?= format_number($total) ?> peserta.</p>
    <div class="table-responsive">
        <table class="table table-hover">
            <thead><tr><th>Nama</th><th>Permainan</th><th>Status</th><th class="text-end">Peringkat</th><th class="text-end">Skor</th><th class="text-end">Benar</th><th class="text-end">Salah</th><th></th></tr></thead>
            <tbody>
            <?php foreach ($participants as $p): $running = in_array($p['game_status'], ['waiting', 'question', 'reveal'], true); ?>
                <tr>
                    <td class="fw-semibold wrap-any"><?= e($p['name']) ?></td>
                    <td class="wrap-any"><?= e($p['quiz_title']) ?><div class="soft small">Kode <?= e($p['code']) ?></div></td>
                    <td><?php if ($p['status'] === 'kicked'): ?><span class="tag tag-off">Dikeluarkan</span><?php elseif (!$running): ?><span class="tag tag-done">Selesai</span><?php elseif ($p['online']): ?><span class="tag tag-live">Terhubung</span><?php else: ?><span class="tag tag-off">Terputus</span><?php endif ?></td>
                    <td class="text-end num"><?= $p['final_rank'] ?? '-' ?></td>
                    <td class="text-end num"><?= format_number((int) $p['score']) ?></td>
                    <td class="text-end num"><?= (int) $p['correct_count'] ?></td>
                    <td class="text-end num"><?= (int) $p['wrong_count'] ?></td>
                    <td class="text-end">
                        <?php if ($p['status'] !== 'kicked' || !$running): ?>
                        <form method="post" data-confirm="<?= $running ? 'Keluarkan' : 'Hapus data' ?> <?= e($p['name']) ?>?" data-confirm-text="<?= $running ? 'Siswa ini langsung keluar dari permainan.' : 'Skor dan jawabannya hilang dari riwayat, dan peringkat disusun ulang.' ?>" data-confirm-yes="<?= $running ? 'Keluarkan' : 'Hapus data' ?>"><?= csrf_field() ?><input type="hidden" name="action" value="remove"><input type="hidden" name="id" value="<?= (int) $p['id'] ?>"><button class="btn btn-remove btn-sm"><?= $running ? 'Keluarkan' : 'Hapus' ?></button></form>
                        <?php endif ?>
                    </td>
                </tr>
            <?php endforeach ?>
            </tbody>
        </table>
    </div>
    <?php if ($pages > 1): $link = static fn (int $n) => e(url('admin/participants.php', array_filter(['session_id' => $sessionId, 'q' => $search]) + ['page' => $n])); ?>
        <nav class="d-flex justify-content-between align-items-center mt-3" aria-label="Halaman peserta">
            <?= $page > 1 ? '<a class="btn btn-quiet btn-sm" href="' . $link($page - 1) . '">Sebelumnya</a>' : '<span></span>' ?>
            <span class="soft">Halaman <?= $page ?> dari <?= $pages ?></span>
            <?= $page < $pages ? '<a class="btn btn-quiet btn-sm" href="' . $link($page + 1) . '">Berikutnya</a>' : '<span></span>' ?>
        </nav>
    <?php endif ?>
<?php endif ?>
</div>
<?php require __DIR__ . '/../includes/footer.php';
