# Security notes

A full security audit was completed across v2.3.8–v2.3.10. All findings are closed **except**
one, which is deferred deliberately, not overlooked.

## Open: Content-Security-Policy (M-1, partial)

`SecurityHeadersSubscriber` already sends the part of the policy that does not touch scripts or styles
(`frame-ancestors`, `base-uri`). The `script-src`/`style-src` part is not yet implemented. It was deferred because three
frontend libraries have non-trivial requirements under CSP that need separate validation before
the header can be turned on:

- **Symfony UX Live Components** — may require `'unsafe-eval'` or nonces for the
  component/morphdom scripts.
- **Quill** (rich-text editor) — typically needs `'unsafe-inline'` in `style-src` for its dynamic
  styles; the alternative is `'nonce-…'`.
- **TomSelect** (autocomplete widget) — may inject inline styles.

### Before implementing CSP

1. Audit blocked-by-CSP errors in DevTools Console using a `Content-Security-Policy-Report-Only`
   policy first.
2. Add the header in `report-only` mode first, in `docker/Caddyfile`, `dist/Caddyfile`, and
   `public/.htaccess` (for Plesk/Apache deployments).
3. Evaluate whether nonces are viable (Symfony's Twig `csp_nonce()`) or whether hashes are needed
   instead.
4. Only switch to the enforcing header once there are no violations.
5. Document the change in `CHANGELOG.md` under `### Security`.

## Closed findings (for reference — no action needed)

| ID | Finding | Fixed in |
|---|---|---|
| S-1 | XSS via `exceptional_circumstances`/`raw` Twig filter | v2.3.8 |
| A-1 | Password policy ≥12 characters | v2.3.9 |
| A-2 | Timing attack on password reset | v2.3.9 |
| A-3 | Incomplete email uniqueness check | v2.3.9 |
| M-1 | HSTS, X-Content-Type-Options, Referrer-Policy, Permissions-Policy | v2.3.9 |
| M-2 | Information oracle in family/cycle filters | v2.3.10 |
| B-1..B-5 | Accessibility findings | v2.3.9 |

### December 2026 audit

| ID | Finding | Regression tests (`tests/Integration/Security/`) |
|---|---|---|
| T-1 | Students of another centre reachable by UUID (view, edit, delete) | `TenantIsolationTest` |
| T-2 | Teachers of another centre accepted as tutor/liaison; assignment import matched namesakes anywhere | `TenantIsolationTest` |
| T-3 | Live Components did not re-check access on AJAX requests; centre settings writable in another centre | `LiveComponentAuthorizationTest` |
| T-4 | A liaison could move a position to a company that is not theirs | `TenantIsolationTest` |
| C-1 | Deactivated accounts kept their open session | `AccountSecurityTest` |
| C-2 | Reset/verification tokens stored in plain text | `AccountSecurityTest` |
| C-3 | Changing the profile email did not ask for the current password | `AccountSecurityTest` |
| C-4 | Passwords set from Administration skipped `PasswordPolicy` | `AccountSecurityTest` |
| W-1 | Formula injection in `XlsxExporter`; world-readable temp files | `AccountSecurityTest` |
| W-2 | Open redirect through control characters in the student profile `return` | `AccountSecurityTest` |
| W-3 | Clickjacking (`X-Frame-Options`, `frame-ancestors`, `base-uri`) | `AccountSecurityTest` |

Known and **open by design until decided**: `Worker` is shared by all centres (its `nationalIdNumber` is
unique application-wide), so linking an existing DNI/NIE reveals that person's name, work email and phone,
and edits are seen by every centre. Fixing it needs a migration to per-centre workers.

## Rules that keep these closed

- **Live Components**: `mount()` does **not** run on AJAX requests, and the signed props of an old page stay
  valid forever. Any component that is not public to every teacher needs its access check in a
  `#[PostHydrate]` method (see `StudentListComponent::authorize()`).
- **Ids from the browser** are always resolved *inside* the centre (`TeacherRepository::findByCentreAndId()`,
  `StudentRepository::isInCentre()`…), never with a bare `findById()`.
- **Return URLs** go through `App\Http\LocalPath::orNull()`.
- **Spreadsheets** are written with `XlsxExporter::textRow()`, never `Row::fromValues()`.

When doing security-relevant work, treat CSP and the shared workers as the known gaps — not as something
nobody noticed.
