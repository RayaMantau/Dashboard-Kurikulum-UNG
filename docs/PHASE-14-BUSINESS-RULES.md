# Phase 14 — Approved Business Rules

The project owner approved these rules for Phase 14 and authorized local development through Phase 14G. [Phase 14 implementation plan](PHASE-14-IMPLEMENTATION-PLAN.md)

## Phase 14F implementation

Due reminders use the persisted obligation date and are delivered in-app at most once per obligation, event and eligible recipient. Any submitted attempt suppresses the due-upload reminder. Revision and revocation each have a distinct report event. LPMPP may initialize an unresolved historical cycle with supported evidence and an audit record. [Phase 14F validation](PHASE-14F-VALIDATION.md)

## Confirmed product requirements

Each Program Studi enters the initial curriculum once and uses one management workspace. An update should start from existing academic data, preserve earlier versions and follow Admin Prodi submission, Kaprodi revision or approval, and University Admin publication. Publication archives the previous active version. Academic information remains private until publication under the existing public eligibility rules. Preserve historical metadata, years, semesters, assignments and snapshots, documents and decrees, reviews, publication and audit history.

Admin Prodi must be able to submit reports for both Monev Minor and Rekonstruksi Kurikulum. LPMPP verifies them using the University Admin role. Report verification and academic publication are separate business events. Uploading or verifying a report leaves academic data and publication state unchanged.

| Rule | Approved business decision |
| --- | --- |
| BR-14-01 | A minor curriculum improvement keeps the existing reconstruction deadline. |
| BR-14-02 | If Monev Minor finds no academic changes are needed, a verified report completes the activity without creating a curriculum version. |
| BR-14-03 | Reports may be submitted before or after the scheduled deadline. Receipt of a reminder is unnecessary. |
| BR-14-04 | A Monev-linked curriculum update needs the corresponding verified report before publication. Preparation, submission and Kaprodi review may proceed before verification. |
| BR-14-05 | Reconstruction completes after both verification and publication. The reconstructed curriculum begins the next cycle. |
| BR-14-06 | Minor improvement producing a new academic version requires a new ratification decree. Monev without academic change needs neither a new decree nor a new academic version. |
| BR-14-07 | Each report attempt contains one required primary report and can include multiple optional supporting attachments. Preserve all attempts and decisions. |
| BR-14-08 | The approved size limit is 10 MB. |
| BR-14-09 | Active Admin Prodi and Kaprodi may download reports within their Prodi, Faculty Admin within its assigned Faculty, and University Admin across the university. Public access is prohibited. |
| BR-14-10 | Ordinary curriculum updates require an Admin Prodi reason and follow the same approval/publication workflow. They leave Monev cycle and completion state unchanged. |
| BR-14-11 | Admin Prodi enters Tahun Berlaku and Tahun Perbaikan. Both fields must be updated as appropriate for academic minor improvement or reconstruction. Values may differ, and a legitimate same-year correction may keep the same numeric year. Use existing year validation until an additional rule is approved. |
| BR-14-12 | Multiple academic versions in the same year are permitted. Use per-Prodi version numbering for identity. |
| BR-14-13 | Minor in the current cycle must be validly completed before Reconstruction publication. Reconstruction reports may be submitted and verified while Minor is open. Waivers, forced completion and administrative bypass are prohibited. |
| BR-14-14 | An active LPMPP University Admin may revoke the current accepted verification with a mandatory reason before any publication or completion consumes it. Preserve the original acceptance, report and files. Admin Prodi submits a new attempt for independent verification. |
| BR-14-15 | Retain historical curriculum versions, reports, attachments, verification decisions, revocations, completion and relevant audit evidence. Automatic historical deletion is prohibited. |
| BR-14-16 | A Prodi with historical curricula and no active publication requires LPMPP review. Preserve authorized historical access. Automatic reactivation and independent initial or update records are prohibited. |
| BR-14-17 | Submitted or approved classified legacy updates with invalid or missing obligation linkage cannot publish. LPMPP reviews the case and preserves Kaprodi review integrity. Any correction follows the authorized workflow for editable versions and a fresh review of corrected academic evidence. |
| BR-14-18 | Withhold deliveries with ambiguous historical notification mappings until LPMPP reconciles them using reliable evidence. Preserve the notification and its read state. An unrelated mapping returns to ordinary eligibility at the next scheduler execution. |
| BR-14-19 | Require one primary PDF and allow at most five additional PDFs, with a 10 MiB per-file cap and 60 MiB combined file-content cap. Hosting must allow additional multipart overhead. Effective cPanel web-runtime limits await Phase 14H verification. |

## Example cycle

An initial cycle anchored in 2024 has a minor deadline in 2026 and a reconstruction deadline in 2028. A 2026 minor academic improvement updates both academic year fields as appropriate and obtains a new decree. The reconstruction deadline stays in 2028. A minor review finding no academic change can finish with a verified report and leaves the curriculum as published. Once LPMPP has verified the reconstruction report and published the reconstructed curriculum in 2028, the next cycle has deadlines in 2030 and 2032 under the two- and four-year schedule. Phase 14D anchors the exact calendar schedule to the ratification date of the opening curriculum and preserves it through Regular and Minor work.

## Role boundaries

Admin Prodi manages academic data and reports for its assigned Prodi. Kaprodi reviews and approves academic proposals only for its Prodi, and monitors and downloads its reports. Faculty Admin monitors and retains existing manual reminder authority in its Faculty, with scoped report downloads. University Admin verifies reports, manages master data and publishes approved curricula. Public users retain existing eligible academic access. Reports and SK remain private. Require active users and enforce stored assignments and nested ownership on the server.

## Report decisions and legacy restrictions

LPMPP must explain a revision request. An acceptance note is optional. Revocation is a separately recorded decision and requires a reason. An unchanged approved academic version may publish once replacement evidence has been independently verified. A change to academic data or its evidence relationship follows the normal review requirements. The restricted legacy cases and their handling are documented in [Phase 14G validation](PHASE-14G-VALIDATION.md).
