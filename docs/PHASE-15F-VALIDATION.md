# Phase 15F — Internal Workflow Refinement

**Status: COMPLETE for authorized local development.** Phase 15E remains **PARTIAL** pending genuine Android Chrome and iOS Safari native PDF rendering. Phase 15F is local development of the combined candidate. Phase 14H remains deferred. Phase 15G requires separate authorization.

## Logout, session and PDF evidence

The checked-out candidate and local production tag `v1.3.0-workflow` started with the same logout controller. GET/POST login use `guest:web`. Login rate-limits credential attempts, requires an active internal user, uses the web guard without remember-me, regenerates the session, and redirects to Dashboard. The application may record an intended URL on an anonymous protected request. Login uses a named redirect and logout flushes the session. The shell has a POST Keluar form with `@csrf` and a pending button. Laravel's web stack validates CSRF. There is no GET logout, arbitrary redirect, service worker, or client-side router. Role and resource gates continue to apply on authenticated routes.

POST logout records an audit event, logs out the web guard, invalidates the session, regenerates the CSRF token, and redirects to the named `home` route. The previous control flow allowed a database exception from the logout audit insert to interrupt the redirect after cleanup. The controller now reports a database exception from that audit insert and continues logout using the existing cleanup. An isolated SQLite test rejected the audit insert and verified the exception report, guest state, and Beranda redirect. If the backing session store itself is unavailable, successful persistence and invalidation still depend on that store. The guard clears any applicable remember-me state through Laravel's existing logout implementation.

The stakeholder symptom was not reproduced by fresh guarded HTTP before the change. Four active synthetic accounts (Admin Prodi, Kaprodi, Admin Fakultas, LPMPP) used real CSRF tokens and POST. Beranda opened after the 302. The session and original cookie failed to authorize fresh private requests. GET logout returned 405. Incorrect CSRF returned 419 and the session still authorized a subsequent protected request before valid logout. The before-change dashboard header was `no-cache, private`. The missing `no-store` rule was a confirmed protection gap. Its relationship to the reported production navigation is unverified. Hosted cookie and proxy configuration, session store behavior, stale browser history, CSRF failure and unsuccessful POST remain unverified production hypotheses.

### Cache policy and coverage

`PreventProtectedHtmlCaching` sends `Cache-Control: private, no-store` on `text/html` responses from both `auth:web` groups in `routes/web.php`. Coverage is `GET /admin` and HTML responses to `POST /logout`, Admin Prodi `/admin/*`, Kaprodi `/kaprodi/*`, Faculty Admin `/faculty-admin/*`, LPMPP `/university-admin/*`, and shared internal notification, document repository, curriculum history, internal PDF and RPS viewer, Monev cycle and Monev report routes. The guarded route inventory contains 97 entries with this middleware (42 admin, six Kaprodi, six Faculty Admin, 22 LPMPP, 20 internal and one logout). This covers protected HTML for dashboards, academic editing and review, document management and related pages. Public and static routes retain their own cache policy. Streaming and attachment responses retain their existing headers.

The shared authenticated shell makes a retained page inert and hides its body on persisted `pagehide`. A persisted `pageshow` reloads the same URL and goes through normal server authorization. The login and public layouts do not enable this handler. No session-check endpoint or browser history rewriting is required. A browser can retain pixels or downloaded bytes, and an already-open tab can still display its previously loaded content until it navigates or reloads. Fresh requests still require valid server authorization. Browser history observations and synthetic persisted-event coverage are reported separately below.

Guarded HTTP used disposable filesystem sessions, cache, isolated SQLite, private disks, and synthetic PDFs. It checked successful POST, failure on the wrong verb and token, direct protected access, fresh and old-cookie denial, independent HEAD and Range checks including an expired isolated session, viewer HTML, inline bytes, downloads, cross-Prodi/cross-role policies, and public current/history PDFs and RPS after logout. A 10 MiB public RPS retained its complete source hash. Application defaults and the development configuration use database sessions, with cookie path `/`, optional domain/secure settings, HttpOnly by default and SameSite Lax. Hosted effective cookie, proxy, session and cache settings remain a release check.

## Mandatory Tahun Berlaku

The shared rule accepts a whole numeric value in the existing positive range 1 to 65,535. Initial creation and Draft or Revisi metadata edits enforce it in the Form Request and again in the transaction. The Indonesian labels, help, and field errors are accessible. Tahun Perbaikan remains a separate field. Same-year versions, lineage, and Monev's ratification-based persisted schedule have their existing semantics.

The update confirmation makes Tahun Berlaku explicit. A valid source value is prefilled and can be edited. A request omitting the field can inherit that valid value under the source lock. A legacy missing or invalid source requires an explicit valid year for the new draft. Validation runs before any destination record or private-file copy. The source, semester hierarchy, course snapshots, ordinary PDFs and independently owned RPS retain their existing cloning behavior.

Submission readiness, Kaprodi approval, and LPMPP publication check the persisted value under workflow locks. Draft and Revisi remain accessible for authorized correction. A legacy Submitted version can be returned for revision with a reason. For an Approved version without a valid year, LPMPP sees the blocker and retains the approval evidence. There is no existing authorized Approved-to-Revisi transition. The process owner must decide how to handle that historical case. Published and Archived reads continue and display a missing-value state without fabricated evidence. The signed-off Monev, publication, and RPS requirements continue to apply.

The database column remains nullable `UNSIGNED SMALLINT` where the engine supports that type. There is no migration or backfill. Direct database writes can still store values that the application would reject. A future constraint requires authorized remediation, data evidence, and engine verification. Read-only development inventory found nine curricula across all six statuses, with zero missing or out-of-range years. Isolated fixtures explicitly tested those legacy conditions.

## Semester workspace

Admin Prodi's sidebar and mobile drawer show **Semester** with an active state on its workspace and version-specific semester pages. GET `/admin/semester` (`admin.semesters.workspace`) uses the same scope and conflict checks as Kurikulum. The actual semester pages remain under `admin.curricula.semesters.*`.

| Authorized workspace state | Outcome |
| --- | --- |
| Exactly one Draft or Revisi | Reuse the editable version-specific semester list. |
| Exactly one Submitted or Approved | Reuse the read-only list and explain review or publication. |
| Published with no unfinished version | Read-only with guidance to Perbarui Kurikulum. |
| No history | Empty state and authorized initial-creation link. |
| Conflicting unfinished or published versions, or unknown legacy statuses | Explicit LPMPP guidance and link to scoped history. |
| Archived-only history | Scoped links to read-only historical semester lists with LPMPP guidance. |

Explicit historical links still pass the curriculum/Prodi policy. Mutations reuse existing requests and services, reload actor, parent, and curriculum at the transaction boundary, and obey existing editability, occupied-semester, assignment, and RPS rules. The Prodi lock now precedes the curriculum lock for metadata edits, review actions, and semester mutations, matching existing submit, publish, and clone ordering.

## Validation

| Check | Evidence |
| --- | --- |
| Targeted Phase 15F regression | 22 tests, 310 assertions. |
| Focused workflow, authorization, viewer, Semester, RPS, Monev regression | 304 tests, 4,036 assertions. |
| Full PHPUnit regression | 933 tests, 11,424 assertions, zero failures, errors, warnings, skips or incomplete tests. Phase 15E baseline was 917 tests and 11,172 assertions. |
| SQLite | PHPUnit used in-memory SQLite. Guarded HTTP/browser used disposable SQLite, 27 migrations and 29 tables. |
| MySQL and MariaDB | Engine runs used private loopback server instances and validated 27 migrations and 29 tables. MySQL 8.0.30 via Laravel MySQL and MariaDB 10.11.19 via Laravel MariaDB and MySQL each passed all 12 contention scenarios. |
| Laravel Pint / whitespace | Passed. |
| Vite production build | Passed with the existing optional optimized-font fallback warning. Dependencies were not changed. |

The isolated engine harness verified independent connections actually blocked on the Study Program row through `information_schema.innodb_trx`. Phase 15F scenarios cover year edit against submission, approval and publication, semester edit against submission, an update race with explicit years from a missing-year source, and concurrent initial creation. The harness also checks that a missing year creates neither a destination record nor private files. Phase 15D's six RPS races were replayed, including upload/upload, replacement against submission/publication/cloning, removal versus cloning, and assignment deletion versus upload. The repeat using the original disposable MySQL port was blocked by a port collision. The retry on a different loopback port verified the server version, data directory, and all 12 lock waits. The year checks and independent RPS file checks passed. Upgrade rollback/replay, partial DDL retry and fault-injected deadlock retry were separate from the observed lock waits.

### Guarded browser QA

Desktop Chrome 159.0.8154.58 and Firefox 146.0.1 each completed the real topbar logout journey for Admin Prodi at 360 px, Kaprodi at 1024 px, and Faculty Admin and LPMPP at 1440 px. In Chrome the recorded request was POST and the recorded redirect was 302 to `/` for each role. Both browsers returned to Beranda, reopened an authorized protected page on Back before logout, reached Login on Back after logout, and returned to Beranda on Forward. Refresh, direct detail/viewer navigation, a second tab reloading its protected page, and a fresh private Range request all respected logout. The public viewer still opened.

Neither desktop run recorded a trusted persisted `pageshow` for a protected page. A separate synthetic event in each real browser verified that the shell became inert and hidden and then performed an actual authorized reload. This tests the handler's branch without claiming the browser retained a protected page.

Chrome and Firefox passed the Semester journeys for Draft, Revisi, Submitted, Approved, Published, Archived, empty and conflicting histories. The mobile drawer and desktop sidebar showed the active label. Tab displayed a visible focus outline and Enter opened the destination in Chrome. Browser forms rejected empty year natively and returned accessible server feedback when native validation was bypassed for QA. The synthetic legacy source stayed missing after a draft was cloned with a valid year. Review and publication showed their blockers. The read-only course links retained the version-specific RPS relationship. The checked pages fit the 360, 1024 and 1440 px widths.

Interruptions and retries were recorded separately. One HTTP run attempted to reuse the PHPUnit storage root and the guard rejected an aliased/disappearing path during test teardown. The retry used separate roots. The initial focused regression exposed fixtures that previously used an optional year. Positive fixtures now provide one and distinct legacy coverage still explicitly uses null. An earlier Chrome clone assertion sampled the next document before the editor rendered. The fresh-fixture retry waited for navigation. Firefox exposed actual 10 px dashboard overflow at 360 px from the flex avatar sizing. Giving the avatar an explicit width resolved the overflow on the retried journey.

### Development integrity

The preflight used SQLite with `mode=ro&immutable=1` and no journal sidecars. Physical SHA-256 at entry was `3774cf60452ac33e47bb3b772a750cc504267e796b47b2917674159f536eb305`, distinct from the recorded Phase 15E entry fingerprint. The comparison uses the actual Phase 15F starting state. The after snapshot exactly matched the physical SHA-256, schema, all 19 development table fingerprints, 35 private documents, six other private files, and two quarantined files. SQLite integrity and foreign-key checks passed before and after. The testing-best-practices skill was unavailable, so the existing authorized PHPUnit conventions were used. PHPUnit refuses cached configuration or a non-memory database. Guarded browser and console runs confine database, cache, storage, sessions, logs, and bootstrap caches. All Phase 15F QA endpoints were stopped. The two remaining MySQL listeners were confirmed against their disposable data directories and shut down with mysqladmin. Evidence and the full change inventory (`files-changed.txt`) are under ignored `storage/logs/phase15f/`.

## Release handoff

- Verify genuine Android Chrome and iOS Safari in-page PDF rendering. Phase 15E stays PARTIAL.
- Revalidate the optional Multiplex advisory in Phase 15G and verify effective cPanel PHP and proxy upload limits.
- Resolve ambiguous historical document classifications, records with missing physical bytes, emergency historical document withdrawal policy, and institutional RPS draft retention.
- Obtain a disposition for restricted historical academic cases, especially an Approved record with no valid Tahun Berlaku.
- Verify actual production logout behavior and role-based smoke journeys, and collect production scheduled-run evidence during separately approved release validation.
- Rehearse the combined Phase 14 and 15 upgrade and recovery from the actual production tag in a disposable environment. Phase 14H remains deferred. Phase 15F has no standalone production release.

Production access, migration and deployment are prohibited for this phase. The starting working tree was clean. The changes remain uncommitted on `phase15f-internal-workflow-refinement`. The scope includes authentication, protected HTML, curriculum and semester services and views, tests, and the canonical workflow and release documents. Phase 15G starts only after explicit approval.
