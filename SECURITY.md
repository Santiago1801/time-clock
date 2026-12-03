# Security Policy

## Supported versions

Only the latest commit on `master` receives security fixes.

## Reporting a vulnerability

Please **do not open a public issue** for security problems.

Report it privately through GitHub: **Security → Report a vulnerability** on this repository. Include:

- A description of the issue and its impact
- Steps to reproduce or a proof of concept
- Affected version or commit

You can expect an initial response within 7 days. Please allow time for a fix before any public disclosure.

## Scope

This package handles employee time tracking, so the following are especially relevant:

- Bypassing device enrollment, PIN verification, or lockout
- Recording punches with client-controlled timestamps
- Modifying or deleting punch events or adjustments
- Privilege escalation to the admin ability or self-adjustment of punches
