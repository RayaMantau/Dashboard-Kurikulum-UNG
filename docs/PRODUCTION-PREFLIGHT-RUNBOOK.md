# Production preflight — owner worksheet for Phase 14H.2

**Pending separate permission.** No live checks were performed in 14H.1. Historical references are AnymHost cPanel, simkur.web.id, PHP 8.3, MariaDB 10.11.19, split roots below, database sessions/cache/queue and a scheduled Laravel command. Confirm each independently. Keep terminal output private. Share only reviewed counts, versions, hashes and exceptions. No shell tracing, secrets, full environment, cron text, private names, payloads or screenshots of account panels.

## A. Identity first

Use a dedicated cPanel Bash session as the owner. Confirm the domain document root in Domains first. Stop on mismatches, unexpected symlinks, custom Git filters/hooks, access errors or unknown executables. These inspection commands request no application, schema or configuration writes. Host access logs and shell history may still exist. Run blocks separately and inspect exit codes. A missing tag is reportable.

```bash
pwd -P
APP=/home/mcicolde/dashboard-kurikulum
WEB=/home/mcicolde/public_html
PHP=/opt/cpanel/ea-php83/root/usr/bin/php
COMPOSER=/usr/local/bin/composer
cd "$APP" || exit 1
pwd -P
realpath "$WEB" "$PHP" "$COMPOSER"
export GIT_OPTIONAL_LOCKS=0
git rev-parse --show-toplevel
git symbolic-ref -q --short HEAD || echo detached
git rev-parse HEAD
git tag --points-at HEAD
git -c core.fsmonitor=false status --porcelain=v1 -uall | cut -c1-2 | sort | uniq -c
sha256sum composer.lock package-lock.json
"$PHP" -v
"$PHP" -m | sort
"$PHP" -r 'foreach (["vendor/composer/installed.json","composer.lock"] as $f) {foreach (json_decode(file_get_contents($f),true,512,JSON_THROW_ON_ERROR)["packages"] as $p) {if ($p["name"]==="laravel/framework") {echo $f," ",$p["version"],PHP_EOL;}}}'
grep -E 'const VERSION = .[0-9]+\.[0-9]+\.[0-9]+' vendor/laravel/framework/src/Illuminate/Foundation/Application.php
find database/migrations -maxdepth 1 -name '*.php' -printf '%f\n' | sort
```

Require [frozen baseline and ledger](PHASE-14H-COMBINED-RELEASE-READINESS.md). A nonempty status needs private owner review including untracked and hosting overrides. Do not fetch or clean. Compare installed, source constant and locked Laravel. Check the Composer executable type with `file "$COMPOSER"`. For a verified PHP script/PHAR only, the following suppress plugins, scripts, network and Composer cache. Composer can still initialize home files or logs. **Separate tool-write clearance required** or run on an isolated equivalent with host-confirmed platform evidence. Installed old requirements alone cannot prove candidate compatibility. Repeat the locked check in a separately authorized candidate staging directory.

```bash
export COMPOSER_DISABLE_NETWORK=1
"$PHP" "$COMPOSER" --no-cache --no-plugins --no-scripts --version
"$PHP" "$COMPOSER" --no-cache --no-plugins --no-scripts check-platform-reqs --no-dev
"$PHP" "$COMPOSER" --no-cache --no-plugins --no-scripts check-platform-reqs --lock --no-dev
unset COMPOSER_DISABLE_NETWORK
```

## B. Configuration, scheduler and space

Only allowlisted hints from plain assignments or conventional Laravel config cache text. Never execute the cache or source .env. Unexpected formats, URLs, server overrides, nonstandard cache paths or stale caches require owner/provider confirmation of effective default connection, driver and timezone. Verify production mode, debug off, HTTPS, session cookie policy, database stores and private root in the protected panel without exporting settings.

```bash
sed -nE 's/^(DB_CONNECTION|APP_TIMEZONE)=(mysql|mariadb|sqlite|Asia\/Makassar)[[:space:]]*$/\1=\2/p' .env
if test -f bootstrap/cache/config.php; then
  grep -Eo "'(default|driver)' => '(mysql|mariadb|sqlite)'|'timezone' => '[A-Za-z_/+-]+'" bootstrap/cache/config.php | sort | uniq -c
fi
set -o pipefail
crontab -l | awk '!/^[[:space:]]*#/ && /schedule:(run|work)|curriculum:send-monev-reminders|queue:(work|listen)/ {print NR,($1=="*" && $2=="*" && $3=="*" && $4=="*" && $5=="*" ? "every-minute" : "review"),($0 ~ /schedule:run/ ? "scheduler" : "other")}'
df -h "$APP" "$WEB" /tmp
df -i "$APP" "$WEB" /tmp
quota -s
du -sh "$APP" "$WEB"
du -sh storage/app
du -sh storage/app/private-documents storage/app/private
stat -c '%a %U %G %n' storage storage/app/private-documents bootstrap/cache "$WEB"
find "$WEB" -mindepth 1 -maxdepth 1 -printf '%y\n' | sort | uniq -c
for root in "$APP/public" "$WEB"; do
  (cd "$root" || exit 1
   for f in index.php .htaccess .user.ini hot build/manifest.json build/fonts-manifest.json brand.css public.css public.js internal.css internal.js robots.txt favicon.ico images/ung-logo.png; do
     if test -f "$f"; then sha256sum "$f"; else printf 'absent %s\n' "$f"; fi
   done
   find build/assets -type f -exec sha256sum {} +)
done
```

In File Manager privately inspect top-level files including hidden entries and aliases. Confirm customized index paths to application autoload, maintenance and bootstrap, actual Laravel public path, rewrite and handler location. Hash any separate handler file with `sha256sum -- "$HANDLER_FILE"` after setting its verified path. Compare cPanel Cron Jobs, wrappers, external schedulers and worker supervisors. Require one intended every-minute schedule:run targeting this APP and PHP, no duplicate direct reminder. Record schedule and sanitized target, never arguments containing credentials. Missing quota tools require cPanel Statistics, Disk Usage, inode and database limits plus provider confirmation.

## C. Database identity and legacy inventory

Use a pre-existing SELECT-only account for the verified application database. No grants in this phase. Confirm the local socket endpoint privately or obtain provider-approved TLS parameters before a remote connection. Use interactive password prompts only. Disable client history. For a verified local MariaDB socket run the following. If unavailable use the same SQL in an authorized read-only console.

```bash
read -r -p 'Database: ' DB
read -r -p 'Read-only user: ' RO
export MYSQL_HISTFILE=/dev/null
mariadb --no-defaults --protocol=socket -u "$RO" -p "$DB"
```

```sql
START TRANSACTION READ ONLY;
SELECT VERSION();
SELECT TABLE_NAME,ENGINE FROM information_schema.TABLES
 WHERE TABLE_SCHEMA=DATABASE() AND TABLE_TYPE='BASE TABLE' ORDER BY TABLE_NAME;
SELECT COUNT(*) FROM information_schema.TABLES
 WHERE TABLE_SCHEMA=DATABASE() AND TABLE_TYPE='BASE TABLE';
SELECT TABLE_NAME,COLUMN_NAME,DATA_TYPE FROM information_schema.COLUMNS
 WHERE TABLE_SCHEMA=DATABASE() ORDER BY TABLE_NAME,ORDINAL_POSITION;
SELECT migration,batch FROM migrations ORDER BY id;
ROLLBACK;
```

Stop for a different ledger, driver, prefix, engine, table set or incompatible column definitions. Confirm 18/19 against the first 18 sources. The following projections use only old columns. Repeat after upgrade while frozen. Live preflight counts may drift, so capture a final frozen comparison.

```sql
START TRANSACTION READ ONLY;
SELECT is_active,COUNT(*) FROM faculties GROUP BY is_active;
SELECT faculty_id,is_active,COUNT(*) FROM study_programs GROUP BY faculty_id,is_active;
SELECT role,is_active,COUNT(*) FROM users GROUP BY role,is_active;
SELECT u.role,u.is_active,COUNT(*) AS inconsistent_scope FROM users u
 LEFT JOIN study_programs p ON p.id=u.study_program_id LEFT JOIN faculties f ON f.id=u.faculty_id
 WHERE (u.role IN ('study_program_admin','head_of_study_program') AND (p.id IS NULL OR f.id IS NULL OR p.faculty_id<>f.id))
 OR (u.role='faculty_admin' AND f.id IS NULL) GROUP BY u.role,u.is_active;
SELECT status,COUNT(*) FROM curricula GROUP BY status;
SELECT p.id,COUNT(c.id) AS versions,SUM(CASE WHEN c.status='published' THEN 1 ELSE 0 END) AS live_count,
 SUM(CASE WHEN c.status IN ('draft','submitted','revision','approved') THEN 1 ELSE 0 END) AS unfinished,
 SUM(CASE WHEN c.status='archived' THEN 1 ELSE 0 END) AS archives
 FROM study_programs p LEFT JOIN curricula c ON c.study_program_id=p.id GROUP BY p.id;
SELECT id,study_program_id,status,year,effective_year FROM curricula
 WHERE year IS NULL OR year NOT BETWEEN 1 AND 65535
 OR effective_year IS NULL OR effective_year NOT BETWEEN 1 AND 65535;
SELECT c.study_program_id,c.id,c.status,c.published_at,c.archived_at,c.ratified_at,
 (SELECT COUNT(*) FROM documents d WHERE d.curriculum_id=c.id AND d.document_type='ratification_decree') AS sk
 FROM curricula c WHERE c.status IN ('published','archived')
 OR c.published_at IS NOT NULL OR c.archived_at IS NOT NULL ORDER BY c.study_program_id,c.id;
SELECT d.document_type,c.status,COUNT(*) FROM documents d
 LEFT JOIN curricula c ON c.id=d.curriculum_id GROUP BY d.document_type,c.status;
SELECT d.id,d.curriculum_id,c.study_program_id,d.uploaded_by,d.document_type,
 p.is_active AS program_active,f.is_active AS faculty_active,c.status,c.published_at,
 (SELECT COUNT(*) FROM documents x WHERE x.file_path=d.file_path) AS owners,
 BINARY d.file_path REGEXP CONCAT('^curricula/',d.curriculum_id,'/documents/[a-f0-9-]{36}[.]pdf$') AS canonical,
 u.id IS NULL AS uploader_absent
 FROM documents d LEFT JOIN curricula c ON c.id=d.curriculum_id
 LEFT JOIN study_programs p ON p.id=c.study_program_id LEFT JOIN faculties f ON f.id=p.faculty_id
 LEFT JOIN users u ON u.id=d.uploaded_by;
SELECT type,COUNT(*),COUNT(read_at) FROM notifications GROUP BY type;
SELECT id,user_id,type,created_at,read_at,
 JSON_EXTRACT(data,'$.curriculum_id') AS version_id,JSON_EXTRACT(data,'$.study_program_id') AS program_id,
 JSON_EXTRACT(data,'$.due_date') AS due_on
 FROM notifications WHERE type IN ('monev_minor_due','reconstruction_due') AND JSON_VALID(data);
SELECT COUNT(*) FROM notifications WHERE type IN ('monev_minor_due','reconstruction_due')
 AND (data IS NULL OR NOT JSON_VALID(data));
SELECT action,COUNT(*) FROM audit_logs GROUP BY action;
ROLLBACK;
```

Keep ID lists in protected case records. Review conflicting unfinished (>1), duplicate live (>1), archived-only (archives = versions > 0), missing parents, inactive assignments, missing SK/date and inconsistent timestamps. Never infer a year from another field. Approved invalid Tahun Berlaku needs eligible LPMPP return to Revision, Admin Prodi correction and Kaprodi re-review. Hold broken links and publication. Preserve archive-only access without automatic reactivation.

Expect a cycle only for exactly one history row per Prodi in the anchor query, Published with published_at, no archived_at, SK and valid ratified_at from 1000-01-01 through 9995-12-31, no new source or update type. Review exceptions with LPMPP. Preserve reminder type, recipient, scope, due date and read state. Withhold ambiguous mappings for reasoned LPMPP resolution. No manual inserts.

Only unique canonical ordinary curriculum paths on active units with Published or previously published Archived status qualify for legacy_public backfill. SK stays internal. Flag shared paths, unsafe owners, missing bytes, unknown types and other uncertain cases. Leave ambiguous records internal. LPMPP alone decides eligible historical classification with evidence and audit. Hold unresolved exposure, corrupt data or unsafe backfill until owner disposition.

## D. Physical reference check

Exit the SQL client. Run from APP with the same verified socket and SELECT account. Stream encoded references locally only. No tee or debug output. Inspect only canonical regular paths under the confirmed private root. Review every failure privately. Compare row totals to SQL. Size alone cannot prove identity.

```bash
set -o pipefail
refs='SELECT id,HEX(file_path),COALESCE(file_size,-1) FROM documents'
check_files() {
  mariadb --no-defaults --protocol=socket -u "$RO" -p -BN "$DB" -e "$refs" |
  "$PHP" -r '
  $root=realpath("storage/app/private-documents");
  if (!$root) {exit(2);}
  $n=0;
  while (($line=fgets(STDIN))!==false) {
    [$id,$hex,$size]=explode("\t",rtrim($line,"\r\n"));
    $n++;
    $rel=ctype_xdigit($hex) && strlen($hex)%2===0 ? hex2bin($hex) : "";
    if (!preg_match("#^(curricula/[0-9]+/documents|rps/[0-9]+|monev-reports/[0-9]+/[a-f0-9-]{36})/[a-f0-9-]+[.]pdf$#D",$rel)) {echo $id," review path\n";continue;}
    $p=$root."/".$rel;
    if (realpath($p)!==$p || !is_file($p) || !is_readable($p)) {echo $id," missing or unsafe\n";}
    elseif ((int)$size<0 || filesize($p)!==(int)$size) {echo $id," verify size\n";}
  }
  echo "checked ",$n,"\n";'
}
check_files
```

Do not delete extra files or repair metadata. Preserve originals, map trusted backup hashes and refer missing evidence to [recovery](PRODUCTION-RECOVERY-RUNBOOK.md).

## E. Effective web runtime

1. In cPanel MultiPHP Manager verify domain, handler, FPM pool and PHP version. Review domain MultiPHP INI Editor, inherited settings and .user.ini precedence. Request provider confirmation of effective values for that exact web SAPI after overrides, including file_uploads enabled. CLI and panel defaults alone leave this gate open.
2. Check actual loaded ctype, DOM, fileinfo, filter, hash, iconv, JSON, libxml, mbstring, OpenSSL, PCRE, session, tokenizer, PDO and pdo_mysql, plus standard Laravel runtime modules curl, SimpleXML, XML and required functions. Compare against candidate locked platform output. Require compatible PHP ^8.3 and supported Composer runtime API. Resolve missing capabilities before release.
3. Proposed web starting values are upload_max_filesize **12M**, post_max_size **80M**, max_file_uploads **10**, memory_limit **256M**, max_execution_time **180s**, max_input_time **300s**. One RPS or primary Monev PDF is capped at 10 MiB each. Five optional attachments permit six files totaling 60 MiB. Allow 20 MiB request headroom and sufficient parsing time. The application limits remain unchanged. Confirm proxy/CDN, WAF, Apache/LiteSpeed, FPM and host body ceilings at least 80 MiB, timeouts sufficient for upload plus processing and no smaller per-file filter. Validate on an isolated host-equivalent setup with synthetic files under separate permission.
4. Have the provider confirm actual upload_tmp_dir or system fallback, open_basedir, writable temporary, storage and bootstrap/cache directories as web user, readable assets and no web access to private paths. Budget concurrent temporary uploads plus permanent copies, retained drafts, growth, second build/vendor, full uncompressed backup, dump and isolated restore with reserve. Check bytes and inodes separately on each mount and account quota. Hold if unproven.
5. If insufficient, obtain separate authorization for a short-lived provider-managed same-pool diagnostic behind authentication and IP allowlisting. Output only version, required module booleans, listed limits and writable/space results. Disable caching, deny anonymous access, remove immediately, confirm denial and record cleanup. No public phpinfo, environment dumps or application bootstrap.

**Stop 14H.2 here.** Deliver sanitized evidence, unknowns and proposed dispositions. Artisan including schedule:list can touch cache_locks, logs or bootstrap files. HTTP, logins and sessions can write. Composer install, caches, scheduler, migrations, backups and configuration edits require separate authorization.

## F. Candidate only, after authorized migration

Repeat C identity and legacy projections at 28/30, then run these before reopening. Compare with the approved exception register and frozen baseline.

```sql
START TRANSACTION READ ONLY;
SELECT study_program_id,version_number,COUNT(*) FROM curricula
 GROUP BY study_program_id,version_number HAVING COUNT(*)>1 OR version_number IS NULL OR version_number<1;
SELECT id,study_program_id,status,legacy_unfinished,source_curriculum_id,update_type,monev_obligation_id
 FROM curricula WHERE legacy_unfinished=1 OR source_curriculum_id IS NOT NULL OR update_type IS NOT NULL OR monev_obligation_id IS NOT NULL;
SELECT c.study_program_id,c.anchor_curriculum_id,c.anchor_on,o.type,o.due_on
 FROM monev_cycles c LEFT JOIN monev_obligations o ON o.monev_cycle_id=c.id ORDER BY c.id,o.type;
SELECT document_type,visibility,COUNT(*) FROM documents GROUP BY document_type,visibility;
SELECT id FROM documents WHERE document_type='ratification_decree' AND (visibility IS NULL OR visibility<>'internal');
SELECT COUNT(*) FROM rps_documents;
SELECT COUNT(*) FROM document_withdrawals;
SELECT COUNT(*) FROM monev_report_attempts;
SELECT COUNT(*) FROM monev_report_files;
SELECT COUNT(*) FROM monev_verifications;
SELECT COUNT(*) FROM monev_completions;
SELECT COUNT(*) FROM monev_verification_revocations;
SELECT COUNT(*) FROM monev_reminder_deliveries;
SELECT COUNT(*) FROM monev_reminder_reconciliations;
ROLLBACK;
```

Expect ascending numbers per Prodi, only known surplus unfinished flags, original history intact, two obligations per eligible anchor at +2/+4 calendar years clamped for leap day, predicted visibility, no exposed SK and nine empty new non-cycle tables at initial cutover. Recheck D for documents then separately for the other registries in Bash.

```bash
refs='SELECT id,HEX(file_path),file_size FROM rps_documents'
check_files
refs='SELECT id,HEX(path),size_bytes FROM monev_report_files'
check_files
```
