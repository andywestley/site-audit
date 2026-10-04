# Plesk VPS Deployment & Operations

This guide covers operational best practices, memory management, and deployment conventions for running Site Audit on a Plesk-managed Linux VPS.

---

## Infrastructure Architecture

- **Target OS**: Plesk Linux (AlmaLinux / Ubuntu / Debian).
- **PHP Handler**: PHP 8.x (FPM / FastCGI).
- **Node.js**: Plesk Node.js extension or system Node 18+.
- **Database**: SQLite (default) or MySQL.

---

## Plesk Scheduled Tasks (Cron)

Configure two scheduled tasks in the Plesk Control Panel:

### Task 1: Audit Scanner Worker
- **Type**: Run a command.
- **Frequency**: Every 10 or 15 minutes (`*/10 * * * *`).
- **Command**:
```bash
/opt/plesk/node/24/bin/node /var/www/vhosts/example.com/httpdocs/worker/index.js >> /var/www/vhosts/example.com/httpdocs/logs/cron-scanner.log 2>&1
```

### Task 2: Document Export Worker
- **Type**: Run a command.
- **Frequency**: Every 1 to 5 minutes (`*/2 * * * *`).
- **Command**:
```bash
/opt/plesk/node/24/bin/node /var/www/vhosts/example.com/httpdocs/worker/export_worker.js >> /var/www/vhosts/example.com/httpdocs/logs/cron-export.log 2>&1
```

---

## Memory Guards & Auto-Recycling

- **800MB Memory Guard**: If a worker instance exceeds 800MB memory consumption while processing heavy JavaScript single-page applications, it automatically completes the active job, restarts the shared browser instance, and frees system RAM.
- **Batch Processing**: Workers process up to 10 jobs per batch and exit cleanly, allowing the cron scheduler to launch fresh instances.

---

## CI/CD Deployment via GitHub Actions (SSH)

Deployments are handled via GitHub Actions using `appleboy/ssh-action`:

```yaml
name: Deploy to Plesk VPS

on:
  push:
    branches: [ main ]

jobs:
  deploy:
    runs-on: ubuntu-latest
    steps:
      - name: Deploy via SSH
        uses: appleboy/ssh-action@master
        with:
          host: ${{ secrets.SSH_HOST }}
          username: ${{ secrets.SSH_USERNAME }}
          key: ${{ secrets.SSH_PRIVATE_KEY }}
          port: ${{ secrets.SSH_PORT || 22 }}
          script: |
            cd ${{ secrets.DEPLOY_PATH }}
            git fetch origin main
            git reset --hard origin/main
            composer install --no-dev --optimize-autoloader
            npm install --production
            echo "Deployment completed successfully."
```
