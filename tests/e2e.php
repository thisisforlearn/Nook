<?php
// tests/e2e.php - Comprehensive end-to-end test suite for Nook
// Run: php tests/e2e.php  (with the PHP dev server running on 127.0.0.1:8080)

$base = 'http://127.0.0.1:8080';
$cookie = tempnam(sys_get_temp_dir(), 'nook_e2e');
$pass = 0;
$fail = 0;
$errors = [];

function req($url, $method = 'GET', array $post = null, array $files = null) {
    global $base, $cookie;
    $full = str_starts_with($url, 'http') ? $url : ($base . $url);
    $ch = curl_init($full);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_COOKIEJAR, $cookie);
    curl_setopt($ch, CURLOPT_COOKIEFILE, $cookie);
    curl_setopt($ch, CURLOPT_FOLLOWLOCATION, true);
    curl_setopt($ch, CURLOPT_CUSTOMREQUEST, $method);
    if ($method === 'POST') {
        curl_setopt($ch, CURLOPT_POST, true);
        if ($files) {
            $post = array_merge($post ?? [], $files);
        }
        if ($post) {
            curl_setopt($ch, CURLOPT_POSTFIELDS, $post);
        }
    }
    $body = curl_exec($ch);
    $http = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $eff = curl_getinfo($ch, CURLINFO_EFFECTIVE_URL);
    curl_close($ch);
    return ['http' => $http, 'body' => $body, 'url' => $eff];
}

function csrf($html) {
    return preg_match('/name="csrf_token" value="([^"]+)"/', $html, $m) ? $m[1] : null;
}

function check($cond, $msg) {
    global $pass, $fail, $errors;
    if ($cond) {
        $pass++;
        echo "  PASS: $msg\n";
    } else {
        $fail++;
        $errors[] = $msg;
        echo "  FAIL: $msg\n";
    }
}

function section($title) {
    echo "\n=== $title ===\n";
}

// Log out if logged in, using CSRF from current page
function ensureLoggedOut(): void {
    global $base, $cookie;
    $r = req('/index.php');
    $token = csrf($r['body']);
    if ($token) {
        $ch = curl_init("$base/logout.php");
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, 1);
        curl_setopt($ch, CURLOPT_COOKIEJAR, $cookie);
        curl_setopt($ch, CURLOPT_COOKIEFILE, $cookie);
        curl_setopt($ch, CURLOPT_POST, 1);
        curl_setopt($ch, CURLOPT_POSTFIELDS, ['csrf_token' => $token]);
        curl_exec($ch);
        curl_close($ch);
    }
}

// Get login page CSRF token (ensures we're logged out first)
function getLoginCsrf(): string {
    global $base, $cookie;
    ensureLoggedOut();
    $r = req('/login.php');
    return csrf($r['body']) ?? '';
}

echo "Nook End-to-End Test Suite\n";
echo "Target: $base\n\n";

// ============================================================
// 1. PUBLIC PAGES (no auth)
// ============================================================
section('Public Pages');

$r = req('/index.php');
check($r['http'] === 200, "Homepage loads ({$r['http']})");
check(strpos($r['body'], 'Nook') !== false, "Homepage mentions Nook");

$r = req('/login.php');
check($r['http'] === 200, "Login page loads ({$r['http']})");

$r = req('/register.php');
check($r['http'] === 200, "Register page loads ({$r['http']})");

$r = req('/leaderboard.php');
check($r['http'] === 200, "Leaderboard loads ({$r['http']})");

// Protected pages should redirect
$r = req('/upload.php');
check($r['http'] === 200 && strpos($r['url'], 'login.php') !== false, "Upload redirects to login when not logged in ({$r['http']} {$r['url']})");

$r = req('/admin.php');
check($r['http'] === 200 && strpos($r['url'], 'login.php') !== false, "Admin redirects to login when not logged in ({$r['http']} {$r['url']})");

// ============================================================
// 2. AUTHENTICATION (reader session)
// ============================================================
section('Authentication (Reader)');

// Register a reader user
$r = req('/register.php');
$token = csrf($r['body']);
check($token !== null, "Register page has CSRF token");

$r = req('/register.php', 'POST', [
    'username' => 'readertest',
    'email' => 'readertest@example.com',
    'password' => 'readerpass01',
    'csrf_token' => $token,
]);
check($r['http'] === 200, "Reader registration submitted ({$r['http']})");

// Login as reader
$token = getLoginCsrf();
$r = req('/login.php', 'POST', [
    'username' => 'readertest',
    'password' => 'readerpass01',
    'csrf_token' => $token,
    'redirect' => '/index.php',
]);
check($r['http'] === 200 && strpos($r['body'], 'Sign out') !== false, "Reader login successful (Sign out visible)");

// ============================================================
// 3. BOOK UPLOAD (PDF, TXT)
// ============================================================
section('Book Upload');

// Upload a TXT book
$txtContent = "Chapter One\n\nThis is the first chapter of the test book.\n\nChapter Two\n\nHere is the second chapter of the test book.\n";
$tmpTxt = tempnam(sys_get_temp_dir(), 'book_');
file_put_contents($tmpTxt, $txtContent);

$r = req('/upload.php');
$token = csrf($r['body']);
$r = req('/upload.php', 'POST', [
    'title' => 'E2E Test Book (TXT)',
    'author' => 'E2E Author',
    'description' => 'A TXT book uploaded by end-to-end test.',
    'cover_theme' => 'fiction',
    'csrf_token' => $token,
], null, [
    'book_file' => new CURLFile($tmpTxt, 'text/plain', 'test-book.txt'),
]);
if ($r['http'] === 200 && strpos($r['url'], 'book.php') !== false) {
    check(true, "TXT book uploaded -> book page ({$r['http']})");
    preg_match('/book\.php\?id=(\d+)/', $r['url'], $m);
    $txtBookId = $m[1] ?? null;
    check($txtBookId !== null, "TXT book ID extracted ($txtBookId)");
} else {
    check(false, "TXT book upload failed: http={$r['http']} url={$r['url']}");
    if (preg_match('/<div class="flash error">(.*?)<\/div>/s', $r['body'], $fm)) {
        echo "  Upload error: " . strip_tags($fm[1]) . PHP_EOL;
    }
    if (preg_match('/<div class="flash success">(.*?)<\/div>/s', $r['body'], $fm)) {
        echo "  Upload success flash: " . strip_tags($fm[1]) . PHP_EOL;
    }
    $txtBookId = null;
}

// Upload a PDF book
$pdfContent = "%PDF-1.4\n1 0 obj\n<< /Type /Catalog /Pages 2 0 R >>\nendobj\n2 0 obj\n<< /Type /Pages /Kids [3 0 R] /Count 1 >>\nendobj\n3 0 obj\n<< /Type /Page /Parent 2 0 R /MediaBox [0 0 612 792] >>\nendobj\nxref\n0 4\n0000000000 65535 f \n0000000009 00000 n \n0000000058 00000 n \n0000000115 00000 n \ntrailer\n<< /Size 4 /Root 1 0 R >>\nstartxref\n178\n%%EOF";
$tmpPdf = tempnam(sys_get_temp_dir(), 'book_');
file_put_contents($tmpPdf, $pdfContent);

$r = req('/upload.php');
$token = csrf($r['body']);
$r = req('/upload.php', 'POST', [
    'title' => 'E2E Test Book (PDF)',
    'author' => 'PDF Author',
    'description' => 'A PDF book uploaded by end-to-end test.',
    'cover_theme' => 'scifi',
    'csrf_token' => $token,
], null, [
    'book_file' => new CURLFile($tmpPdf, 'application/pdf', 'test-book.pdf'),
]);
if ($r['http'] === 200 && strpos($r['url'], 'book.php') !== false) {
    check(true, "PDF book uploaded -> book page ({$r['http']})");
    preg_match('/book\.php\?id=(\d+)/', $r['url'], $m);
    $pdfBookId = $m[1] ?? null;
    check($pdfBookId !== null, "PDF book ID extracted ($pdfBookId)");
} else {
    check(false, "PDF book upload failed: http={$r['http']} url={$r['url']}");
    if (preg_match('/<div class="flash error">(.*?)<\/div>/s', $r['body'], $fm)) {
        echo "  Upload error: " . strip_tags($fm[1]) . PHP_EOL;
    }
    $pdfBookId = null;
}

// ============================================================
// 4. BOOK DETAIL PAGES
// ============================================================
section('Book Detail Pages');

if ($txtBookId) {
    $r = req("/book.php?id=$txtBookId");
    check($r['http'] === 200, "TXT book detail loads ({$r['http']})");
    check(strpos($r['body'], 'E2E Test Book (TXT)') !== false, "TXT book title displayed");
    check(strpos($r['body'], 'Read book') !== false, "Read book link present");
    check(strpos($r['body'], 'Download') !== false, "Download link present");
}

if ($pdfBookId) {
    $r = req("/book.php?id=$pdfBookId");
    check($r['http'] === 200, "PDF book detail loads ({$r['http']})");
    check(strpos($r['body'], 'E2E Test Book (PDF)') !== false, "PDF book title displayed");
}

// Non-existent book
$r = req('/book.php?id=999999');
check($r['http'] === 404, "Non-existent book returns 404 ({$r['http']})");

// ============================================================
// 5. READER (PDF, TXT)
// ============================================================
section('Book Reader');

if ($txtBookId) {
    $r = req("/reader.php?id=$txtBookId");
    check($r['http'] === 200, "TXT reader loads ({$r['http']})");
    check(strpos($r['body'], 'Chapter One') !== false, "TXT content displayed");
}

if ($pdfBookId) {
    $r = req("/reader.php?id=$pdfBookId");
    check($r['http'] === 200, "PDF reader page loads ({$r['http']})");
    // The iframe loads pdf.php separately - check that pdf.php returns 200
    $r2 = req("/reader/pdf.php?book=$pdfBookId");
    check($r2['http'] === 200, "PDF.js viewer loads ({$r2['http']}) - NO MORE 403!");
}

// ============================================================
// 6. DOWNLOAD
// ============================================================
section('Download');

if ($txtBookId) {
    $r = req("/download.php?id=$txtBookId");
    check($r['http'] === 200, "TXT download returns 200 ({$r['http']})");
    check(strpos($r['body'], 'Chapter One') !== false, "TXT download content correct");
}

if ($pdfBookId) {
    $r = req("/download.php?id=$pdfBookId");
    check($r['http'] === 200, "PDF download returns 200 ({$r['http']})");
}

// ============================================================
// 7. SEARCH
// ============================================================
section('Search');

$r = req('/index.php?q=E2E');
check($r['http'] === 200, "Search page loads ({$r['http']})");
check(strpos($r['body'], 'E2E Test Book') !== false, "Search finds E2E books");

$r = req('/index.php?q=NonexistentBookXYZ');
check($r['http'] === 200, "Empty search results load ({$r['http']})");

// ============================================================
// 8. LEADERBOARD
// ============================================================
section('Leaderboard');

$r = req('/leaderboard.php');
check($r['http'] === 200, "Leaderboard loads ({$r['http']})");

// ============================================================
// 9. PROFILE
// ============================================================
section('Profile');

$r = req('/profile.php');
check($r['http'] === 200, "Profile loads ({$r['http']})");

// ============================================================
// 10. SETTINGS / PASSWORD CHANGE
// ============================================================
section('Settings / Password Change');

$r = req('/settings.php');
$token = csrf($r['body']);
check($token !== null, "Settings page has CSRF token");

$r = req('/settings.php', 'POST', [
    'current_password' => 'readerpass01',
    'new_password' => 'newreaderpass02',
    'csrf_token' => $token,
]);
check($r['http'] === 200 && strpos($r['body'], 'changed successfully') !== false, "Password changed ({$r['http']})");

// Verify new password works
$token = getLoginCsrf();
$r = req('/login.php', 'POST', [
    'username' => 'readertest',
    'password' => 'newreaderpass02',
    'csrf_token' => $token,
    'redirect' => '/index.php',
]);
check($r['http'] === 200 && strpos($r['body'], 'Sign out') !== false, "New password login works");

// ============================================================
// 11. ADMIN DASHBOARD
// ============================================================
section('Admin Dashboard');

// Login as admin
$token = getLoginCsrf();
$r = req('/login.php', 'POST', [
    'username' => 'vaibhav',
    'password' => 'thisisforbooks1234db',
    'csrf_token' => $token,
    'redirect' => '/index.php',
]);
check($r['http'] === 200 && strpos($r['body'], 'Sign out') !== false, "Admin login successful (Sign out visible)");

$r = req('/admin.php');
check($r['http'] === 200, "Admin dashboard loads ({$r['http']})");
check(strpos($r['body'], 'Admin dashboard') !== false, "Admin dashboard title present");

// ============================================================
// 12. LOGOUT
// ============================================================
section('Logout');

$token = getLoginCsrf();
$r = req('/logout.php', 'POST', ['csrf_token' => $token]);
check(in_array($r['http'], [200, 302]), "Logout works ({$r['http']})");

// ============================================================
// RESULTS
// ============================================================
echo "\n=== RESULTS: $pass passed, $fail failed ===\n";
if ($fail > 0) {
    echo "\nFailures:\n";
    foreach ($errors as $e) {
        echo "  - $e\n";
    }
}
exit($fail === 0 ? 0 : 1);
