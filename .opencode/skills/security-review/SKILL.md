---
name: security-review
description: "Use when reviewing a diff, a ticket, a spec, or a pull request for Nùdutin. Checks authentication, authorization, tenant isolation, payments, webhooks, uploads, PII, logs, secrets, dependencies, and negative tests against docs/security-checklist.md and ADR-022. Blocks merge on unresolved risk."
---

# Security review

Review the change as a security engineer, not as a style reviewer. The goal is
to find what an attacker could do, prove it or rule it out, and block the merge
until the risk is handled.

## Inputs

- The diff or the files changed since the agreed base.
- The ticket's security section.
- `docs/security-checklist.md`, `docs/annexes/owasp-mitigations-v1.md`,
  ADR-007, ADR-007a, ADR-007b and ADR-022.
- The tests added by the change.
- The data model and the routes touched.

## Method

1. **Map the surface.** List the entry points: HTTP routes, webhooks, uploads,
   jobs, commands, admin pages, OAuth callbacks. For each, name the actor and
   the data it can reach.
2. **Check authorization.** Every write needs a Policy or Gate. Check tenant
   isolation: a restaurateur must not read or write another restaurant's data,
   a client must not read another client's order, an admin action must be
   logged.
3. **Check input and output.** Validation exists, mass assignment is
   controlled, errors do not leak internals, output is escaped, no open
   redirect, no unsafe HTML.
4. **Check money.** Amount and currency are computed server-side, the
   merchant reference is unique, the webhook signature is verified, the event
   is idempotent, replay is rejected, the final status is fetched from the
   provider, refunds are authorized and logged, no card data is stored.
5. **Check files.** MIME and size are verified, storage is outside public,
   images are re-encoded, filenames are sanitized, SVG is blocked or sanitized.
6. **Check PII and logs.** No password, token, secret, card data or
   unnecessary phone/email in logs. Retention and access are defined.
7. **Check the process.** The ticket has a security section, negative tests
   are present, `pnpm check:security` and `pnpm check:ci` pass, the CHANGELOG
   mentions security changes.
8. **Run or inspect the negative tests.** If a test is missing, write the
   scenario in the review and block. Do not accept "tested manually" without
   evidence.

## Output

Write findings by severity:

- **Bloquant** : exploitable now, data leak, payment fraud, privilege
  escalation, missing authorization, secret committed.
- **Élevé** : likely exploitable with setup, missing rate limit on a sensitive
  route, weak webhook validation, PII in logs.
- **Moyen** : defense in depth missing, unclear retention, weak error message.
- **Faible** : hardening suggestion.

For each finding: file and line, scenario, impact, proof or test, and the fix.
If there is no finding, say so explicitly and list what was checked. Never
write "looks good" without the checked surface.

## Rules

- The checklist is the source of truth. Do not invent a different policy.
- A missing negative test is a finding, even if the code looks correct.
- A secret in the diff is always blocking, even in a test or a fixture.
- A payment or webhook change without signature, idempotency and replay tests
  is blocking.
- Do not modify code during the review unless the user asks for a fix. Report
  first.
