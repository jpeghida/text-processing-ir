<?php
declare(strict_types=1);

require_once __DIR__ . '/config.php';

function getStopwords(): array
{
    static $stop = null;
    if ($stop !== null) {
        return $stop;
    }

    $words = [
        'yang', 'untuk', 'pada', 'ke', 'para', 'namun', 'menurut', 'antara', 'dia', 'dua',
        'ia', 'seperti', 'jika', 'sehingga', 'kembali', 'dan', 'tidak', 'ini', 'karena',
        'kepada', 'oleh', 'saat', 'harus', 'sementara', 'setelah', 'belum', 'kami', 'sekitar',
        'bagi', 'serta', 'di', 'dari', 'telah', 'sebagai', 'masih', 'hal', 'ketika', 'adalah',
        'itu', 'dalam', 'bisa', 'bahwa', 'atau', 'hanya', 'kita', 'dengan', 'akan', 'juga',
        'ada', 'mereka', 'sudah', 'saya', 'terhadap', 'secara', 'agar', 'lain', 'anda',
        'begitu', 'mengapa', 'kenapa', 'yaitu', 'yakni', 'daripada', 'itulah', 'lagi', 'maka',
        'tentang', 'demi', 'dimana', 'kemana', 'pula', 'sambil', 'sebelum', 'sesudah',
        'supaya', 'guna', 'kah', 'pun', 'sampai', 'sedangkan', 'selagi', 'tetapi',
        'apakah', 'kecuali', 'sebab', 'selain', 'seolah', 'seraya', 'seterusnya', 'tanpa',
        'agak', 'boleh', 'dapat', 'dapatkan', 'dsb', 'dst', 'dll', 'sangat', 'terlalu', 'lebih',
        'paling', 'cukup', 'hampir', 'sebuah', 'suatu', 'banyak', 'sedikit', 'semua', 'seluruh',
        'tiap', 'setiap', 'masing', 'melainkan', 'bukan', 'tak', 'sering', 'kali', 'mulai',
        'hingga', 'karya', 'nya', 'berupa', 'melalui', 'tersebut', 'lainnya', 'lama', 'and',
        'c', 'a', 'z'
    ];

    $stop = array_fill_keys($words, true);
    return $stop;
}

function getStemMap(): array
{
    static $map = null;
    if ($map !== null) {
        return $map;
    }

    $map = [
        'pencarian' => 'cari',
        'pencari' => 'cari',
        'mencari' => 'cari',
        'menelusuri' => 'telusur',
        'disebut' => 'sebut',
        'membahas' => 'bahas',
        'dijadikan' => 'jadi',
        'menjadi' => 'jadi',
        'memaksimalkan' => 'maksimal',
        'sekadar' => 'kadar',
        'dimengerti' => 'erti',
        'harian' => 'hari',
        'memecahkan' => 'pecah',
        'memecah' => 'pecah',
        'terbatas' => 'batas',
        'urutan' => 'urut',
        'mengurutkan' => 'urut',
        'pengurutan' => 'urut',
        'terurut' => 'urut',
        'pengambilan' => 'ambil',
        'keputusan' => 'putus',
        'pemrograman' => 'program',
        'mendefinisikannya' => 'definisi',
        'mendefinisikan' => 'definisi',
        'serangkaian' => 'rangkai',
        'menyelesaikan' => 'selesai',
        'permasalahan' => 'masalah',
        'tertentu' => 'tentu',
        'penerapannya' => 'terap',
        'diterapkan' => 'terap',
        'menerapkan' => 'terap',
        'memasak' => 'masak',
        'mengikuti' => 'ikut',
        'terdefinisi' => 'definisi',
        'pengubah' => 'ubah',
        'menjabarkan' => 'jabar',
        'menerima' => 'terima',
        'menjalankan' => 'jalan',
        'perhitungan' => 'hitung',
        'menghitung' => 'hitung',
        'perbandingan' => 'banding',
        'menghasilkan' => 'hasil',
        'diproses' => 'proses',
        'memproses' => 'proses',
        'pemrosesan' => 'proses',
        'mencuci' => 'cuci',
        'menambah' => 'tambah',
        'menyalakan' => 'nyala',
        'menunggu' => 'tunggu',
        'bekerja' => 'kerja',
        'serupa' => 'rupa',
        'kebutuhan' => 'butuh',
        'dibutuhkan' => 'butuh',
        'disajikan' => 'saji',
        'tujuan' => 'tuju',
        'bertujuan' => 'tuju',
        'mengutip' => 'kutip',
        'meliputi' => 'liput',
        'pengaman' => 'aman',
        'bagian' => 'bagi',
        'tercepat' => 'cepat',
        'menilai' => 'nilai',
        'bersifat' => 'sifat',
        'membesar' => 'besar',
        'dikembangkan' => 'kembang',
        'pengolahan' => 'olah',
        'kecerdasan' => 'cerdas',
        'buatan' => 'buat',
        'panduan' => 'pandu',
        'bermain' => 'main',
        'memilih' => 'pilih',
        'memahami' => 'paham',
        'membantu' => 'bantu',
        'pengguna' => 'guna',
        'bersikap' => 'sikap',
        'kemunculan' => 'muncul',
        'pengaruh' => 'pengaruh',
        'berpikir' => 'pikir',
        'berinteraksi' => 'interaksi',
        'taklukkan' => 'takluk',
        'algoritme' => 'algoritma'
    ];

    return $map;
}

function preprocessText(string $text): array
{
    $lower = mb_strtolower($text, 'UTF-8');
    $cleaned = preg_replace('/[^a-z\s]/', ' ', $lower) ?? '';
    $rawTokens = preg_split('/\s+/', trim($cleaned), -1, PREG_SPLIT_NO_EMPTY) ?: [];

    $stopwords = getStopwords();
    $stemMap = getStemMap();
    $result = [];

    foreach ($rawTokens as $token) {
        if (mb_strlen($token, 'UTF-8') <= 1 || isset($stopwords[$token])) {
            continue;
        }
        $stemmed = $stemMap[$token] ?? $token;
        if ($stemmed === '' || mb_strlen($stemmed, 'UTF-8') <= 1 || isset($stopwords[$stemmed])) {
            continue;
        }
        $result[] = $stemmed;
    }

    return $result;
}

function runIrEngine(string $queryText, bool $saveHistory = false): array
{
    $pdo = getDbConnection();
    $stmt = $pdo->query(
        'SELECT id, doc_code, doc_order, original_text, adjusted_text, preprocessed_tokens
         FROM documents
         ORDER BY doc_order ASC, id ASC'
    );
    $docs = $stmt->fetchAll();

    $qTokens = preprocessText($queryText);

    $docTokenMap = [];
    $termOrder = [];

    foreach ($qTokens as $tok) {
        if (!isset($termOrder[$tok])) {
            $termOrder[$tok] = true;
        }
    }

    foreach ($docs as $doc) {
        $code = (string)$doc['doc_code'];
        $toks = preg_split('/\s+/', trim((string)$doc['preprocessed_tokens']), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $docTokenMap[$code] = $toks;
        foreach ($toks as $tok) {
            if (!isset($termOrder[$tok])) {
                $termOrder[$tok] = true;
            }
        }
    }

    $terms = array_keys($termOrder);
    $docCodes = array_map(static fn(array $d): string => (string)$d['doc_code'], $docs);
    $allEntities = array_merge(['Q'], $docCodes);
    $totalN = count($allEntities); // Includes Q and all documents

    // Count TF per entity
    $tfCounts = ['Q' => array_count_values($qTokens)];
    foreach ($docCodes as $code) {
        $tfCounts[$code] = array_count_values($docTokenMap[$code]);
    }

    $tfidfRows = [];
    $sumWdt = array_fill_keys($allEntities, 0.0);
    $dotProduct = array_fill_keys($docCodes, 0.0);
    $sumSqW = array_fill_keys($allEntities, 0.0);

    foreach ($terms as $idx => $term) {
        $tfRow = [];
        $df = 0;
        foreach ($allEntities as $ent) {
            $tfVal = (int)($tfCounts[$ent][$term] ?? 0);
            $tfRow[$ent] = $tfVal;
            if ($tfVal > 0) {
                $df++;
            }
        }

        $idf = ($df > 0 && $totalN > 0) ? log10($totalN / $df) : 0.0;

        $wdtRow = [];
        $dotRow = [];
        $sqRow = [];

        $wQ = $tfRow['Q'] * $idf;
        $wdtRow['Q'] = $wQ;
        $sumWdt['Q'] += $wQ;
        $sqRow['Q'] = $wQ * $wQ;
        $sumSqW['Q'] += $sqRow['Q'];

        foreach ($docCodes as $code) {
            $wD = $tfRow[$code] * $idf;
            $wdtRow[$code] = $wD;
            $sumWdt[$code] += $wD;

            $dotVal = $wQ * $wD;
            $dotRow[$code] = $dotVal;
            $dotProduct[$code] += $dotVal;

            $sqVal = $wD * $wD;
            $sqRow[$code] = $sqVal;
            $sumSqW[$code] += $sqVal;
        }

        $tfidfRows[] = [
            'no'  => $idx + 1,
            'term' => $term,
            'tf'  => $tfRow,
            'df'  => $df,
            'idf' => $idf,
            'wdt' => $wdtRow,
            'dot' => $dotRow,
            'sq'  => $sqRow,
        ];
    }

    $vectorLength = [];
    foreach ($allEntities as $ent) {
        $vectorLength[$ent] = sqrt($sumSqW[$ent]);
    }

    $rankingQuery = [];
    $rankingResume = [];

    foreach ($docs as $doc) {
        $code = (string)$doc['doc_code'];
        $denom = $vectorLength['Q'] * $vectorLength[$code];
        $cosSim = ($denom > 0.0) ? ($dotProduct[$code] / $denom) : 0.0;
        $scoreSum = $sumWdt[$code];

        $item = [
            'doc_code'        => $code,
            'doc_order'       => (int)$doc['doc_order'],
            'adjusted_text'   => (string)$doc['adjusted_text'],
            'original_text'   => (string)$doc['original_text'],
            'tokens_preview'  => implode(' ', $docTokenMap[$code]),
            'tf_idf_score'    => $scoreSum,
            'dot_product'     => $dotProduct[$code],
            'vector_length'   => $vectorLength[$code],
            'cosine_sim'      => $cosSim,
        ];

        $rankingQuery[] = $item;
        $rankingResume[] = $item;
    }

    usort($rankingQuery, static function (array $a, array $b): int {
        if ($a['cosine_sim'] === $b['cosine_sim']) {
            return $a['doc_order'] <=> $b['doc_order'];
        }
        return $b['cosine_sim'] <=> $a['cosine_sim'];
    });

    usort($rankingResume, static function (array $a, array $b): int {
        if ($a['tf_idf_score'] === $b['tf_idf_score']) {
            return $a['doc_order'] <=> $b['doc_order'];
        }
        return $b['tf_idf_score'] <=> $a['tf_idf_score'];
    });

    $top40Count = max(1, (int)round(count($docs) * 0.4));
    $selectedCodes = [];
    foreach ($rankingResume as $rankIdx => &$resItem) {
        $resItem['rank_resume'] = $rankIdx + 1;
        $resItem['selected_resume'] = ($rankIdx < $top40Count);
        if ($resItem['selected_resume']) {
            $selectedCodes[] = $resItem['doc_code'];
        }
    }
    unset($resItem);

    foreach ($rankingQuery as $qRankIdx => &$qItem) {
        $qItem['rank_query'] = $qRankIdx + 1;
    }
    unset($qItem);

    // Build readable resume in original paragraph order
    $resumeParagraphs = [];
    foreach ($docs as $doc) {
        $code = (string)$doc['doc_code'];
        if (in_array($code, $selectedCodes, true)) {
            $resumeParagraphs[] = [
                'doc_code' => $code,
                'text'     => (string)$doc['adjusted_text'],
            ];
        }
    }

    $topQueryDoc = $rankingQuery[0] ?? null;

    if ($saveHistory && $queryText !== '') {
        $ins = $pdo->prepare(
            'INSERT INTO query_history (query_text, preprocessed_tokens, top_doc_code, top_similarity)
             VALUES (:q_text, :q_tok, :top_doc, :top_sim)'
        );
        $ins->execute([
            ':q_text'  => $queryText,
            ':q_tok'   => implode(' ', $qTokens),
            ':top_doc' => $topQueryDoc['doc_code'] ?? null,
            ':top_sim' => $topQueryDoc['cosine_sim'] ?? 0.0,
        ]);
    }

    $histStmt = $pdo->query(
        'SELECT id, query_text, preprocessed_tokens, top_doc_code, top_similarity, created_at
         FROM query_history
         ORDER BY id DESC
         LIMIT 8'
    );
    $history = $histStmt->fetchAll();

    return [
        'meta' => [
            'query_raw'        => $queryText,
            'query_tokens'     => $qTokens,
            'query_preproc'    => implode(' ', $qTokens),
            'doc_count'        => count($docs),
            'total_N'          => $totalN,
            'unique_term_count'=> count($terms),
            'top40_count'      => $top40Count,
            'query_vector_len' => $vectorLength['Q'],
        ],
        'documents'         => $docs,
        'terms'             => $terms,
        'doc_codes'         => $docCodes,
        'tfidf_rows'        => $tfidfRows,
        'sum_wdt'           => $sumWdt,
        'vector_length'     => $vectorLength,
        'ranking_query'     => $rankingQuery,
        'ranking_resume'    => $rankingResume,
        'resume_paragraphs' => $resumeParagraphs,
        'history'           => $history,
    ];
}