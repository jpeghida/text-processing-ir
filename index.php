<?php
declare(strict_types=1);

require_once __DIR__ . '/engine.php';

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
$action = $_GET['action'] ?? ($_POST['action'] ?? 'view');

if ($method === 'POST' || $action === 'api') {
    $rawInput = file_get_contents('php://input');
    $jsonBody = is_string($rawInput) && $rawInput !== '' ? json_decode($rawInput, true) : null;
    $input = is_array($jsonBody) ? $jsonBody : $_POST;
    $postAction = (string)($input['action'] ?? 'search');

    try {
        $pdo = getDbConnection();

        if ($postAction === 'search') {
            $queryText = trim((string)($input['query'] ?? 'algoritma pencarian'));
            if ($queryText === '') {
                sendJson(['ok' => false, 'message' => 'Masukkan kata kunci kueri terlebih dahulu.'], 422);
            }
            $data = runIrEngine($queryText, true);
            sendJson(['ok' => true, 'data' => $data]);
        }

        if ($postAction === 'save_doc') {
            $docCode = strtoupper(trim((string)($input['doc_code'] ?? '')));
            $adjustedText = trim((string)($input['adjusted_text'] ?? ''));
            $originalText = trim((string)($input['original_text'] ?? ''));

            if (!preg_match('/^D\d+$/', $docCode)) {
                sendJson(['ok' => false, 'message' => 'Gunakan format kode seperti D1, D2, atau D9.'], 422);
            }
            if ($adjustedText === '') {
                sendJson(['ok' => false, 'message' => 'Isi teks dokumen tidak boleh kosong.'], 422);
            }
            if ($originalText === '') {
                $originalText = $adjustedText;
            }

            $tokens = preprocessText($adjustedText);
            $tokenStr = implode(' ', $tokens);

            $check = $pdo->prepare('SELECT id, doc_order FROM documents WHERE doc_code = :code LIMIT 1');
            $check->execute([':code' => $docCode]);
            $existing = $check->fetch();

            if ($existing) {
                $upd = $pdo->prepare(
                    'UPDATE documents
                     SET original_text = :orig, adjusted_text = :adj, preprocessed_tokens = :tok
                     WHERE doc_code = :code'
                );
                $upd->execute([
                    ':orig' => $originalText,
                    ':adj'  => $adjustedText,
                    ':tok'  => $tokenStr,
                    ':code' => $docCode,
                ]);
            } else {
                $maxOrderStmt = $pdo->query('SELECT COALESCE(MAX(doc_order), 0) + 1 AS next_order FROM documents');
                $nextOrder = (int)($maxOrderStmt->fetch()['next_order'] ?? 1);
                $docNum = (int)substr($docCode, 1);
                $orderVal = $docNum > 0 ? $docNum : $nextOrder;

                $ins = $pdo->prepare(
                    'INSERT INTO documents (doc_code, doc_order, original_text, adjusted_text, preprocessed_tokens)
                     VALUES (:code, :ord, :orig, :adj, :tok)'
                );
                $ins->execute([
                    ':code' => $docCode,
                    ':ord'  => $orderVal,
                    ':orig' => $originalText,
                    ':adj'  => $adjustedText,
                    ':tok'  => $tokenStr,
                ]);
            }

            $queryText = trim((string)($input['query'] ?? 'algoritma pencarian'));
            $data = runIrEngine($queryText !== '' ? $queryText : 'algoritma pencarian', false);
            sendJson(['ok' => true, 'message' => "Dokumen {$docCode} tersimpan dan bobot sudah diperbarui.", 'data' => $data]);
        }

        if ($postAction === 'delete_doc') {
            $docCode = strtoupper(trim((string)($input['doc_code'] ?? '')));
            if (!preg_match('/^D\d+$/', $docCode)) {
                sendJson(['ok' => false, 'message' => 'Kode dokumen tidak valid.'], 422);
            }

            $del = $pdo->prepare('DELETE FROM documents WHERE doc_code = :code');
            $del->execute([':code' => $docCode]);

            $queryText = trim((string)($input['query'] ?? 'algoritma pencarian'));
            $data = runIrEngine($queryText !== '' ? $queryText : 'algoritma pencarian', false);
            sendJson(['ok' => true, 'message' => "Dokumen {$docCode} telah dihapus.", 'data' => $data]);
        }

        if ($postAction === 'clear_history') {
            $pdo->exec('TRUNCATE TABLE query_history');
            $queryText = trim((string)($input['query'] ?? 'algoritma pencarian'));
            $data = runIrEngine($queryText !== '' ? $queryText : 'algoritma pencarian', false);
            sendJson(['ok' => true, 'message' => 'Riwayat kueri dikosongkan.', 'data' => $data]);
        }

        sendJson(['ok' => false, 'message' => 'Perintah tidak dikenali.'], 400);
    } catch (Throwable $e) {
        sendJson(['ok' => false, 'message' => 'Terjadi gangguan pada server/database: ' . $e->getMessage()], 500);
    }
}

$initialError = null;
$initialData = null;

try {
    $initialData = runIrEngine('algoritma pencarian', false);
} catch (Throwable $e) {
    $initialError = $e->getMessage();
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>IR &amp; Text Summarizer — Workbench</title>
  <script>
    (function () {
      const savedTheme = localStorage.getItem('ir_theme');
      if (savedTheme === 'dark') {
        document.documentElement.setAttribute('data-theme', 'dark');
      }
    })();
  </script>
  <style>
    :root {
      --bg: #f4f5f7;
      --surface: #ffffff;
      --surface-subtle: #eef1f5;
      --row-alt: #fafbfd;
      --row-hover: #f2f5fb;
      --text: #161a22;
      --muted: #596273;
      --border: #dce1ea;
      --accent: #1e40af;
      --accent-hover: #172554;
      --accent-soft: #e8eefc;
      --accent-border: #c7d7fe;
      --ring: rgba(30, 64, 175, 0.14);
      --success-bg: #eafaf0;
      --success-text: #166534;
      --success-border: #bbf7d0;
      --error-bg: #fef2f2;
      --error-text: #991b1b;
      --error-border: #fecaca;
      --resume-bg: #fafbfd;
      --ease-smooth: cubic-bezier(0.22, 1, 0.36, 1);
    }

    :root[data-theme="dark"] {
      --bg: #0f131a;
      --surface: #161b24;
      --surface-subtle: #1e2532;
      --row-alt: #19202c;
      --row-hover: #222b3b;
      --text: #e6ebf2;
      --muted: #98a2b3;
      --border: #2a3344;
      --accent: #60a5fa;
      --accent-hover: #3b82f6;
      --accent-soft: rgba(96, 165, 250, 0.14);
      --accent-border: rgba(96, 165, 250, 0.32);
      --ring: rgba(96, 165, 250, 0.2);
      --success-bg: rgba(34, 197, 94, 0.15);
      --success-text: #86efac;
      --success-border: rgba(34, 197, 94, 0.35);
      --error-bg: rgba(248, 113, 113, 0.15);
      --error-text: #fca5a5;
      --error-border: rgba(248, 113, 113, 0.35);
      --resume-bg: #121720;
    }

    @keyframes fadeSlideUp {
      from {
        opacity: 0;
        transform: translateY(8px);
      }
      to {
        opacity: 1;
        transform: translateY(0);
      }
    }

    @keyframes iconSpinIn {
      from {
        opacity: 0;
        transform: rotate(-45deg) scale(0.75);
      }
      to {
        opacity: 1;
        transform: rotate(0deg) scale(1);
      }
    }

    * {
      box-sizing: border-box;
    }

    body {
      margin: 0;
      font-family: "Inter", "Segoe UI", Roboto, Arial, sans-serif;
      font-size: 15px;
      background: var(--bg);
      color: var(--text);
      line-height: 1.55;
      transition: background-color 0.28s var(--ease-smooth), color 0.28s var(--ease-smooth);
    }

    .topbar {
      background: var(--surface);
      border-bottom: 1px solid var(--border);
      padding: 15px 28px;
      position: sticky;
      top: 0;
      z-index: 20;
      transition: background-color 0.28s var(--ease-smooth), border-color 0.28s var(--ease-smooth);
    }

    .topbar-inner {
      max-width: 1440px;
      margin: 0 auto;
      display: flex;
      flex-wrap: wrap;
      align-items: center;
      justify-content: space-between;
      gap: 12px;
    }

    .brand h1 {
      margin: 0;
      font-size: 1.15rem;
      font-weight: 700;
      letter-spacing: -0.01em;
    }

    .brand p {
      margin: 2px 0 0;
      font-size: 0.85rem;
      color: var(--muted);
    }

    .theme-icon-btn {
      width: 38px;
      height: 38px;
      border-radius: 999px;
      border: 1px solid var(--border);
      background: var(--surface-subtle);
      color: var(--text);
      display: inline-flex;
      align-items: center;
      justify-content: center;
      cursor: pointer;
      transition:
        transform 0.22s var(--ease-smooth),
        background-color 0.22s var(--ease-smooth),
        border-color 0.22s var(--ease-smooth),
        color 0.22s var(--ease-smooth);
    }

    .theme-icon-btn:hover {
      background: var(--accent-soft);
      border-color: var(--accent-border);
      color: var(--accent);
      transform: translateY(-1px) scale(1.04);
    }

    .theme-icon-btn:active {
      transform: scale(0.93);
    }

    .theme-icon-btn svg {
      width: 18px;
      height: 18px;
      animation: iconSpinIn 0.28s var(--ease-smooth);
    }

    .container {
      max-width: 1440px;
      margin: 22px auto 48px;
      padding: 0 28px;
    }

    .intro-card {
      background: var(--surface);
      border: 1px solid var(--border);
      border-radius: 10px;
      padding: 16px 18px;
      margin-bottom: 18px;
      transition: background-color 0.28s var(--ease-smooth), border-color 0.28s var(--ease-smooth);
    }

    .intro-card h2 {
      margin: 0 0 6px;
      font-size: 0.98rem;
      font-weight: 700;
    }

    .intro-card p {
      margin: 0 0 10px;
      font-size: 0.89rem;
      color: var(--muted);
    }

    .intro-steps {
      margin: 0 0 12px;
      padding-left: 18px;
      font-size: 0.87rem;
      color: var(--text);
    }

    .intro-steps li {
      margin-bottom: 4px;
    }

    .source-note {
      border-top: 1px solid var(--border);
      padding-top: 10px;
      font-size: 0.83rem;
      color: var(--muted);
      display: flex;
      flex-wrap: wrap;
      align-items: center;
      justify-content: space-between;
      gap: 8px;
    }

    .source-note a {
      color: var(--accent);
      text-decoration: none;
      font-weight: 600;
    }

    .source-note a:hover {
      text-decoration: underline;
    }

    .source-excerpt {
      margin-top: 10px;
      padding: 12px 14px;
      border-radius: 8px;
      background: var(--surface-subtle);
      border: 1px solid var(--border);
      font-size: 0.84rem;
      color: var(--text);
      max-height: 210px;
      overflow-y: auto;
    }

    .source-excerpt p {
      margin: 0 0 8px;
      color: var(--text);
      font-size: 0.84rem;
    }

    .source-excerpt p:last-child {
      margin-bottom: 0;
    }

    .alert {
      padding: 12px 16px;
      border-radius: 8px;
      margin-bottom: 18px;
      font-size: 0.88rem;
      border: 1px solid transparent;
      animation: fadeSlideUp 0.26s var(--ease-smooth);
    }

    .alert-error {
      background: var(--error-bg);
      color: var(--error-text);
      border-color: var(--error-border);
    }

    .alert-info {
      background: var(--success-bg);
      color: var(--success-text);
      border-color: var(--success-border);
    }

    .query-bar {
      background: var(--surface);
      border: 1px solid var(--border);
      border-radius: 10px;
      padding: 16px 18px;
      display: flex;
      flex-wrap: wrap;
      gap: 12px;
      align-items: flex-end;
      margin-bottom: 14px;
      transition: background-color 0.28s var(--ease-smooth), border-color 0.28s var(--ease-smooth);
    }

    .query-input-wrap {
      flex: 1 1 340px;
      display: flex;
      flex-direction: column;
      gap: 5px;
    }

    .query-input-wrap label {
      font-size: 0.76rem;
      font-weight: 600;
      color: var(--muted);
      text-transform: uppercase;
      letter-spacing: 0.04em;
    }

    .preset-row {
      display: flex;
      flex-wrap: wrap;
      align-items: center;
      gap: 8px;
      margin-bottom: 18px;
      font-size: 0.82rem;
      color: var(--muted);
    }

    .preset-chip {
      font-family: inherit;
      font-size: 0.8rem;
      padding: 4px 11px;
      border-radius: 999px;
      border: 1px solid var(--border);
      background: var(--surface);
      color: var(--text);
      cursor: pointer;
      transition:
        transform 0.18s var(--ease-smooth),
        background-color 0.2s var(--ease-smooth),
        border-color 0.2s var(--ease-smooth),
        color 0.2s var(--ease-smooth);
    }

    .preset-chip:hover {
      background: var(--accent-soft);
      border-color: var(--accent-border);
      color: var(--accent);
      transform: translateY(-1px);
    }

    .preset-chip:active {
      transform: scale(0.96);
    }

    input[type="text"],
    textarea {
      width: 100%;
      font-family: inherit;
      font-size: 0.92rem;
      color: var(--text);
      background: var(--surface);
      border: 1px solid var(--border);
      border-radius: 7px;
      padding: 9px 12px;
      transition:
        border-color 0.2s var(--ease-smooth),
        box-shadow 0.2s var(--ease-smooth),
        background-color 0.28s var(--ease-smooth),
        color 0.28s var(--ease-smooth);
    }

    input[type="text"]:focus,
    textarea:focus {
      outline: none;
      border-color: var(--accent);
      box-shadow: 0 0 0 3px var(--ring);
    }

    textarea {
      min-height: 90px;
      resize: vertical;
    }

    .btn {
      font-family: inherit;
      font-size: 0.88rem;
      font-weight: 600;
      padding: 9px 15px;
      border-radius: 7px;
      border: 1px solid var(--border);
      background: var(--surface);
      color: var(--text);
      cursor: pointer;
      transition:
        transform 0.18s var(--ease-smooth),
        background-color 0.2s var(--ease-smooth),
        border-color 0.2s var(--ease-smooth),
        color 0.2s var(--ease-smooth);
    }

    .btn:hover {
      background: var(--surface-subtle);
      transform: translateY(-1px);
    }

    .btn:active {
      transform: translateY(0) scale(0.98);
    }

    .btn-primary {
      background: var(--accent);
      border-color: var(--accent);
      color: #ffffff;
    }

    :root[data-theme="dark"] .btn-primary {
      color: #0b101b;
    }

    .btn-primary:hover {
      background: var(--accent-hover);
      border-color: var(--accent-hover);
    }

    .btn-sm {
      padding: 5px 10px;
      font-size: 0.78rem;
    }

    .btn-danger {
      color: var(--error-text);
      border-color: var(--error-border);
      background: var(--error-bg);
    }

    .btn-danger:hover {
      filter: brightness(0.97);
    }

    .meta-strip {
      display: grid;
      grid-template-columns: repeat(auto-fit, minmax(185px, 1fr));
      gap: 12px;
      margin-bottom: 20px;
    }

    .meta-box {
      background: var(--surface);
      border: 1px solid var(--border);
      border-radius: 9px;
      padding: 12px 14px;
      transition:
        transform 0.2s var(--ease-smooth),
        background-color 0.28s var(--ease-smooth),
        border-color 0.28s var(--ease-smooth);
    }

    .meta-box:hover {
      transform: translateY(-2px);
      border-color: var(--accent-border);
    }

    .meta-box .k {
      font-size: 0.74rem;
      color: var(--muted);
      text-transform: uppercase;
      letter-spacing: 0.03em;
    }

    .meta-box .v {
      margin-top: 4px;
      font-size: 1.02rem;
      font-weight: 700;
      font-variant-numeric: tabular-nums;
      word-break: break-word;
    }

    .meta-box .hint {
      margin-top: 3px;
      font-size: 0.75rem;
      color: var(--muted);
    }

    .tabs {
      display: flex;
      flex-wrap: wrap;
      gap: 8px;
      margin-bottom: 16px;
      border-bottom: 1px solid var(--border);
      padding-bottom: 10px;
      transition: border-color 0.28s var(--ease-smooth);
    }

    .tab-btn {
      font-family: inherit;
      font-size: 0.88rem;
      font-weight: 600;
      padding: 7px 14px;
      border-radius: 7px;
      border: 1px solid transparent;
      background: transparent;
      color: var(--muted);
      cursor: pointer;
      transition:
        transform 0.18s var(--ease-smooth),
        background-color 0.2s var(--ease-smooth),
        border-color 0.2s var(--ease-smooth),
        color 0.2s var(--ease-smooth);
    }

    .tab-btn:hover {
      color: var(--text);
      background: var(--surface-subtle);
    }

    .tab-btn.active {
      background: var(--accent-soft);
      color: var(--accent);
      border-color: var(--accent-border);
    }

    .panel {
      display: none;
      background: var(--surface);
      border: 1px solid var(--border);
      border-radius: 10px;
      padding: 20px;
      transition: background-color 0.28s var(--ease-smooth), border-color 0.28s var(--ease-smooth);
    }

    .panel.active {
      display: block;
      animation: fadeSlideUp 0.28s var(--ease-smooth);
    }

    .panel-head {
      display: flex;
      flex-wrap: wrap;
      justify-content: space-between;
      align-items: center;
      gap: 10px;
      margin-bottom: 14px;
    }

    .panel-head h2 {
      margin: 0;
      font-size: 1.04rem;
    }

    .panel-head span {
      font-size: 0.83rem;
      color: var(--muted);
    }

    .table-wrap {
      width: 100%;
      overflow-x: auto;
      border: 1px solid var(--border);
      border-radius: 8px;
      transition: border-color 0.28s var(--ease-smooth);
    }

    table {
      width: 100%;
      border-collapse: collapse;
      font-size: 0.86rem;
    }

    th, td {
      padding: 9px 12px;
      border-bottom: 1px solid var(--border);
      text-align: left;
      vertical-align: top;
      transition: background-color 0.16s var(--ease-smooth), border-color 0.28s var(--ease-smooth);
    }

    th {
      background: var(--surface-subtle);
      font-weight: 600;
      white-space: nowrap;
    }

    tbody tr:nth-child(even) {
      background: var(--row-alt);
    }

    tbody tr:hover td {
      background: var(--row-hover);
    }

    .num {
      text-align: right;
      font-variant-numeric: tabular-nums;
      white-space: nowrap;
    }

    .center {
      text-align: center;
    }

    .badge {
      display: inline-block;
      padding: 2px 8px;
      border-radius: 999px;
      font-size: 0.75rem;
      font-weight: 600;
    }

    .badge-top {
      background: var(--success-bg);
      color: var(--success-text);
    }

    .badge-norm {
      background: var(--surface-subtle);
      color: var(--muted);
    }

    .resume-box {
      border: 1px solid var(--border);
      border-left: 4px solid var(--accent);
      border-radius: 8px;
      padding: 15px 18px;
      background: var(--resume-bg);
      margin-bottom: 18px;
      transition: background-color 0.28s var(--ease-smooth), border-color 0.28s var(--ease-smooth);
    }

    .resume-box p {
      margin: 0 0 11px;
    }

    .resume-box p:last-child {
      margin-bottom: 0;
    }

    .doc-card {
      border: 1px solid var(--border);
      border-radius: 8px;
      padding: 14px 16px;
      margin-bottom: 12px;
      background: var(--surface);
      transition:
        transform 0.2s var(--ease-smooth),
        border-color 0.2s var(--ease-smooth),
        background-color 0.28s var(--ease-smooth);
    }

    .doc-card:hover {
      border-color: var(--accent-border);
      transform: translateY(-1px);
    }

    .doc-card-top {
      display: flex;
      justify-content: space-between;
      align-items: center;
      gap: 8px;
      margin-bottom: 6px;
    }

    .doc-code {
      font-weight: 700;
      font-size: 0.9rem;
      color: var(--accent);
    }

    .doc-orig-box {
      margin-top: 8px;
      padding: 9px 11px;
      border-radius: 6px;
      border: 1px dashed var(--border);
      background: var(--resume-bg);
      font-size: 0.84rem;
      color: var(--muted);
    }

    .doc-tokens {
      margin-top: 8px;
      font-size: 0.8rem;
      color: var(--muted);
      background: var(--surface-subtle);
      padding: 7px 10px;
      border-radius: 6px;
      font-family: ui-monospace, SFMono-Regular, Menlo, Consolas, monospace;
      transition: background-color 0.28s var(--ease-smooth);
    }

    .form-grid {
      display: grid;
      grid-template-columns: 160px 1fr;
      gap: 12px;
      margin-bottom: 18px;
      padding: 16px;
      border: 1px solid var(--border);
      border-radius: 8px;
      background: var(--surface-subtle);
      transition: background-color 0.28s var(--ease-smooth), border-color 0.28s var(--ease-smooth);
    }

    .form-full {
      grid-column: 1 / -1;
    }

    .history-list {
      margin-top: 22px;
      padding-top: 16px;
      border-top: 1px solid var(--border);
    }

    @media (prefers-reduced-motion: reduce) {
      *, *::before, *::after {
        animation-duration: 0.01ms !important;
        animation-iteration-count: 1 !important;
        transition-duration: 0.01ms !important;
      }
    }

    @media (max-width: 640px) {
      .topbar,
      .container {
        padding-left: 16px;
        padding-right: 16px;
      }

      .form-grid {
        grid-template-columns: 1fr;
      }
    }
  </style>
</head>
<body>
  <header class="topbar">
    <div class="topbar-inner">
      <div class="brand">
        <h1>Information Retrieval &amp; Text Summarizer</h1>
        <p>Pemrosesan Teks &bull; Pembobotan TF-IDF, Cosine Similarity &amp; Ekstraksi Ringkasan</p>
      </div>
      <button type="button" class="theme-icon-btn" id="btnThemeToggle" aria-label="Ganti tema" title="Ganti tema"></button>
    </div>
  </header>

  <main class="container">
    <section class="intro-card" aria-label="Pengantar aplikasi dan asal sumber teks">
      <h2>Tentang Halaman Ini</h2>
      <p>
        Halaman ini membantu mencari bagian alinea yang paling sesuai dengan kata kunci tertentu sekaligus menyusun ringkasan singkat dari kumpulan teks yang tersimpan. Semakin tinggi nilai skor kemiripan atau bobotnya, semakin besar keterkaitan atau kepadatan istilah pentingnya pada teks tersebut.
      </p>
      <ol class="intro-steps">
        <li><strong>Cari bagian relevan:</strong> Ketik topik atau kata kunci di kolom kueri (atau klik salah satu contoh kueri) lalu tekan <em>Proses Kueri</em> untuk melihat urutan alinea di tab <em>Peringkat Kueri</em>.</li>
        <li><strong>Baca inti bacaan:</strong> Buka tab <em>Ringkasan (40%)</em> untuk melihat gabungan alinea dengan bobot tertinggi sebagai ringkasan cepat.</li>
        <li><strong>Lihat proses &amp; sumber:</strong> Cek tab <em>Tabel TF-IDF &amp; Vektor</em> untuk detail hitungan kata, dan tab <em>Korpus &amp; Token</em> untuk melihat teks asli, hasil tokenisasi, atau menguji perubahan alinea.</li>
      </ol>
      <div class="source-note">
        <span>
          <strong>Transparansi Sumber Teks:</strong> Alinea awal (<code>D1</code>&ndash;<code>D8</code>) disusun dari artikel detikEdu bertajuk <em>&ldquo;Apa Itu Algoritma? Begini Cara Kerja, Jenis-jenis, dan Contohnya&rdquo;</em> yang dirapikan menjadi 8 alinea uji.
          (<a href="https://www.detik.com/edu/detikpedia/d-8206043/apa-itu-algoritma-begini-cara-kerja-jenis-jenis-dan-contohnya" target="_blank" rel="noopener noreferrer">Buka artikel</a>)
        </span>
        <button type="button" class="btn btn-sm" id="btnToggleSourceText">Lihat Teks Artikel (8 Alinea)</button>
      </div>
      <div class="source-excerpt" id="sourceExcerptBox" style="display:none;">
        <p><strong>D1:</strong> Istilah algoritma sering disebut saat membahas media sosial atau mesin pencari, serta dijadikan acuan memaksimalkan konten. Algoritma bukan sekadar rumus rumit bagi programmer, melainkan konsep dasar di balik banyak teknologi harian, mulai dari rekomendasi video TikTok hingga pencarian Google.</p>
        <p><strong>D2:</strong> Menurut KBBI, algoritma atau algoritme adalah prosedur sistematis untuk memecahkan masalah matematis dalam langkah terbatas atau urutan logis pengambilan keputusan. Buku Algoritma dan Pemrograman: Konsep Dasar, Logika, dan Implementasi dengan C++ &amp; Python karya Rozzi Kesuma dan Novia Hasdyna mendefinisikannya sebagai serangkaian langkah logis untuk menyelesaikan permasalahan tertentu, sehingga penerapannya tidak terbatas pada komputer, melainkan juga aktivitas harian seperti memasak dan mengikuti rute GPS.</p>
        <p><strong>D3:</strong> Encyclopaedia Britannica mendefinisikan algoritma sebagai serangkaian prosedur sistematis untuk menyelesaikan masalah yang terdefinisi jelas, atau &ldquo;resep langkah demi langkah&rdquo; pengubah input menjadi output. TechTarget menjabarkan alur kerja algoritma menjadi menerima input (data awal), menjalankan instruksi (perhitungan, perbandingan, atau keputusan), dan menghasilkan output (hasil akhir).</p>
        <p><strong>D4:</strong> Pada contoh memasak nasi, input berupa beras dan air diproses melalui mencuci beras, menambah air, menyalakan kompor, dan menunggu matang hingga menghasilkan nasi hangat sebagai output. Komputer bekerja serupa dengan memproses data mentah melalui perintah komputasi untuk menghasilkan output seperti daftar terurut atau rekomendasi konten media sosial.</p>
        <p><strong>D5:</strong> Dalam pemrograman, algoritma disajikan dalam bentuk pseudocode, flowchart, hingga kode mesin dengan tujuan menyelesaikan tugas secara paling efisien.</p>
        <p><strong>D6:</strong> Mengutip TechTarget, jenis algoritma meliputi search algorithm (pencarian) untuk menelusuri data seperti halaman web relevan di Google, sorting algorithm (pengurutan) data seperti angka, huruf, atau tanggal file, encryption algorithm (enkripsi) pengaman pesan seperti di WhatsApp, divide and conquer algorithm (bagi dan taklukkan) yang memecah masalah besar menjadi bagian kecil, serta greedy dan dynamic programming algorithm untuk mencari solusi optimal seperti rute tercepat di Google Maps. Seluruh jenis algoritma bertujuan menyelesaikan masalah secara cepat, efisien, dan hemat sumber daya.</p>
        <p><strong>D7:</strong> Britannica menilai algoritma tidak hanya dari hasil, tetapi juga kompleksitas waktu dan memori yang dibutuhkan. Waktu pemrosesan dapat bersifat linier, kuadratik, atau eksponensial saat volume data membesar, sehingga algoritma terus dikembangkan agar lebih cepat, efisien, dan akurat pada pengolahan data besar seperti media sosial, keuangan, dan kecerdasan buatan.</p>
        <p><strong>D8:</strong> Prinsip algoritma telah lama diterapkan manusia saat mengikuti panduan, bermain game, atau memilih rute peta. Memahami cara kerja algoritma membantu pengguna bersikap lebih kritis terhadap kemunculan konten di media sosial, cara mesin pencari memilih informasi, dan pengaruh teknologi terhadap cara berpikir serta berinteraksi.</p>
      </div>
    </section>

    <?php if ($initialError !== null): ?>
      <div class="alert alert-error" id="dbErrorAlert">
        <strong>Data awal belum bisa dimuat:</strong> <?= htmlspecialchars($initialError, ENT_QUOTES, 'UTF-8') ?><br>
        Cek layanan MySQL/MariaDB serta pastikan database <code>text_processing_ir</code> dan tabel <code>documents</code> sudah tersedia.
      </div>
    <?php endif; ?>

    <div id="feedbackBox" class="alert alert-info" style="display:none;"></div>

    <form class="query-bar" id="queryForm">
      <div class="query-input-wrap">
        <label for="queryInput">Kueri Pencarian (Q)</label>
        <input type="text" id="queryInput" name="query" value="algoritma pencarian" placeholder="Contoh: algoritma pencarian">
      </div>
      <button type="submit" class="btn btn-primary" id="btnRunQuery">Proses Kueri</button>
      <button type="button" class="btn" id="btnResetQuery">Kueri Bawaan</button>
    </form>

    <div class="preset-row">
      <span>Contoh kueri cepat:</span>
      <button type="button" class="preset-chip" data-query="algoritma pencarian">algoritma pencarian</button>
      <button type="button" class="preset-chip" data-query="rute tercepat">rute tercepat</button>
      <button type="button" class="preset-chip" data-query="kompleksitas waktu">kompleksitas waktu</button>
      <button type="button" class="preset-chip" data-query="enkripsi pesan">enkripsi pesan</button>
    </div>

    <section class="meta-strip" id="metaStrip">
      <div class="meta-box">
        <div class="k">Token Kueri</div>
        <div class="v" id="metaQueryPreproc">-</div>
        <div class="hint">Kata inti kueri setelah dirapikan</div>
      </div>
      <div class="meta-box">
        <div class="k">Jumlah Alinea</div>
        <div class="v" id="metaDocCount">-</div>
        <div class="hint">Banyaknya alinea aktif di korpus</div>
      </div>
      <div class="meta-box">
        <div class="k">Total Dokumen (N = Q + D)</div>
        <div class="v" id="metaTotalN">-</div>
        <div class="hint">1 kueri ditambah seluruh alinea</div>
      </div>
      <div class="meta-box">
        <div class="k">Kosakata Unik</div>
        <div class="v" id="metaTermCount">-</div>
        <div class="hint">Jumlah kata berbeda yang dihitung</div>
      </div>
      <div class="meta-box">
        <div class="k">Relevansi Tertinggi</div>
        <div class="v" id="metaTopDoc">-</div>
        <div class="hint">Kemiripan terbesar (0 s.d. 1)</div>
      </div>
    </section>

    <nav class="tabs" role="tablist">
      <button type="button" class="tab-btn active" data-tab="ranking">Peringkat Kueri</button>
      <button type="button" class="tab-btn" data-tab="resume">Ringkasan (40%)</button>
      <button type="button" class="tab-btn" data-tab="tfidf">Tabel TF-IDF &amp; Vektor</button>
      <button type="button" class="tab-btn" data-tab="corpus">Korpus &amp; Token</button>
    </nav>

    <!-- TAB 1: PERINGKAT KUERI -->
    <section class="panel active" id="tab-ranking">
      <div class="panel-head">
        <h2>Peringkat Kemiripan Dokumen (Cosine Similarity)</h2>
        <span>Urutan berdasarkan nilai kemiripan vektor tertinggi ke terendah</span>
      </div>
      <div class="table-wrap">
        <table>
          <thead>
            <tr>
              <th class="center">Peringkat</th>
              <th>Kode</th>
              <th class="num">Wdq &middot; Wdi</th>
              <th class="num">Panjang |Di|</th>
              <th class="num">Cosine Similarity</th>
              <th>Isi Alinea</th>
            </tr>
          </thead>
          <tbody id="rankingTableBody">
            <tr><td colspan="6" class="center" style="color:var(--muted);">Memuat data peringkat...</td></tr>
          </tbody>
        </table>
      </div>

      <div class="history-list">
        <div class="panel-head">
          <h2>Riwayat Kueri</h2>
          <button type="button" class="btn btn-sm btn-danger" id="btnClearHistory">Bersihkan Riwayat</button>
        </div>
        <div class="table-wrap">
          <table>
            <thead>
              <tr>
                <th>Waktu</th>
                <th>Kueri</th>
                <th>Hasil Token</th>
                <th>Dokumen Teratas</th>
                <th class="num">Skor</th>
              </tr>
            </thead>
            <tbody id="historyTableBody">
              <tr><td colspan="5" class="center" style="color:var(--muted);">Belum ada riwayat tersimpan.</td></tr>
            </tbody>
          </table>
        </div>
      </div>
    </section>

    <!-- TAB 2: RINGKASAN OTOMATIS -->
    <section class="panel" id="tab-resume">
      <div class="panel-head">
        <h2>Ringkasan Ekstraktif (40% Skor Bobot Tertinggi)</h2>
        <span id="resumeSubtitle">Seleksi alinea berdasarkan total bobot &Sigma; Wdt</span>
      </div>

      <div class="resume-box" id="resumeTextBox">
        <p style="color:var(--muted);">Ringkasan akan tampil setelah data korpus dimuat.</p>
      </div>

      <div class="table-wrap">
        <table>
          <thead>
            <tr>
              <th class="center">Peringkat</th>
              <th>Kode</th>
              <th class="num">Total Bobot (&Sigma; Wdt)</th>
              <th class="center">Seleksi</th>
              <th>Isi Alinea</th>
            </tr>
          </thead>
          <tbody id="resumeTableBody"></tbody>
        </table>
      </div>
    </section>

    <!-- TAB 3: MATRIKS TF-IDF -->
    <section class="panel" id="tab-tfidf">
      <div class="panel-head">
        <h2>Matriks Pembobotan Term (TF, DF, IDF = log10(N/df), Wdt)</h2>
        <div style="display:flex; gap:8px; align-items:center;">
          <input type="text" id="termFilterInput" placeholder="Cari kata/term..." style="width:200px;">
        </div>
      </div>
      <div class="table-wrap" id="tfidfMatrixContainer"></div>
    </section>

    <!-- TAB 4: KORPUS & TOKEN -->
    <section class="panel" id="tab-corpus">
      <div class="panel-head">
        <h2>Manajemen Korpus &amp; Hasil Preprocessing</h2>
        <span>Tambah atau ubah alinea untuk menguji pembaruan bobot secara langsung</span>
      </div>

      <form class="form-grid" id="docForm">
        <div>
          <label for="docCodeInput">Kode Alinea</label>
          <input type="text" id="docCodeInput" name="doc_code" placeholder="D1 atau D9" required>
        </div>
        <div style="display:flex; align-items:flex-end; justify-content:flex-end; gap:8px;">
          <button type="submit" class="btn btn-primary" id="btnSaveDoc">Simpan Alinea</button>
          <button type="button" class="btn" id="btnClearDocForm">Kosongkan</button>
        </div>

        <div class="form-full">
          <label for="docAdjustedInput">Teks Alinea yang Diproses</label>
          <textarea id="docAdjustedInput" name="adjusted_text" placeholder="Tulis atau sunting isi alinea..." required></textarea>
        </div>

        <div class="form-full">
          <label for="docOriginalInput">Teks Asli (Opsional)</label>
          <textarea id="docOriginalInput" name="original_text" style="min-height:66px;" placeholder="Kosongkan jika sama dengan teks di atas"></textarea>
        </div>
      </form>

      <div id="corpusListContainer"></div>
    </section>
  </main>

  <script>
    const INITIAL_DATA = <?= json_encode($initialData, JSON_UNESCAPED_UNICODE) ?>;
    const INITIAL_ERROR = <?= json_encode($initialError, JSON_UNESCAPED_UNICODE) ?>;
    let currentData = INITIAL_DATA;

    const feedbackBox = document.getElementById('feedbackBox');
    const queryInput = document.getElementById('queryInput');
    const termFilterInput = document.getElementById('termFilterInput');
    const btnThemeToggle = document.getElementById('btnThemeToggle');
    const btnToggleSourceText = document.getElementById('btnToggleSourceText');
    const sourceExcerptBox = document.getElementById('sourceExcerptBox');

    const MOON_SVG = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M21 12.79A9 9 0 1 1 11.21 3 7 7 0 0 0 21 12.79z"></path></svg>';
    const SUN_SVG = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="5"></circle><line x1="12" y1="1" x2="12" y2="3"></line><line x1="12" y1="21" x2="12" y2="23"></line><line x1="4.22" y1="4.22" x2="5.64" y2="5.64"></line><line x1="18.36" y1="18.36" x2="19.78" y2="19.78"></line><line x1="1" y1="12" x2="3" y2="12"></line><line x1="21" y1="12" x2="23" y2="12"></line><line x1="4.22" y1="19.78" x2="5.64" y2="18.36"></line><line x1="18.36" y1="5.64" x2="19.78" y2="4.22"></line></svg>';

    function syncThemeButton() {
      const isDark = document.documentElement.getAttribute('data-theme') === 'dark';
      btnThemeToggle.innerHTML = isDark ? SUN_SVG : MOON_SVG;
      const label = isDark ? 'Tema terang' : 'Tema gelap';
      btnThemeToggle.setAttribute('aria-label', label);
      btnThemeToggle.setAttribute('title', label);
    }

    btnThemeToggle.addEventListener('click', () => {
      const isDark = document.documentElement.getAttribute('data-theme') === 'dark';
      if (isDark) {
        document.documentElement.removeAttribute('data-theme');
        localStorage.setItem('ir_theme', 'light');
      } else {
        document.documentElement.setAttribute('data-theme', 'dark');
        localStorage.setItem('ir_theme', 'dark');
      }
      syncThemeButton();
    });

    syncThemeButton();

    btnToggleSourceText.addEventListener('click', () => {
      const isHidden = sourceExcerptBox.style.display === 'none';
      sourceExcerptBox.style.display = isHidden ? 'block' : 'none';
      btnToggleSourceText.textContent = isHidden ? 'Sembunyikan Teks Artikel' : 'Lihat Teks Artikel (8 Alinea)';
    });

    function showFeedback(message, isError = false) {
      feedbackBox.textContent = message;
      feedbackBox.className = 'alert ' + (isError ? 'alert-error' : 'alert-info');
      feedbackBox.style.display = 'block';
      clearTimeout(showFeedback._timer);
      showFeedback._timer = setTimeout(() => {
        feedbackBox.style.display = 'none';
      }, 4500);
    }

    function escapeHtml(str) {
      return String(str ?? '')
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;')
        .replace(/'/g, '&#039;');
    }

    function fmt6(val) {
      const n = Number(val ?? 0);
      return Number.isFinite(n) ? n.toFixed(6) : '0.000000';
    }

    document.querySelectorAll('.tab-btn').forEach((btn) => {
      btn.addEventListener('click', () => {
        document.querySelectorAll('.tab-btn').forEach((b) => b.classList.remove('active'));
        document.querySelectorAll('.panel').forEach((p) => p.classList.remove('active'));
        btn.classList.add('active');
        const targetPanel = document.getElementById('tab-' + btn.dataset.tab);
        targetPanel.classList.remove('active');
        void targetPanel.offsetWidth;
        targetPanel.classList.add('active');
      });
    });

    async function runSearchQuery(qText) {
      const res = await postAction({
        action: 'search',
        query: qText,
      });
      renderAll(res.data);
      showFeedback('Perhitungan kemiripan dan ringkasan telah diperbarui.');
    }

    document.querySelectorAll('.preset-chip').forEach((chip) => {
      chip.addEventListener('click', async () => {
        const chosenQuery = chip.dataset.query || 'algoritma pencarian';
        queryInput.value = chosenQuery;
        try {
          await runSearchQuery(chosenQuery);
        } catch (err) {
          showFeedback(err.message, true);
        }
      });
    });

    async function postAction(payload) {
      const res = await fetch('index.php?action=api', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify(payload),
      });
      const json = await res.json();
      if (!res.ok || !json.ok) {
        throw new Error(json.message || 'Permintaan gagal diproses.');
      }
      return json;
    }

    function renderAll(data) {
      if (!data) {
        document.getElementById('rankingTableBody').innerHTML =
          '<tr><td colspan="6" class="center" style="color:var(--error-text);">Data korpus tidak tersedia. Periksa koneksi database pada pesan peringatan di atas.</td></tr>';
        return;
      }

      currentData = data;

      document.getElementById('metaQueryPreproc').textContent = data.meta.query_preproc || '(kosong)';
      document.getElementById('metaDocCount').textContent = String(data.meta.doc_count);
      document.getElementById('metaTotalN').textContent = String(data.meta.total_N);
      document.getElementById('metaTermCount').textContent = String(data.meta.unique_term_count);

      const topQ = data.ranking_query[0];
      document.getElementById('metaTopDoc').textContent = topQ
        ? `${topQ.doc_code} (${fmt6(topQ.cosine_sim)})`
        : '-';

      const rankingBody = document.getElementById('rankingTableBody');
      rankingBody.innerHTML = data.ranking_query.map((item) => `
        <tr>
          <td class="center"><strong>#${item.rank_query}</strong></td>
          <td><strong>${escapeHtml(item.doc_code)}</strong></td>
          <td class="num">${fmt6(item.dot_product)}</td>
          <td class="num">${fmt6(item.vector_length)}</td>
          <td class="num"><strong>${fmt6(item.cosine_sim)}</strong></td>
          <td>${escapeHtml(item.adjusted_text)}</td>
        </tr>
      `).join('');

      const historyBody = document.getElementById('historyTableBody');
      if (!data.history || data.history.length === 0) {
        historyBody.innerHTML = '<tr><td colspan="5" class="center" style="color:var(--muted);">Belum ada riwayat kueri.</td></tr>';
      } else {
        historyBody.innerHTML = data.history.map((h) => `
          <tr>
            <td>${escapeHtml(h.created_at)}</td>
            <td>${escapeHtml(h.query_text)}</td>
            <td><code>${escapeHtml(h.preprocessed_tokens)}</code></td>
            <td><strong>${escapeHtml(h.top_doc_code || '-')}</strong></td>
            <td class="num">${fmt6(h.top_similarity)}</td>
          </tr>
        `).join('');
      }

      document.getElementById('resumeSubtitle').textContent =
        `Terpilih ${data.meta.top40_count} dari ${data.meta.doc_count} alinea (40% total bobot tertinggi)`;

      const resumeBox = document.getElementById('resumeTextBox');
      if (!data.resume_paragraphs || data.resume_paragraphs.length === 0) {
        resumeBox.innerHTML = '<p style="color:var(--muted);">Belum ada alinea terpilih untuk ringkasan.</p>';
      } else {
        resumeBox.innerHTML = data.resume_paragraphs.map((p) =>
          `<p><strong>[${escapeHtml(p.doc_code)}]</strong> ${escapeHtml(p.text)}</p>`
        ).join('');
      }

      const resumeBody = document.getElementById('resumeTableBody');
      resumeBody.innerHTML = data.ranking_resume.map((r) => `
        <tr>
          <td class="center"><strong>#${r.rank_resume}</strong></td>
          <td><strong>${escapeHtml(r.doc_code)}</strong></td>
          <td class="num"><strong>${fmt6(r.tf_idf_score)}</strong></td>
          <td class="center">
            <span class="badge ${r.selected_resume ? 'badge-top' : 'badge-norm'}">
              ${r.selected_resume ? 'Terpilih (40%)' : 'Di Bawah Ambang 40%'}
            </span>
          </td>
          <td>${escapeHtml(r.adjusted_text)}</td>
        </tr>
      `).join('');

      renderTfidfMatrix(data, termFilterInput.value.trim().toLowerCase());
      renderCorpus(data);
    }

    function renderTfidfMatrix(data, filterText = '') {
      const container = document.getElementById('tfidfMatrixContainer');
      const codes = data.doc_codes || [];
      const rows = (data.tfidf_rows || []).filter((r) =>
        !filterText || r.term.toLowerCase().includes(filterText)
      );

      const headerHtml = `
        <thead>
          <tr>
            <th class="center">No</th>
            <th>Term</th>
            <th class="num">TF(Q)</th>
            ${codes.map((c) => `<th class="num">TF(${escapeHtml(c)})</th>`).join('')}
            <th class="num">df</th>
            <th class="num">IDF</th>
            <th class="num">W(Q)</th>
            ${codes.map((c) => `<th class="num">W(${escapeHtml(c)})</th>`).join('')}
          </tr>
        </thead>
      `;

      const bodyHtml = rows.map((r) => `
        <tr>
          <td class="center">${r.no}</td>
          <td><strong>${escapeHtml(r.term)}</strong></td>
          <td class="num">${r.tf.Q ?? 0}</td>
          ${codes.map((c) => `<td class="num">${r.tf[c] ?? 0}</td>`).join('')}
          <td class="num">${r.df}</td>
          <td class="num">${fmt6(r.idf)}</td>
          <td class="num">${fmt6(r.wdt.Q ?? 0)}</td>
          ${codes.map((c) => `<td class="num">${fmt6(r.wdt[c] ?? 0)}</td>`).join('')}
        </tr>
      `).join('');

      const footHtml = `
        <tfoot>
          <tr style="background:var(--surface-subtle); font-weight:700;">
            <td colspan="2">Jumlah Bobot (&Sigma; Wdt)</td>
            <td class="num">-</td>
            ${codes.map(() => '<td class="num">-</td>').join('')}
            <td class="num">-</td>
            <td class="num">-</td>
            <td class="num">${fmt6(data.sum_wdt.Q ?? 0)}</td>
            ${codes.map((c) => `<td class="num">${fmt6(data.sum_wdt[c] ?? 0)}</td>`).join('')}
          </tr>
        </tfoot>
      `;

      container.innerHTML = `<table>${headerHtml}<tbody>${bodyHtml}</tbody>${footHtml}</table>`;
    }

    function renderCorpus(data) {
      const container = document.getElementById('corpusListContainer');
      const docs = data.documents || [];
      container.innerHTML = docs.map((d, idx) => {
        const hasDiffOrig = (d.original_text || '').trim() !== '' && (d.original_text || '').trim() !== (d.adjusted_text || '').trim();
        return `
          <div class="doc-card">
            <div class="doc-card-top">
              <span class="doc-code">${escapeHtml(d.doc_code)} (Urutan #${d.doc_order})</span>
              <div style="display:flex; gap:6px;">
                <button type="button" class="btn btn-sm" onclick="toggleOrigDoc(${idx})" id="btnOrig-${idx}">Teks Asli</button>
                <button type="button" class="btn btn-sm" onclick="editDoc('${escapeHtml(d.doc_code)}')">Edit</button>
                <button type="button" class="btn btn-sm btn-danger" onclick="deleteDoc('${escapeHtml(d.doc_code)}')">Hapus</button>
              </div>
            </div>
            <div>${escapeHtml(d.adjusted_text)}</div>
            <div class="doc-orig-box" id="origBox-${idx}" style="display:none;">
              <strong>Teks Asli${hasDiffOrig ? ' (sebelum penyesuaian)' : ''}:</strong><br>
              ${escapeHtml(d.original_text || d.adjusted_text)}
            </div>
            <div class="doc-tokens">Token: ${escapeHtml(d.preprocessed_tokens)}</div>
          </div>
        `;
      }).join('');
    }

    window.toggleOrigDoc = function (idx) {
      const box = document.getElementById('origBox-' + idx);
      const btn = document.getElementById('btnOrig-' + idx);
      if (!box || !btn) return;
      const hidden = box.style.display === 'none';
      box.style.display = hidden ? 'block' : 'none';
      btn.textContent = hidden ? 'Tutup Teks Asli' : 'Teks Asli';
    };

    window.editDoc = function (docCode) {
      const doc = (currentData?.documents || []).find((item) => item.doc_code === docCode);
      if (!doc) return;
      document.getElementById('docCodeInput').value = doc.doc_code;
      document.getElementById('docAdjustedInput').value = doc.adjusted_text;
      document.getElementById('docOriginalInput').value = doc.original_text;
      document.getElementById('docAdjustedInput').focus();
    };

    window.deleteDoc = async function (docCode) {
      if (!confirm(`Hapus dokumen ${docCode}?`)) return;
      try {
        const res = await postAction({
          action: 'delete_doc',
          doc_code: docCode,
          query: queryInput.value,
        });
        renderAll(res.data);
        showFeedback(res.message);
      } catch (err) {
        showFeedback(err.message, true);
      }
    };

    document.getElementById('queryForm').addEventListener('submit', async (e) => {
      e.preventDefault();
      try {
        await runSearchQuery(queryInput.value);
      } catch (err) {
        showFeedback(err.message, true);
      }
    });

    document.getElementById('btnResetQuery').addEventListener('click', async () => {
      queryInput.value = 'algoritma pencarian';
      try {
        await runSearchQuery('algoritma pencarian');
        showFeedback('Kueri dikembalikan ke "algoritma pencarian".');
      } catch (err) {
        showFeedback(err.message, true);
      }
    });

    document.getElementById('btnClearHistory').addEventListener('click', async () => {
      try {
        const res = await postAction({
          action: 'clear_history',
          query: queryInput.value,
        });
        renderAll(res.data);
        showFeedback(res.message);
      } catch (err) {
        showFeedback(err.message, true);
      }
    });

    document.getElementById('docForm').addEventListener('submit', async (e) => {
      e.preventDefault();
      const docCode = document.getElementById('docCodeInput').value.trim();
      const adjustedText = document.getElementById('docAdjustedInput').value.trim();
      const originalText = document.getElementById('docOriginalInput').value.trim();
      try {
        const res = await postAction({
          action: 'save_doc',
          doc_code: docCode,
          adjusted_text: adjustedText,
          original_text: originalText,
          query: queryInput.value,
        });
        renderAll(res.data);
        showFeedback(res.message);
      } catch (err) {
        showFeedback(err.message, true);
      }
    });

    document.getElementById('btnClearDocForm').addEventListener('click', () => {
      document.getElementById('docCodeInput').value = '';
      document.getElementById('docAdjustedInput').value = '';
      document.getElementById('docOriginalInput').value = '';
    });

    termFilterInput.addEventListener('input', () => {
      if (currentData) {
        renderTfidfMatrix(currentData, termFilterInput.value.trim().toLowerCase());
      }
    });

    renderAll(INITIAL_DATA);
    if (INITIAL_ERROR) {
      showFeedback('Gagal memuat data awal dari database: ' + INITIAL_ERROR, true);
    }
  </script>
</body>
</html>