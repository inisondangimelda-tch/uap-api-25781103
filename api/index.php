<?php
session_start();
require_once __DIR__ . '/db.php';

$method = $_SERVER['REQUEST_METHOD'];
$uri = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
$base = dirname(dirname($_SERVER['SCRIPT_NAME']));
$path = trim(substr($uri, strlen($base)), '/');
$path = preg_replace('#^api/?#', '', $path);
$segments = $path === '' ? [] : explode('/', $path);
$resource = $segments[0] ?? '';
$id = isset($segments[1]) && is_numeric($segments[1]) ? (int)$segments[1] : null;
$sub = $segments[2] ?? '';

try {
    // --- AUTH ---
    if ($resource === 'login' && $method === 'POST') {
        $b = json_body();
        $username = trim($b['username'] ?? '');
        $password = $b['password'] ?? '';
        $st = db()->prepare('SELECT id, username, password_hash FROM users WHERE username = ?');
        $st->execute([$username]);
        $user = $st->fetch();
        if (!$user || !password_verify($password, $user['password_hash'])) {
            respond(401, ['error' => 'Username atau password salah']);
        }
        $_SESSION['user_id'] = (int)$user['id'];
        $_SESSION['username'] = $user['username'];
        respond(200, ['ok' => true, 'username' => $user['username']]);
    }

    if ($resource === 'logout' && $method === 'POST') {
        session_destroy();
        respond(200, ['ok' => true]);
    }

    if ($resource === 'me' && $method === 'GET') {
        if (empty($_SESSION['user_id'])) {
            respond(200, ['logged_in' => false]);
        }
        respond(200, ['logged_in' => true, 'username' => $_SESSION['username']]);
    }

    // --- ALAT (CRUD) ---
    if ($resource === 'alat') {
        if ($method === 'GET') {
            if ($id) {
                $st = db()->prepare('SELECT * FROM alat WHERE id = ?');
                $st->execute([$id]);
                $row = $st->fetch();
                $row ? respond(200, $row) : respond(404, ['error' => 'Alat tidak ditemukan']);
            }
            $rows = db()->query('SELECT * FROM alat ORDER BY id DESC')->fetchAll();
            respond(200, $rows);
        }

        require_auth();
        $b = json_body();

        if ($method === 'POST') {
            $st = db()->prepare('INSERT INTO alat (nama, jenis, jumlah, kapasitas, harga_sewa) VALUES (?, ?, ?, ?, ?)');
            $st->execute([
                trim($b['nama'] ?? ''),
                trim($b['jenis'] ?? ''),
                (int)($b['jumlah'] ?? 0),
                (int)($b['kapasitas'] ?? 1),
                (int)($b['harga_sewa'] ?? 0),
            ]);
            respond(201, ['id' => (int)db()->lastInsertId(), 'ok' => true]);
        }

        if ($method === 'PUT' && $id) {
            $st = db()->prepare('UPDATE alat SET nama=?, jenis=?, jumlah=?, kapasitas=?, harga_sewa=? WHERE id=?');
            $st->execute([
                trim($b['nama'] ?? ''),
                trim($b['jenis'] ?? ''),
                (int)($b['jumlah'] ?? 0),
                (int)($b['kapasitas'] ?? 1),
                (int)($b['harga_sewa'] ?? 0),
                $id,
            ]);
            respond(200, ['ok' => true]);
        }

        if ($method === 'DELETE' && $id) {
            $st = db()->prepare('DELETE FROM alat WHERE id = ?');
            $st->execute([$id]);
            respond(200, ['ok' => true]);
        }
    }

    // --- SEWA ---
    if ($resource === 'sewa') {
        require_auth();

        if ($method === 'GET') {
            $status = $_GET['status'] ?? '';
            $sql = 'SELECT s.*, p.nama AS nama_penyewa, p.no_hp
                    FROM sewa s
                    JOIN penyewa p ON p.id = s.penyewa_id';
            $params = [];
            if (in_array($status, ['aktif', 'kembali'], true)) {
                $sql .= ' WHERE s.status = ?';
                $params[] = $status;
            }
            $sql .= ' ORDER BY s.id DESC';
            $st = db()->prepare($sql);
            $st->execute($params);
            $rows = $st->fetchAll();

            $itemSt = db()->prepare('SELECT si.*, a.nama AS nama_alat FROM sewa_item si JOIN alat a ON a.id = si.alat_id WHERE si.sewa_id = ?');
            foreach ($rows as &$r) {
                $itemSt->execute([$r['id']]);
                $r['items'] = $itemSt->fetchAll();
            }
            respond(200, $rows);
        }

        if ($method === 'POST' && !$id) {
            $b = json_body();
            $nama = trim($b['nama_penyewa'] ?? '');
            $noHp = trim($b['no_hp'] ?? '');
            $alamat = trim($b['alamat'] ?? '');
            $tglSewa = $b['tanggal_sewa'] ?? date('Y-m-d');
            $tglKembali = $b['tanggal_kembali_rencana'] ?? date('Y-m-d', strtotime('+1 day'));
            $items = $b['items'] ?? [];

            if ($nama === '' || empty($items)) {
                respond(400, ['error' => 'Nama penyewa dan minimal 1 alat wajib diisi']);
            }

            $pdo = db();
            $pdo->beginTransaction();
            try {
                $stP = $pdo->prepare('INSERT INTO penyewa (nama, no_hp, alamat) VALUES (?, ?, ?)');
                $stP->execute([$nama, $noHp, $alamat]);
                $penyewaId = (int)$pdo->lastInsertId();

                $total = 0;
                $checked = [];
                foreach ($items as $it) {
                    $alatId = (int)($it['alat_id'] ?? 0);
                    $qty = max(1, (int)($it['qty'] ?? 1));
                    $stA = $pdo->prepare('SELECT * FROM alat WHERE id = ? FOR UPDATE');
                    $stA->execute([$alatId]);
                    $alat = $stA->fetch();
                    if (!$alat) {
                        throw new RuntimeException('Alat tidak ditemukan');
                    }
                    if ((int)$alat['jumlah'] < $qty) {
                        throw new RuntimeException('Stok tidak cukup untuk: ' . $alat['nama']);
                    }
                    $harga = (int)$alat['harga_sewa'];
                    $total += $harga * $qty;
                    $checked[] = ['alat_id' => $alatId, 'qty' => $qty, 'harga' => $harga];
                }

                $stS = $pdo->prepare('INSERT INTO sewa (penyewa_id, tanggal_sewa, tanggal_kembali_rencana, status, total_biaya) VALUES (?, ?, ?, "aktif", ?)');
                $stS->execute([$penyewaId, $tglSewa, $tglKembali, $total]);
                $sewaId = (int)$pdo->lastInsertId();

                $stI = $pdo->prepare('INSERT INTO sewa_item (sewa_id, alat_id, qty, harga_satuan) VALUES (?, ?, ?, ?)');
                $stU = $pdo->prepare('UPDATE alat SET jumlah = jumlah - ? WHERE id = ?');
                foreach ($checked as $c) {
                    $stI->execute([$sewaId, $c['alat_id'], $c['qty'], $c['harga']]);
                    $stU->execute([$c['qty'], $c['alat_id']]);
                }

                $pdo->commit();
                respond(201, ['ok' => true, 'id' => $sewaId, 'total_biaya' => $total]);
            } catch (Throwable $e) {
                $pdo->rollBack();
                respond(400, ['error' => $e->getMessage()]);
            }
        }

        if ($method === 'POST' && $id && $sub === 'kembali') {
            $pdo = db();
            $pdo->beginTransaction();
            try {
                $st = $pdo->prepare('SELECT * FROM sewa WHERE id = ? FOR UPDATE');
                $st->execute([$id]);
                $sewa = $st->fetch();
                if (!$sewa || $sewa['status'] === 'kembali') {
                    throw new RuntimeException('Data sewa tidak ditemukan atau sudah kembali');
                }
                $stI = $pdo->prepare('SELECT alat_id, qty FROM sewa_item WHERE sewa_id = ?');
                $stI->execute([$id]);
                $stU = $pdo->prepare('UPDATE alat SET jumlah = jumlah + ? WHERE id = ?');
                foreach ($stI->fetchAll() as $it) {
                    $stU->execute([(int)$it['qty'], (int)$it['alat_id']]);
                }
                $pdo->prepare('UPDATE sewa SET status = "kembali", tanggal_kembali_aktual = CURDATE() WHERE id = ?')->execute([$id]);
                $pdo->commit();
                respond(200, ['ok' => true]);
            } catch (Throwable $e) {
                $pdo->rollBack();
                respond(400, ['error' => $e->getMessage()]);
            }
        }
    }

    // --- AI REKOMENDASI (OmniRoute) ---
    if ($resource === 'ai' && $method === 'POST') {
        require_auth();
        $b = json_body();
        $prompt = trim($b['prompt'] ?? '');
        if ($prompt === '') {
            respond(400, ['error' => 'Prompt kosong']);
        }
        $c = cfg();
        $alatList = db()->query('SELECT nama, jenis, jumlah, kapasitas, harga_sewa FROM alat')->fetchAll();
        $payload = json_encode([
            'model' => $c['ai_model'],
            'messages' => [
                ['role' => 'system', 'content' => 'Kamu asisten penyewaan alat camping. Jawab singkat dalam Bahasa Indonesia berdasarkan stok: ' . json_encode($alatList)],
                ['role' => 'user', 'content' => $prompt],
            ],
        ]);
        $ch = curl_init($c['ai_url']);
        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HTTPHEADER => [
                'Content-Type: application/json',
                'Authorization: Bearer ' . $c['ai_key'],
            ],
            CURLOPT_POSTFIELDS => $payload,
            CURLOPT_TIMEOUT => 30,
        ]);
        $res = curl_exec($ch);
        $err = curl_error($ch);
        $http = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        if ($err) {
            respond(500, ['error' => 'cURL error: ' . $err]);
        }
        $data = json_decode($res, true);
        if ($http >= 400) {
            respond($http, ['error' => $data['error']['message'] ?? 'Gagal memanggil API AI']);
        }
        respond(200, ['reply' => $data['choices'][0]['message']['content'] ?? 'Tidak ada jawaban']);
    }

    respond(404, ['error' => 'Endpoint tidak ditemukan']);
} catch (Throwable $e) {
    respond(500, ['error' => $e->getMessage()]);
}