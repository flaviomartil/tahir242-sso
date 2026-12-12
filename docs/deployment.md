# SSO: installation and update guide

This guide covers installing the SSO on a Windows server, keeping it running, and installing
new versions. Follow the steps in order. Each step ends with a **Check**: do not continue until
the check passes.

---

## 0. Before you start

### Which method do I use?

| Situation | Method | Section |
|---|---|---|
| New server, the SSO has never been installed | Release zip + `deploy\install.cmd` | [3](#3-first-installation) |
| Production or UAT, a new version is out | Release zip + `deploy\update.cmd` | [4](#4-installing-a-new-version) |
| Going back to the previous version | Restore the database, then `update.cmd` with the previous zip | [4.1](#41-going-back-to-the-previous-version) |
| Development or test server that follows the Git repository | `git pull` + build on the server | [5](#5-development-and-test-servers-from-git) |

**Production and UAT always use the release zip.** The server then needs no internet, Git,
Composer or Node.js: the zip already contains every package and the compiled design files, and
the scripts run in a plain cmd window. Only development and test servers, where developers have
the build tools anyway, follow Git (section 5).

### What the server needs

| | |
|---|---|
| Windows | Windows Server, with cmd (PowerShell is not needed) |
| Web server | Apache 2.4 with `mod_rewrite` and `mod_ssl` (for example the Apache Lounge build for Windows) |
| PHP | 8.4, thread-safe or non-thread-safe to match Apache, x64 |
| Database | SQL Server 2017 or later (2012 and 2014 work), plus **Microsoft ODBC Driver 17 or 18 for SQL Server** on the web server |
| HTTPS | A certificate for the SSO's address |

### Paths used in this guide

The examples use these addresses and folders. Replace them with your own everywhere.

| What | In this guide |
|---|---|
| The SSO's address | `https://sso.example.com` |
| The SSO folder | `C:\sso` |
| PHP | `C:\php\php.exe` (its settings: `C:\php\php.ini`) |
| Apache | `C:\Apache24` |
| Release zips copied to the server | `D:\Releases` |

The SSO folder can be anywhere: Apache only ever serves its `public` subfolder (1.2).

**Where things are inside the SSO folder**

| What | Where |
|---|---|
| Settings file (passwords, database) | `C:\sso\.env` |
| Token signing keys | `C:\sso\storage\oauth-private.key` and `oauth-public.key` |
| Uploaded files (logo, attachments) | `C:\sso\storage\app\` |
| Error logs (one file per day) | `C:\sso\storage\logs\` |
| Install and update scripts | `C:\sso\deploy\` |

Commands of the form `php artisan …` are run in a cmd window, from the SSO folder:

```
cd /d C:\sso
C:\php\php.exe artisan sso:check
```

If `C:\php` is on the system `PATH`, `php artisan sso:check` works too. The scripts in
`deploy\` use the PHP in the `PHP` variable when it is set, otherwise the first `php.exe` on the
`PATH`:

```
set PHP=C:\php\php.exe
```

> **Keep these four things in the IT password safe** (they cannot be recreated):
> `.env`, `storage\oauth-private.key`, `storage\oauth-public.key`, and the backup password.

---

## 1. One-time server preparation

### 1.1 PHP (`C:\php\php.ini`, the PHP that Apache uses)

Make sure these lines are present and not commented out (no `;` in front):

```ini
extension=php_sqlsrv_84_nts_x64.dll
extension=php_pdo_sqlsrv_84_nts_x64.dll
extension=openssl
extension=curl
extension=mbstring
extension=zip
extension=fileinfo
extension=gd
extension=intl
extension=ldap
extension=sodium

zend_extension=opcache
opcache.enable=1
opcache.memory_consumption=256
opcache.interned_strings_buffer=32
opcache.max_accelerated_files=20000
opcache.validate_timestamps=0
realpath_cache_size=4096K
expose_php=Off
```

- The two `sqlsrv` DLL files (Microsoft Drivers for PHP for SQL Server) go in `C:\php\ext\`. Use
  the `_ts_` files instead of `_nts_` if your PHP is thread-safe.
- `opcache.validate_timestamps=0` makes the site fast but means **Apache must be restarted after
  every update** (the update steps include this).

**Check:** `C:\php\php.exe -m` lists `pdo_sqlsrv`, `ldap`, `sodium` and `Zend OPcache`.

### 1.2 Apache

In `C:\Apache24\conf\httpd.conf`: `mod_rewrite` and `mod_ssl` enabled, and

```apache
ServerTokens Prod
ServerSignature Off

<VirtualHost *:443>
    ServerName sso.example.com
    DocumentRoot "C:/sso/public"
    SSLEngine on
    SSLCertificateFile    "conf/ssl.crt/sso.example.com.crt"
    SSLCertificateKeyFile "conf/ssl.key/sso.example.com.key"
    <Directory "C:/sso/public">
        AllowOverride All
        Require all granted
    </Directory>
</VirtualHost>

<VirtualHost *:80>
    ServerName sso.example.com
    Redirect permanent / https://sso.example.com/
</VirtualHost>
```

- The document root is the **`public`** folder, never the SSO folder itself: `.env`, `storage`
  and the keys must not be reachable from the browser.
- The Windows account Apache runs as needs **write** access to `storage\` and `bootstrap\cache\`
  (read access is enough everywhere else).
- `ServerTokens` and `ServerSignature` must not be set again further down: files included later
  (such as `conf/extra/httpd-default.conf`) win. `curl -I https://sso.example.com/login` should
  show only `Server: Apache`.

#### PHP through `mod_fcgid` (several PHP versions on one Apache)

When Apache runs PHP 8.4 through `mod_fcgid` (common when other sites on the server need another
PHP version), the number of PHP processes decides how many requests are handled at once. Some
Apache packages allow only 5 for the **whole server**, which makes every site queue behind the
others.

Server-wide, in `httpd.conf`:

```apache
<IfModule fcgid_module>
    FcgidIOTimeout 64
    FcgidConnectTimeout 16
    FcgidMaxRequestsPerProcess 1000
    # All PHP processes on the server, for every site together.
    FcgidMaxProcesses 24
    FcgidMaxRequestLen 8131072
</IfModule>
```

And in the SSO's `<VirtualHost>`, in place of the `<Directory>` block above:

```apache
    FcgidInitialEnv PHPRC "C:/php"
    # PHP processes for the SSO alone (it may use up to this many of FcgidMaxProcesses).
    FcgidMaxProcessesPerClass 16
    # Keep this many SSO processes running when the site is quiet (no slow first requests).
    FcgidMinProcessesPerClass 4
    <Directory "C:/sso/public">
        <FilesMatch "\.php$">
            SetHandler fcgid-script
            FcgidWrapper "C:/php/php-cgi.exe" .php
        </FilesMatch>
        Options +ExecCGI -Indexes +FollowSymLinks
        AllowOverride All
        Require all granted
    </Directory>
```

- `FcgidMaxProcessesPerClass` (SSO) must be lower than `FcgidMaxProcesses` (whole server), so the
  other sites keep some processes.
- Each PHP process uses about 40–60 MB of memory: 24 processes is about 1–1.5 GB at the busiest
  moment. Raise both values on a server with more memory and CPU cores.
- Apache stops PHP processes that have been idle for 5 minutes (`FcgidIdleTimeout`). Starting
  new ones makes the first requests after a quiet period take 1–2 seconds instead of under half
  a second. `FcgidMinProcessesPerClass 4` keeps at least 4 SSO processes running once they have
  started, at a cost of about 200 MB of memory.
- `FcgidInitialEnv PHPRC` makes sure these processes read `C:\php\php.ini`, where OPcache is
  turned on (1.1).
- Restart Apache after changing any of this, then run the speed test (3.8).

Measured on the test server (`/login`, 20 people at once): with OPcache off and
`FcgidMaxProcesses 5`, about 4 requests per second with some people waiting up to 47 seconds;
with OPcache on and `FcgidMaxProcesses 24`, about 45 requests per second with 95% of requests
under 0.5 seconds.

### 1.3 SQL Server database (DBA)

The DBA creates an empty database and a SQL login that owns it. Run in SQL Server Management
Studio:

```sql
CREATE DATABASE SSO;
GO
-- skip the next line if the login already exists
CREATE LOGIN SSO_APP WITH PASSWORD = '<strong password>', CHECK_POLICY = ON;
GO
USE SSO;
GO
CREATE USER SSO_APP FOR LOGIN SSO_APP;
ALTER ROLE db_owner ADD MEMBER SSO_APP;
GO
```

- Use a dedicated login like `SSO_APP`, never `sa`.
- The database must exist **before** installing. If it doesn't, the install fails with
  `Login failed for user 'SSO_APP'` even when the password is right.
- The DBA's normal backups (full nightly + log) apply to `SSO` like any other system.
- **Version:** SQL Server 2017 or later is recommended. SQL Server 2012 and 2014 also work (the
  one newer SQL feature Laravel uses is replaced), but `sso:check` shows a ✘ for the version,
  because they no longer get security updates.

**Check:** the DBA confirms `SSO_APP` can sign in with `SSO` as its database.

---

## 2. Get the release zip

**Easiest:** download `sso-vX.Y.Z.zip` and `sso-vX.Y.Z.zip.sha256` from
[GitHub Releases](https://github.com/tahir242/sso/releases). Every release is built and tested
automatically; the release notes list what changed (the same text as `CHANGELOG.md`).

**Or build it yourself** on a Windows machine with internet, PHP 8.4, Composer, Node.js 20+
and Git. In PowerShell:

```
git clone https://github.com/tahir242/sso.git
cd sso
git checkout vX.Y.Z
.\deploy\build-release.ps1 -Version vX.Y.Z
```

It creates **`..\sso-vX.Y.Z.zip`** (about 30 MB), next to the project folder. That one file is
what goes to the server. It contains the program, all packages, the compiled design files and
the `deploy` scripts. It does **not** contain `.env`, keys, uploads, logs or tests.

Copy the zip to the server, for example to `D:\Releases\`.

**Check:** the checksum matches. In cmd on the server:

```
certutil -hashfile D:\Releases\sso-vX.Y.Z.zip SHA256
```

prints the same value as the `.sha256` file (or the "SHA-256" line of the release notes).

---

## 3. First installation

### 3.1 Unpack

In cmd:

```
mkdir C:\sso
tar -xf D:\Releases\sso-vX.Y.Z.zip -C C:\sso
```

### 3.2 Create the settings file

```
set PHP=C:\php\php.exe
C:\sso\deploy\install.cmd
```

The first run only creates `.env` and stops. Open it with Notepad:

```
notepad C:\sso\.env
```

Fill in:

| Setting | Value |
|---|---|
| `APP_URL` | `https://sso.example.com` |
| `APP_KEY` | leave empty: the script fills it in |
| `DB_HOST` | the SQL Server, e.g. `"DBSERVER\\INSTANCE"` (in quotes, with two backslashes) or `db.example.com` |
| `DB_DATABASE` | `SSO` |
| `DB_USERNAME` | `SSO_APP` |
| `DB_PASSWORD` | the login's password, in quotes |
| `DB_TRUST_SERVER_CERTIFICATE` | `false` if the SQL Server has a proper certificate, otherwise `true` |
| `SSO_BACKUP_PATH` | folder for the nightly backups, ideally another disk or a share, e.g. `\\backup-server\sso` (empty = `storage\app\backups`) |
| `SSO_BACKUP_PASSWORD` | a new password of 16+ characters; put it in the password safe |
| `SSO_BACKUP_SQLSERVER_PATH` | folder **on the SQL Server machine** for a database copy, e.g. `D:\Backups\SSO`; empty if the DBAs back up the database |

Leave everything else as it is. Mail, Active Directory, WhatsApp and two-step verification are
**not** set here but in the admin console (step 3.6).

### 3.3 Install

Run the same script again:

```
C:\sso\deploy\install.cmd
```

It checks PHP, creates the application key and the token signing keys, creates all database
tables, loads the starting data (roles, quotes, occasions, helpdesk categories), builds the
caches and ends with a readiness report.

**Check:** the script ends with "Next:" and no error. In the report, ✘ for "No super-admin"
and for the scheduler and queue is normal at this point (fixed in the next steps).

`install.cmd` is for the first installation only. For every later version use `update.cmd`
(section 4): `install.cmd` does not replace the code.

### 3.4 Create the first administrator

```
cd /d C:\sso
C:\php\php.exe artisan sso:create-admin
```

Answer the four questions:

| Question | Example |
|---|---|
| Username | `sso.admin` |
| Full name | `SSO Administrator` |
| Email | `it@example.com` |
| Password | at least 12 characters; nothing appears while typing |

- Use a name that is not a staff member's Windows username (those may already exist).
- This is a local emergency account: keep its password in the password safe.
- To give your own Windows account admin rights, sign in as `sso.admin`, open
  **Admin console → Identity → Users → your account**, and add the role **super-admin**.

### 3.5 Background jobs (IT, once)

IT opens **cmd as administrator** and runs:

```
set PHP=C:\php\php.exe
C:\sso\deploy\scheduled-task.cmd
```

This creates the Windows task **"SSO scheduler"**, which runs every minute. It sends
emails, WhatsApp and push messages, signs users out of applications when they sign out of the
SSO, escalates waiting approvals, runs access reviews and helpdesk deadlines, and makes the
nightly backup. Nothing else (no service or worker) is needed.

- It runs as `SYSTEM`. If Apache runs as a different account, pass that account instead
  (`scheduled-task.cmd DOMAIN\account`; it asks for the password) so both can write to `storage\`.
- The task stores the full path to PHP. If PHP moves (for example to a new version), run the
  script again.
- To create it by hand in Task Scheduler instead: Create Task → "Run whether user is logged on or
  not" and "Run with highest privileges" → Trigger: Daily, repeat every 1 minute, indefinitely →
  Action: program `C:\php\php.exe`, arguments `C:\sso\artisan schedule:run`
  → Settings: "Do not start a new instance" if already running.

### 3.6 Start and configure

1. Restart Apache.
2. Open **https://sso.example.com/login** and sign in as `sso.admin`. Under
   **Account → Security**, turn on two-step verification with an authenticator app (recommended;
   each user decides for themselves).
3. Open **Admin console** (top right) → **Settings** and fill in:

| Settings page | What to set |
|---|---|
| General | Organisation name, logo |
| Mail | SMTP server, sender address; use "Send test email" |
| Active Directory | Domain controller, base DN, bind account; use "Test saved connection" |
| Notifications | WhatsApp (Green-API) details, which messages go by which channel; use "Send test WhatsApp" |
| Two-step verification | How long a computer is remembered, name shown in authenticator apps |
| Sign-in security | Lockout limits, password rules |
| Sessions | How long people stay signed in |
| Access requests, Helpdesk | Approval and helpdesk rules |

4. Register the applications under **Identity → Applications** (each gets a client ID and
   secret). How applications connect is explained at **https://sso.example.com/docs/integration**
   (visible to administrators).

### 3.7 Final check

```
C:\php\php.exe artisan sso:check --http
```

**Check:** no ✘ (on SQL Server 2012 or 2014 the version shows ✘, see 1.3). Every ⚠ warning is
understood and accepted. "Scheduler ran" and "Queue" show ✔ (wait 2 to 15 minutes after step
3.5).

Then copy **`.env`, `storage\oauth-private.key` and `storage\oauth-public.key`** to the IT
password safe.

### 3.8 Optional: speed test

From any machine with PowerShell, Apache Bench (`ab.exe`, in Apache's `bin` folder) and a copy of
the repository, against the live server:

```
.\tests\load\run-load-test.ps1 -BaseUrl https://sso.example.com -Ab C:\Apache24\bin\ab.exe
```

Target with 20 people at once: 95% of requests under 0.5 seconds and no errors. If it is much
slower, check that OPcache is on (1.1) and that Apache allows enough PHP processes (1.2).

---

## 4. Installing a new version

Use this for production and UAT. Versions can be skipped: going from 1.1 straight to 1.3 is
fine, because `update.cmd` applies every database change in between.

1. **Get** the new zip (section 2), read its release notes, and copy it to the server.
2. **Back up** first, on the server:
   ```
   cd /d C:\sso
   C:\php\php.exe artisan sso:backup
   ```
   Keep the previous release zip as well.
3. **Update:**
   ```
   set PHP=C:\php\php.exe
   C:\sso\deploy\update.cmd D:\Releases\sso-vX.Y.Z.zip
   ```
   Answer `Y`. The site shows a maintenance page for a minute or two while the script replaces
   the code, applies database changes and rebuilds its caches. `.env`, the keys, uploads and logs
   are never touched.
4. **Restart Apache** (required because of OPcache).
5. **Check:** `C:\php\php.exe artisan sso:check --http`, then sign in once.

**If the update script stops with an error**, the site stays on the maintenance page (on
purpose). Read the message; the details are in `storage\logs\`. After fixing the cause, run the
same `update.cmd` command again.

### 4.1 Going back to the previous version

1. Ask the DBA to restore the database from before the update (or the copy made by `sso:backup`
   in `SSO_BACKUP_SQLSERVER_PATH`). The older code does not understand a newer database.
2. Run `update.cmd` with the **previous** zip.
3. Restart Apache, then `C:\php\php.exe artisan sso:check --http`.

---

## 5. Development and test servers (from Git)

A development or test server can run straight from a Git checkout instead of release zips, so
it can follow a branch. It then needs Git, Composer 2 and Node.js 20+ as well (section 0), and
the SSO folder is the checkout:

```
git clone https://github.com/tahir242/sso.git C:\sso
```

The first installation is the same as section 3 from step 3.2, except that the packages and
design files are built first:

```
cd /d C:\sso
composer install --no-interaction
npm ci
npm run build
```

**To update** to the newest code (or `git checkout vX.Y.Z` for a release):

```
cd /d C:\sso
php artisan down --retry=60
git pull
composer install --no-interaction
npm ci
npm run build
php artisan migrate --force
php artisan optimize
php artisan filament:optimize
php artisan up
```

Then restart Apache and run `php artisan sso:check`.

- Do not use a Git checkout for production: it ships the tests and developer tools, and needs
  internet and the build tools on the server.

---

## 6. Running it day to day

### Health check

```
php artisan sso:check
```

Shows in one table whether the database, keys, background jobs, mail and Active Directory are
working. Run it after any change and whenever something seems wrong.

The same checks, plus facts about the server, PHP (version, extensions, OPcache), Laravel, the
database (version, size, largest tables), the queue and the disk, are in the admin console under
**Settings → System information** (super-admins only). That page reads everything through Apache,
so it shows the PHP and `php.ini` the site really uses, which can differ from the command line.

### Changing `.env`

The settings are cached for speed. After editing `.env`, run:

```
php artisan optimize
```

and restart Apache. Without this, the change has no effect.

### Backups

- Every night at 01:30 the SSO makes an encrypted backup (`.zip`, AES-256, the backup password)
  of the keys, `.env` and uploaded files into `SSO_BACKUP_PATH`, plus a checked database copy
  into `SSO_BACKUP_SQLSERVER_PATH` when that is set. The last 14 are kept.
- Make one by hand: `php artisan sso:backup`.
- Check one: `php artisan sso:backup --verify=<path to the zip>`; it should say
  "complete and readable".

### Restore drill (before go-live, then every 6 months)

1. `php artisan sso:backup`, then `php artisan sso:backup --verify=<archive>`.
2. On a spare machine: restore the database copy into a new database; open the archive with 7-Zip
   and the backup password; put `keys\*` into `storage\`, `env\.env` into the SSO folder (point
   `DB_*` at the restored database), and `files\*` into `storage\app\private\`.
3. Run `php artisan sso:check`, then sign in to an application through the restored SSO. If the
   keys were restored, people stay signed in to their applications.
4. Write down how long it took. Target: under 2 hours.

**What happens if something is lost:** without `oauth-private.key` everyone is signed out of
every application once (new keys are created; not a disaster). Without `APP_KEY` the saved
passwords for mail, Active Directory and WhatsApp can't be read and must be entered again in
Settings.

### Things to look at regularly

- **Admin console → Audit → Sign-in activity:** failed sign-ins and lockouts.
- **Failed background jobs:** `php artisan queue:failed` lists them; after fixing the cause,
  `php artisan queue:retry all` sends them again.
- **Logs:** `storage\logs\laravel-<date>.log` (kept 30 days).
- **Access reviews:** schedule them in the admin console (Audit → Access reviews).
- **New releases:** [GitHub Releases](https://github.com/tahir242/sso/releases); security fixes
  are listed first in the release notes.

### Automatic clean-up

Every night the scheduler deletes what the SSO no longer needs, so the database stays small
however many people use it (in batches, so nothing is locked for long):

| What | Kept for |
|---|---|
| Expired and revoked tokens and sign-in codes (`passport:purge`, 01:15) | 7 days after they expire |
| Application sessions (`sso:prune`, 01:00) | 30 days after sign-out |
| Sign-in events (Audit → Sign-in activity) | 1 year |
| Change history (who changed what in the admin console) | 1 year |
| Read notifications | 90 days (unread ones are kept) |
| Remembered computers | until they expire |
| Failed background jobs | 30 days |

To keep audit records longer (for example for an inspection), change the numbers in
`app\Support\Operations\Retention.php` before the next night, or take a database backup first.
Run it by hand under Admin console → Maintenance commands → Prune old records.

---

## 7. Troubleshooting

| Problem | Cause and fix |
|---|---|
| "PHP not found" from a script, or `'php' is not recognized` | Set the PHP to use first: `set PHP=C:\php\php.exe`, or add `C:\php` to the system `PATH`. |
| `Login failed for user 'SSO_APP'` | The database in `DB_DATABASE` doesn't exist, or the login has no rights on it, or the password is wrong. The DBA checks section 1.3. |
| `could not find driver` | PHP's `pdo_sqlsrv` extension is not loaded (1.1), or the ODBC driver is missing. |
| "500 / Server Error" page | Read the newest file in `storage\logs\`. |
| Site stuck on the maintenance page | An update stopped halfway: fix the cause and run `update.cmd` again. Only if you are sure the code is complete: `php artisan up`. |
| Change in `.env` has no effect | Run `php artisan optimize` and restart Apache. |
| Changed code has no effect | Restart Apache (OPcache). |
| No emails or WhatsApp messages | `sso:check`: is the scheduler running? Is mail set up in Settings? See `php artisan queue:failed`. |
| "Scheduler not running" in `sso:check` | The scheduled task is missing or disabled, or PHP moved: Task Scheduler → "SSO scheduler" → Last Run Result. Rerun `scheduled-task.cmd` as administrator. |
| Everyone signed out of the applications | The signing keys in `storage\` were replaced or lost. Restore them from the backup or the password safe. |
| Windows sign-in fails for everyone | Active Directory settings or the bind account password: Admin console → Settings → Active Directory → "Test saved connection". |
| Administrator locked out | Create a new emergency administrator with `php artisan sso:create-admin`. |

---

## 8. Reference

### Scripts (in `C:\sso\deploy\`)

| Script | When | What it does |
|---|---|---|
| `install.cmd` | Once, first installation | Creates `.env`, the keys and the database tables, builds the caches |
| `update.cmd <zip>` | Every new version | Replaces the code, keeps settings, keys, uploads and logs, updates the database |
| `scheduled-task.cmd [account]` | Once, by IT as administrator | Creates the Windows task that runs background jobs every minute |
| `build-release.ps1 -Version vX.Y.Z` | On a build machine, not the server | Builds the release zip (section 2) |

### Commands (`php artisan …` in the SSO folder)

| Command | Use |
|---|---|
| `sso:check` | Health / readiness report (`--http` also tests the live site) |
| `sso:create-admin` | Create an administrator account |
| `sso:backup` | Make a backup now (`--verify=<zip>` checks one) |
| `optimize` | Rebuild the caches after changing `.env` |
| `queue:failed` / `queue:retry all` | Show / resend failed background jobs |
| `down` / `up` | Turn the maintenance page on / off |

### Web addresses

| Address | What |
|---|---|
| `https://sso.example.com/login` | Sign in |
| `https://sso.example.com/home` | Staff portal (their applications, requests, account) |
| `https://sso.example.com/admin` | Admin console |
| `https://sso.example.com/docs/integration` | How to connect an application (administrators) |
| `https://sso.example.com/docs/api` | API reference (administrators) |
| `https://sso.example.com/.well-known/openid-configuration` | OpenID Connect details for applications |
