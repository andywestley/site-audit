#!/usr/bin/env bash
# ==============================================================================
# VPS Crash & Resource Exhaustion Diagnostics Script
# For: Plesk / Ubuntu 24.04 Linux VPS
# ==============================================================================

REPORT_FILE="vps_crash_report_$(date +%Y%m%d_%H%M%S).txt"

echo "==================================================================" | tee -a "$REPORT_FILE"
echo "        SITE-AUDIT VPS CRASH & RESOURCE DIAGNOSTICS REPORT        " | tee -a "$REPORT_FILE"
echo "        Generated: $(date)                                        " | tee -a "$REPORT_FILE"
echo "==================================================================" | tee -a "$REPORT_FILE"

# 1. System & Uptime Overview
echo -e "\n--- [1] SYSTEM UPTIME & KERNEL REBOOTS ---" | tee -a "$REPORT_FILE"
uptime | tee -a "$REPORT_FILE"
echo "Last 5 Reboots:" | tee -a "$REPORT_FILE"
last reboot -n 5 | tee -a "$REPORT_FILE"

# 2. Memory & Swap Configuration
echo -e "\n--- [2] MEMORY & SWAP CONFIGURATION ---" | tee -a "$REPORT_FILE"
free -h | tee -a "$REPORT_FILE"
echo "Active Swap Devices:" | tee -a "$REPORT_FILE"
swapon --show | tee -a "$REPORT_FILE"
echo "VM Swappiness: $(cat /proc/sys/vm/swappiness 2>/dev/null || echo 'N/A')" | tee -a "$REPORT_FILE"

# 3. Kernel OOM-Killer Invocations
echo -e "\n--- [3] KERNEL OOM-KILLER DETECTIONS ---" | tee -a "$REPORT_FILE"
echo "Searching dmesg and journalctl for Out Of Memory events..." | tee -a "$REPORT_FILE"
dmesg -T | grep -Ei "oom[-_]killer|killed process|out of memory" | tail -n 30 | tee -a "$REPORT_FILE"
journalctl -xb --since "yesterday" 2>/dev/null | grep -Ei "oom[-_]killer|killed process|out of memory" | tail -n 30 | tee -a "$REPORT_FILE"

# 4. Plesk Backup Log Inspection (Around 00:00 - 04:00)
echo -e "\n--- [4] PLESK BACKUP ACTIVITY & TIMESTAMPS ---" | tee -a "$REPORT_FILE"
if [ -d "/usr/local/psa/PMM/logs" ]; then
    echo "Recent Plesk PMM Backup Logs:" | tee -a "$REPORT_FILE"
    ls -lht /usr/local/psa/PMM/logs/ | head -n 10 | tee -a "$REPORT_FILE"
    echo "PMM Backup Errors / Warnings:" | tee -a "$REPORT_FILE"
    grep -Eih "error|fail|warn" /usr/local/psa/PMM/logs/pmmcli.log 2>/dev/null | tail -n 20 | tee -a "$REPORT_FILE"
else
    echo "PMM log directory not found at standard path." | tee -a "$REPORT_FILE"
fi

# 5. Active Node, Chromium & PHP Process Inventory
echo -e "\n--- [5] ACTIVE PROCESSES & MEMORY FOOTPRINT ---" | tee -a "$REPORT_FILE"
echo "Chromium / Chrome Process Count: $(pgrep -c -f '(chrome|chromium)' 2>/dev/null || echo 0)" | tee -a "$REPORT_FILE"
echo "Node Process Count: $(pgrep -c -f 'node' 2>/dev/null || echo 0)" | tee -a "$REPORT_FILE"
echo "Top 15 Memory-Consuming Processes:" | tee -a "$REPORT_FILE"
ps aux --sort=-%mem | head -n 16 | awk '{print $1, $2, $3"%", $4"%", $6/1024"MB", $11, $12}' | tee -a "$REPORT_FILE"

# 6. Disk Space & SQLite Database Status
echo -e "\n--- [6] DISK USAGE & INODES ---" | tee -a "$REPORT_FILE"
df -h | tee -a "$REPORT_FILE"
df -i | grep -v "loop" | tee -a "$REPORT_FILE"

echo -e "\n--- [7] CRON SCHEDULES & RUNNERS ---" | tee -a "$REPORT_FILE"
echo "System Crontab (/etc/crontab & /etc/cron.d):" | tee -a "$REPORT_FILE"
cat /etc/crontab 2>/dev/null | grep -v '^#' | tee -a "$REPORT_FILE"
ls -la /etc/cron.d/ 2>/dev/null | tee -a "$REPORT_FILE"

echo -e "\n==================================================================" | tee -a "$REPORT_FILE"
echo "Diagnostics complete! Report written to: $(pwd)/$REPORT_FILE"
echo "=================================================================="
