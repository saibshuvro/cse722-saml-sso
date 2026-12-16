# Phase 1 — Preflight and deployment decisions

Checks run on December 16, 2026. The addresses below are the current VMware NAT assignments.

## Lab topology

```mermaid
flowchart LR
  subgraph Kali["Kali VM · eth0 172.16.217.130"]
    B["Firefox"]
    I["IdP · Kali loopback TCP 8443"]
    B -->|HTTPS to idp.example.com:8443| I
  end
  subgraph Ubuntu["Ubuntu host · vmnet8 172.16.217.1"]
    S["SP · TCP 443 · Service A and Service B"]
  end
  B -->|HTTPS over VMware NAT to sp.example.com| S
```

| Setting | Value |
| --- | --- |
| IdP entity ID | `https://idp.example.com` |
| IdP browser origin and host binding | `https://idp.example.com:8443` on Kali `127.0.0.1:8443` |
| SP entity ID and browser origin | `https://sp.example.com` on Ubuntu `172.16.217.1:443` |
| Service A and B routes | `https://sp.example.com/service1` and `https://sp.example.com/service2` |

Firefox sends the SP's Redirect AuthnRequest to the IdP and posts the IdP's signed Response to the ACS. The two service routes then share one Ubuntu SP session. Use the [draft sequence and message fields](implementation-plan.md#3-protocol-specification) and [key and certificate table](implementation-plan.md#key-and-certificate-responsibilities) as the report starting point.

The optional port in the IdP's browser URL is part of its HTTPS endpoint. Keep `https://idp.example.com` as the exact entity ID in SAML messages and metadata.

## Verified checks

| Check | Result |
| --- | --- |
| VMware NAT | Ubuntu `vmnet8` is `172.16.217.1/24` and Kali `eth0` is `172.16.217.130/24`. ICMP reached each machine from the other. VMware Tools is running in Kali. |
| Ubuntu Docker and clock | Docker Engine `29.10.1` and Docker Compose `v5.8.1` are available. Ubuntu reports NTP synchronization. |
| Kali Docker, clock, and tools | Docker Engine `28.5.2+dfsg4` responds through `sudo docker`. Use that invocation on Kali. Kali reports NTP synchronization and displays UTC time consistent with Ubuntu. Firefox ESR, Wireshark, and `dumpcap` are installed. |
| Kali hostname resolution | Kali's `/etc/hosts` maps `idp.example.com` to `127.0.0.1` and `sp.example.com` to `172.16.217.1`. Both entries passed `getent -s files hosts`. |
| HTTPS port selection | Ubuntu TCP 443 and Kali TCP 8443 are free. Kali's existing nginx serves TCP 443, so publish the IdP as `127.0.0.1:8443:443`. |
| HTTP behavior | From Kali, nginx returns HTTP 200 on plain HTTP for both project hostnames. Phase 3 will add named redirects to the canonical HTTPS URLs. [nginx virtual-host selection](https://nginx.org/en/docs/http/server_names.html) |
| Build-source reachability | Ubuntu verified that Docker publishes `php:8.3-apache-bookworm` for `linux/amd64` and received HTTP 200 for the pinned SimpleSAMLphp 2.5.6 release archive. |
| Kali capture interfaces | Unprivileged `dumpcap` captured 6 test ICMP packets on `lo` and 12 on `eth0` without drops. This verifies the interfaces for the later TLS capture. |
| Firefox demo profile | `CSE722-Demo` is installed on Kali Firefox ESR. The browser confirmed SAML-tracer was installed from Mozilla's add-on listing. Start the profile with `firefox-esr --no-remote -P CSE722-Demo`. [SAML-tracer](https://addons.mozilla.org/en-US/firefox/addon/saml-tracer/) |
| Submission form | The signed-in view confirms a required registration-number field and an upload of one PDF report, up to 100 MB. Enter your one registration number for the registered solo group. The form says it emails a copy of the response. [Assignment PDF](<../CSE722 Project 2.pdf>) · [Submission form](https://forms.gle/u8n9CpvoYBn5K2vc9) |

## Kali setup for this lab

Use `sudo docker info --format '{{.ServerVersion}}'` to verify guest Docker access. On a new Kali setup, add the following entries in its hosts file and verify them with `getent -s files hosts idp.example.com sp.example.com`. [Docker on Kali](https://www.kali.org/docs/containers/installing-docker-on-kali/)

```text
127.0.0.1      idp.example.com
172.16.217.1   sp.example.com
```

## Submission timing

The assignment gives January 1, 2027 as the deadline. The confirmed portion of the form does not specify a cutoff time. Use December 31, 2026 as the submission target and include the GitHub repository link in the PDF report. [Assignment PDF](<../CSE722 Project 2.pdf>) · [Submission form](https://forms.gle/u8n9CpvoYBn5K2vc9)
