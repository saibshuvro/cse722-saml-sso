#!/usr/bin/env bash
set -euo pipefail
umask 077

project_root=$(cd -- "$(dirname -- "${BASH_SOURCE[0]}")/.." && pwd)
users_file="$project_root/.local/idp/users.json"

if [[ -f $users_file && ! -L $users_file ]]; then
    printf 'Keeping the existing IdP test users in %s\n' "$users_file"
    exit
fi

temporary_file=$(mktemp -- "${users_file}.XXXXXX")
trap 'rm -f -- "$temporary_file"' EXIT
student_one_password=$(openssl rand -hex 16)
student_two_password=$(openssl rand -hex 16)
printf '{\n  "student-one": "%s",\n  "student-two": "%s"\n}\n' \
    "$student_one_password" "$student_two_password" > "$temporary_file"
setfacl -m u:33:r "$temporary_file"
ln -T -- "$temporary_file" "$users_file"
printf 'Generated IdP test users in %s\n' "$users_file"
