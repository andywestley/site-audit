# Temporary Report Staging Directory

This directory is used at runtime as a writable staging area for temporary report/export pages and is configured with `775` permissions during deployment (`scripts/deploy.sh`).

Its contents are excluded from GitHub Actions rsync deployments (`.github/workflows/deploy.yml`).
