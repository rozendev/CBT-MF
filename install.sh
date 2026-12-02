#!/usr/bin/env bash
# Entrypoint cepat instalasi CBT-MF di Linux (Docker / Podman + Compose).
# Contoh:
#   ./install.sh                  # Mode cepat (kredensial DB/Redis otomatis, hanya tanya URL & Admin)
#   ./install.sh --auto           # Zero-prompt (0 pertanyaan, seluruh sandi kuat di-generate otomatis)
#   ./install.sh --auto --url https://cbt.sekolah.sch.id/
#   ./install.sh --custom         # Mode kustom penuh (nama DB, prefix container, dll.)
set -euo pipefail

SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"

if ! command -v docker >/dev/null 2>&1 && ! command -v podman >/dev/null 2>&1; then
    cat >&2 <<'EOF'
[ERROR] Docker atau Podman belum terpasang di mesin Linux ini.

Pasang Docker Engine terlebih dahulu (Ubuntu/Debian):
  curl -fsSL https://get.docker.com | sudo sh
  sudo usermod -aG docker "$USER"
  newgrp docker

Lalu jalankan kembali:
  ./install.sh          (mode cepat)
  ./install.sh --auto   (mode otomatis 0 prompt)
EOF
    exit 1
fi

exec bash "$SCRIPT_DIR/scripts/cbt.sh" install "$@"
