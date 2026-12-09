#!/bin/bash
set -e
REPO_ROOT=$(git rev-parse --show-toplevel)
HOOKS_DIR="$REPO_ROOT/.git/hooks"
echo "📦 Setting up Git hooks..."
if [ -d "$REPO_ROOT/.github/hooks" ]; then
  cp "$REPO_ROOT/.github/hooks"/* "$HOOKS_DIR/" 2>/dev/null || true
  chmod +x "$HOOKS_DIR"/* 2>/dev/null || true
  echo "✅ Git hooks installed in $HOOKS_DIR"
fi
echo "✅ Setup complete!"
