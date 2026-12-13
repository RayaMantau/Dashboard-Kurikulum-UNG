# Phase 15G-R2 mobile PDF acceptance

**Status: COMPLETE WITH DOCUMENTED LIMITATION.** Network cleanup and the owner-authorized post-upgrade development baseline are verified. Genuine Android Chrome passed 14/14 checks. Genuine iOS Safari is **NOT TESTED — DEVICE UNAVAILABLE**. Phase 15E is complete under the revised owner-approved criteria.

The owner deferred genuine iOS Safari to future compatibility testing and removed it as a blocking criterion for this candidate. Safari may handle embedded PDFs, later pages, scrolling, zoom, and open or download actions differently. Compatibility remains unverified.

## Isolated candidate

The source snapshot uses the current working candidate on `phase15g-integration-security-regression` at `0a08283f4ec5d851084e5f598354ad04633f6773`, including the uncommitted Phase 15G candidate. PHP 8.3.25 runs Laravel 13.46.0. The copied Composer lock matches the audited R1 lock. [R1 baseline](PHASE-15G-R1-SECURITY-REMEDIATION.md)

The disposable snapshot is `storage/logs/phase15g-r2/site`. Its `storage/logs/qa-runs/mobile-r2` directory holds SQLite, the private and public storage roots, session files, cache, compiled views, logs, bootstrap cache paths, temporary files, and the randomly generated QA key. The snapshot has no development environment file, development database, storage copy, or Vite hot file. The existing `BrowserQaEnvironment` verified effective configuration before migration. A read of `PRAGMA database_list` confirmed the actual SQLite file before applying all 28 migrations and creating 30 application tables. Vite built assets within the snapshot and the loopback server served the manifest assets from its own origin.

The fixture has one active Faculty and two active programs for scope checks. The test program has a published curriculum, a previously published historical curriculum, and one course with no RPS. Nine synthetic PDFs cover current public curriculum, historical public curriculum, internal curriculum, withdrawn curriculum, locked SK, typical public RPS, maximum-size public RPS, historical public RPS, and internal RPS. Poppler parsed all three pages of every file and extracted the distinct page markers `A17`, `B29`, and `C43`. The maximum-size RPS is exactly 10,485,760 bytes.

## Verified routes

These route paths were exercised at `http://127.0.0.1:8095` on December 13, 2026 WITA. The owner used `http://192.168.1.4:8095` during the authorized Android session. Reconfirm the handset origin before any future activation.

| Test | Path | Expected |
| --- | --- | --- |
| Beranda | `/?faculty_id=1&study_program_id=1` | Shows the active sample |
| Mata Kuliah | `/search?study_program=qa-mobile` | Public RPS actions and a course without RPS |
| Repositori Dokumen | `/repositori-dokumen` | Public entries and generic locked SK metadata |
| Ordinary curriculum | `/prodi/qa-mobile/kurikulum/2/dokumen/1` | Three-page viewer |
| Public RPS | `/prodi/qa-mobile/kurikulum/2/mata-kuliah/1/rps/1` | Three-page viewer |
| Historical curriculum | `/prodi/qa-mobile/kurikulum/1/dokumen/3` | Three-page archived viewer |
| Historical RPS | `/prodi/qa-mobile/kurikulum/1/mata-kuliah/3/rps/3` | Three-page archived viewer |
| Maximum-size RPS | `/prodi/qa-mobile/kurikulum/2/mata-kuliah/2/rps/2` | Three-page 10 MiB viewer |
| Withdrawn curriculum | `/prodi/qa-mobile/kurikulum/2/dokumen/4` | 404, no PDF bytes |
| Synthetic sign-in | `/login` | Use `owner@mobile-qa.test` for optional authorized private checks |
| Internal curriculum | `/internal/kurikulum/2/dokumen/2` | Scoped synthetic session required |
| Internal RPS | `/internal/kurikulum/2/mata-kuliah/4/rps/4` | Scoped synthetic session required |

Available viewers link to the same-origin `/content` and `/download` endpoints. Authorized content GET returned the fixture SHA-256, HEAD returned headers with an empty body, and Range returned the whole file with `Accept-Ranges: none`. Attachment checks matched the source files. Anonymous private requests redirected to login. Cross-scope and internal nested mismatches returned 403. Withdrawn, public nested mismatches, public SK, and guessed static paths returned 404. The public SK entry showed a generic locked label without the private title or PDF link. Internal SK inline access was denied. The HTTP check also covers session logout and built assets.

## Android Chrome acceptance

On December 13, 2026, the owner tested the isolated synthetic candidate at `http://192.168.1.4:8095` on a physical Samsung Galaxy A56 running Android 16 and Google Chrome 159.0.8154.58. The owner reported **14/14 PASS**, with no failures or additional issues. Screenshots and browser logs have not been supplied. Attach subsequent screenshots as owner evidence with their device and viewer details.

| Owner-reported check | Result |
| --- | --- |
| Beranda opened | PASS |
| Curriculum PDF rendered inside SIMKUR | PASS |
| RPS rendered inside SIMKUR | PASS |
| First PDF page readable | PASS |
| Pages 2 and 3 readable | PASS |
| Historical RPS readable | PASS |
| Maximum-size 10 MiB RPS readable | PASS |
| PDF scrolling | PASS |
| PDF zoom | PASS |
| Open PDF action | PASS |
| Download PDF action | PASS |
| Document repository | PASS |
| Withdrawn document returned 404 | PASS |
| Page had no horizontal overflow | PASS |

The existing native viewer and same-origin authorized delivery remain in use. BR-15-18 permits a self-hosted PDF.js assessment after a reproduced genuine-device failure. No failure has been demonstrated. [Business rules](PHASE-15-BUSINESS-RULES.md)

## iPhone Safari acceptance

Future compatibility task. The owner can schedule this procedure when a physical iPhone is available. The current candidate's acceptance uses the genuine Android result and the existing desktop Chrome and Firefox rendering evidence. [Phase 15E results](PHASE-15E-MOBILE-VALIDATION.md)

The default entry point is loopback. The existing project router remains loopback-only. A separate router in this snapshot uses the same configuration and path guard on each request. An explicit LAN mode binds only the reported Wi-Fi IPv4 and checks the exact Host and TCP peer against the selected devices. It rejects forwarding headers, keeps debug output off, and exposes synthetic data over local HTTP while the foreground process is running.

Provide the physical iPhone's Wi-Fi IPv4 and explicitly authorize a new iPhone-only LAN session. Recheck the trusted Wi-Fi, host address, firewall profile and port 8095 before activation. The Android run used host `192.168.1.4` and the enabled **Public** firewall profile with inbound blocking. The following elevated PowerShell commands apply if those settings still match. The temporary inbound rule is scoped to PHP, the Wi-Fi interface, and the exact iPhone address.

```powershell
$iphone = Read-Host 'Authorized iPhone Wi-Fi IPv4'
$parsed = [Net.IPAddress]::None
if ($iphone -notmatch '^192\.168\.1\.[1-9][0-9]{0,2}$' -or
    -not [Net.IPAddress]::TryParse($iphone, [ref]$parsed) -or
    $iphone -in '192.168.1.4','192.168.1.255') {
    throw 'Enter the authorized iPhone address on the trusted 192.168.1.0/24 Wi-Fi.'
}
$php = (Get-Command php.exe).Source
New-NetFirewallRule -Name SIMKUR-Mobile-QA-R2-8095 -DisplayName 'SIMKUR Mobile QA R2 8095' `
    -Direction Inbound -Action Allow -Protocol TCP -Program $php -LocalAddress 192.168.1.4 `
    -LocalPort 8095 -RemoteAddress $iphone -InterfaceAlias 'Wi-Fi' -Profile Public -ErrorAction Stop
```

In an ordinary PowerShell at the same project root, enter the same iPhone address and start the guarded server in the foreground.

```powershell
$iphone = Read-Host 'Authorized iPhone Wi-Fi IPv4'
& .\storage\logs\phase15g-r2\site\start-mobile-qa.ps1 -Mode ApprovedLan -DeviceIPv4 $iphone
```

If Windows blocks script files, retain the execution policy and use the same guarded PHP router directly, as in the Android run. First verify the scoped firewall rule and that port 8095 is available. Use a dedicated PowerShell terminal for these environment variables.

```powershell
$iphone = Read-Host 'Authorized iPhone Wi-Fi IPv4'
$stage = (Resolve-Path .\storage\logs\phase15g-r2\site).Path
$run = (Resolve-Path "$stage/storage/logs/qa-runs/mobile-r2").Path
$env:SIMKUR_MOBILE_QA_MODE = 'approved-lan'
$env:SIMKUR_MOBILE_QA_PEERS = $iphone
Push-Location $stage
try {
    php -d display_errors=0 -d log_errors=1 -d "error_log=$run/storage/logs/php.log" `
        -d "upload_tmp_dir=$run/tmp" -d "sys_temp_dir=$run/tmp" `
        -S 192.168.1.4:8095 -t public qa-router.php
} finally {
    Pop-Location
}
```

To read the temporary synthetic sign-in password locally, run the following in another PowerShell. Keep the password out of screenshots and results.

```powershell
Get-Content .\storage\logs\phase15g-r2\site\storage\logs\qa-runs\mobile-r2\owner-password
```

## Device acceptance and evidence

On the physical iPhone, record the model, iOS version, and Safari version. Open Beranda and the repository, then test the ordinary curriculum, public RPS, historical RPS, and 10 MiB RPS viewers. Test page 1 and scroll to pages 2 and 3. Capture readable document text and the SIMKUR page in the same screenshot. Record in-page rendering, first and later page readability, scrolling, pinch zoom where supported, page-level horizontal overflow, and errors. Try **Buka PDF (tab baru)** and **Unduh PDF** separately and record each result. Verify the withdrawn viewer gives 404. For optional private checks, sign in with the synthetic account, then sign out and revisit both private viewers.

Use one evidence entry per viewer and device with the full URL, test date and time, results for the checks above, and filenames. Save sanitized images under `storage/logs/phase15g-r2/evidence` or attach them to the owner report. Successful fallback or a loaded viewer frame alone leaves in-page acceptance unverified.

## Shutdown and integrity

The Android QA listener was stopped on December 13, 2026 WITA after matching the recorded process ID, executable, start time and bind address. The owner removed the Android-only rule using elevated `netsh`. Independent inspection returned “No rules match the specified criteria,” confirmed Windows Firewall enabled for Domain, Private and Public profiles, and found no active listener on TCP port 8095.

For a foreground server, press **Ctrl+C** in the server terminal. In elevated PowerShell, remove the temporary rule by its display name and confirm port 8095 has no listener. The firewall query should report that no rules match. The Android rule was created by `netsh`, which assigned its internal rule name.

```powershell
netsh advfirewall firewall delete rule name=SIMKUR-Mobile-QA-R2-8095
netsh advfirewall firewall show rule name=SIMKUR-Mobile-QA-R2-8095
netstat.exe -ano -p TCP | Select-String ':8095\s+\S+\s+LISTENING'
```

The disposable snapshot is preserved offline for iPhone testing. All nine synthetic PDFs still match the fixture inventory. Keep sanitized evidence outside `site`. Once iPhone testing and evidence review finish, clean up only the verified disposable `storage/logs/phase15g-r2/site` snapshot and repeat the read-only development check.

```powershell
python storage/logs/phase15g/verify-development-integrity.py
```

The first cleanup verification detected an additional row in `sessions` against the old 27-migration baseline. R3 stayed on hold until the owner authorized a new baseline after backing up, migrating and clearing application caches. The new read-only snapshot has 28 migrations, 30 application tables, SQLite integrity `ok` and zero foreign-key violations. The private document, other private and quarantine files still match the earlier paths, sizes and hashes. The old mismatch is retained in the diagnostic record and the new baseline governs R3. [Final candidate validation](PHASE-15G-R3-FINAL-CANDIDATE-VALIDATION.md)
