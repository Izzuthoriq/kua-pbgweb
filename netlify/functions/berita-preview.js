const fs = require("fs");
const path = require("path");

const GOOGLE_SCRIPT_URL =
  "https://script.google.com/macros/s/AKfycbxlCSHkk65KoOknLWxxkk2YC9RnuWiBX5vh5D3CMxrzgv1vM53UY1Y2yS8FCL2Myjwy/exec";
const FALLBACK_IMAGE = "https://kuakecpurbalingga.netlify.app/img/gedung-kua.jpeg";

function buatSlug(judul) {
  return String(judul || "")
    .toLowerCase()
    .trim()
    .replace(/[^a-z0-9\s-]/g, "")
    .replace(/\s+/g, "-")
    .replace(/-+/g, "-");
}

function escapeAttr(str) {
  return String(str || "")
    .replace(/&/g, "&amp;")
    .replace(/"/g, "&quot;")
    .replace(/</g, "&lt;")
    .replace(/>/g, "&gt;");
}

function resolveImageUrl(gambar) {
  const raw = String(gambar || "").trim();
  if (!raw) return FALLBACK_IMAGE;

  if (/^https?:\/\//i.test(raw)) {
    // Jika link Google Drive format /file/d/ID/view, ubah ke direct view
    const driveMatch = raw.match(/drive\.google\.com\/file\/d\/([a-zA-Z0-9_-]+)/);
    if (driveMatch && driveMatch[1]) {
      return `https://drive.google.com/uc?export=view&id=${driveMatch[1]}`;
    }
    return raw;
  }

  const cleanPath = raw.replace(/^\/+/, "");
  return `https://kuakecpurbalingga.netlify.app/${cleanPath}`;
}

exports.handler = async function (event) {
  const slugParam = String((event.queryStringParameters && event.queryStringParameters.berita) || "").toLowerCase();
  const pageUrl = `https://kuakecpurbalingga.netlify.app/detail-berita.html${
    slugParam ? `?berita=${encodeURIComponent(slugParam)}` : ""
  }`;

  let title = "Berita KUA Purbalingga - KUA Update";
  let description = "Baca berita dan informasi resmi dari KUA Purbalingga, Kabupaten Purbalingga.";
  let image = FALLBACK_IMAGE;

  if (slugParam) {
    try {
      const response = await fetch(GOOGLE_SCRIPT_URL);
      if (response.ok) {
        const semuaData = await response.json();
        const item = Array.isArray(semuaData)
          ? semuaData.find((d) => buatSlug(d.judul) === slugParam)
          : null;

        if (item) {
          if (item.judul) {
            title = `${String(item.judul).trim()} - KUA Purbalingga`;
          }
          if (item.deskripsi) {
            const cleanDesc = String(item.deskripsi).replace(/\s+/g, " ").trim();
            description = cleanDesc.length > 160 ? `${cleanDesc.slice(0, 157)}...` : cleanDesc;
          }
          image = resolveImageUrl(item.gambar);
        }
      }
    } catch (err) {
      console.error("Gagal mengambil data berita untuk OG:", err);
    }
  }

  let html = "";
  try {
    const htmlPath = path.join(__dirname, "..", "..", "detail-berita.html");
    html = fs.readFileSync(htmlPath, "utf8");
  } catch (err) {
    console.error("Gagal membaca detail-berita.html:", err);
    return {
      statusCode: 500,
      headers: { "Content-Type": "text/html; charset=utf-8" },
      body: "<h1>Gagal memuat halaman berita</h1>",
    };
  }

  // Hapus blok meta og:* lama jika ada, lalu suntikkan meta dinamis
  html = html.replace(/<meta\s+property=["']og:[^"']*["'][^>]*>\s*/gi, "");

  const ogTags = `
    <meta property="og:title" content="${escapeAttr(title)}">
    <meta property="og:description" content="${escapeAttr(description)}">
    <meta property="og:image" content="${escapeAttr(image)}">
    <meta property="og:image:secure_url" content="${escapeAttr(image)}">
    <meta property="og:url" content="${escapeAttr(pageUrl)}">
    <meta property="og:type" content="article">
    <meta property="og:site_name" content="KUA Purbalingga">
  `;

  html = html.replace(/<head[^>]*>/i, (match) => `${match}\n${ogTags}`);

  return {
    statusCode: 200,
    headers: {
      "Content-Type": "text/html; charset=utf-8",
      "Cache-Control": "public, max-age=300",
    },
    body: html,
  };
};