#!/bin/sh
# Run the unit tests. No composer, no WordPress, no database: plain PHP only.
set -e
cd "$(dirname "$0")/.."
php tests/run.php
