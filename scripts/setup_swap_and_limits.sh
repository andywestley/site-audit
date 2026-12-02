#!/usr/bin/env bash
# ==============================================================================
# Linux VPS Emergency Swap & Stability Configuration Script
# For: Ubuntu 22.04 / 24.04 on Plesk VPS
# ==============================================================================

if [ "$EUID" -ne 0 ]; then
  echo "Please run this script as root or with sudo:"
  echo "sudo bash setup_swap_and_limits.sh"
  exit 1
fi

echo "=================================================================="
echo "          CONFIGURING 4GB SWAP & KERNEL STABILITY LIMITS          "
echo "=================================================================="

# 1. Check if swap already exists
CURRENT_SWAP=$(swapon --show --noheadings | wc -l)
if [ "$CURRENT_SWAP" -gt 0 ]; then
    echo "Active swap already detected:"
    swapon --show
else
    echo "No swap detected (0 MB). Creating /swapfile (4 GB)..."
    fallocate -l 4G /swapfile || dd if=/dev/zero of=/swapfile bs=1M count=4096 status=progress
    chmod 600 /swapfile
    mkswap /swapfile
    swapon /swapfile
    
    # Persist in /etc/fstab
    if ! grep -q "/swapfile" /etc/fstab; then
        echo "/swapfile swap swap defaults 0 0" >> /etc/fstab
        echo "Added /swapfile to /etc/fstab for persistence across reboots."
    fi
    echo "4GB Swap file successfully created and activated!"
fi

# 2. Configure Swappiness and Cache Pressure
echo -e "\nConfiguring kernel memory pressure..."
sysctl vm.swappiness=15
sysctl vm.vfs_cache_pressure=50

# Persist sysctl parameters
if ! grep -q "vm.swappiness" /etc/sysctl.conf; then
    echo "vm.swappiness = 15" >> /etc/sysctl.conf
    echo "vm.vfs_cache_pressure = 50" >> /etc/sysctl.conf
fi

echo -e "\nUpdated memory status:"
free -h

echo "=================================================================="
echo "Stability setup complete! The VPS now has a 4GB memory buffer."
echo "=================================================================="
