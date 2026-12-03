<?php
// public/reader/pdf.php - PDF.js viewer proxy
// Receives ?book= (book id). Looks up the file path from the database.
// The PDF bytes are fetched via /download.php?id=... (same origin, inline).

require __DIR__ . '/../bootstrap.php';

$bookId = filter_input(INPUT_GET, 'book', FILTER_VALIDATE_INT);
if (!$bookId) {
    http_response_code(400);
    echo 'Missing book id.';
    return;
}

// Look up the file path from the database (secure — no raw path from URL).
$book = db()->fetch('SELECT file_path, is_public, uploader_id FROM books WHERE id = ?', [$bookId]);
if (!$book) {
    http_response_code(404);
    echo 'Book not found.';
    return;
}

// Authorization: public books are open; others require ownership or admin.
$isPublic = (int) $book['is_public'] === 1;
$isOwner = auth()->isLoggedIn() && (int) $book['uploader_id'] === auth()->userId();
$isAdmin = auth()->isLoggedIn() && auth()->isAdmin();
if (!$isPublic && !$isOwner && !$isAdmin) {
    http_response_code(403);
    echo 'Access denied.';
    return;
}

$file = $book['file_path'];

// Security: only allow files under public/books/uploads
// realpath() can fail on Windows; fall back to direct path resolution.
$real = realpath($file) ?: $file;
$allowed = realpath(__DIR__ . '/../books/uploads') ?: __DIR__ . '/../books/uploads';

// Normalize directory separators for comparison
$realNorm = str_replace('\\', '/', $real);
$allowedNorm = rtrim(str_replace('\\', '/', $allowed), '/');

if (!str_starts_with($realNorm, $allowedNorm . '/') && $realNorm !== $allowedNorm) {
    http_response_code(403);
    echo 'Forbidden file.';
    return;
}
if (!file_exists($real)) {
    http_response_code(404);
    echo 'File not found.';
    return;
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>PDF Reader · Nook</title>
<style>
  *{box-sizing:border-box;margin:0;padding:0}
  html,body{height:100%;background:#111;color:#eee;font-family:-apple-system,BlinkMacSystemFont,"Segoe UI",Roboto,sans-serif;overflow:hidden}
  #toolbar{height:44px;background:#1a1a1a;border-bottom:1px solid #333;display:flex;align-items:center;justify-content:space-between;padding:0 16px;position:sticky;top:0;z-index:10;font-size:13px}
  #toolbar .title{font-weight:700;color:#fff}
  #toolbar .gap{color:#999}
  #viewer{height:calc(100vh - 44px);width:100%;background:#111;display:flex;align-items:center;justify-content:center;overflow:auto}
  canvas{background:#111;max-width:100%;max-height:100%;display:block;margin:auto}
  .page{background:#111;margin:24px auto;border:1px solid #222;max-width:900px;display:none}
  .page.rendered{display:block}
  #progress{font-size:12px;color:#999;padding:2px 16px}
  button{background:#c2410c;border:none;color:#fff;padding:6px 12px;border-radius:6px;font-size:13px;cursor:pointer}
  button:hover{background:#9a3412}
  button.secondary{background:#333;color:#eee}
  button.secondary:hover{background:#444}
  .controls{display:flex;gap:8px;align-items:center}
</style>
</head>
<body>
<div id="toolbar">
  <div class="title">Nook Reader</div>
  <div class="controls">
    <button class="secondary" onclick="window.location.href='<?= BASE_URL ?>/book.php?id=<?= (int) $bookId ?>'">Back</button>
    <a href="<?= BASE_URL ?>/download.php?id=<?= (int) $bookId ?>" class="btn" style="text-decoration:none;color:#fff;padding:6px 12px;border-radius:6px;background:#c2410c;">Download</a>
  </div>
</div>
<div id="viewer"><canvas id="pdf-canvas"></canvas></div>
<div id="progress">Page <span id="cur">1</span> of <span id="tot">1</span> &middot; <span id="pct">0</span>%</div>

<script src="https://cdnjs.cloudflare.com/ajax/libs/pdf.js/2.16.105/pdf.min.js"></script>
<script>
pdfjsLib.GlobalWorkerOptions.workerSrc = 'https://cdnjs.cloudflare.com/ajax/libs/pdf.js/2.16.105/pdf.worker.min.js';

const bookId = <?= (int) $bookId ?>;
const canvas = document.getElementById('pdf-canvas');
const curEl = document.getElementById('cur');
const totEl = document.getElementById('tot');
const pctEl = document.getElementById('pct');

let pdfDoc = null;
let pageNum = 1;
let pageRendering = false;
let pageNumPending = null;

function fetchFile() {
  return fetch('<?= BASE_URL ?>/download.php?id=' + bookId, {credentials: 'same-origin'});
}

function renderPage(num) {
  pageRendering = true;
  pdfDoc.getPage(num).then(function(page) {
    const viewport = page.getViewport({scale: 1.2});
    const container = document.getElementById('viewer');
    const dpr = window.devicePixelRatio || 1;
    const displayScale = Math.min(1, container.clientWidth / viewport.width);
    const scale = 1.2 * displayScale;
    const vp = page.getViewport({scale});
    canvas.height = vp.height * dpr;
    canvas.width = vp.width * dpr;
    canvas.style.height = vp.height + 'px';
    canvas.style.width = vp.width + 'px';
    const ctx = canvas.getContext('2d');
    ctx.scale(dpr, dpr);
    page.render({canvasContext: ctx, viewport: vp}).promise.then(function() {
      pageRendering = false;
      if (pageNumPending !== null) {
        renderPage(pageNumPending);
        pageNumPending = null;
      }
      updateUI(num);
      reportProgress(num);
    });
  });
}

function updateUI(num) {
  pageNum = num;
  curEl.textContent = num;
  totEl.textContent = pdfDoc.numPages;
}

function reportProgress(num) {
  if (!pdfDoc) return;
  const pct = Math.round((num / pdfDoc.numPages) * 100);
  pctEl.textContent = pct;
  fetch('<?= BASE_URL ?>/api/progress.php?book=' + bookId + '&page=' + num + '&total=' + pdfDoc.numPages, {credentials: 'same-origin', keepalive: true});
}

function queueRenderPage(num) {
  if (pageRendering) {
    pageNumPending = num;
  } else {
    renderPage(num);
  }
}

function onPrev() {
  if (pageNum <= 1) return;
  queueRenderPage(pageNum - 1);
}
function onNext() {
  if (pageNum >= pdfDoc.numPages) return;
  queueRenderPage(pageNum + 1);
}

document.addEventListener('keydown', function(e) {
  if (e.key === 'ArrowLeft' || e.key === 'PageUp') onPrev();
  if (e.key === 'ArrowRight' || e.key === 'PageDown') onNext();
});

window.addEventListener('resize', function() {
  if (pdfDoc) renderPage(pageNum);
});

fetchFile().then(function(resp) {
  return resp.arrayBuffer();
}).then(function(data) {
  return pdfjsLib.getDocument({data}).promise;
}).then(function(pdf) {
  pdfDoc = pdf;
  totEl.textContent = pdf.numPages;
  renderPage(1);
}).catch(function(err) {
  document.getElementById('viewer').innerHTML = '<div style="color:#ff6b6b;padding:40px;text-align:center">Failed to load PDF.</div>';
  console.error(err);
});
</script>
</body>
</html>
