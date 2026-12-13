# Phase 15E Mobile PDF Acceptance

**Status: COMPLETE WITH DOCUMENTED LIMITATION.** Genuine Android Chrome acceptance passed. Genuine iOS Safari is **NOT TESTED — DEVICE UNAVAILABLE**. The owner deferred Safari validation to future compatibility testing and removed it from the current candidate's release criteria. Safari in-page rendering, multipage navigation, and fallback behavior remain unverified. [R2 results and future iPhone procedure](PHASE-15G-R2-MOBILE-ACCEPTANCE.md)

## Evidence

Phase 15E recorded in-page desktop rendering in Chrome 159 and Firefox 146 and responsive desktop layout at 360, 1024, and 1440 px. The existing viewer serves same-origin PDF content to an iframe with separate open and download actions. These observations cover the tested desktop browsers. [Phase 15E validation](PHASE-15E-VALIDATION.md)

Phase 15G captured desktop Chrome 159.0.8154.58 at 360, 1024 and 1440 px and Firefox 146.0.1 at 1440 px. The captures show readable synthetic curriculum and RPS content, including a 10 MiB RPS, inside the desktop application page. The screenshots are stored in the local Phase 15G evidence directory. [Phase 15G validation](PHASE-15G-VALIDATION.md)

On December 13, 2026, the project owner reported **14/14 PASS** on a physical Samsung Galaxy A56 running Android 16 and Google Chrome 159.0.8154.58 at the isolated synthetic QA origin `http://192.168.1.4:8095`. In-page curriculum PDF and RPS rendering, readability on pages 1–3, historical and 10 MiB RPS, scrolling, zoom, open and download, Beranda, repository, withdrawn-document 404, and absence of page-level horizontal overflow all passed. The owner reported no issues. Evidence consists of the owner's report. Screenshots and browser logs have not been supplied. [Detailed result](PHASE-15G-R2-MOBILE-ACCEPTANCE.md#android-chrome-acceptance)

The existing native viewer and authorized PDF delivery remain in use. BR-15-18 permits a self-hosted PDF.js assessment after reproduced genuine-device failure. No such failure has been demonstrated.

R2 closed after independent network cleanup verification and capture of the owner-authorized development baseline. The isolated Android test site remains offline. [R2 closure](PHASE-15G-R2-MOBILE-ACCEPTANCE.md#shutdown-and-integrity)

## Future owner-assisted iPhone test

1. Use a physical iPhone with Safari and the preserved guarded R2 run after separate authorization for the iPhone's Wi-Fi IP. [R2 startup and shutdown](PHASE-15G-R2-MOBILE-ACCEPTANCE.md)
2. Record the device, OS and Chrome or Safari version. Open an authorized ordinary curriculum PDF and a version-specific RPS in SIMKUR. Use readable multipage fixtures with distinct text on each page and include a 10 MiB RPS.
3. Capture readable PDF text inside the SIMKUR page on the first and subsequent pages. Record scrolling, zoom, page orientation, Back and Forward, and whether navigation leaves the SIMKUR page. A viewer shell, loading indicator or download prompt alone does not satisfy in-page rendering.
4. Check **Buka PDF (tab baru)** and **Unduh PDF**. For a scoped internal viewer, confirm authorized rendering, then confirm an expired or logged-out session receives no document bytes.
5. Record route, status, observations, screenshots and relevant errors for each PDF and browser. Use the results to decide whether the approved PDF.js assessment is necessary.
