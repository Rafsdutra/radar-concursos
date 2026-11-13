#!/usr/bin/env bash
# Prepara uma VM nova (Ubuntu 22.04/24.04, x86 ou ARM; feito para a Oracle Cloud "Always Free")
# para rodar o Radar com docker-compose.prod.yml. Rode UMA vez, logado como o usuário padrão
# (na Oracle: "ubuntu"), que já entra só por chave SSH:
#
#   curl -fsSL <raw do repositório>/scripts/provision.sh -o provision.sh   # ou scp
#   sudo bash provision.sh
#
# O que faz: atualizações (e automáticas de segurança), fuso de São Paulo, SSH só por chave,
# fail2ban, portas 80/443 no firewall do SO (a Oracle bloqueia tudo menos a 22 no iptables),
# swap (se a VM tiver pouca RAM), Docker + Compose com rotação de logs.
# NÃO substitui a regra de entrada no painel da Oracle (Security List da VCN): libere lá também
# TCP 80, TCP 443 e UDP 443.
set -euo pipefail

if [ "$(id -u)" -ne 0 ]; then
    echo "Rode com sudo: sudo bash $0" >&2
    exit 1
fi
DEPLOY_USER="${SUDO_USER:-ubuntu}"
export DEBIAN_FRONTEND=noninteractive

echo "==> Pacotes e atualizações"
apt-get update -y
apt-get upgrade -y
apt-get install -y ca-certificates curl git gnupg unattended-upgrades fail2ban iptables-persistent
dpkg-reconfigure -f noninteractive unattended-upgrades
timedatectl set-timezone America/Sao_Paulo

echo "==> SSH só por chave, sem root"
mkdir -p /etc/ssh/sshd_config.d
cat > /etc/ssh/sshd_config.d/90-radar.conf <<'EOF'
PasswordAuthentication no
KbdInteractiveAuthentication no
PermitRootLogin no
EOF
systemctl reload ssh || systemctl reload sshd || true
systemctl enable --now fail2ban

echo "==> Firewall do SO: 80/tcp, 443/tcp e 443/udp (HTTP/3)"
open_port() {
    local proto="$1" port="$2"
    if ! iptables -C INPUT -p "$proto" --dport "$port" -m state --state NEW -j ACCEPT 2>/dev/null; then
        iptables -I INPUT 1 -p "$proto" --dport "$port" -m state --state NEW -j ACCEPT
    fi
}
open_port tcp 80
open_port tcp 443
open_port udp 443
netfilter-persistent save

echo "==> Swap (só se a VM tiver menos de 4 GB de RAM)"
mem_kb=$(awk '/MemTotal/ {print $2}' /proc/meminfo)
if [ "$mem_kb" -lt 4000000 ] && [ ! -f /swapfile ]; then
    fallocate -l 2G /swapfile
    chmod 600 /swapfile
    mkswap /swapfile
    swapon /swapfile
    echo '/swapfile none swap sw 0 0' >> /etc/fstab
    sysctl -w vm.swappiness=10
    echo 'vm.swappiness=10' > /etc/sysctl.d/90-radar.conf
fi

echo "==> Docker (repositório oficial) e Compose"
if ! command -v docker >/dev/null 2>&1; then
    install -m 0755 -d /etc/apt/keyrings
    curl -fsSL https://download.docker.com/linux/ubuntu/gpg -o /etc/apt/keyrings/docker.asc
    chmod a+r /etc/apt/keyrings/docker.asc
    . /etc/os-release
    echo "deb [arch=$(dpkg --print-architecture) signed-by=/etc/apt/keyrings/docker.asc] https://download.docker.com/linux/ubuntu ${VERSION_CODENAME} stable" \
        > /etc/apt/sources.list.d/docker.list
    apt-get update -y
    apt-get install -y docker-ce docker-ce-cli containerd.io docker-buildx-plugin docker-compose-plugin
fi
# Logs dos containers com rotação (sem isso o disco enche com o tempo).
cat > /etc/docker/daemon.json <<'EOF'
{
  "log-driver": "json-file",
  "log-opts": { "max-size": "10m", "max-file": "3" }
}
EOF
systemctl enable docker
systemctl restart docker
usermod -aG docker "$DEPLOY_USER"

echo
echo "Pronto. Saia e entre de novo no SSH (para o grupo docker valer) e siga o README → Deploy."
docker --version
docker compose version
