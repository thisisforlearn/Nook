#!/usr/bin/env bash
#
# Nook — one-command setup for Termux on Android.
#
# Copy-paste this on your phone (Termux) to download, install and run Nook:
#
#   curl -fsSL https://raw.githubusercontent.com/thisisforlearn/nook/main/setup-termux.sh | bash
#
# Cloudflare is NOT auto-started. To start a tunnel too, append --tunnel:
#   curl -fsSL .../setup-termux.sh | bash -s -- --tunnel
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
WITH_TUNNEL=0
for arg in "$@"; do
  [ "$arg" = "--tunnel" ] && WITH_TUNNEL=1
done

# Small progress bar for long steps (no extra dependencies).
progress_bar() {
  local cur="$1" total="$2" label="$3"
  local width=18
  local filled=$((cur * width / total))
  local empty=$((width - filled))
  local bar="" i
  for ((i = 0; i < filled; i++)); do bar+="#"; done
  for ((i = 0; i < empty; i++)); do bar+="."; done
  printf "\r${BLUE}[nook]${NC} %-28s [%s] %d/%d" "$label" "$bar" "$cur" "$total"
  if [ "$cur" -eq "$total" ]; then
    printf "\n"
  fi
  return 0
}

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

# Core packages required for the app to run. On Termux the PHP SQLite and ZIP
# modules ship inside the php package, so separate php-sqlite3/php-zip packages
# are skipped (they do not exist and only waste time retrying).
CORE_PACKAGES="php git curl unzip openssl"
CORE_COUNT=$(echo "$CORE_PACKAGES" | wc -w)
core_index=0
for package in $CORE_PACKAGES; do
  core_index=$((core_index + 1))
  progress_bar "$core_index" "$CORE_COUNT" "Checking $package"
  if ! install_one "$package"; then
    printf "\n"
    err "Failed to install required package: $package"
    err "Fix: run 'termux-change-repo', pick a working mirror, then re-run this script."
    exit 1
  fi
done
printf "\n"

# Verify the PHP modules the app actually needs.
info "Verifying PHP modules..."
PHP_MODS="$(php -m 2>/dev/null || true)"
missing=""
echo "$PHP_MODS" | grep -qi '^PDO$'        || missing="$missing PDO"
echo "$PHP_MODS" | grep -qi 'pdo_sqlite'   || missing="$missing pdo_sqlite"
echo "$PHP_MODS" | grep -qi '^sqlite3$'    || missing="$missing sqlite3"
if [ -n "$missing" ]; then
  err "Missing PHP modules:$missing"
  err "Fix: pkg install -y php"
  exit 1
fi
ok "PHP SQLite support verified."
if echo "$PHP_MODS" | grep -qi '^zip$'; then
  ok "PHP ZIP support verified (EPUB reading enabled)."
else
  warn "PHP ZIP not installed — EPUB reading will be unavailable. Fix: pkg upgrade -y php"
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
# 6. Cloudflare tunnel — never auto-started. Opt in with --tunnel.
# ---------------------------------------------------------------------------
echo ""
ok "=============================================="
ok "Nook is running!"
ok "  Local:  http://localhost:$PORT"
ok "  Admin:  see admin-password.txt (change it in Settings!)"
ok "=============================================="
echo ""
info "Cloudflare is NOT started automatically."
info "To expose Nook publicly later, install cloudflared and run:"
info "  pkg install -y cloudflared"
info "  cloudflared tunnel --url http://localhost:$PORT"
echo ""

if [ "$WITH_TUNNEL" -eq 1 ]; then
  if command -v cloudflared >/dev/null 2>&1; then
    info "Starting tunnel (--tunnel requested)..."
    exec cloudflared tunnel --url "http://localhost:$PORT"
  else
    warn "cloudflared is not installed. Install it with: pkg install -y cloudflared"
  fi
fi
