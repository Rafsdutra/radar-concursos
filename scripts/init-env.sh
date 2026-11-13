#!/usr/bin/env bash
# Cria o .env de produção a partir de .env.production.example, no servidor:
#   ./scripts/init-env.sh
# Pergunta o domínio e o seu e-mail; sorteia APP_KEY, DB_PASSWORD, as chaves do Reverb e o par VAPID.
# Não sobrescreve um .env existente. Os segredos ficam só no .env do servidor.
set -euo pipefail
cd "$(dirname "$0")/.."

if [ -f .env ]; then
    echo ".env já existe; nada a fazer (apague-o se quiser gerar de novo)." >&2
    exit 1
fi
command -v openssl >/dev/null || { echo "openssl não encontrado" >&2; exit 1; }

rand() { openssl rand -base64 48 | tr -dc 'A-Za-z0-9' | head -c "$1"; }

read -rp "Domínio do site (ex.: radar-xyz.duckdns.org): " domain
if ! printf '%s' "$domain" | grep -Eq '^[A-Za-z0-9]([A-Za-z0-9-]*[A-Za-z0-9])?(\.[A-Za-z0-9]([A-Za-z0-9-]*[A-Za-z0-9])?)+$'; then
    echo "Domínio inválido: $domain" >&2
    exit 1
fi
read -rp "Seu e-mail (admin, Let's Encrypt, remetente SMTP e contato do robô de coleta): " email
if ! printf '%s' "$email" | grep -Eq '^[^@[:space:]|]+@[^@[:space:]|]+\.[^@[:space:]|]+$'; then
    echo "E-mail inválido: $email" >&2
    exit 1
fi
# Chaves VAPID do Web Push (par EC P-256 em base64url, o mesmo formato de "php artisan webpush:vapid").
b64url() { base64 -w0 | tr '+/' '-_' | tr -d '='; }
vapid_pem="$(openssl ecparam -genkey -name prime256v1 -noout)"
vapid_private="$(printf '%s\n' "$vapid_pem" | openssl ec -outform DER 2>/dev/null | tail -c +8 | head -c 32 | b64url)"
vapid_public="$(printf '%s\n' "$vapid_pem" | openssl ec -pubout -outform DER 2>/dev/null | tail -c 65 | b64url)"
unset vapid_pem

sed \
    -e "s|^VAPID_PUBLIC_KEY=.*|VAPID_PUBLIC_KEY=${vapid_public}|" \
    -e "s|^VAPID_PRIVATE_KEY=.*|VAPID_PRIVATE_KEY=${vapid_private}|" \
    -e "s|<APP_DOMAIN>|${domain}|g" \
    -e "s|<ADMIN_EMAIL>|${email}|g" \
    -e "s|^APP_KEY=.*|APP_KEY=base64:$(openssl rand -base64 32)|" \
    -e "s|^DB_PASSWORD=.*|DB_PASSWORD=$(rand 32)|" \
    -e "s|^REVERB_APP_KEY=.*|REVERB_APP_KEY=$(rand 24 | tr 'A-Z' 'a-z')|" \
    -e "s|^REVERB_APP_SECRET=.*|REVERB_APP_SECRET=$(rand 40)|" \
    .env.production.example > .env
chmod 600 .env
# O PHP do container roda como UID 1000 (www-data). Se o seu usuário tiver outro UID (na Oracle, o
# "ubuntu" é 1001), libera só leitura para ele via ACL; sem isso o Laravel ignora o .env.
if [ "$(id -u)" != 1000 ]; then
    if command -v setfacl >/dev/null; then
        setfacl -m u:1000:r .env
    else
        echo "Aviso: instale o pacote acl e rode: setfacl -m u:1000:r .env" >&2
    fi
fi

echo ".env criado para https://${domain}"
echo "Falta preencher no .env: MAIL_PASSWORD (senha de app do Gmail, ou ajuste MAIL_* para outro SMTP)"
echo "e, se quiser, HEALTHCHECK_PING_URL. Edite com: nano .env"
echo "A senha do admin é gerada pelo seeder (migrate --seed) e mostrada uma única vez."
