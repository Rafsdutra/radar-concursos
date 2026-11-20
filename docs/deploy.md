# Deploy e operação

[← README](../README.md)

## Push (Web Push / VAPID)

1. Gere as chaves: `php artisan webpush:vapid` (grava `VAPID_PUBLIC_KEY` e `VAPID_PRIVATE_KEY` no `.env`).
   Use um par diferente em produção; trocar as chaves invalida as inscrições (cada aparelho ativa de novo).
2. Defina `VAPID_SUBJECT=mailto:seu-email`.
3. O navegador só libera push em HTTPS (ou `localhost`). Para testar num celular antes do deploy, use um
   túnel HTTPS (ex.: `cloudflared tunnel --url http://localhost:8000`) e ajuste `APP_URL`.
4. No celular: Android/Chrome direto; iPhone (iOS 16.4+) só com o Radar adicionado à Tela de Início.
   Em **Notificações → Preferências**, "Ativar push" e "Enviar teste".

## Deploy (produção)

Uma VPS pequena (2 vCPU / 2–4 GB) com Docker dá conta (x86 ou ARM). Tudo sobe com `docker-compose.prod.yml`:

| Serviço | Papel |
|---|---|
| `caddy` | HTTPS automático (Let's Encrypt) em 80/443; repassa `/app/*` ao Reverb (WebSockets) |
| `web` | nginx com os assets compilados embutidos na imagem |
| `app` | PHP-FPM com o código e o `vendor` dentro da imagem (sem bind mount) |
| `horizon` / `scheduler` / `reverb` | filas, agendamento e tempo real (mesma imagem do `app`) |
| `postgres` / `redis` | sem portas públicas |
| `backup` | `pg_dump` diário em `storage/backups/` (mantém 14 dias) |
| `offsite` | opcional (perfil `offsite`): copia os dumps para fora do servidor com rclone |

### Opção gratuita: Oracle Cloud "Always Free" + DuckDNS

Custo zero: VM ARM da Oracle (até 4 vCPU / 24 GB, sem prazo), endereço `*.duckdns.org` com HTTPS
(exigido pelo push), e-mail pelo SMTP do Gmail, monitoramento no UptimeRobot/Healthchecks.io.

**1. Conta e VM (painel da Oracle)**
1. Crie a conta em cloud.oracle.com ("Start for free"). Escolha a *home region* **Brazil East (São Paulo)**:
   ela não muda depois e os recursos grátis só existem nela. O cartão é só verificação.
2. No seu computador, gere uma chave SSH se ainda não tiver: `ssh-keygen -t ed25519`.
3. **Compute → Instances → Create instance**:
   - *Image*: Canonical Ubuntu 24.04. *Shape*: Ampere **VM.Standard.A1.Flex**, 4 OCPU e 24 GB
     (se der "out of capacity", tente 2 OCPU/12 GB ou outro horário).
   - *Networking*: crie uma VCN nova com sub-rede pública e "Assign a public IPv4 address".
   - *SSH keys*: cole a chave **pública** (`~/.ssh/id_ed25519.pub`).
   - *Boot volume*: até 200 GB entram no grátis (100 GB sobram).
4. **Networking → Virtual cloud networks → (sua VCN) → Subnet → Default Security List → Add Ingress Rules**,
   origem `0.0.0.0/0`: TCP 80, TCP 443 e UDP 443. A porta vai em **Destination Port Range**; deixe
   *Source Port Range* vazio (com a porta no campo de origem, a coluna *Allows* mostra "ports: All" e o
   Let's Encrypt falha com "Timeout during connect").
5. Para a Oracle não recuperar a VM por ociosidade, considere converter a conta para *Pay As You Go*
   (continua sem custo dentro dos limites Always Free).

**2. Endereço (DuckDNS)**: entre em duckdns.org, crie um subdomínio (ex.: `meu-radar`) e preencha o IP
público da VM. O IP fica o mesmo enquanto a VM existir; se recriá-la, atualize lá.

**3. Servidor**

```bash
ssh ubuntu@IP_DA_VM
# enviar o código (sem GitHub): no servidor, crie um repositório vazio...
git init --bare -b main ~/radar.git
#   ...e no SEU computador: git remote add producao ubuntu@IP_DA_VM:radar.git && git push producao main
git clone ~/radar.git ~/radar && cd ~/radar      # (ou git clone de um repositório privado)
sudo bash scripts/provision.sh                    # firewall, Docker, swap, atualizações; depois saia e entre de novo
cd ~/radar && ./scripts/init-env.sh               # gera o .env (domínio, e-mail, segredos, chaves do push)
                                                  # (libera leitura ao UID 1000 do container; o "ubuntu" da Oracle é 1001)
nano .env                                         # MAIL_PASSWORD = senha de app do Gmail, SEM espaços
COMPOSE="docker compose -f docker-compose.prod.yml --env-file .env"
$COMPOSE build                                    # ~10–15 min na primeira vez
$COMPOSE run --rm app php artisan migrate --seed --force   # mostra a senha do admin UMA vez
$COMPOSE up -d
$COMPOSE run --rm app php artisan concursos:backfill --queue
```

Abra `https://meu-radar.duckdns.org`, entre como admin e, em cada celular, **Notificações → Preferências →
Ativar push** (no iPhone, antes adicione o Radar à Tela de Início).

**4. Monitoramento (grátis)**
- **UptimeRobot**: monitor HTTP em `https://<domínio>/up` (avisa se o site cair).
- **Healthchecks.io**: crie um check com período de 10 min e tolerância de 15 min, cole a URL de ping em
  `HEALTHCHECK_PING_URL` no `.env` e rode `$COMPOSE up -d --force-recreate scheduler`. Sem ping = agendador
  parado (o ping vai junto da rodada de coleta a cada 10 min).

**5. Backup fora do servidor (opcional)**: crie um bucket privado `radar-backups` em Object Storage, gere uma
*Customer secret key* (menu do perfil), copie `docker/rclone/rclone.conf.example` para
`docker/rclone/rclone.conf`, preencha e ative com `COMPOSE_PROFILES=offsite` no `.env` + `$COMPOSE up -d`.
O serviço `offsite` envia os dumps diários e mantém 30 dias no destino (qualquer remote do rclone serve).

### Atualizações e manutenção

- Publicar: automático. Todo push na `main` que passa no CI (backend, frontend e E2E) roda o job
  `deploy` (`.github/workflows/ci.yml`): envia o commit para o `radar.git` do servidor e roda o
  `./scripts/deploy.sh` (pull, build, migrate, fontes novas do `sources.json`, sobe e reinicia os
  workers do Horizon), depois confere se o site responde. Manual, se o CI estiver fora:
  `git push producao main` no seu computador e `./scripts/deploy.sh` no servidor.
- Deploy pelo CI, configuração (uma vez):
  1. Gere uma chave só para o CI (`ssh-keygen -t ed25519 -N "" -C github-actions-deploy -f deploy_key`).
  2. No servidor, instale o portão fora do repositório e autorize a chave só por ele:
     `install -m 755 -D ~/radar/scripts/ci-ssh-gate.sh ~/bin/radar-ci-gate` e, em `~/.ssh/authorized_keys`,
     `command="/home/ubuntu/bin/radar-ci-gate",restrict ssh-ed25519 AAAA... github-actions-deploy`.
     Com isso a chave só consegue `git push` para `radar.git` e o comando `deploy`; sem shell nem túnel.
  3. Segredos do repositório no GitHub: `DEPLOY_SSH_KEY` (a chave privada), `DEPLOY_HOST` (IP da VM) e
     `DEPLOY_KNOWN_HOSTS` (`ssh-keyscan -t ed25519 IP_DA_VM`). Apague a chave privada local depois.
  4. Mudou o `ci-ssh-gate.sh`? Reinstale no servidor (passo 2): o portão não se atualiza com o push.
- Restaurar um backup: `pg_restore -h localhost -U radar -d radar --clean storage/backups/radar-AAAA-MM-DD.dump`
  (dentro do container `postgres`).
- O DNS precisa apontar para a VM antes de subir o Caddy (ele emite o certificado na hora).

Observações:
- As variáveis `VITE_REVERB_*` entram no bundle no build: mudou o domínio, rode o build de novo.
- `PHP_OPCACHE_VALIDATE_TIMESTAMPS=0` já vem na imagem de produção (código imutável).
- Os editais e o conteúdo bruto coletado ficam no volume `storage` (crescem com o tempo).

