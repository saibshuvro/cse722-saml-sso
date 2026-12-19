# CSE722 SAML SSO

CSE722 Project 2 demonstrates a single SAML 2.0 login across two protected services. Firefox and the Identity Provider run on Kali. The Service Provider and both services run on Ubuntu.

| Component | HTTPS URL |
| --- | --- |
| Kali Identity Provider | `https://idp.example.com:8443` |
| Ubuntu Service A | `https://sp.example.com/service1` |
| Ubuntu Service B | `https://sp.example.com/service2` |

- [Phase 1 preflight and lab topology](docs/preflight.md)
- [Implementation plan and SAML protocol](docs/implementation-plan.md)
- [Project assignment](<CSE722 Project 2.pdf>)

## Choose a SAML profile

Use the same profile for the Ubuntu SP and the Kali IdP. Both profiles use the same endpoints, container image, service pages, and key layout.

| Profile | Authentication exchange | Peer metadata directory |
| --- | --- | --- |
| V1 (default) | The IdP signs the Response and assertion. | `.local/<role>/metadata/` |
| V2 (bonus) | The SP signs the Redirect AuthnRequest. The IdP verifies it, signs the assertion, encrypts it for the SP using the SP certificate from metadata, and signs the Response. | `.local/<role>/metadata-v2/` |

## Build the shared image

Run from the repository root on Ubuntu. On Kali, run from `/home/kali/Projects/cse722-saml-sso` and use `sudo docker` in both commands.

```bash
docker build --tag cse722-saml-sso:2.5.6 .
docker run --rm cse722-saml-sso:2.5.6 php -m
```

The image uses the official PHP 8.3 Apache image and checks the SHA-256 of the SimpleSAMLphp 2.5.6 full release before extracting it. [SimpleSAMLphp downloads](https://simplesamlphp.org/download/) · [Required PHP extensions](https://simplesamlphp.org/docs/2.5/simplesamlphp-install.html#prerequisites)

Phase 2 was verified on Ubuntu and Kali with PHP 8.3.37. Both image builds passed the required PHP extension checks. Isolated smoke tests with disposable certificates passed Apache syntax checks and served `/simplesaml/` for both roles. The SP served both service routes and the stylesheet from a temporary read-only application mount.

## Role layout

The launcher loads one Apache virtual host and one SimpleSAMLphp configuration per role. It mounts the SP's `app/` directory read-only. The SP maps `/service1` and `/service2` to `app/service1.php` and `app/service2.php`, with the shared stylesheet at `/assets/styles.css`.

Each role gets its own files under `.local/<role>/`.

| Relative path | Purpose |
| --- | --- |
| `tls/server.crt` and `tls/server.key` | Apache TLS certificate and private key |
| `saml/` | Separate SAML certificates and keys |
| `metadata/` and `metadata-v2/` | V1 and V2 peer imports in separate directories |
| `local.php` and `admin-password` | Generated SimpleSAMLphp salt and administrator password hash in `local.php`, with the generated password stored separately for local use |

## Set up certificates and HTTPS

On Ubuntu, create the lab CA, SP keys, and SP TLS certificate. On Kali, create the IdP keys with the existing Docker image. These scripts preserve existing keys by refusing to overwrite a populated role or CA directory.

```bash
# Ubuntu
bash scripts/lab-pki.sh ca
bash scripts/lab-pki.sh role sp
bash scripts/lab-pki.sh sign sp .local/sp/tls/server.csr .local/sp/tls/server.crt

# Kali
CSE722_DOCKER_USE_SUDO=1 bash scripts/lab-pki.sh role idp
bash scripts/init-idp-users.sh
mkdir -p .local/ca
```

Copy Kali's `.local/idp/tls/server.csr` to Ubuntu and sign it there. Return the issued certificate to Kali as `.local/idp/tls/server.crt` and copy the public CA certificate to Kali as `.local/ca/ca.crt`. Keep all private keys on their respective nodes. [OpenSSL certificate issuance](https://docs.openssl.org/3.0/man1/openssl-x509/)

```bash
# Ubuntu, using a local copy of the Kali CSR
bash scripts/lab-pki.sh sign idp /path/to/idp.csr /path/to/idp.crt
```

On each node, set `role=sp` on Ubuntu or `role=idp` on Kali. Set `profile=v2` on both machines for the bonus deployment. Give the container's `www-data` worker (UID 33) read access to the SAML material and local PHP settings. Use the `acl` package's `setfacl` command. Apache reads the owner-protected TLS key at startup.

```bash
role=sp # Use role=idp on Kali.
profile=v1 # Use v2 for the bonus profile on both machines.
metadata_dir=".local/$role/metadata"
if [[ $profile == v2 ]]; then
    metadata_dir+="-$profile"
fi
mkdir -p "$metadata_dir"
setfacl -m u:33:rx ".local/$role/saml" "$metadata_dir"
setfacl -m u:33:r ".local/$role/local.php" ".local/$role/saml/saml.key" ".local/$role/saml/saml.crt"
```

Import Kali's copy of `ca.crt` as an authority trusted to identify websites in the `CSE722-Demo` Firefox profile. Search Firefox Settings for **certificates**, open **Advanced settings → Manage certificates**, then choose **Authorities → Import**. [Firefox certificate authorities](https://support.mozilla.org/en-US/kb/setting-certificate-authorities-firefox)

In the same shell on each machine, run the syntax check and start that machine's role with the chosen profile. When switching profiles, first stop the existing `cse722-sp` on Ubuntu and `cse722-idp` on Kali because they share the same HTTPS bindings across profiles. The SP defaults to Ubuntu's lab address `172.16.217.1`. If the VMware NAT address changes, set `CSE722_SP_BIND_ADDRESS` and update the Kali hosts entry. The nginx helper installs the HTTP redirect for each project's hostname. [Kali hosts entries](docs/preflight.md#kali-setup-for-this-lab)

```bash
# Ubuntu
CSE722_SAML_PROFILE="$profile" bash deploy/run-role.sh sp --check
CSE722_SAML_PROFILE="$profile" bash deploy/run-role.sh sp --detach
sudo bash scripts/install-http-redirect.sh sp

# Kali
sudo env CSE722_SAML_PROFILE="$profile" bash deploy/run-role.sh idp --check
sudo env CSE722_SAML_PROFILE="$profile" bash deploy/run-role.sh idp --detach
sudo bash scripts/install-http-redirect.sh idp
```

From Kali, check that both plain HTTP URLs redirect and both HTTPS landing pages open with a trusted certificate.

```bash
curl -I http://idp.example.com/simplesaml/
curl -I http://sp.example.com/simplesaml/
curl --fail --location --cacert .local/ca/ca.crt --output /dev/null https://idp.example.com:8443/simplesaml/
curl --fail --location --cacert .local/ca/ca.crt --output /dev/null https://sp.example.com/simplesaml/
```

Phase 3 was verified from Kali. Both HTTP requests returned `308` to their expected HTTPS URLs. Both HTTPS landing pages returned `200` with lab CA and hostname verification, and both loaded in `CSE722-Demo` without certificate exceptions. The IdP runs from `/home/kali/Projects/cse722-saml-sso`, and the SP runs from this checkout on Ubuntu.

## Exchange SAML metadata and test federation

The IdP user setup creates `student-one` and `student-two` with local test passwords in `.local/idp/users.json`. The IdP releases each user's `uid` and `mail`. The SP uses the single `project-sp` source and a POST ACS.

Export each entity's public metadata from the running profile on its own node. Use the SAML certificate under `.local/<role>/saml/` for the fingerprint check. Adjust the address in the SP export command if Ubuntu's VMware NAT address has changed. V2 advertises `WantAuthnRequestsSigned="true"` in the IdP export and `AuthnRequestsSigned="true"` plus signing and encryption key descriptors in the SP export. [SimpleSAMLphp metadata exchange](https://simplesamlphp.org/docs/2.5/simplesamlphp-sp.html#exchange-metadata-with-the-idp)

```bash
# Kali IdP
curl --fail --cacert .local/ca/ca.crt \
  https://idp.example.com:8443/simplesaml/module.php/saml/idp/metadata \
  --output .local/idp/export.xml
openssl x509 -in .local/idp/saml/saml.crt -noout -fingerprint -sha256

# Ubuntu SP
curl --fail --cacert .local/ca/ca.crt --resolve sp.example.com:443:172.16.217.1 \
  https://sp.example.com/simplesaml/module.php/saml/sp/metadata/project-sp \
  --output .local/sp/export.xml
openssl x509 -in .local/sp/saml/saml.crt -noout -fingerprint -sha256
```

Copy the IdP export into `.local/sp/` on Ubuntu and the SP export into `.local/idp/` on Kali. Save the incoming file as `peer.xml` for V1 or `peer-v2.xml` for V2. Run this import in Bash on each node with the matching `profile` value. Set `peer_sha256` to the fingerprint value printed after `=` by the peer's certificate command. The converter verifies the entity ID, endpoint, and certificate. For V2 it also checks the signed-request policy and the SP encryption key.

```bash
# Ubuntu. For Kali, set local_role=idp, peer_role=sp, and docker_command=(sudo docker).
local_role=sp
peer_role=idp
docker_command=(docker)
profile=v1 # Use v2 for the bonus profile.
peer_sha256='paste the verified peer SAML certificate fingerprint here'
metadata_dir=".local/$local_role/metadata"
peer_xml=".local/$local_role/peer.xml"
if [[ $profile == v2 ]]; then
    metadata_dir+="-$profile"
    peer_xml=".local/$local_role/peer-v2.xml"
fi
if temporary_metadata=$(mktemp "$metadata_dir/.peer.XXXXXX"); then
    if "${docker_command[@]}" run --rm --interactive --network none \
        --mount "type=bind,src=$PWD/scripts/convert-peer-metadata.php,dst=/convert.php,readonly" \
        cse722-saml-sso:2.5.6 php /convert.php "$peer_role" "$peer_sha256" "$profile" \
        < "$peer_xml" > "$temporary_metadata" && chmod 0644 "$temporary_metadata"; then
        mv -T -- "$temporary_metadata" "$metadata_dir/saml20-$peer_role-remote.php"
    else
        rm -- "$temporary_metadata"
        printf 'Metadata import failed for %s\n' "$peer_role" >&2
    fi
fi
```

After both imports succeed, stop and relaunch each role using the same profile setting. The [V1 IdP](metadata/idp.xml), [V1 SP](metadata/sp.xml), [V2 IdP](metadata/v2/idp.xml), and [V2 SP](metadata/v2/sp.xml) XML files record the demonstrated exports. Use live exports for a fresh deployment. To return to V1, stop both roles and relaunch with `profile=v1` using matching imports in `metadata/`.

In Kali Firefox, open the [SP authentication test page](https://sp.example.com/simplesaml/module.php/admin/test/project-sp). Enter the SP administrator password from Ubuntu's `.local/sp/admin-password`, then sign in at the Kali IdP as either test user using its password from Kali's `.local/idp/users.json`. The SP test page should show the matching `uid` and `mail` values. [SimpleSAMLphp SP test guide](https://simplesamlphp.org/docs/2.5/simplesamlphp-sp.html#test-the-sp)

Phase 4 was verified in two independent Kali Firefox sessions. The SP sent each login to the Kali IdP and accepted the returned SAML Response at its POST ACS. The test page displayed `student-one` with `student-one@example.test` and `student-two` with `student-two@example.test`.

## Demo the protected services

1. In a fresh Kali Firefox session, open [Service A](https://sp.example.com/service1) and sign in at the Kali IdP with a test account. Firefox returns to Service A and shows the username, email, and IdP entity ID.
2. Click **Service B** in the same window. The active tab and URL change while the displayed identity stays the same.
3. Close the private session and start a new one. Open [Service B](https://sp.example.com/service2) directly and sign in with the other test account. Firefox returns to Service B with that user's attributes.

Both routes use the `project-sp` session. The verified V1 and V2 runs each show Service B returning HTTP `200` directly after a single ACS POST. In V2, SAML-tracer shows `SigAlg` and `Signature` on the Redirect request and `EncryptedAssertion` with `CipherData` in the POST Response. Wireshark captures the IdP HTTPS connection on Kali `lo` at port `8443` and the SP connection on Kali `eth0` at port `443`.
