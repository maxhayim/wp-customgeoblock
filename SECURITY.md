# Security policy

## Supported versions

| Version | Supported |
| ------- | --------- |
| 0.1.x   | Yes       |

## Reporting a vulnerability

Please **do not** open a public issue for security problems.

Report privately through GitHub's **Security → Report a vulnerability** form on
[maxhayim/wp-customgeoblock](https://github.com/maxhayim/wp-customgeoblock/security/advisories/new).
Include the affected version, the steps to reproduce, and the impact you expect.

You can expect an acknowledgement within 7 days. Fixes are released as soon as
practical, and reporters are credited unless they prefer otherwise.

## Scope notes

- Visitor detection (country, language, VPN) is not an authentication mechanism.
  Geographic rules can be bypassed by a determined visitor; that is a documented
  limitation, not a vulnerability.
- Bypassing IP resolution through spoofed headers **from an untrusted peer** is
  in scope: forwarding headers must only be honoured from configured trusted
  proxies or Cloudflare ranges.
- Lockouts of the WordPress dashboard caused by the plugin are in scope.
