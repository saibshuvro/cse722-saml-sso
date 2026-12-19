#!/usr/bin/env bash
set -euo pipefail

role=${1:-}
mode=${2:-}
if [[ ( $role != idp && $role != sp ) || ( -n $mode && $mode != --check && $mode != --detach ) || $# -gt 2 ]]; then
    printf 'Usage: bash deploy/run-role.sh {idp|sp} [--check|--detach]\n' >&2
    exit 2
fi

project_root=$(cd -- "$(dirname -- "${BASH_SOURCE[0]}")/.." && pwd)
runtime_dir="$project_root/.local/$role"
image=cse722-saml-sso:2.5.6
profile=${CSE722_SAML_PROFILE:-v1}
case "$profile" in
    v1) metadata_dir="$runtime_dir/metadata" ;;
    v2) metadata_dir="$runtime_dir/metadata-v2" ;;
    *)
        printf 'CSE722_SAML_PROFILE must be v1 or v2.\n' >&2
        exit 2
        ;;
esac

mounts=(
    --env "CSE722_SAML_PROFILE=$profile"
    --mount "type=bind,src=$project_root/deploy/apache/$role.conf,dst=/etc/apache2/sites-enabled/cse722.conf,readonly"
    --mount "type=bind,src=$project_root/deploy/$role/config,dst=/etc/cse722/simplesamlphp,readonly"
    --mount "type=bind,src=$runtime_dir/local.php,dst=/run/cse722/local.php,readonly"
    --mount "type=bind,src=$runtime_dir/tls,dst=/run/cse722/tls,readonly"
    --mount "type=bind,src=$runtime_dir/saml,dst=/run/cse722/saml,readonly"
    --mount "type=bind,src=$metadata_dir,dst=/run/cse722/metadata,readonly"
)

binding=127.0.0.1:8443
if [[ $role == sp ]]; then
    binding="${CSE722_SP_BIND_ADDRESS:-172.16.217.1}:443"
    mounts+=(--mount "type=bind,src=$project_root/app,dst=/srv/cse722/app,readonly")
else
    mounts+=(--mount "type=bind,src=$runtime_dir/users.json,dst=/run/cse722/users.json,readonly")
fi

if [[ $mode == --check ]]; then
    exec docker run --rm "${mounts[@]}" "$image" apache2ctl configtest
fi

options=()
if [[ $mode == --detach ]]; then
    options+=(--detach)
fi
exec docker run --rm "${options[@]}" --name "cse722-$role" --publish "$binding:443" "${mounts[@]}" "$image"
