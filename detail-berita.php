<?php
$GOOGLE_SCRIPT_URL = "https://script.google.com/macros/s/AKfycbz15CZCYcYufWvIJIQf-lqAe0Ub66TkZEWodrqJGKe_1Nl5Uo9T3gKRZG4xF8QAuPDv/exec";

function buatSlug($judul) {
    $slug = strtolower(trim((string)$judul));
    $slug = preg_replace('/[^a-z0-9\s-]/', '', $slug);
    $slug = preg_replace('/\s+/', '-', $slug);
    $slug = preg_replace('/-+/', '-', $slug);
    return trim($slug, '-');
}

function normalisasiUrlGambar($url) {
    $url = trim((string)$url);
    if ($url === '') {
        return '';
    }
    if (preg_match('/drive\.google\.com\/file\/d\/([a-zA-Z0-9_-]+)/', $url, $m)) {
        return "https://drive.google.com/uc?export=view&id=" . $m[1];
    }
    if (preg_match('/drive\.google\.com\/open\?id=([a-zA-Z0-9_-]+)/', $url, $m)) {
        return "https://drive.google.com/uc?export=view&id=" . $m[1];
    }
    return $url;
}

function ambilDataBerita($url) {
    $cacheFile = rtrim(sys_get_temp_dir(), '/\\') . '/kua_pbg_berita_cache.json';
    $cacheTtl = 120;

    if (file_exists($cacheFile) && (time() - filemtime($cacheFile)) < $cacheTtl) {
        $cached = @file_get_contents($cacheFile);
        $decodedCache = json_decode($cached, true);
        if (is_array($decodedCache) && !empty($decodedCache)) {
            return $decodedCache;
        }
    }

    $raw = false;

    if (function_exists('curl_init')) {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_MAXREDIRS => 5,
            CURLOPT_TIMEOUT => 12,
            CURLOPT_CONNECTTIMEOUT => 8,
            CURLOPT_USERAGENT => 'Mozilla/5.0 (compatible; KUAPurbalinggaBot/1.0)',
            CURLOPT_SSL_VERIFYPEER => false,
            CURLOPT_SSL_VERIFYHOST => false,
        ]);
        $curlRes = curl_exec($ch);
        if ($curlRes !== false && $curlRes !== '') {
            $raw = $curlRes;
        }
        curl_close($ch);
    }

    if ($raw === false || $raw === '') {
        $context = stream_context_create([
            'http' => [
                'method' => 'GET',
                'timeout' => 12,
                'follow_location' => 1,
                'header' => "User-Agent: Mozilla/5.0\r\n"
            ],
            'ssl' => [
                'verify_peer' => false,
                'verify_peer_name' => false,
            ]
        ]);
        $raw = @file_get_contents($url, false, $context);
    }

    if (!is_string($raw) || trim($raw) === '') {
        return [];
    }

    $decoded = json_decode($raw, true);
    if (!is_array($decoded)) {
        return [];
    }

    $rows = [];
    if (array_is_list($decoded)) {
        $rows = $decoded;
    } elseif (isset($decoded['data']) && is_array($decoded['data'])) {
        $rows = $decoded['data'];
    } elseif (isset($decoded['items']) && is_array($decoded['items'])) {
        $rows = $decoded['items'];
    } elseif (isset($decoded['records']) && is_array($decoded['records'])) {
        $rows = $decoded['records'];
    }

    if (!empty($rows)) {
        @file_put_contents($cacheFile, json_encode($rows));
    }

    return $rows;
}

function cariBeritaBySlug($dataList, $targetSlug) {
    if (!is_array($dataList) || $targetSlug === '') {
        return null;
    }
    foreach ($dataList as $row) {
        if (!is_array($row)) {
            continue;
        }
        $judul = $row['judul'] ?? ($row['title'] ?? '');
        $slugRow = !empty($row['slug']) ? buatSlug($row['slug']) : buatSlug($judul);
        if ($slugRow === $targetSlug || buatSlug($judul) === $targetSlug) {
            return [
                'judul' => (string)$judul,
                'slug' => $slugRow !== '' ? $slugRow : buatSlug($judul),
                'kategori' => (string)($row['kategori'] ?? ($row['category'] ?? 'Berita')),
                'tanggal' => (string)($row['tanggal'] ?? ($row['date'] ?? '')),
                'deskripsi' => (string)($row['deskripsi'] ?? ($row['isi'] ?? ($row['konten'] ?? ''))),
                'gambar' => (string)($row['gambar'] ?? ($row['image'] ?? ($row['foto'] ?? ''))),
                'gambar2' => (string)($row['gambar2'] ?? ($row['gambar_tengah_1'] ?? '')),
                'caption2' => (string)($row['caption2'] ?? ($row['caption_tengah_1'] ?? '')),
                'gambar3' => (string)($row['gambar3'] ?? ($row['gambar_tengah_2'] ?? '')),
                'caption3' => (string)($row['caption3'] ?? ($row['caption_tengah_2'] ?? '')),
            ];
        }
    }
    return null;
}

function renderBlokGambarTengahPhp($srcRaw, $captionRaw, $fallbackAlt) {
    $src = normalisasiUrlGambar($srcRaw);
    if ($src === '') {
        return '';
    }
    $alt = $captionRaw !== '' ? $captionRaw : $fallbackAlt;
    $html = '<figure class="article-mid-figure my-4">';
    $html .= '<img src="' . htmlspecialchars($src, ENT_QUOTES, 'UTF-8') . '" class="article-mid-img" alt="' . htmlspecialchars($alt, ENT_QUOTES, 'UTF-8') . '">';
    if ($captionRaw !== '') {
        $html .= '<figcaption class="article-mid-caption">' . htmlspecialchars($captionRaw, ENT_QUOTES, 'UTF-8') . '</figcaption>';
    }
    $html .= '</figure>';
    return $html;
}

function renderIsiBeritaDenganSisipanPhp($deskripsiRaw, $judul, $gambar2Raw, $caption2Raw, $gambar3Raw, $caption3Raw) {
    $teks = trim((string)$deskripsiRaw);
    if ($teks === '') {
        $teks = 'Tidak ada deskripsi tambahan.';
    }

    $paragrafList = preg_split('/\r?\n\s*\r?\n/', $teks);
    if (!is_array($paragrafList) || count($paragrafList) <= 1) {
        $paragrafList = preg_split('/\r?\n/', $teks);
    }
    $paragrafList = array_values(array_filter(array_map('trim', $paragrafList), fn($p) => $p !== ''));

    $fig2 = renderBlokGambarTengahPhp($gambar2Raw, $caption2Raw, $judul . ' - Gambar Tengah 1');
    $fig3 = renderBlokGambarTengahPhp($gambar3Raw, $caption3Raw, $judul . ' - Gambar Tengah 2');
    $sisipanList = array_values(array_filter([$fig2, $fig3], fn($f) => $f !== ''));

    if (empty($sisipanList)) {
        return '<div class="text-dark lh-lg mb-4" style="text-align: justify; font-size: 16px;">' . nl2br(htmlspecialchars($teks, ENT_QUOTES, 'UTF-8')) . '</div>';
    }

    $totalP = count($paragrafList);
    $totalS = count($sisipanList);
    $html = '<div class="text-dark lh-lg mb-4" style="text-align: justify; font-size: 16px;">';

    if ($totalP === 0) {
        $html .= implode('', $sisipanList);
    } elseif ($totalP === 1) {
        $html .= '<p class="mb-3">' . nl2br(htmlspecialchars($paragrafList[0], ENT_QUOTES, 'UTF-8')) . '</p>';
        $html .= implode('', $sisipanList);
    } else {
        $sisipIdx = 0;
        foreach ($paragrafList as $idx => $p) {
            $html .= '<p class="mb-3">' . nl2br(htmlspecialchars($p, ENT_QUOTES, 'UTF-8')) . '</p>';
            $posisiTarget = (int)floor((($sisipIdx + 1) * $totalP) / ($totalS + 1)) - 1;
            $posisiTarget = max(0, min($totalP - 2, $posisiTarget));
            if ($sisipIdx < $totalS && $idx === $posisiTarget) {
                $html .= $sisipanList[$sisipIdx];
                $sisipIdx++;
            }
        }
        while ($sisipIdx < $totalS) {
            $html .= $sisipanList[$sisipIdx];
            $sisipIdx++;
        }
    }

    $html .= '</div>';
    return $html;
}

if (isset($_GET['img']) && $_GET['img'] !== '') {
    $imgSlug = buatSlug($_GET['img']);
    $slot = isset($_GET['slot']) ? (string)$_GET['slot'] : '1';
    $dataList = ambilDataBerita($GOOGLE_SCRIPT_URL);
    $item = cariBeritaBySlug($dataList, $imgSlug);

    $field = 'gambar';
    if ($slot === '2') $field = 'gambar2';
    if ($slot === '3') $field = 'gambar3';

    if ($item && !empty($item[$field])) {
        $gambar = trim($item[$field]);
        if (preg_match('/^data:(image\/[a-zA-Z0-9.+-]+);base64,(.+)$/s', $gambar, $matches)) {
            $mime = $matches[1];
            $binary = base64_decode(preg_replace('/\s+/', '', $matches[2]), true);
            if ($binary !== false && strlen($binary) > 0) {
                header("Content-Type: " . $mime);
                header("Content-Length: " . strlen($binary));
                header("Cache-Control: public, max-age=86400");
                echo $binary;
                exit;
            }
        } else {
            $directUrl = normalisasiUrlGambar($gambar);
            if (preg_match('/^https?:\/\//i', $directUrl)) {
                header("Location: " . $directUrl, true, 302);
                exit;
            }
        }
    }
    http_response_code(404);
    exit;
}

$rawParamBerita = isset($_GET['berita']) ? trim((string)$_GET['berita']) : '';
$targetSlug = buatSlug($rawParamBerita);
$berita = null;

if ($targetSlug !== '') {
    $dataList = ambilDataBerita($GOOGLE_SCRIPT_URL);
    $berita = cariBeritaBySlug($dataList, $targetSlug);
}

$isHttps = (
    (!empty($_SERVER['HTTPS']) && strtolower((string)$_SERVER['HTTPS']) !== 'off') ||
    (!empty($_SERVER['HTTP_X_FORWARDED_PROTO']) && strtolower((string)$_SERVER['HTTP_X_FORWARDED_PROTO']) === 'https') ||
    (!empty($_SERVER['SERVER_PORT']) && (string)$_SERVER['SERVER_PORT'] === '443')
);
$scheme = $isHttps ? "https" : "http";
$host = $_SERVER['HTTP_HOST'] ?? 'localhost';
$dirUri = rtrim(dirname($_SERVER['SCRIPT_NAME'] ?? '/detail-berita.php'), '/\\');
$baseUrl = $scheme . "://" . $host . ($dirUri === '' || $dirUri === '.' ? '' : $dirUri);

$slugFinal = $berita['slug'] ?? ($targetSlug !== '' ? $targetSlug : '');
$currentUrl = $baseUrl . "/detail-berita.php" . ($slugFinal !== '' ? ("?berita=" . urlencode($slugFinal)) : '');

$pageTitle = $berita && $berita['judul'] !== ''
    ? ($berita['judul'] . " - KUA Purbalingga")
    : "Detail Berita - KUA Purbalingga";
$ogTitle = $berita && $berita['judul'] !== ''
    ? $berita['judul']
    : "Detail Berita - KUA Purbalingga";

$rawDesc = ($berita && $berita['deskripsi'] !== '')
    ? $berita['deskripsi']
    : "Berita dan informasi resmi KUA Purbalingga.";
$cleanDesc = trim(preg_replace('/\s+/', ' ', strip_tags($rawDesc)));
$ogDesc = function_exists('mb_substr')
    ? mb_substr($cleanDesc, 0, 160)
    : substr($cleanDesc, 0, 160);

$ogImage = $baseUrl . "/img/logo-kemenag.jpeg";
$tampilGambarSrc = "";

if ($berita && trim($berita['gambar']) !== '') {
    $gambarRaw = trim($berita['gambar']);
    if (preg_match('/^data:image\//i', $gambarRaw)) {
        $tampilGambarSrc = $gambarRaw;
        if ($slugFinal !== '') {
            $ogImage = $baseUrl . "/detail-berita.php?img=" . urlencode($slugFinal) . "&slot=1";
        }
    } else {
        $normalizedImg = normalisasiUrlGambar($gambarRaw);
        $tampilGambarSrc = $normalizedImg;
        if (preg_match('/^https?:\/\//i', $normalizedImg)) {
            $ogImage = $normalizedImg;
        } else {
            $ogImage = $baseUrl . "/" . ltrim($normalizedImg, '/');
        }
    }
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= htmlspecialchars($pageTitle, ENT_QUOTES, 'UTF-8') ?></title>
    <meta name="description" content="<?= htmlspecialchars($ogDesc, ENT_QUOTES, 'UTF-8') ?>">

    <meta property="og:site_name" content="KUA Purbalingga">
    <meta property="og:type" content="article">
    <meta property="og:title" content="<?= htmlspecialchars($ogTitle, ENT_QUOTES, 'UTF-8') ?>">
    <meta property="og:description" content="<?= htmlspecialchars($ogDesc, ENT_QUOTES, 'UTF-8') ?>">
    <meta property="og:image" content="<?= htmlspecialchars($ogImage, ENT_QUOTES, 'UTF-8') ?>">
    <meta property="og:image:secure_url" content="<?= htmlspecialchars($ogImage, ENT_QUOTES, 'UTF-8') ?>">
    <meta property="og:url" content="<?= htmlspecialchars($currentUrl, ENT_QUOTES, 'UTF-8') ?>">
    <meta name="twitter:card" content="summary_large_image">
    <meta name="twitter:title" content="<?= htmlspecialchars($ogTitle, ENT_QUOTES, 'UTF-8') ?>">
    <meta name="twitter:description" content="<?= htmlspecialchars($ogDesc, ENT_QUOTES, 'UTF-8') ?>">
    <meta name="twitter:image" content="<?= htmlspecialchars($ogImage, ENT_QUOTES, 'UTF-8') ?>">
    <link rel="canonical" href="<?= htmlspecialchars($currentUrl, ENT_QUOTES, 'UTF-8') ?>">

    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        .bg-kemenag { background-color: #006633; }
        .text-kemenag { color: #006633; }
        .navbar-white-clean {
            background-color: #ffffff;
            box-shadow: 0 2px 10px rgba(0,0,0,0.05);
            padding: 12px 0;
        }
        .brand-text-sm { font-size: 11px; letter-spacing: 0.5px; color: #666; text-transform: uppercase; }
        .brand-text-lg { font-size: 19px; font-weight: 800; line-height: 1.1; color: #006633; }
        .brand-text-sub { font-size: 12px; color: #555; }
        .btn-icon-square-light {
            height: 42px;
            background: #f1f3f5;
            border: 1px solid #dee2e6;
            border-radius: 10px;
            color: #333;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            transition: all 0.2s ease;
            text-decoration: none;
            padding: 0 14px;
            gap: 6px;
            font-weight: 600;
            font-size: 14px;
        }
        .btn-icon-square-light:hover {
            background: #006633;
            color: #ffffff;
            border-color: #006633;
        }
        .article-card {
            background: #ffffff;
            border-radius: 16px;
            overflow: hidden;
            box-shadow: 0 6px 20px rgba(0,0,0,0.05);
            border: 1px solid #eaeaea;
        }
        .article-hero-img {
            width: 100%;
            max-height: 420px;
            object-fit: cover;
        }
        .article-mid-figure {
            background: #f8faf9;
            border: 1px solid #e2ece6;
            border-radius: 12px;
            padding: 12px;
            text-align: center;
        }
        .article-mid-img {
            width: 100%;
            max-height: 380px;
            object-fit: cover;
            border-radius: 8px;
        }
        .article-mid-caption {
            margin-top: 8px;
            font-size: 13px;
            font-style: italic;
            color: #555555;
            text-align: center;
        }
        .gallery-badge {
            display: inline-block;
            background: rgba(0, 102, 51, 0.1);
            color: #006633;
            font-size: 11px;
            font-weight: 700;
            padding: 4px 10px;
            border-radius: 20px;
            margin-bottom: 8px;
        }
        .floating-wa-btn {
            position: fixed;
            bottom: 25px;
            left: 25px;
            background-color: #25d366;
            color: white;
            border-radius: 50px;
            padding: 12px 22px;
            font-weight: 700;
            font-size: 15px;
            box-shadow: 0 4px 20px rgba(37, 211, 102, 0.4);
            z-index: 1050;
            display: flex;
            align-items: center;
            gap: 10px;
            text-decoration: none;
            transition: all 0.3s ease;
        }
        .floating-wa-btn:hover {
            background-color: #20ba5a;
            color: white;
            transform: scale(1.05);
        }
    </style>
</head>
<body style="background-color: #f8f9fa;">

    <nav class="navbar-white-clean sticky-top">
        <div class="container d-flex justify-content-between align-items-center">
            <a href="index.html" class="d-flex align-items-center text-decoration-none">
                <img src="img/logo-kemenag.jpeg" alt="Logo Kemenag" width="42" height="42" class="me-3">
                <div>
                    <div class="brand-text-sm">KEMENTERIAN AGAMA RI</div>
                    <div class="brand-text-lg">KUA Purbalingga</div>
                    <div class="brand-text-sub">Kabupaten Purbalingga</div>
                </div>
            </a>

            <div class="d-flex align-items-center gap-2">
                <a href="dokumentasi.html" class="btn-icon-square-light">
                    <i class="fa-solid fa-images"></i> <span class="d-none d-sm-inline">Semua Berita</span>
                </a>
                <a href="index.html" class="btn-icon-square-light" title="Kembali ke Beranda">
                    <i class="fa-solid fa-house"></i>
                </a>
            </div>
        </div>
    </nav>

    <div class="container py-5">
        <div class="row justify-content-center">
            <div class="col-lg-9" id="detail-berita-container">
                <?php if (!$berita): ?>
                    <div class="article-card p-5 text-center">
                        <i class="fa-regular fa-newspaper fa-3x text-muted mb-3"></i>
                        <h5 class="fw-bold">Berita tidak ditemukan</h5>
                        <p class="text-muted small mb-4">Link berita tidak lengkap atau berita sudah dihapus.</p>
                        <a href="dokumentasi.html" class="btn btn-success btn-sm fw-bold px-4">Lihat Semua Berita</a>
                    </div>
                <?php else: ?>
                    <div class="article-card">
                        <?php if ($tampilGambarSrc !== ''): ?>
                            <img src="<?= htmlspecialchars($tampilGambarSrc, ENT_QUOTES, 'UTF-8') ?>" class="article-hero-img" alt="<?= htmlspecialchars($berita['judul'], ENT_QUOTES, 'UTF-8') ?>">
                        <?php endif; ?>
                        <div class="p-4 p-md-5">
                            <span class="gallery-badge"><?= htmlspecialchars($berita['kategori'] !== '' ? $berita['kategori'] : 'Berita', ENT_QUOTES, 'UTF-8') ?></span>
                            <?php if ($berita['tanggal'] !== ''): ?>
                                <div class="small text-muted mb-2"><i class="fa-regular fa-calendar-days me-1"></i> <?= htmlspecialchars($berita['tanggal'], ENT_QUOTES, 'UTF-8') ?></div>
                            <?php endif; ?>
                            <h2 class="fw-bold text-kemenag mb-4"><?= htmlspecialchars($berita['judul'], ENT_QUOTES, 'UTF-8') ?></h2>

                            <?= renderIsiBeritaDenganSisipanPhp(
                                $berita['deskripsi'],
                                $berita['judul'],
                                $berita['gambar2'],
                                $berita['caption2'],
                                $berita['gambar3'],
                                $berita['caption3']
                            ) ?>

                            <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 pt-4 border-top">
                                <a href="dokumentasi.html" class="btn btn-outline-secondary btn-sm fw-bold">
                                    <i class="fa-solid fa-arrow-left me-1"></i> Kembali ke Dokumentasi
                                </a>
                                <div class="d-flex flex-wrap gap-2">
                                    <a id="btn-share-wa" href="https://wa.me/?text=<?= urlencode($berita['judul'] . ' - ' . $currentUrl) ?>" target="_blank" rel="noopener" class="btn btn-outline-success btn-sm fw-bold">
                                        <i class="fa-brands fa-whatsapp me-1"></i> Share WA
                                    </a>
                                    <button type="button" class="btn btn-success btn-sm fw-bold" onclick="salinLinkHalaman()">
                                        <i class="fa-solid fa-share-nodes me-1"></i> Salin Link Berita
                                    </button>
                                </div>
                            </div>
                        </div>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <a href="https://wa.me/6285136666916?text=Halo%20Admin%20KUA%20Purbalingga,%20saya%20ingin%20konsultasi..." target="_blank" class="floating-wa-btn">
        <i class="fa-brands fa-whatsapp fs-4"></i> Konsultasi Cepat
    </a>

    <footer class="bg-kemenag text-white py-4 mt-5">
        <div class="container text-center">
            <p class="small text-white-50 mb-0">&copy; 2026 KUA Purbalingga. All Rights Reserved.</p>
        </div>
    </footer>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        const GOOGLE_SCRIPT_URL_CLIENT = <?= json_encode($GOOGLE_SCRIPT_URL) ?>;
        const TARGET_SLUG_CLIENT = <?= json_encode($targetSlug) ?>;
        const SERVER_FOUND_CLIENT = <?= $berita ? 'true' : 'false' ?>;

        function buatSlugJs(judul) {
            return String(judul || '')
                .toLowerCase()
                .trim()
                .replace(/[^a-z0-9\s-]/g, '')
                .replace(/\s+/g, '-')
                .replace(/-+/g, '-')
                .replace(/^-+|-+$/g, '');
        }

        function escapeHtmlJs(str) {
            return String(str || '')
                .replace(/&/g, '&amp;')
                .replace(/</g, '&lt;')
                .replace(/>/g, '&gt;')
                .replace(/"/g, '&quot;')
                .replace(/'/g, '&#039;');
        }

        function renderBlokGambarTengahJs(src, caption, fallbackAlt) {
            if (!src) return '';
            const alt = caption || fallbackAlt;
            const capHtml = caption
                ? `<figcaption class="article-mid-caption">${escapeHtmlJs(caption)}</figcaption>`
                : '';
            return `
                <figure class="article-mid-figure my-4">
                    <img src="${escapeHtmlJs(src)}" class="article-mid-img" alt="${escapeHtmlJs(alt)}">
                    ${capHtml}
                </figure>
            `;
        }

        function renderIsiBeritaDenganSisipanJs(deskripsi, judul, gambar2, caption2, gambar3, caption3) {
            const teks = String(deskripsi || '').trim() || 'Tidak ada deskripsi tambahan.';
            let paragrafList = teks.split(/\r?\n\s*\r?\n/);
            if (paragrafList.length <= 1) {
                paragrafList = teks.split(/\r?\n/);
            }
            paragrafList = paragrafList.map(p => p.trim()).filter(Boolean);

            const sisipanList = [
                renderBlokGambarTengahJs(gambar2, caption2, judul + ' - Gambar Tengah 1'),
                renderBlokGambarTengahJs(gambar3, caption3, judul + ' - Gambar Tengah 2')
            ].filter(Boolean);

            if (sisipanList.length === 0) {
                return `<div class="text-dark lh-lg mb-4" style="text-align: justify; font-size: 16px;">${escapeHtmlJs(teks).replace(/\r?\n/g, '<br>')}</div>`;
            }

            const totalP = paragrafList.length;
            const totalS = sisipanList.length;
            let html = `<div class="text-dark lh-lg mb-4" style="text-align: justify; font-size: 16px;">`;

            if (totalP === 0) {
                html += sisipanList.join('');
            } else if (totalP === 1) {
                html += `<p class="mb-3">${escapeHtmlJs(paragrafList[0]).replace(/\r?\n/g, '<br>')}</p>`;
                html += sisipanList.join('');
            } else {
                let sisipIdx = 0;
                paragrafList.forEach((p, idx) => {
                    html += `<p class="mb-3">${escapeHtmlJs(p).replace(/\r?\n/g, '<br>')}</p>`;
                    let posisiTarget = Math.floor(((sisipIdx + 1) * totalP) / (totalS + 1)) - 1;
                    posisiTarget = Math.max(0, Math.min(totalP - 2, posisiTarget));
                    if (sisipIdx < totalS && idx === posisiTarget) {
                        html += sisipanList[sisipIdx];
                        sisipIdx++;
                    }
                });
                while (sisipIdx < totalS) {
                    html += sisipanList[sisipIdx];
                    sisipIdx++;
                }
            }

            html += `</div>`;
            return html;
        }

        function salinLinkHalaman() {
            const url = window.location.href;
            if (navigator.clipboard && navigator.clipboard.writeText) {
                navigator.clipboard.writeText(url).then(() => {
                    alert("Link berita berhasil disalin:\n" + url);
                }).catch(() => {
                    prompt("Salin link berita ini:", url);
                });
            } else {
                prompt("Salin link berita ini:", url);
            }
        }

        if (!SERVER_FOUND_CLIENT && TARGET_SLUG_CLIENT) {
            fetch(GOOGLE_SCRIPT_URL_CLIENT)
                .then(res => res.json())
                .then(raw => {
                    const list = Array.isArray(raw)
                        ? raw
                        : (raw && Array.isArray(raw.data) ? raw.data : []);
                    const found = list.find(item => buatSlugJs(item.judul || '') === TARGET_SLUG_CLIENT);
                    if (!found) return;

                    const judul = found.judul || 'Berita KUA Purbalingga';
                    const kategori = found.kategori || 'Berita';
                    const tanggal = found.tanggal || '';
                    const gambar = found.gambar || '';
                    const deskripsi = found.deskripsi || 'Tidak ada deskripsi tambahan.';
                    const gambar2 = found.gambar2 || found.gambar_tengah_1 || '';
                    const caption2 = found.caption2 || found.caption_tengah_1 || '';
                    const gambar3 = found.gambar3 || found.gambar_tengah_2 || '';
                    const caption3 = found.caption3 || found.caption_tengah_2 || '';

                    document.title = judul + " - KUA Purbalingga";
                    const container = document.getElementById('detail-berita-container');
                    if (container) {
                        const imgHtml = gambar
                            ? `<img src="${escapeHtmlJs(gambar)}" class="article-hero-img" alt="${escapeHtmlJs(judul)}">`
                            : '';
                        const tglHtml = tanggal
                            ? `<div class="small text-muted mb-2"><i class="fa-regular fa-calendar-days me-1"></i> ${escapeHtmlJs(tanggal)}</div>`
                            : '';
                        const waLink = `https://wa.me/?text=${encodeURIComponent(judul + ' - ' + window.location.href)}`;

                        container.innerHTML = `
                            <div class="article-card">
                                ${imgHtml}
                                <div class="p-4 p-md-5">
                                    <span class="gallery-badge">${escapeHtmlJs(kategori)}</span>
                                    ${tglHtml}
                                    <h2 class="fw-bold text-kemenag mb-4">${escapeHtmlJs(judul)}</h2>
                                    ${renderIsiBeritaDenganSisipanJs(deskripsi, judul, gambar2, caption2, gambar3, caption3)}
                                    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 pt-4 border-top">
                                        <a href="dokumentasi.html" class="btn btn-outline-secondary btn-sm fw-bold">
                                            <i class="fa-solid fa-arrow-left me-1"></i> Kembali ke Dokumentasi
                                        </a>
                                        <div class="d-flex flex-wrap gap-2">
                                            <a href="${waLink}" target="_blank" rel="noopener" class="btn btn-outline-success btn-sm fw-bold">
                                                <i class="fa-brands fa-whatsapp me-1"></i> Share WA
                                            </a>
                                            <button type="button" class="btn btn-success btn-sm fw-bold" onclick="salinLinkHalaman()">
                                                <i class="fa-solid fa-share-nodes me-1"></i> Salin Link Berita
                                            </button>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        `;
                    }
                })
                .catch(() => {});
        }
    </script>
</body>
</html>
