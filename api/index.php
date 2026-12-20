
<?php
require_once __DIR__ . '/../config/db.php';

header('Content-Type: application/json; charset=utf-8');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, POST, PATCH, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') exit;

function out($data, $code = 200) {
    http_response_code($code);
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}

function body() {
    return json_decode(file_get_contents('php://input'), true) ?? $_POST;
}

$method = $_SERVER['REQUEST_METHOD'];

$uri = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
$marker = '/api/index.php';
$position = strpos($uri, $marker);
$path = '';

if ($position !== false) {
    $path = trim(substr($uri, $position + strlen($marker)), '/');
}

try {
    if ($method === 'GET' && $path === 'equipment') {
        out(db()->query("SELECT * FROM equipment ORDER BY name")->fetchAll());
    }

    if ($method === 'GET' && $path === 'rentals') {
        $phone = trim($_GET['phone'] ?? '');

        $sql = "SELECT r.*, e.name AS equipment_name
                FROM rentals r
                JOIN equipment e ON e.id = r.equipment_id";
        $params = [];

        if ($phone !== '') {
            $sql .= " WHERE r.phone LIKE ?";
            $params[] = "%$phone%";
        }

        $sql .= " ORDER BY
            (r.status NOT IN ('kembali','batal')
            AND r.return_date < CURDATE()) DESC,
            r.return_date ASC";

        $st = db()->prepare($sql);
        $st->execute($params);
        out($st->fetchAll());
    }

    if ($method === 'POST' && $path === 'equipment') {
        $d = body();

        if (empty($d['name']) || empty($d['type']) ||
            !isset($d['quantity']) || (int)$d['quantity'] < 0) {
            out(['error' => 'Nama, jenis, dan stok wajib diisi.'], 422);
        }

        $st = db()->prepare(
            "INSERT INTO equipment
            (name, type, quantity, capacity, description)
            VALUES (?, ?, ?, ?, ?)"
        );

        $st->execute([
            $d['name'],
            $d['type'],
            (int)$d['quantity'],
            ($d['capacity'] ?? '') === '' ? null : (int)$d['capacity'],
            $d['description'] ?? null
        ]);

        out(['message' => 'Peralatan berhasil ditambahkan',
              'id' => db()->lastInsertId()], 201);
    }

    if ($method === 'POST' && $path === 'rentals') {
        $d = body();

        foreach (['renter_name','phone','equipment_id','quantity','pickup_date','return_date'] as $k) {
            if (!isset($d[$k]) || $d[$k] === '') {
                out(['error' => "Kolom $k wajib diisi."], 422);
            }
        }

        if ($d['return_date'] < $d['pickup_date']) {
            out(['error' => 'Tanggal kembali tidak boleh sebelum tanggal ambil.'], 422);
        }

        $pdo = db();
        $pdo->beginTransaction();

        $st = $pdo->prepare("SELECT * FROM equipment WHERE id = ? FOR UPDATE");
        $st->execute([(int)$d['equipment_id']]);
        $eq = $st->fetch();

        if (!$eq) {
            $pdo->rollBack();
            out(['error' => 'Peralatan tidak ditemukan.'], 404);
        }

        $st = $pdo->prepare(
            "SELECT COALESCE(SUM(quantity), 0)
             FROM rentals
             WHERE equipment_id = ?
             AND status IN ('dipesan','diambil')
             AND NOT (return_date < ? OR pickup_date > ?)"
        );

        $st->execute([$eq['id'], $d['pickup_date'], $d['return_date']]);
        $used = (int)$st->fetchColumn();
        $available = (int)$eq['quantity'] - $used;

        if ((int)$d['quantity'] < 1 || (int)$d['quantity'] > $available) {
            $pdo->rollBack();
            out(['error' => "Stok tidak cukup. Stok tersedia pada tanggal tersebut: $available"], 422);
        }

        $st = $pdo->prepare(
            "INSERT INTO rentals
            (renter_name, phone, equipment_id, quantity, pickup_date, return_date)
            VALUES (?, ?, ?, ?, ?, ?)"
        );

        $st->execute([
            $d['renter_name'],
            $d['phone'],
            $eq['id'],
            (int)$d['quantity'],
            $d['pickup_date'],
            $d['return_date']
        ]);

        $pdo->commit();

        out(['message' => 'Penyewaan berhasil dicatat',
             'id' => $pdo->lastInsertId()], 201);
    }

    if ($method === 'PATCH' &&
        preg_match('/^rentals\/(\d+)\/status$/', $path, $m)) {

        $d = body();
        $allowed = ['dipesan','diambil','kembali','batal'];

        if (!in_array($d['status'] ?? '', $allowed, true)) {
            out(['error' => 'Status tidak valid.'], 422);
        }

        $st = db()->prepare("UPDATE rentals SET status = ? WHERE id = ?");
        $st->execute([$d['status'], (int)$m[1]]);

        out(['message' => 'Status diperbarui']);
    }

    if ($method === 'POST' && $path === 'ai-recommendation') {
        $d = body();

        if (empty($d['start_date']) || empty($d['end_date']) || empty($d['needs'])) {
            out(['error' => 'Tanggal dan kebutuhan wajib diisi.'], 422);
        }

        if ($d['end_date'] < $d['start_date']) {
            out(['error' => 'Tanggal selesai tidak boleh sebelum tanggal mulai.'], 422);
        }

        require_once __DIR__ . '/../config/config.php';

        if (trim(OMNIROUTE_API_KEY) === '' ||
            strpos(OMNIROUTE_API_KEY, 'ISI_API_KEY') !== false ||
            trim(OMNIROUTE_MODEL) === '') {
            out(['error' => 'Konfigurasi AI belum lengkap.'], 503);
        }

        $inventory = db()->query(
            "SELECT name, type, quantity, capacity FROM equipment ORDER BY name"
        )->fetchAll();

        $prompt = "Bantu admin memilih perlengkapan camping.
        Periode: {$d['start_date']} sampai {$d['end_date']}.
        Kebutuhan: {$d['needs']}.
        Inventaris: " . json_encode($inventory, JSON_UNESCAPED_UNICODE) .
        ". Berikan rekomendasi ringkas dalam bahasa Indonesia.
        Ingatkan admin untuk memeriksa stok pada tanggal tersebut.";

        $payload = json_encode([
            'model' => OMNIROUTE_MODEL,
            'messages' => [
                ['role' => 'system', 'content' => 'Kamu asisten rekomendasi perlengkapan camping. Berikan saran aman dan realistis.'],
                ['role' => 'user', 'content' => $prompt]
            ],
            'temperature' => 0.5
        ]);

        $ch = curl_init(OMNIROUTE_URL);

        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => $payload,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HTTPHEADER => [
                'Content-Type: application/json',
                'Authorization: Bearer ' . OMNIROUTE_API_KEY
            ],
            CURLOPT_TIMEOUT => 25
        ]);

        $response = curl_exec($ch);
        $http = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($response === false) {
            out(['error' => 'AI macet atau tidak dapat dihubungi. Silakan lanjutkan secara manual.'], 502);
        }

        $decoded = json_decode($response, true);
        $recommendation = $decoded['choices'][0]['message']['content'] ?? '';

        if ($http < 200 || $http >= 300 ||
            !is_string($recommendation) || trim($recommendation) === '') {
            out(['error' => 'AI gagal memberi rekomendasi. Silakan lanjutkan secara manual.'], 502);
        }

        out([
            'recommendation' => trim($recommendation),
            'review_required' => true
        ]);
    }

    out([
        'error' => 'Endpoint tidak ditemukan',
        'available' => [
            'GET /api/equipment',
            'POST /api/equipment',
            'GET /api/rentals',
            'POST /api/rentals',
            'PATCH /api/rentals/{id}/status',
            'POST /api/ai-recommendation'
        ]
    ], 404);

} catch (Throwable $e) {
    if (isset($pdo) && $pdo->inTransaction()) {
        $pdo->rollBack();
    }

    out([
        'error' => 'Terjadi kesalahan server.',
        'detail' => $e->getMessage()
    ], 500);
}
