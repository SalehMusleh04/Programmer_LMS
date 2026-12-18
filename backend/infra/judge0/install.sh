#!/usr/bin/env bash
# Run as root only in a fresh, dedicated Ubuntu 22.04 guest.
set -euo pipefail
. /etc/os-release
[[ "$ID" = ubuntu && "$VERSION_ID" = 22.04 && "$EUID" = 0 ]]
systemd-detect-virt --vm >/dev/null
cd "$(dirname "$0")"
export DEBIAN_FRONTEND=noninteractive
apt-get -o Acquire::Retries=3 update
apt-get install -y ca-certificates curl openssl
install -m 0755 -d /etc/apt/keyrings
curl -fsSL --retry 3 https://download.docker.com/linux/ubuntu/gpg -o /etc/apt/keyrings/docker.asc
chmod a+r /etc/apt/keyrings/docker.asc
echo "deb [arch=amd64 signed-by=/etc/apt/keyrings/docker.asc] https://download.docker.com/linux/ubuntu jammy stable" >/etc/apt/sources.list.d/docker.list
apt-get -o Acquire::Retries=3 update
apt-get install -y docker-ce docker-ce-cli containerd.io docker-buildx-plugin docker-compose-plugin
systemctl enable --now docker

umask 077
if [[ ! -e .env ]]; then
    for name in REDIS_PASSWORD POSTGRES_PASSWORD AUTHN_TOKEN AUTHZ_TOKEN SECRET_KEY_BASE; do
        printf '%s=%s\n' "$name" "$(openssl rand -hex 64)"
    done > .env
fi
docker compose config --quiet
docker compose pull
if [[ -e /sys/fs/cgroup/cgroup.controllers ]]; then
    install -d /etc/default/grub.d
    echo 'GRUB_CMDLINE_LINUX="$GRUB_CMDLINE_LINUX systemd.unified_cgroup_hierarchy=0"' >/etc/default/grub.d/98-judge0.cfg
    update-grub
fi

# The guest may need one reboot to switch to cgroup v1.
cat >/etc/systemd/system/lms-judge.service <<EOF
[Unit]
Description=Local Judge0 for Programmer LMS
After=docker.service network-online.target
Requires=docker.service
ConditionPathExists=!/sys/fs/cgroup/cgroup.controllers
[Service]
Type=oneshot
WorkingDirectory=$PWD
ExecStart=/usr/bin/docker compose up -d
RemainAfterExit=yes
[Install]
WantedBy=multi-user.target
EOF
systemctl daemon-reload
systemctl enable --now lms-judge.service
