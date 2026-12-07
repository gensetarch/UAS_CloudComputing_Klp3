<?php
use Aws\S3\S3Client;
require __DIR__ . '/vendor/autoload.php';

date_default_timezone_set('Asia/Jakarta');

const MAKS_UKURAN = 5 * 1024 * 1024; // 5 MB
const TIPE_BOLEH  = ['pdf', 'png', 'jpg', 'jpeg', 'docx', 'txt'];

// Klien object storage (SeaweedFS, kompatibel S3). $publik=true dipakai hanya untuk membuat link yang bisa dibuka browser.
function s3($publik = false) {
  static $klien = [];
  $k = $publik ? 'publik' : 'internal';
  if (!isset($klien[$k])) {
    $klien[$k] = new S3Client([
      'version' => 'latest',
      'region' => 'us-east-1',
      'endpoint' => getenv($publik ? 'S3_PUBLIC_ENDPOINT' : 'S3_ENDPOINT'),
      'use_path_style_endpoint' => true,
      'request_checksum_calculation' => 'when_required',
      'response_checksum_validation' => 'when_required',
      'credentials' => ['key' => getenv('S3_KEY'), 'secret' => getenv('S3_SECRET')],
    ]);
  }
  return $klien[$k];
}
function linkLampiran($kunci) {
  $cmd = s3(true)->getCommand('GetObject', ['Bucket' => getenv('S3_BUCKET'), 'Key' => $kunci]);
  return (string) s3(true)->createPresignedRequest($cmd, '+15 minutes')->getUri();
}

$pdo = new PDO(
  "mysql:host=" . getenv('DB_HOST') . ";dbname=" . getenv('DB_NAME') . ";charset=utf8mb4",
  getenv('DB_USER'), getenv('DB_PASSWORD'),
  [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
);

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  $aksi = $_POST['aksi'] ?? '';

  if ($aksi === 'tambah') {
    $judul = trim($_POST['judul'] ?? '');
    $desk  = trim($_POST['deskripsi'] ?? '');
    $tgl   = $_POST['tenggat'] ?? '';
    $d = DateTime::createFromFormat('Y-m-d', $tgl);
    $f = $_FILES['lampiran'] ?? null;
    $adaFile = $f && $f['error'] !== UPLOAD_ERR_NO_FILE;
    $kunci = null;

    if ($judul === '') {
      $error = 'Judul tidak boleh kosong.';
    } elseif (!$d || $d->format('Y-m-d') !== $tgl) {
      $error = 'Tenggat harus tanggal yang valid.';
    } elseif ($adaFile) {
      $ext = strtolower(pathinfo($f['name'], PATHINFO_EXTENSION));
      if ($f['error'] !== UPLOAD_ERR_OK) {
        $error = 'Upload gagal. Pastikan ukuran file maksimal 5 MB.';
      } elseif ($f['size'] > MAKS_UKURAN) {
        $error = 'Ukuran lampiran maksimal 5 MB.';
      } elseif (!in_array($ext, TIPE_BOLEH, true)) {
        $error = 'Tipe file tidak diizinkan (pdf, png, jpg, jpeg, docx, txt).';
      } else {
        $kunci = bin2hex(random_bytes(8)) . '_' . preg_replace('/[^A-Za-z0-9._-]/', '_', basename($f['name']));
        try {
          $bucket = getenv('S3_BUCKET');
          if (!s3()->doesBucketExistV2($bucket)) {
            s3()->createBucket(['Bucket' => $bucket]);
          }
          s3()->putObject([
            'Bucket' => getenv('S3_BUCKET'),
            'Key' => $kunci,
            'SourceFile' => $f['tmp_name'],
            'ContentType' => mime_content_type($f['tmp_name']) ?: 'application/octet-stream',
          ]);
        } catch (Throwable $e) {
          $error = 'Gagal mengunggah ke object storage.';
          $kunci = null;
        }
      }
    }

    if ($error === '') {
      $pdo->prepare("INSERT INTO tugas (judul, deskripsi, tenggat, lampiran) VALUES (?,?,?,?)")
          ->execute([$judul, $desk, $tgl, $kunci]);
      header('Location: /'); exit;
    }
  } elseif ($aksi === 'toggle') {
    $pdo->prepare("UPDATE tugas SET status = IF(status='belum','selesai','belum') WHERE id = ?")
        ->execute([(int)$_POST['id']]);
    header('Location: /'); exit;
  } elseif ($aksi === 'hapus') {
    $st = $pdo->prepare("SELECT lampiran FROM tugas WHERE id = ?");
    $st->execute([(int)$_POST['id']]);
    $kunci = $st->fetchColumn();
    if ($kunci) {
      try { s3()->deleteObject(['Bucket' => getenv('S3_BUCKET'), 'Key' => $kunci]); } catch (Throwable $e) {}
    }
    $pdo->prepare("DELETE FROM tugas WHERE id = ?")->execute([(int)$_POST['id']]);
    header('Location: /'); exit;
  }
}

$tugas = $pdo->query("SELECT * FROM tugas ORDER BY tenggat ASC")->fetchAll(PDO::FETCH_ASSOC);
function e($s) { return htmlspecialchars($s ?? '', ENT_QUOTES, 'UTF-8'); }

$today   = date('Y-m-d');
$total   = count($tugas);
$selesai = count(array_filter($tugas, fn($t) => $t['status'] === 'selesai'));
$belum   = $total - $selesai;
$persen  = $total ? round($selesai / $total * 100) : 0;

function labelTenggat($tgl, $status, $today) {
  if ($status === 'selesai') return ['', ''];
  if ($tgl < $today)  return ['Terlambat', 'late'];
  if ($tgl === $today) return ['Hari ini', 'today'];
  return ['', ''];
}
function tglIndo($tgl) {
  $bln = ['', 'Jan','Feb','Mar','Apr','Mei','Jun','Jul','Agu','Sep','Okt','Nov','Des'];
  [$y, $m, $d] = explode('-', $tgl);
  return (int)$d . ' ' . $bln[(int)$m] . ' ' . $y;
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Aplikasi Daftar Tugas (To-Do List) Berbasis Web dengan Docker Compose</title>
  <style>
    :root {
      --bg1: #eef2ff; --bg2: #fdf2f8;
      --card: rgba(255,255,255,.85);
      --text: #1e1b4b; --muted: #6b7280;
      --primary: #6366f1; --primary-dark: #4f46e5;
      --ok: #10b981; --warn: #f59e0b; --danger: #ef4444;
      --border: #e5e7eb;
    }
    * { box-sizing: border-box; }
    body {
      margin: 0; min-height: 100vh; color: var(--text);
      font-family: "Segoe UI", system-ui, -apple-system, Roboto, Helvetica, Arial, sans-serif;
      background: linear-gradient(135deg, var(--bg1), var(--bg2)) fixed;
      padding: 32px 16px 60px;
    }
    .wrap { max-width: 860px; margin: 0 auto; }

    header { text-align: center; margin-bottom: 28px; }
    .badge-docker {
      display: inline-block; font-size: 12px; font-weight: 600; letter-spacing: .5px;
      background: #e0e7ff; color: var(--primary-dark);
      padding: 5px 12px; border-radius: 999px; margin-bottom: 12px;
    }
    header h1 { margin: 0; font-size: 30px; line-height: 1.25; }
    header h1 span {
      background: linear-gradient(90deg, var(--primary), #ec4899);
      -webkit-background-clip: text; background-clip: text; color: transparent;
    }
    header p { margin: 8px 0 0; color: var(--muted); font-size: 15px; }

    .card {
      background: var(--card); backdrop-filter: blur(8px);
      border-radius: 20px; padding: 24px; margin-bottom: 22px;
      box-shadow: 0 10px 30px rgba(79,70,229,.08);
      border: 1px solid rgba(255,255,255,.7);
    }
    .card h2 { margin: 0 0 16px; font-size: 18px; }

    .stats { display: grid; grid-template-columns: repeat(3, 1fr); gap: 14px; }
    .stat { text-align: center; padding: 16px 8px; border-radius: 16px; background: #fff; border: 1px solid var(--border); }
    .stat b { display: block; font-size: 28px; }
    .stat small { color: var(--muted); }
    .progress { height: 10px; background: #e5e7eb; border-radius: 999px; margin-top: 18px; overflow: hidden; }
    .progress div { height: 100%; width: <?= $persen ?>%; background: linear-gradient(90deg, var(--primary), var(--ok)); border-radius: 999px; transition: width .4s; }
    .progress-label { font-size: 13px; color: var(--muted); margin-top: 6px; text-align: right; }

    label { font-size: 13px; font-weight: 600; color: var(--muted); display: block; margin: 12px 0 4px; }
    input, textarea {
      width: 100%; padding: 12px 14px; font: inherit; color: var(--text);
      border: 1.5px solid var(--border); border-radius: 12px; background: #fff; outline: none;
      transition: border-color .2s, box-shadow .2s;
    }
    input:focus, textarea:focus { border-color: var(--primary); box-shadow: 0 0 0 4px rgba(99,102,241,.15); }
    textarea { resize: vertical; min-height: 70px; }
    .row { display: grid; grid-template-columns: 1fr 200px; gap: 14px; }
    @media (max-width: 600px) { .row { grid-template-columns: 1fr; } header h1 { font-size: 24px; } }

    .btn {
      font: inherit; font-weight: 600; cursor: pointer; border: none; border-radius: 12px;
      padding: 12px 18px; transition: transform .1s, box-shadow .2s, background .2s;
    }
    .btn:active { transform: scale(.97); }
    .btn-primary { width: 100%; margin-top: 18px; color: #fff; background: linear-gradient(90deg, var(--primary), var(--primary-dark)); box-shadow: 0 6px 16px rgba(99,102,241,.35); }
    .btn-primary:hover { box-shadow: 0 8px 20px rgba(99,102,241,.5); }
    .btn-sm { padding: 8px 12px; font-size: 13px; border-radius: 10px; }
    .btn-check { background: #d1fae5; color: #047857; }
    .btn-check:hover { background: #a7f3d0; }
    .btn-undo { background: #fef3c7; color: #b45309; }
    .btn-undo:hover { background: #fde68a; }
    .btn-del { background: #fee2e2; color: #b91c1c; }
    .btn-del:hover { background: #fecaca; }

    .error { background: #fee2e2; color: #b91c1c; padding: 12px 14px; border-radius: 12px; margin-bottom: 8px; font-size: 14px; }

    .task {
      display: flex; align-items: center; gap: 14px; justify-content: space-between;
      background: #fff; border: 1px solid var(--border); border-left: 5px solid var(--primary);
      border-radius: 16px; padding: 14px 16px; margin-bottom: 12px;
      transition: transform .15s, box-shadow .2s;
    }
    .task:hover { transform: translateY(-2px); box-shadow: 0 8px 18px rgba(0,0,0,.06); }
    .task.done { border-left-color: var(--ok); opacity: .75; }
    .task.late { border-left-color: var(--danger); }
    .task.today { border-left-color: var(--warn); }
    .info { flex: 1; min-width: 0; }
    .info strong { font-size: 16px; word-break: break-word; }
    .task.done .info strong { text-decoration: line-through; color: var(--muted); }
    .info p { margin: 4px 0 6px; color: var(--muted); font-size: 14px; word-break: break-word; }
    .meta { font-size: 13px; color: var(--muted); display: flex; gap: 8px; flex-wrap: wrap; align-items: center; }
    .pill { font-size: 11px; font-weight: 700; padding: 3px 9px; border-radius: 999px; }
    .pill.late { background: #fee2e2; color: #b91c1c; }
    .pill.today { background: #fef3c7; color: #b45309; }
    .pill.done { background: #d1fae5; color: #047857; }
    .pill.link { background: #e0f2fe; color: #0369a1; text-decoration: none; }
    .pill.link:hover { background: #bae6fd; }
    input[type=file] { padding: 10px; background: #fff; }
    .pill.todo { background: #e0e7ff; color: var(--primary-dark); }
    .actions { display: flex; gap: 8px; flex-shrink: 0; }
    .actions form { margin: 0; }
    @media (max-width: 600px) { .task { flex-direction: column; align-items: stretch; } .actions { justify-content: flex-end; } }

    .empty { text-align: center; color: var(--muted); padding: 30px 10px; }
    .empty .emoji { font-size: 42px; }
    footer { text-align: center; color: var(--muted); font-size: 13px; margin-top: 30px; }
  </style>
</head>
<body>
<div class="wrap">

  <header>
    <div class="badge-docker">🐳 PHP + MySQL · Docker Compose</div>
    <h1><span>Aplikasi Daftar Tugas (To-Do List)</span><br>Berbasis Web dengan Docker Compose</h1>
    <p>Catat tugas, pantau tenggat, dan selesaikan tepat waktu.</p>
  </header>

  <section class="card">
    <div class="stats">
      <div class="stat"><b><?= $total ?></b><small>Total tugas</small></div>
      <div class="stat"><b><?= $belum ?></b><small>Belum selesai</small></div>
      <div class="stat"><b><?= $selesai ?></b><small>Selesai</small></div>
    </div>
    <div class="progress"><div></div></div>
    <div class="progress-label"><?= $persen ?>% selesai</div>
  </section>

  <section class="card">
    <h2>✨ Tambah Tugas Baru</h2>
    <?php if ($error): ?><div class="error"><?= e($error) ?></div><?php endif; ?>
    <form method="post" enctype="multipart/form-data">
      <input type="hidden" name="aksi" value="tambah">
      <div class="row">
        <div>
          <label for="judul">Judul tugas</label>
          <input id="judul" name="judul" placeholder="Contoh: Laporan Praktikum Docker" maxlength="150" required>
        </div>
        <div>
          <label for="tenggat">Tenggat</label>
          <input id="tenggat" type="date" name="tenggat" required>
        </div>
      </div>
      <label for="deskripsi">Deskripsi (opsional)</label>
      <textarea id="deskripsi" name="deskripsi" placeholder="Catatan tambahan..."></textarea>
      <label for="lampiran">Lampiran (opsional, maks. 5 MB: pdf, png, jpg, docx, txt)</label>
      <input id="lampiran" type="file" name="lampiran" accept=".pdf,.png,.jpg,.jpeg,.docx,.txt">
      <button class="btn btn-primary" type="submit">+ Tambah Tugas</button>
    </form>
  </section>

  <section class="card">
    <h2>📋 Daftar Tugas</h2>
    <?php if (!$tugas): ?>
      <div class="empty"><div class="emoji">🎉</div>Belum ada tugas. Tambahkan tugas pertamamu!</div>
    <?php endif; ?>

    <?php foreach ($tugas as $t):
      $done = $t['status'] === 'selesai';
      [$lbl, $cls] = labelTenggat($t['tenggat'], $t['status'], $today);
    ?>
    <div class="task <?= $done ? 'done' : $cls ?>">
      <div class="info">
        <strong><?= e($t['judul']) ?></strong>
        <?php if (!empty($t['deskripsi'])): ?><p><?= e($t['deskripsi']) ?></p><?php endif; ?>
        <div class="meta">
          <span>📅 <?= e(tglIndo($t['tenggat'])) ?></span>
          <span class="pill <?= $done ? 'done' : 'todo' ?>"><?= $done ? 'Selesai' : 'Belum' ?></span>
          <?php if ($lbl): ?><span class="pill <?= $cls ?>"><?= $lbl ?></span><?php endif; ?>
          <?php if (!empty($t['lampiran'])): ?><a class="pill link" href="<?= e(linkLampiran($t['lampiran'])) ?>" target="_blank" rel="noopener">&#128206; Lampiran</a><?php endif; ?>
        </div>
      </div>
      <div class="actions">
        <form method="post">
          <input type="hidden" name="aksi" value="toggle">
          <input type="hidden" name="id" value="<?= (int)$t['id'] ?>">
          <button class="btn btn-sm <?= $done ? 'btn-undo' : 'btn-check' ?>"><?= $done ? '↩ Batal' : '✓ Selesai' ?></button>
        </form>
        <form method="post" onsubmit="return confirm('Hapus tugas ini?')">
          <input type="hidden" name="aksi" value="hapus">
          <input type="hidden" name="id" value="<?= (int)$t['id'] ?>">
          <button class="btn btn-sm btn-del">🗑 Hapus</button>
        </form>
      </div>
    </div>
    <?php endforeach; ?>
  </section>

  <footer>Aplikasi Daftar Tugas (To-Do List) Berbasis Web dengan Docker Compose</footer>
</div>
</body>
</html>