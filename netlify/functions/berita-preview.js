const fs = require("fs");
const path = require("path");

const GOOGLE_SCRIPT_URL =
  "https://script.google.com/macros/s/AKfycbz15CZCYcYufWvIJIQf-lqAe0Ub66TkZEWodrqJGKe_1Nl5Uo9T3gKRZG4xF8QAuPDv/exec";
const SITE_URL = "https://kuapurbalingga.netlify.app";
const FALLBACK_IMAGE = `${SITE_URL}/img/gedung-kua.jpeg`;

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

function bacaHtmlDetailBerita() {
  const kandidatPath = [
    path.join(__dirname, "..", "..", "detail-berita.html"),
    path.join(process.cwd(), "detail-berita.html"),
    path.join(process.cwd(), "public", "detail-berita.html"),
    path.join(process.cwd(), "dist", "detail-berita.html"),
  ];

  for (const p of kandidatPath) {
    if (fs.existsSync(p)) {
      return fs.readFileSync(p, "utf8");
    }
  }
  return null;
}

async function cariBeritaBySlug(slugParam) {
  if (!slugParam) return null;
  const separator = GOOGLE_SCRIPT_URL.includes("?") ? "&" : "?";
  const response = await fetch(`${GOOGLE_SCRIPT_URL}${separator}_t=${Date.now()}`, {
    cache: "no-store",
  });
  if (!response.ok) return null;

  const rawJson = await response.json();
  const semuaData = Array.isArray(rawJson)
    ? rawJson
    : Array.isArray(rawJson.data)
    ? rawJson.data
    : [];

  return (
    semuaData.find((d) => {
      const judulVal = d.judul || d.Judul || d.title || "";
      return buatSlug(judulVal) === slugParam;
    }) || null
  );
}

exports.handler = async function (event) {
  const params = event.queryStringParameters || {};
  const slugParam = String(params.berita || "").toLowerCase();
  const isImageRequest = params.img === "1";

  let item = null;
  if (slugParam) {
    try {
      item = await cariBeritaBySlug(slugParam);
    } catch (err) {
      console.error("Gagal mengambil data berita:", err);
    }
  }

  if (isImageRequest) {
    const gambarAsli = item
      ? String(item.gambar || item.Gambar || item.foto || item.image || "").trim()
      : "";

    const base64Match = gambarAsli.match(/^data:(image\/[a-zA-Z0-9.+-]+);base64,(.+)$/i);
    if (base64Match) {
      return {
        statusCode: 200,
        headers: {
          "Content-Type": base64Match[1],
          "Cache-Control": "public, max-age=300",
        },
        body: base64Match[2],
        isBase64Encoded: true,
      };
    }

    if (/^https?:\/\//i.test(gambarAsli)) {
      const driveMatch = gambarAsli.match(/drive\.google\.com\/file\/d\/([a-zA-Z0-9_-]+)/);
      const targetUrl =
        driveMatch && driveMatch[1]
          ? `https://lh3.googleusercontent.com/d/${driveMatch[1]}`
          : gambarAsli;
      return {
        statusCode: 302,
        headers: { Location: targetUrl },
        body: "",
      };
    }

    return {
      statusCode: 302,
      headers: { Location: FALLBACK_IMAGE },
      body: "",
    };
  }

  const pageUrl = `${SITE_URL}/detail-berita.html${
    slugParam ? `?berita=${encodeURIComponent(slugParam)}` : ""
  }`;

  let title = "Berita KUA Purbalingga - KUA Update";
  let description = "Baca berita dan informasi resmi dari KUA Purbalingga, Kabupaten Purbalingga.";
  let image = FALLBACK_IMAGE;

  if (item) {
    const judulAsli = item.judul || item.Judul || item.title || "";
    const descAsli = item.deskripsi || item.Deskripsi || item.isi || item.konten || "";
    const gambarAsli = String(item.gambar || item.Gambar || item.foto || item.image || "").trim();

    if (judulAsli) {
      title = `${String(judulAsli).trim()} - KUA Purbalingga`;
    }
    if (descAsli) {
      const cleanDesc = String(descAsli).replace(/\s+/g, " ").trim();
      description = cleanDesc.length > 160 ? `${cleanDesc.slice(0, 157)}...` : cleanDesc;
    }

    if (gambarAsli.startsWith("data:image/")) {
      image = `${SITE_URL}/.netlify/functions/berita-preview?berita=${encodeURIComponent(
        slugParam
      )}&img=1`;
    } else if (/^https?:\/\//i.test(gambarAsli)) {
      const driveMatch = gambarAsli.match(/drive\.google\.com\/file\/d\/([a-zA-Z0-9_-]+)/);
      image =
        driveMatch && driveMatch[1]
          ? `https://lh3.googleusercontent.com/d/${driveMatch[1]}`
          : gambarAsli;
    } else if (gambarAsli) {
      image = `${SITE_URL}/${gambarAsli.replace(/^\/+/, "")}`;
    }
  }

  const htmlAsli = bacaHtmlDetailBerita();
  if (!htmlAsli) {
    return {
      statusCode: 500,
      headers: { "Content-Type": "text/html; charset=utf-8" },
      body: "<h1>Gagal memuat detail-berita.html</h1>",
    };
  }

  let html = htmlAsli.replace(/<meta\s+property=["']og:[^"']*["'][^>]*>\s*/gi, "");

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
      "Cache-Control": "public, max-age=60",
    },
    body: html,
  };
};
