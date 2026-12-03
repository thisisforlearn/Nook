#!/usr/bin/env bash
#
# Nook — one-command setup for Termux on Android.
#
# Copy-paste this on your phone (Termux) to download, install and run Nook:
#
#   curl -fsSL https://raw.githubusercontent.com/thisisforlearn/nook/main/setup-termux.sh | bash
#
# If package installation fails, run `termux-change-repo` to pick a different
# mirror, then re-run this script.

set -euo pipefail

RED='\033[0;31m'; GREEN='\033[0;32m'; YELLOW='\033[1;33m'; BLUE='\033[0;34m'; NC='\033[0m'
info() { printf "${BLUE}[nook]${NC} %s\n" "$*"; }
ok()   { printf "${GREEN}[ok]${NC} %s\n" "$*"; }
warn() { printf "${YELLOW}[!]${NC} %s\n" "$*"; }
err()  { printf "${RED}[x]${NC} %s\n" "$*" >&2; }

APP_DIR="$HOME/nook"
PORT="8080"

info "Checking environment..."
if [ -z "${TERMUX_VERSION:-}" ] && [ ! -d "$HOME/.termux" ] && [ -z "${NOOK_SKIP_ENV_CHECK:-}" ]; then
  warn "This script is designed for Termux on Android. Continue anyway? (y/N)"
  read -r confirm
  [ "$confirm" = "y" ] || [ "$confirm" = "Y" ] || exit 1
fi

# ---------------------------------------------------------------------------
# 1. Package setup — show all output, retry, and give actionable mirror help.
# ---------------------------------------------------------------------------

update_pkg_lists() {
  local attempt
  for attempt in 1 2 3; do
    info "Updating package lists (attempt $attempt/3)..."
    if pkg update -y; then
      ok "Package lists are up to date."
      return 0
    fi
    warn "pkg update failed (attempt $attempt/3)."
    sleep 2
  done
  return 1
}

install_one() {
  local pkg_name="$1" attempt
  if pkg list-installed 2>/dev/null | grep -qi "^${pkg_name}/"; then
    ok "$pkg_name already installed"
    return 0
  fi
  for attempt in 1 2 3; do
    info "Installing $pkg_name (attempt $attempt/3)..."
    if pkg install -y "$pkg_name"; then
      ok "$pkg_name installed"
      return 0
    fi
    warn "$pkg_name install failed (attempt $attempt/3)."
    sleep 2
  done
  return 1
}

if ! update_pkg_lists; then
  err "Could not update Termux package lists."
  err "Fix: run 'termux-change-repo', pick a working mirror, then re-run this script."
  exit 1
fi

# Core packages required for the app to run.
for package in php git curl unzip openssl; do
  if ! install_one "$package"; then
    err "Failed to install required package: $package"
    err "Fix: run 'termux-change-repo', pick a working mirror, then re-run this script."
    exit 1
  fi
done

# PHP extensions — needed for SQLite (database) and ZIP (EPUB reading).
# These are sometimes included with php, sometimes separate packages.
for ext in php-sqlite3 php-zip; do
  if ! install_one "$ext"; then
    warn "$ext could not be installed — continuing; will verify PHP modules next."
  fi
done

# Verify the PHP modules the app actually needs.
info "Verifying PHP modules..."
PHP_MODS="$(php -m 2>/dev/null || true)"
missing=""
echo "$PHP_MODS" | grep -qi '^PDO$'        || missing="$missing PDO"
echo "$PHP_MODS" | grep -qi 'pdo_sqlite'   || missing="$missing pdo_sqlite"
echo "$PHP_MODS" | grep -qi '^sqlite3$'    || missing="$missing sqlite3"
if [ -n "$missing" ]; then
  err "Missing PHP modules:$missing"
  err "Fix: pkg install -y php php-sqlite3"
  exit 1
fi
ok "PHP SQLite support verified."
if echo "$PHP_MODS" | grep -qi '^zip$'; then
  ok "PHP ZIP support verified (EPUB reading enabled)."
else
  warn "PHP ZIP not installed — EPUB reading will be unavailable. Fix: pkg install -y php-zip"
fi

# ---------------------------------------------------------------------------
# 2. Get the code.
# ---------------------------------------------------------------------------
if [ -d "$APP_DIR" ]; then
  info "Nook already exists at $APP_DIR. Pulling latest..."
  cd "$APP_DIR"
  git pull --ff-only || warn "git pull failed; using existing files."
else
  info "Downloading Nook from GitHub..."
  git clone https://github.com/thisisforlearn/nook.git "$APP_DIR" || {
    err "git clone failed. Check your internet connection and the repo URL."
    exit 1
  }
  cd "$APP_DIR"
fi
ok "Nook ready at $APP_DIR"

# ---------------------------------------------------------------------------
# 3. Environment + admin credentials.
# ---------------------------------------------------------------------------
info "Configuring environment..."
cp -n .env.example .env 2>/dev/null || true

ADMIN_NAME=$(grep -E '^ADMIN_USERNAME=' .env | head -n1 | cut -d= -f2- | tr -d '"' | tr -d '\r')
ADMIN_PASS=$(grep -E '^ADMIN_PASSWORD=' .env | head -n1 | cut -d= -f2- | tr -d '"' | tr -d '\r')
if [ -z "$ADMIN_NAME" ]; then
  ADMIN_NAME="vaibhav"
  sed -i "s|^ADMIN_USERNAME=.*|ADMIN_USERNAME=\"$ADMIN_NAME\"|" .env
fi
if [ -z "$ADMIN_PASS" ]; then
  if command -v openssl >/dev/null 2>&1; then
    ADMIN_PASS=$(openssl rand -base64 24 | tr -d '/+=' | cut -c1-24)
  else
    ADMIN_PASS=$(head -c 24 /dev/urandom | base64 | tr -dc 'A-Za-z0-9' | cut -c1-24)
  fi
  sed -i "s|^ADMIN_PASSWORD=.*|ADMIN_PASSWORD=\"$ADMIN_PASS\"|" .env
  printf '%s\n' "$ADMIN_PASS" > admin-password.txt
  chmod 600 admin-password.txt
  warn "Generated admin password saved to admin-password.txt (chmod 600). Change it in Settings."
fi
chmod 600 .env

mkdir -p data public/books/uploads public/books/covers
chmod 700 data

# ---------------------------------------------------------------------------
# 4. Database init (use sqlite3 CLI if present, otherwise PHP PDO).
# ---------------------------------------------------------------------------
info "Initializing SQLite database..."
if [ -f schema.sql ]; then
  if command -v sqlite3 >/dev/null 2>&1; then
    sqlite3 data/nook.sqlite3 < schema.sql
  else
    php -r '
      $db = new PDO("sqlite:data/nook.sqlite3");
      $sql = file_get_contents("schema.sql");
      $lines = [];
      foreach (explode("\n", $sql) as $line) {
        $t = ltrim($line);
        if ($t === "" || str_starts_with($t, "--")) continue;
        $lines[] = $line;
      }
      foreach (array_map("trim", explode(";", implode("\n", $lines))) as $stmt) {
        if ($stmt !== "") { try { $db->exec($stmt); } catch (Throwable $e) {} }
      }
    '
  fi
  ok "Database initialized (data/nook.sqlite3)."
fi

# ---------------------------------------------------------------------------
# 5. Start the PHP server.
# ---------------------------------------------------------------------------
info "Starting PHP server on http://localhost:$PORT ..."
PHP_CLI_SERVER_WORKERS=4 nohup php \
  -d opcache.enable_cli=1 -d opcache.enable=1 \
  -d opcache.memory_consumption=16 -d opcache.max_accelerated_files=1000 \
  -S 0.0.0.0:"$PORT" -t public > nook-server.log 2>&1 &
echo $! > nook-server.pid
sleep 2
if ! kill -0 "$(cat nook-server.pid)" 2>/dev/null; then
  err "PHP server failed to start. See nook-server.log"
  cat nook-server.log >&2 || true
  exit 1
fi
ok "PHP server running at http://localhost:$PORT"

# Smoke test the local server so we know the app actually responds.
if curl -fsS "http://localhost:$PORT/index.php" >/dev/null 2>&1; then
  ok "Local server smoke test passed."
else
  warn "Local server smoke test failed — check nook-server.log."
fi

# ---------------------------------------------------------------------------
# 6. Cloudflare tunnel (optional — the site works locally without it).
# ---------------------------------------------------------------------------
TUNNEL_OK=1
if ! command -v cloudflared >/dev/null 2>&1; then
  ARCH=$(uname -m)
  case "$ARCH" in
    aarch64|armv8*)  CF_ARCH="aarch64" ;;
    x86_64|amd64)    CF_ARCH="x86_64" ;;
    *)               CF_ARCH="aarch64" ;;
  esac
  CF_URL="https://github.com/cloudflare/cloudflared/releases/latest/download/cloudflared-linux-$CF_ARCH"
  warn "cloudflared not found. Downloading cloudflared-linux-$CF_ARCH ..."
  if curl -fsSL --retry 3 -o "$HOME/cloudflared" "$CF_URL"; then
    chmod +x "$HOME/cloudflared"
    if [ -n "${PREFIX:-}" ] && [ -d "$PREFIX/bin" ]; then
      mv "$HOME/cloudflared" "$PREFIX/bin/cloudflared" 2>/dev/null \
        || cp "$HOME/cloudflared" "$PREFIX/bin/cloudflared" 2>/dev/null \
        || true
    fi
  else
    warn "cloudflared download failed — local server still works at http://localhost:$PORT"
    TUNNEL_OK=0
  fi
fi

echo ""
ok "=============================================="
ok "Nook is running!"
ok "  Local:  http://localhost:$PORT"
ok "  Admin:  see admin-password.txt (change it in Settings!)"
ok "=============================================="
echo ""

if [ "$TUNNEL_OK" -eq 1 ] && command -v cloudflared >/dev/null 2>&1; then
  info "Your public URL will appear below. Share it to access Nook from any device."
  exec cloudflared tunnel --url "http://localhost:$PORT"
elif [ "$TUNNEL_OK" -eq 1 ]; then
  warn "cloudflared installed to $HOME/cloudflared but not on PATH."
  info "Start the tunnel with: $HOME/cloudflared tunnel --url http://localhost:$PORT"
else
  info "To expose it later, install cloudflared and run:"
  info "  cloudflared tunnel --url http://localhost:$PORT"
fi
