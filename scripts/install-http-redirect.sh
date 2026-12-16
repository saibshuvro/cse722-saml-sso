#!/usr/bin/env bash
set -euo pipefail

role=${1:-}
if [[ $# -ne 1 || ( $role != idp && $role != sp ) ]]; then
    printf 'Usage: sudo bash scripts/install-http-redirect.sh {idp|sp}\n' >&2
    exit 2
fi

project_root=$(cd -- "$(dirname -- "${BASH_SOURCE[0]}")/.." && pwd)
source_file="$project_root/deploy/nginx/$role.conf"
destination="/etc/nginx/conf.d/cse722-$role.conf"

if [[ -e $destination || -L $destination ]]; then
    if ! cmp -s -- "$source_file" "$destination"; then
        printf 'Review the existing nginx configuration at %s\n' "$destination" >&2
        exit 1
    fi
    nginx -t
    systemctl reload nginx
    exit
fi

temporary_file=$(mktemp /etc/nginx/conf.d/.cse722.XXXXXX)
trap 'rm -f -- "$temporary_file"' EXIT
install -m 0644 -- "$source_file" "$temporary_file"
ln -T -- "$temporary_file" "$destination"
if ! nginx -t || ! systemctl reload nginx; then
    rm -- "$destination"
    exit 1
fi
