#!/usr/bin/env bash
# Runs the link tests of both implementations (needs node 18+ and php 7.4+). Usage: ./tests/run.sh
set -euo pipefail
cd "$(dirname "${BASH_SOURCE[0]}")/.."
node tests/linkify.test.js
php tests/linkify_test.php
