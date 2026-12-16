# CSE722 SAML SSO

CSE722 Project 2 demonstrates a single SAML 2.0 login across two protected services. Firefox and the Identity Provider run on Kali. The Service Provider and both services run on Ubuntu.

| Component | Planned HTTPS URL |
| --- | --- |
| Kali Identity Provider | `https://idp.example.com:8443` |
| Ubuntu Service A | `https://sp.example.com/service1` |
| Ubuntu Service B | `https://sp.example.com/service2` |

- [Phase 1 preflight and lab topology](docs/preflight.md)
- [Implementation plan](docs/implementation-plan.md), including the [draft SAML protocol](docs/implementation-plan.md#3-protocol-specification)
- [Project assignment](<CSE722 Project 2.pdf>)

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
| `metadata/` | Local metadata configuration and peer imports |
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
```

Copy Kali's `.local/idp/tls/server.csr` to Ubuntu and sign it there. Return the issued certificate to Kali as `.local/idp/tls/server.crt` and copy the public CA certificate to Kali as `.local/ca/ca.crt`. Keep all private keys on their respective nodes. [OpenSSL certificate issuance](https://docs.openssl.org/3.0/man1/openssl-x509/)

```bash
# Ubuntu, using a local copy of the Kali CSR
bash scripts/lab-pki.sh sign idp /path/to/idp.csr /path/to/idp.crt
```

On each node, set `role=sp` on Ubuntu or `role=idp` on Kali. Give the container's `www-data` worker (UID 33) read access to the SAML material and local PHP settings. Use the `acl` package's `setfacl` command. Apache reads the owner-protected TLS key at startup.

```bash
role=sp # Use role=idp on Kali.
setfacl -m u:33:rx ".local/$role/saml" ".local/$role/metadata"
setfacl -m u:33:r ".local/$role/local.php" ".local/$role/saml/saml.key" ".local/$role/saml/saml.crt"
```

Import Kali's copy of `ca.crt` as an authority trusted to identify websites in the `CSE722-Demo` Firefox profile. Search Firefox Settings for **certificates**, open **Advanced settings → Manage certificates**, then choose **Authorities → Import**. [Firefox certificate authorities](https://support.mozilla.org/en-US/kb/setting-certificate-authorities-firefox)

Run the syntax check before starting each role. The SP defaults to Ubuntu's lab address `172.16.217.1`. Set `CSE722_SP_BIND_ADDRESS` when the VMware NAT host address changes. The nginx helper installs and validates an HTTP redirect for that project's hostname.

```bash
# Ubuntu
bash deploy/run-role.sh sp --check
bash deploy/run-role.sh sp --detach
sudo bash scripts/install-http-redirect.sh sp

# Kali
sudo bash deploy/run-role.sh idp --check
sudo bash deploy/run-role.sh idp --detach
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
