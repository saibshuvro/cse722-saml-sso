# CSE722 Project 2 Implementation Plan

## 1. Objective and deadline

Deploy SAML 2.0 browser single sign-on with one Identity Provider (IdP) on Kali and one Service Provider (SP) on Ubuntu. The SP serves two protected pages. In the viva, open Service A in Firefox on Kali, log in once at the IdP, and click through to Service B in the same browser session. Both pages display the signed-in identity and attributes released by the IdP.

V1 is the complete base submission. Budget **8–12 focused hours** for the build, report, and rehearsal. Finish and verify V1 before starting V2. If V1 is ready well ahead of the deadline, the bonus can be added before submission. Otherwise, finish it during the semester break. Use the registered one-person Project 1 group. Aim to submit by **December 31, 2026**. The assignment gives **January 1, 2027** as the deadline. Verify the form fields and cutoff time during preflight. [Assignment PDF](<../CSE722 Project 2.pdf>) · [Submission form](https://forms.gle/u8n9CpvoYBn5K2vc9)

## 2. Deployment and repository layout

| Component | Machine | Browser-facing endpoint | Local binding |
| --- | --- | --- | --- |
| IdP | Kali VM | `https://idp.example.com:8443` | `127.0.0.1:8443` on Kali, forwarded to container TCP 443 |
| SP | Ubuntu laptop | `https://sp.example.com` | Ubuntu's VMware NAT host address on TCP 443 |
| Service A | Ubuntu SP | `https://sp.example.com/service1` | Same SP listener |
| Service B | Ubuntu SP | `https://sp.example.com/service2` | Same SP listener |
| Demo browser | Kali VM | Firefox with SAML-tracer | Uses Kali's hosts file for both names |

Set the IdP and SP entity IDs to exactly `https://idp.example.com` and `https://sp.example.com`, respectively. Use `https://idp.example.com:8443/simplesaml/` as the IdP's canonical SimpleSAMLphp base URL so its advertised SSO endpoint includes the HTTPS port. In Kali's hosts file, point `idp.example.com` at loopback and `sp.example.com` at `172.16.217.1`, Ubuntu's verified `vmnet8` address. The browser reaches both hosts and carries the SAML messages between them. The servers exchange public metadata files during setup. [Phase 1 preflight results](preflight.md)

Build one Docker image for both roles using `php:8.3-apache-bookworm` and the official SimpleSAMLphp **2.5.6 full release**. Verify the archive SHA-256 during the build and use the same image recipe on both machines. Configure Apache to listen only for HTTPS. Expose SimpleSAMLphp's `public/` directory under `/simplesaml/` and use separate role configurations and certificate mounts. On the SP, map the two clean service URLs to their PHP entry points and serve the shared stylesheet. Confirm Apache's configuration and the PHP extensions required by SimpleSAMLphp before testing the flow. [SimpleSAMLphp release](https://simplesamlphp.org/download/) · [Installation and PHP requirements](https://simplesamlphp.org/docs/2.5/simplesamlphp-install.html)

| Planned location | Contents |
| --- | --- |
| `README.md` | Ubuntu and Kali prerequisites, role startup, hostname and CA setup, metadata exchange, clean-install walkthrough, and troubleshooting |
| `Dockerfile` and `deploy/` | Shared image, HTTPS virtual hosts, role configuration templates, and documented build and run commands |
| `app/` | Two PHP entry points, shared authenticated view, and one stylesheet |
| `scripts/` | Local certificate setup and fingerprint verification |
| `metadata/` | Public IdP and SP XML exports from the verified demo, with instructions for regenerating the peer imports on a fresh install |
| `.local/` | Git-ignored local certificates and private keys, demo credentials, and generated runtime configuration |

Generate fresh certificate material for a clean setup and export matching metadata from that deployment. The checked-in public XML files document the demonstrated federation. A clean installation builds its trust from its own exports. Keep private keys, the CA private key, raw browser traces, credentials, and local configuration out of the repository and Docker image.

## 3. Protocol specification

Use SP-initiated SAML 2.0 Web Browser SSO. The AuthnRequest travels using HTTP-Redirect and requests an HTTP-POST response. Use the IdP's advertised Redirect SSO endpoint and the SP's advertised POST Assertion Consumer Service (ACS). Both are HTTPS. Record the actual endpoint paths from the generated metadata.

```mermaid
sequenceDiagram
  participant B as Firefox on Kali
  participant SP as SP on Ubuntu
  participant IdP as IdP on Kali
  B->>SP: HTTPS GET /service1
  SP-->>B: Redirect with AuthnRequest and RelayState
  B->>IdP: HTTPS GET to the SSO endpoint
  IdP-->>B: Login form
  B->>IdP: HTTPS login form submission
  IdP-->>B: Auto-submit form with signed SAML Response
  B->>SP: HTTPS POST to the ACS
  SP->>SP: Validate Response and assertion, then establish SP session
  SP-->>B: Return to /service1
  B->>SP: HTTPS GET /service1 with SP session cookie
  SP-->>B: Service A and signed-in identity
  B->>SP: HTTPS GET /service2 with the same SP session cookie
  SP-->>B: Service B and the same identity
```

| Message | Fields to document from the trace |
| --- | --- |
| `AuthnRequest` | Request ID and time, SP issuer, IdP destination, ACS URL or index, requested response binding, and accompanying `RelayState` |
| `Response` | IdP issuer, SP ACS destination, `InResponseTo` matching the request, success status, and the Response XML signature |
| `Assertion` | Issuer, subject, authentication statement, audience `https://sp.example.com`, validity timestamps, `uid` and `mail` attributes, and the assertion XML signature |

In V1, the request is unsigned and the IdP signs both the Response and the assertion. The assertion is available as XML in the browser's decoded POST after TLS terminates. The library's ACS handles signature validation against the IdP certificate in imported metadata, expected issuer, destination and request correlation, audience, and assertion validity before establishing the SP session. Configure the SP to reject unsolicited responses. Use the library's saved request state and fixed return URLs for the two routes. Document the checks observed in the installed version and distinguish the decoded SAML evidence from the separate TLS packet capture. [OASIS SAML core](https://docs.oasis-open.org/security/saml/v2.0/saml-core-2.0-os.pdf) · [OASIS bindings](https://docs.oasis-open.org/security/saml/v2.0/saml-bindings-2.0-os.pdf) · [SP configuration reference](https://simplesamlphp.org/docs/2.5/saml/sp.html)

Once the first login succeeds, the IdP and SP have their own browser sessions. A and B share the same SP authentication source and SP session. The move from A to B is an ordinary authenticated request to the SP, so the browser does not need another SAML exchange.

### Key and certificate responsibilities

| Material | Holder | Purpose |
| --- | --- | --- |
| Lab CA private key and certificate | Private key on Ubuntu, public CA certificate trusted by the Kali browser | Issues the two TLS leaf certificates and lets the browser verify them |
| IdP TLS key and leaf certificate | Kali IdP | HTTPS for `idp.example.com`, with that DNS name in the certificate SAN |
| SP TLS key and leaf certificate | Ubuntu SP | HTTPS for `sp.example.com`, with that DNS name in the certificate SAN |
| IdP SAML key and certificate | Private key on Kali, public certificate in IdP metadata | Signs the Response and assertion. The SP verifies using the imported certificate. |
| SP SAML key and certificate | Private key on Ubuntu, public certificate in SP metadata | Published and imported in V1. V2 uses it for request signing and assertion decryption. |

Generate each role's private keys on the node that uses them. Send the IdP TLS CSR to the lab CA on Ubuntu and return the signed certificate and public CA certificate. Use the same local host–guest transfer path for public metadata. Verify certificate fingerprints against the local exports before importing them. Keep existing keys for ordinary restarts. If keys are deliberately regenerated, re-export and re-import the corresponding metadata before resuming sign-in.

## 4. V1 implementation phases

Keep the 8–12 hour V1 budget and complete each phase's check before using its output in the next phase. Record the setup steps in the README as they pass. Prove federation with SimpleSAMLphp's built-in SP test page before implementing the service UI so there is a working SAML round trip to compare against if either service page has a problem.

### Phase 1 — Preflight and deployment decisions (1 hour)

- Confirm VMware NAT connectivity in both directions and check the planned HTTPS bindings. Check Docker daemon access from each machine's normal terminal. Record the available tools and port conflicts in the preflight notes. [Phase 1 preflight results](preflight.md) · [Installing Docker on Kali](https://www.kali.org/docs/containers/installing-docker-on-kali/)
- Set up a dedicated Firefox demo profile with SAML-tracer. Confirm Wireshark can capture Kali's `lo` and VMware-facing interfaces. Verify that Ubuntu and Kali clocks agree before testing SAML timestamps.
- Review the sequence and key table before deploying. Record the verified host addresses, canonical hostnames, entity IDs, and service routes. Confirm that Kali resolves both names to the intended addresses. Open the submission form and check its fields, access, and cutoff.

**The phase is complete when** both environments are ready to build the image and the report has a draft protocol and deployment diagram.

### Phase 2 — Shared container and role layout (1–1½ hours)

- Build the shared Apache/PHP and SimpleSAMLphp image on Ubuntu and Kali. Set the role configuration paths, HTTPS `baseurlpath` values, certificate mount paths, and local PHP-backed sessions with secure, host-scoped cookies.
- Define the SP route mappings and a read-only application mount for `app/`. Phase 5 can add the pages through this mount using the same image and server configuration.

**The phase is complete when** the same image builds on both machines and the PHP extension checks pass. Check both Apache role configurations after mounting their certificates in Phase 3.

### Phase 3 — Certificates and HTTPS (1–1½ hours)

- Generate the lab CA, two hostname-specific TLS certificates, and two separate SAML key pairs using the key responsibilities above. Mount each role's private material on its own node and trust the public lab CA in Kali Firefox.
- Run Apache's syntax check with each role's TLS files mounted. Start both HTTPS endpoints using their final names and bindings. Confirm the distinct certificates. Both machines already run nginx on port 80, so add a project-hostname-only redirect on each machine to its canonical HTTPS URL. Validate and reload nginx, then verify the redirect for each hostname before configuring metadata. Keep the Kali IdP's container published on loopback port 8443 because Kali's existing nginx also listens on port 443.

**The phase is complete when** both HTTPS endpoints load without certificate exceptions and plain HTTP redirects to the corresponding HTTPS endpoint on both hosts.

### Phase 4 — Federation and first SAML login (1–1½ hours)

- Enable the IdP on Kali with `exampleauth:UserPass` and two fictional accounts with different `uid` and `mail` values. Explicitly sign both Response and assertion with the IdP SAML key. On Ubuntu configure one `saml:SP` source named `project-sp` pinned to `https://idp.example.com`, with a POST ACS, `WantAssertionsSigned`, and unsolicited responses disabled. Use the built-in login and ACS. [IdP quickstart](https://simplesamlphp.org/docs/2.5/simplesamlphp-idp.html) · [IdP signing options](https://simplesamlphp.org/docs/2.5/simplesamlphp-reference-idp-hosted.html) · [SP options](https://simplesamlphp.org/docs/2.5/saml/sp.html)
- Export both entities' XML metadata from SimpleSAMLphp. Check that the IdP export includes the entity ID, Redirect SSO URL, and signing certificate. Check that the SP export includes the entity ID, POST ACS URL, and SP SAML certificate. Convert the approved XML with the built-in converter and import the IdP on the SP as `saml20-idp-remote.php` and the SP on the IdP as `saml20-sp-remote.php`. Confirm both trust entries use the SAML certificates. [Metadata exchange guide](https://simplesamlphp.org/docs/2.5/simplesamlphp-sp.html#exchange-metadata-with-the-idp)
- Start an SP-initiated login from SimpleSAMLphp's built-in authentication source test page using `project-sp`.

**The phase is complete when** the request reaches the intended IdP, the signed Response reaches the configured ACS, and the built-in SP test page shows the expected `uid` and `mail` after login.

### Phase 5 — Protected services and shared UI (1–1½ hours)

- Build `/service1` first and reuse its authenticated view and stylesheet for `/service2`. Each entry point selects its service context, calls `requireAuth()` on `project-sp` before rendering, and uses its own fixed HTTPS return URL. Read `uid` and `mail` from `getAttributes()` and the verified IdP from `getAuthData('saml:sp:IdP')`. Escape displayed values and mark authenticated HTML `Cache-Control: no-store`. [SP application API](https://simplesamlphp.org/docs/2.5/simplesamlphp-sp-api.html)
- Use Project 1 as the design reference. Include a compact heading, Service A and Service B links with a visible active state, and a signed-in panel showing username, email, and identity provider. Give each service a distinct title and one sentence of service content. Use a responsive layout, readable typography, visible keyboard focus, and real links so the URL change is clear in the demo.

**The phase is complete when** each route requires login in its own clean session and an A-to-B visit in one session reuses the original SP login without another SAML exchange.

### Phase 6 — Acceptance tests and evidence (1½–2 hours)

Run the matrix below against the finished V1 deployment. Use a temporary SP configuration for the certificate mismatch check. Restore the verified configuration and repeat the one-login flow before capturing the final evidence.

| Check | Expected result and evidence |
| --- | --- |
| HTTPS only | Firefox opens both hosts without certificate exceptions. Each hostname presents its own TLS leaf certificate. Plain HTTP for each project hostname redirects to its canonical HTTPS URL. |
| Both routes protected | In separate clean sessions, start directly at A and B. Each prompts for IdP login and returns to the route originally requested. An incorrect test password does not open either service. |
| Both accounts work | Start a fresh session for each account. The two accounts show their respective usernames and email addresses on both pages. |
| Single sign-on | In one fresh session, record A → IdP login → A → B. Keep the browser network log. It shows the first Redirect/POST exchange and a subsequent authenticated request to B without a new IdP round trip. |
| SAML trace | Capture decoded AuthnRequest and Response views. Label issuer, request ID and `InResponseTo`, audience, validity timestamps, released attributes, and the Response and assertion `ds:Signature` elements. |
| Metadata trust | In a temporary local SP configuration, substitute a different lab certificate for the IdP signing certificate. A fresh sign-in fails before a service page is granted. Restore the imported certificate and verify a fresh sign-in succeeds. Explain how entity ID and endpoint mismatches affect lookup, routing, or acceptance. |
| TLS packet capture | Capture Kali loopback for browser-to-IdP traffic and the Kali NAT interface for browser-to-SP traffic. Start the capture before a fresh page load. Capture TLS handshakes and encrypted records for both connections without loading TLS session keys into Wireshark. |

Use fictional accounts in all figures. Crop or redact passwords, cookie values, and full reusable assertion payloads while keeping the relevant fields legible. Save a figure caption as soon as each screenshot is captured. [SAML-tracer](https://addons.mozilla.org/en-US/firefox/addon/saml-tracer/) · [Wireshark capture interfaces](https://www.wireshark.org/docs/wsug_html_chunked/ChCapCaptureOptions.html)

**The phase is complete when** the restored setup passes the complete demo and every required screenshot has a caption that states what it proves.

### Phase 7 — Clean setup, report, and viva (1½–3 hours)

- From a clean checkout, follow the README to build and launch both roles with fresh local material in separate runtime directories. Stop the demo containers while the clean setup uses the same bindings. Redo the metadata exchange and run the one-login test. Restart both clean-install roles with the certificates just generated to verify the setup survives restarts. Restore the verified demo containers and runtime files for the viva rehearsal.
- Prepare the report with the topology and operating systems, protocol sequence and bindings, captured message fields and signatures, key table, metadata trust and mismatch explanation, TLS evidence, A-to-B proof, and the GitHub link. Cite OASIS, the library and tools, any tutorials used, and ChatGPT assistance. Clearly mark which results were demonstrated.
- Publish the deployment files and setup instructions to a GitHub repository the instructor can access. Check the link, export one PDF report up to 100 MB, and verify each required screenshot is readable. Enter your registration number in the course form, upload the PDF, and keep the emailed response copy. [Confirmed form requirements](preflight.md#submission-timing)
- Rehearse the viva from the dedicated Firefox profile with both sites cleared. Start SAML-tracer and Wireshark, open A and log in, open B in the same session, and show the matching identity. Be ready to explain where TLS trust, SAML trust, and the SP session each come from.

**V1 is ready to submit when** both services are protected and demonstrably share a login, the README works from a clean checkout, and the repository, report, and viva demo are ready. Collect the TLS packet evidence in V1 because the base report requires TLS screenshots. It also supports the Wireshark bonus item if V2 is submitted.

## 5. V2 — Bonus configuration and evidence

Start from the verified V1 version only when it is ready well ahead of the deadline, or after submission during the semester break. Keep the submission-ready V1 version available while testing V2.

1. Configure the SP to sign its HTTP-Redirect AuthnRequest with its SAML key using `sign.authnrequest`. Configure the IdP to require and verify the request signature with `validate.authnrequest` and the SP's imported SAML certificate. Update the exported metadata and peer imports to reflect the new signing requirements.
2. Keep the Response and assertion signatures. Enable assertion encryption at the IdP using the SP's encryption certificate from the imported SP metadata. Verify the SP public certificate is advertised for encryption. Use the matching SP private key for decryption and set `assertion.encryption` on the SP to require an encrypted assertion. [SP signing and encryption options](https://simplesamlphp.org/docs/2.5/saml/sp.html) · [IdP configuration for a remote SP](https://simplesamlphp.org/docs/2.5/simplesamlphp-reference-sp-remote.html)
3. Use SAML-tracer to show the Request XML together with the Redirect query's `SigAlg` and `Signature`. Capture the POST Response with `EncryptedAssertion` and `CipherData`. Show the user attributes on the authenticated SP page after decryption. The Redirect signature is carried in the URL query. The assertion signature is inside the encrypted assertion and the outer Response signature is visible in the decoded POST. [OASIS HTTP-Redirect signature rules](https://docs.oasis-open.org/security/saml/v2.0/saml-bindings-2.0-os.pdf#page=17)
4. Repeat the full one-login demo in V2 and confirm the IdP rejects an unsigned request in a controlled local configuration check. Retake the TLS capture during the V2 run for a matching set of evidence. Add the V2 configuration, protocol changes, and bonus figures to the submitted report only after verification. If the V2 evidence is incomplete near the deadline, submit the verified V1 package.
