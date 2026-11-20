#!/usr/bin/env sh
# Comando forçado da chave de deploy do CI (authorized_keys → command="..."): a chave só pode
# enviar o código para ~/radar.git e rodar o deploy. Instalado fora do repositório, em
# ~/bin/radar-ci-gate, para que um push não mude o que a chave pode fazer (ver README → Deploy).
set -eu

case "${SSH_ORIGINAL_COMMAND:-}" in
    "git-receive-pack 'radar.git'")
        exec git-receive-pack "$HOME/radar.git"
        ;;
    deploy)
        cd "$HOME/radar"
        # Atualiza antes de rodar o deploy.sh, para não rodar um script que o próprio pull reescreve.
        git pull --ff-only
        exec ./scripts/deploy.sh
        ;;
    *)
        echo "Comando não permitido para a chave de deploy: ${SSH_ORIGINAL_COMMAND:-<shell>}" >&2
        exit 1
        ;;
esac
