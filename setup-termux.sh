#!/usr/bin/env bash
#
# Nook — one-command setup for Termux on Android.
#
# Copy-paste this on your phone (Termux) to download, install and run Nook:
#
#   curl -fsSL https://raw.githubusercontent.com/thisisforlearn/nook/main/setup-termux.sh | bash
#
set -euo pipefail

RED='\033[0;31m'; GREEN='\033[0;32m'; YELLOW='\033[1;33m'; BLUE='\033[0;34m'; NC='\033[0m'
info()  { printf "${BLUE}[nook]${NC} %s\n" "$*"; }
ok()    { printf "${GREEN}[ok]${NC} %s\n" "$*"; }
warn()  { printf "${YELLOW}[!]${NC} %s\n" "$*"; }
err()   { printf "${RED}[x]${NC} %s\n" "$*" >&2; }

APP_DIR="$HOME/nook"
PORT="8080"

progress() {
  printf "${BLUE}[nook]${NC} %s\r" "$*"
}

info "Checking Termux environment..."
if [ -z "${TERMUX_VERSION:-}" ] && [ ! -d "$HOME/.termux" ]; then
  warn "This script is designed for Termux on Android. Continue anyway? (y/N)"
  read -r confirm
  [ "$confirm" = "y" ] || [ "$confirm" = "Y" ] || exit 1
fi

info "Updating packages..."
pkg update -y >/dev/null 2>&1 || true

info "Installing dependencies (php git zip unzip curl sqlite openssl)..."
pkg install -y php git zip unzip curl sqlite openssl >/dev/null 2>&1 || {
  err "Failed to install packages. Check your internet connection."
  exit 1
}
ok "Dependencies installed."

if [ -d "$APP_DIR" ]; then
  info "Nook already exists at $APP_DIR. Pulling latest..."
  cd "$APP_DIR"
  git pull --ff-only >/dev/null 2>&1 || true
else
  info "Downloading Nook from GitHub..."
  git clone https://github.com/thisisforlearn/nook.git "$APP_DIR" >/dev/null 2>&1 || {
    err "git clone failed. Check your internet connection."
    exit 1
  }
  cd "$APP_DIR"
fi
ok "Nook ready at $APP_DIR"

info "Configuring environment..."
cp -n .env.example .env 2>/dev/null || true
mkdir -p data public/books/uploads public/books/covers
chmod 700 data

info "Initializing SQLite database..."
if [ -f schema.sql ]; then
  sqlite3 data/nook.sqlite3 < schema.sql
  ok "Database initialized (data/nook.sqlite3)."
else
  warn "schema.sql not found; skipping database init."
fi

info "Starting PHP server on http://localhost:$PORT ..."
nohup php -S 0.0.0.0:"$PORT" -t public > nook-server.log 2>&1 &
echo $! > nook-server.pid
sleep 1
if ! kill -0 $(cat nook-server.pid) 2>/dev/null; then
  err "PHP server failed to start. See nook-server.log"
  exit 1
fi
ok "PHP server running at http://localhost:$PORT"

info "Setting up Cloudflare tunnel..."
if ! command -v cloudflared >/dev/null 2>&1; then
  ARCH=$(uname -m)
  case "$ARCH" in
    aarch64) CF_ARCH="aarch64" ;;
    armv8*)  CF_ARCH="aarch64" ;;
    x86_64)  CF_ARCH="x86_64" ;;
    *)       CF_ARCH="aarch64" ;;
  esac
  warn "cloudflared not found. Downloading cloudflared-linux-$CF_ARCH ..."
  curl -fsSL -o "$HOME/cloudflared" \
    "https://github.com/cloudflare/cloudflared/releases/latest/download/cloudflared-linux-$CF_ARCH" \
    || { err "cloudflared download failed."; exit 1; }
  chmod +x "$HOME/cloudflared"
  mv "$HOME/cloudflared" "$PREFIX/bin/cloudflared" 2>/dev/null || true
fi
ok "cloudflared ready."

echo ""
ok "=============================================="
ok "Nook is running!"
ok "  Local:  http://localhost:$PORT"
ok "  Tunnel: starting cloudflared..."
ok "  Admin:  vaibhav / thisisforbooks1234db"
ok "=============================================="
echo ""
info "Your public URL will appear below. Share it to access Nook from any device."
exec cloudflared tunnel --url "http://localhost:$PORT"
