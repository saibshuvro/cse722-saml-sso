#!/usr/bin/env bash
set -euo pipefail
umask 077

project_root=$(cd -- "$(dirname -- "${BASH_SOURCE[0]}")/.." && pwd)
runtime_root="$project_root/.local"
ca_dir="$runtime_root/ca"
image=cse722-saml-sso:2.5.6

usage() {
    printf '%s\n' 'Usage: bash scripts/lab-pki.sh ca' \
        '       bash scripts/lab-pki.sh role {idp|sp}' \
        '       bash scripts/lab-pki.sh sign {idp|sp} CSR OUTPUT_CERT' >&2
    exit 2
}

prepare_directory() {
    if [[ -e $1 || -L $1 ]]; then
        printf 'Already exists: %s\n' "$1" >&2
        exit 1
    fi
    mkdir -p "$runtime_root"
    temporary_dir=$(mktemp -d "$runtime_root/.pki.XXXXXX")
    trap 'rm -rf -- "$temporary_dir"' EXIT
}

publish_directory() {
    mv -T --no-clobber -- "$temporary_dir" "$1"
    if [[ -d $temporary_dir ]]; then
        printf 'Already exists: %s\n' "$1" >&2
        exit 1
    fi
}

action=${1:-}
role=${2:-}
if [[ $action == ca ]]; then
    [[ $# -eq 1 ]] || usage
    prepare_directory "$ca_dir"
    openssl req -new -x509 -newkey rsa:3072 -noenc -sha256 -days 730 \
        -subj '/CN=CSE722 Project 2 Lab CA' \
        -addext 'basicConstraints=critical,CA:TRUE,pathlen:0' \
        -addext 'keyUsage=critical,keyCertSign,cRLSign' \
        -keyout "$temporary_dir/ca.key" -out "$temporary_dir/ca.crt"
    publish_directory "$ca_dir"
    printf 'Created lab CA in %s\n' "$ca_dir"
    exit
fi

case "$role" in
    idp|sp) hostname="$role.example.com" ;;
    *) usage ;;
esac

case "$action" in
    role)
        [[ $# -eq 2 ]] || usage
        role_dir="$runtime_root/$role"
        prepare_directory "$role_dir"
        mkdir "$temporary_dir"/{tls,saml,metadata}
        openssl req -new -newkey rsa:3072 -noenc -sha256 -subj "/CN=$hostname" \
            -addext "subjectAltName=DNS:$hostname" \
            -keyout "$temporary_dir/tls/server.key" -out "$temporary_dir/tls/server.csr"
        openssl req -new -x509 -newkey rsa:3072 -noenc -sha256 -days 365 \
            -subj "/CN=$hostname SAML" \
            -addext 'basicConstraints=critical,CA:FALSE' \
            -addext 'keyUsage=critical,digitalSignature,keyEncipherment' \
            -keyout "$temporary_dir/saml/saml.key" -out "$temporary_dir/saml/saml.crt"

        docker_command=(docker)
        if [[ ${CSE722_DOCKER_USE_SUDO:-0} == 1 ]]; then
            docker_command=(sudo docker)
        fi
        openssl rand -hex 24 > "$temporary_dir/admin-password"
        "${docker_command[@]}" run --rm --interactive "$image" php -r '
            $password = rtrim(stream_get_contents(STDIN));
            echo "<?php\nreturn ", var_export([
                "secretsalt" => bin2hex(random_bytes(32)),
                "auth.adminpassword" => password_hash($password, PASSWORD_DEFAULT),
            ], true), ";\n";
        ' < "$temporary_dir/admin-password" > "$temporary_dir/local.php"
        publish_directory "$role_dir"
        printf 'Created %s role material in %s\n' "$role" "$role_dir"
        ;;
    sign)
        [[ $# -eq 4 ]] || usage
        csr=$3
        output=$4
        if [[ -e $output || -L $output ]]; then
            printf 'Certificate already exists: %s\n' "$output" >&2
            exit 1
        fi
        temporary_cert=$(mktemp -- "${output}.XXXXXX")
        trap 'rm -f -- "$temporary_cert"' EXIT
        openssl req -in "$csr" -verify -noout
        openssl x509 -req -in "$csr" -subj "/CN=$hostname" \
            -CA "$ca_dir/ca.crt" -CAkey "$ca_dir/ca.key" \
            -set_serial "0x$(openssl rand -hex 16)" -sha256 -days 365 \
            -extfile <(printf '%s\n' \
                'basicConstraints=critical,CA:FALSE' \
                'keyUsage=critical,digitalSignature,keyEncipherment' \
                'extendedKeyUsage=serverAuth' \
                'subjectKeyIdentifier=hash' \
                'authorityKeyIdentifier=keyid' \
                "subjectAltName=DNS:$hostname") \
            -out "$temporary_cert"
        openssl verify -CAfile "$ca_dir/ca.crt" -purpose sslserver \
            -verify_hostname "$hostname" "$temporary_cert"
        ln -T -- "$temporary_cert" "$output"
        printf 'Issued %s TLS certificate to %s\n' "$role" "$output"
        ;;
    *) usage ;;
esac
