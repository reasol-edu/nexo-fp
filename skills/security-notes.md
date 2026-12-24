# Security notes

A full security audit was completed across v2.3.8–v2.3.10. All findings are closed **except**
one, which is deferred deliberately, not overlooked.

## Open: Content-Security-Policy (M-1, partial)

`SecurityHeadersSubscriber` enforces `frame-ancestors` and `base-uri`, and sends the full policy
(`App\Security\ContentSecurityPolicy`: per-request nonce, `strict-dynamic`, no other origins except the Mercure hub) as
`Content-Security-Policy-Report-Only`. Browsers block nothing and report to `/csp-report`, which logs on the `csp`
channel (in production, stderr) without query strings.

### To make it binding

1. Check the `csp` log of a real installation over a few weeks of use. Reports whose source is a browser extension are
   noise.
2. In `SecurityHeadersSubscriber`, send `ContentSecurityPolicy::header()` as `Content-Security-Policy`, replacing the
   short one. Do not set it in the web servers: they cannot know the nonce.
3. Document the change in `CHANGELOG.md` under `### Security`.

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

`Worker` belongs to one centre (`Version20261224000100`); before, linking an existing DNI/NIE revealed the data
another centre had stored. `Company::addWorker()` sets the centre and rejects workers of another one, and the
lookup by document is `WorkerRepository::findByCentreAndNationalId()`: never search across centres.

## Rules that keep these closed

- **Live Components**: `mount()` does **not** run on AJAX requests, and the signed props of an old page stay
  valid forever. Any component that is not public to every teacher needs its access check in a
  `#[PostHydrate]` method (see `StudentListComponent::authorize()`).
- **Ids from the browser** are always resolved *inside* the centre (`TeacherRepository::findByCentreAndId()`,
  `StudentRepository::isInCentre()`…), never with a bare `findById()`.
- **Return URLs** go through `App\Http\LocalPath::orNull()`.
- **Spreadsheets** are written with `XlsxExporter::textRow()`, never `Row::fromValues()`.

When doing security-relevant work, treat CSP as the known gap — not as something nobody noticed.
