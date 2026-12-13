# Phase 15E — Integrated PDF Viewer

**Status: COMPLETE WITH DOCUMENTED LIMITATION.** Local implementation, guarded HTTP, desktop rendering and regression passed. The owner reported 14/14 passes on physical Android Chrome. Genuine iOS Safari is **NOT TESTED — DEVICE UNAVAILABLE** and is deferred under the owner-approved acceptance criteria. [Mobile acceptance record](PHASE-15E-MOBILE-VALIDATION.md)

## Viewer and authorization

One Blade viewer uses existing public and internal layouts. It shows the version, program, faculty, publication status, and recorded years. RPS adds the version-specific course name/code snapshots, semester, and SKS. Ordinary PDFs show the document title and recorded ratification date. Public inline responses use generic PDF filenames. The legacy external curriculum URL remains stored and is never fetched by the viewer.

Beranda links to the same selected ordinary PDF and keeps its six columns, Faculty/Prodi filters, pagination, and persisted Monev dates. Eligible course names and the Lihat RPS action link to the exact assignment's viewer. Private, missing, and ineligible RPS share a neutral unavailable state. Both repositories retain their authorized listings, counts, ordering, filters, and attachment actions. Public SK keeps its generic locked entry and login link. Admin Prodi, Kaprodi, and LPMPP can open viewers from their existing curriculum detail screens. Faculty Admin opens documents from the scoped internal repository.

The public endpoints use effective ordinary-PDF visibility or explicit RPS Public classification and the shared publication, active organization, and ownership conditions. Archived PDFs require published history. RPS must belong to the nested assignment with an eligible semester and, publicly, an active assignment. Internal endpoints use the existing repository policy for active users. Admin Prodi reads its Prodi. Kaprodi reads Submitted, Published, and Archived versions of its Prodi. Faculty Admin reads Published and Archived versions within its active organizational scope. LPMPP has university-wide access. Viewer HTML, content, and attachment endpoints each perform authorization on request. Viewer access performs no academic writes.

The shared viewer returns to a named route. Beranda returns to the table heading, the course catalog and repositories restore their supported filter values and page, and internal detail targets check the role and review policy. Caller-supplied URLs are ignored.

## Route inventory

These route families accept GET and HEAD. The unsuffixed path serves the `.viewer` HTML page, `/content` serves `.content` inline, and `/download` preserves the existing `.download` attachment.

| Family | URL base |
| --- | --- |
| `study-programs.curricula.documents.*` | `/prodi/{studyProgram:slug}/kurikulum/{curriculum}/dokumen/{document}` |
| `study-programs.curricula.rps.*` | `/prodi/{studyProgram:slug}/kurikulum/{curriculum}/mata-kuliah/{curriculumCourse}/rps/{rpsDocument}` |
| `internal.documents.*` | `/internal/kurikulum/{curriculum}/dokumen/{document}` |
| `internal.rps.*` | `/internal/kurikulum/{curriculum}/mata-kuliah/{curriculumCourse}/rps/{rpsDocument}` |

Other authorized attachment paths in the route audit:

| Route | URL | Access |
| --- | --- | --- |
| `admin.curricula.documents.download` | `/admin/kurikulum/{curriculum}/dokumen/{document}/download` | Own-Prodi document management |
| `kaprodi.submissions.documents.download` | `/kaprodi/pengajuan/{curriculum}/dokumen/{document}/download` | Own-Prodi review policy |
| `university-admin.publications.documents.download` | `/university-admin/publikasi-kurikulum/{curriculum}/dokumen/{document}/download` | University publication policy |
| `internal.monev-reports.download` | `/internal/program-studi/{studyProgram}/monev/{obligation}/laporan/{attempt}/berkas/{file}` | Monev report policy |

SK and Monev evidence stay attachment-only. SK could use the same private delivery infrastructure under current authorization, but remains outside the inline scope because of its sensitivity. The documents disk uses local private storage with serving disabled. No direct public storage paths are generated.

## Delivery and unavailable files

- Viewer HTML uses `Cache-Control: no-store, private`, `X-Frame-Options: SAMEORIGIN`, and CSP `frame-src 'self'; frame-ancestors 'self'`. Inline content also uses `Content-Type: application/pdf`, safely generated inline disposition, `Content-Length`, `X-Content-Type-Options: nosniff`, and CSP `frame-ancestors 'self'`. These policies apply to viewer responses. [MDN frame-ancestors](https://developer.mozilla.org/en-US/docs/Web/HTTP/Reference/Headers/Content-Security-Policy/frame-ancestors)
- The delivery service checks the generated owned path against the canonical local document root. It streams from an open file handle and closes it in a finally block, without buffering the PDF in application memory. RPS file size must still match the stored size. HEAD opens and closes the file, returning headers with an empty body. Attachment routes retain their existing disposition and range behavior.
- Every authorized GET with Range, including open-ended, suffix, malformed, unsatisfiable, and multipart forms, receives 200 and the whole PDF with `Accept-Ranges: none`. There is no partial or multipart response and no file-size metadata is added on denial. This is the current native viewer strategy and allows Chrome to render the maximum-size synthetic RPS. Conditional Range support can be reassessed if target-device QA shows a need.
- An authorized missing file returns a 404 viewer with guidance and return navigation, without an iframe or file actions. An Admin Prodi with update permission receives a link to Kelola Dokumen or Edit Mata Kuliah / RPS. The inline endpoint checks storage again and returns 404 if the file vanished. Existing repository metadata remains available under its original authorization. Homepage selection and RPS link availability still require readable local bytes.
- Browser PDF handling is the active rendering boundary. MIME, PDF signature and EOF checks establish file format expectations and cannot establish that an uploaded PDF is malware-free. Keep native browser engines patched. `no-store` does not revoke bytes already delivered to the client.

## Native rendering and fallback

SIMKUR embeds the browser's built-in PDF renderer in a same-origin iframe. Open PDF is usable in a new tab and Download PDF uses the existing attachment route. Both actions and the return link are before the iframe and remain keyboard accessible independently of the PDF renderer. A browser capability flag only describes its PDF support and does not establish that an embedded page drew successfully. [MDN PDF viewer capability](https://developer.mozilla.org/en-US/docs/Web/API/Navigator/pdfViewerEnabled)

Desktop Chrome 159.0.8154.58 rendered the synthetic current curriculum PDF, 10 MiB public RPS, historical RPS and private RPS. Captures show printed synthetic fixture labels inside the native renderer, including `public-rps-1440.png`, `history-rps-1024.png` and `internal-rps-1440.png`. Firefox 146.0.1 rendered the curriculum PDF and 10 MiB RPS in the page at 1440 pixels in `firefox-public-1440.png` and `firefox-rps-1440.png`.

Chrome layout checks at 360, 1024 and 1440 px measured a 698 px iframe content height in a 1000 px viewport and no page-level horizontal overflow for the public viewer and the internal Admin Prodi viewer. The native plugin can scroll the document inside the iframe at narrow widths. Keyboard Tab reached Buka PDF with a solid focus outline. The open fallback created a new same-origin PDF tab. The browser download fallback produced a 10,485,760-byte attachment with the source hash. These screen-width tests used desktop browser binaries.

The physical Android result is recorded in R2. Future iPhone Safari testing should record the exact build, device, input PDF, network result, and in-page observation. If a genuine-device failure is reproduced, assess PDF.js under BR-15-18 before making a viewer change. [Mobile acceptance record](PHASE-15E-MOBILE-VALIDATION.md)

## Local QA

Runtime validation uses synthetic fixtures only. PHPUnit uses SQLite in memory and the guarded HTTP router uses a disposable SQLite copy with its own private disks, cache, sessions, logs, and bootstrap cache paths. The candidate schema is 27 migrations and 29 tables. No migrations or dependency changes were added. The viewer uses the existing access and selection SQL predicates. Phase 15D's MySQL 8.0.30 and MariaDB 10.11.19 (both drivers) contention results are historical.

Guarded HTTP requests verified current and historical PDF/RPS inline GETs and compatible attachments by SHA-256. The synthetic public RPS was exactly 10,485,760 bytes. Authorized HEAD returned an empty body, and ranges returned the full hash for first byte, last byte, suffix, open-ended, invalid, unsatisfiable and multipart forms. A missing payload returned 404. Anonymous and invalid authentication, cross-scope HEAD and Range, and replay of an old cookie after logout yielded no PDF bytes. Authorized internal HTTP checks covered Admin Prodi, Kaprodi, Faculty Admin, and LPMPP.

| Validation | Result |
| --- | --- |
| Final viewer tests | 3 tests, 605 assertions |
| Focused Phase 14/15 and authorization regression | 323 tests, 4,454 assertions |
| Full PHPUnit | 917 tests, 11,172 assertions, zero failures, errors, warnings, skips or incomplete tests |
| Phase 15D baseline | 914 tests, 10,564 assertions |
| Vite production build | Passed. Existing optional Fontaine warning for optimized fallback fonts |
| Laravel Pint and Git whitespace | Passed |

The Chrome journeys covered Beranda, course-name links, historical RPS, repository navigation, unavailable and private RPS, and authorized viewers for all four roles. Chrome recorded the expected unavailable 404 and cross-scope 403 responses. DevTools reported the deliberately blocked external font stylesheet and `net::ERR_ABORTED` document/fetch events, with zero uncaught JavaScript exceptions. Fresh HTTP requests after logout verified old session rejection.

The first HTTP fixture exceeded 10 MiB by two bytes and was regenerated in a fresh disposable run. The first Chrome startup did not expose DevTools. Subsequent Chrome runs corrected the scrollbar measurement and retried attachment activation with user gesture. The first Firefox command-line screenshot timed out, and WebDriver BiDi captured the rendered page on retry. The first full PHPUnit run used a Windows path/cache override incompatible with two isolation tests. The final run corrected the test invocation, leaving the existing guards and tests in force.

The run evidence is under ignored `storage/logs/phase15e/`.

## Development integrity

Read-only immutable SQLite inspection before and after validation matched SHA-256 `cc2157a57092c80a756d2270168dd8b681acbb652a0a8b3d6f628222fffbdccd`, the schema fingerprint and all 19 development table fingerprints. The SQLite integrity and foreign-key checks passed. All inventories and SHA-256 values matched for 35 private documents, six other private files and two quarantine files. Guarded QA servers were stopped.

## Release and next phase

Production access, migration, and deployment are outside Phase 15E authorization. Phase 14H remains deferred. Before combined release, verify effective cPanel/PHP streaming limits, response headers and compression/buffering, and current dependency audit results under the applicable authorization. The owner-approved mobile acceptance criteria for this candidate are satisfied. Genuine iPhone Safari stays in the compatibility backlog. Retain the verified fresh-request PDF session checks for the logout investigation.
