# Changelog

What changed, and what you have to do about it.

Entries are written for somebody about to upgrade a running installation. Anything needing manual
action is under **Before you upgrade** - that section is the one to read, and `docs/upgrade.md` points
here for exactly that reason.

## 1.12.0 — 2026-12-07

The Security screen now says when each finding was last seen, shows how serious each site's findings
are without opening them, and can be narrowed to the serious ones. One migration, no configuration.
Run `php artisan migrate` after upgrading, as `docs/upgrade.md` describes.

### Added

- **"Last seen" on security findings**, on the Security screen and on a site's Security tab. It is the
  time of the report the finding rests on - not of the last evaluation, which happens hourly whether or
  not the site has said anything. After updating a site, an old "last seen" means it has not reported
  that fact again yet; a recent one means it has, and the problem is still there. Findings already open
  gain it at their next evaluation, within the hour.
- **A severity filter** on the Security screen: all, high and above, or critical. It lists only the
  sites with something that serious, says how many of the fleet that is, and combines with the
  one-rule filter.

### Changed

- Each site's heading on the Security screen counts its findings by severity instead of giving one
  total.
- **Critical badges are now solid red**, so they can be told apart from high ones, which keep the
  tinted style. This applies wherever a finding's severity is shown.
- **The scheduled-backup sweep loads each site's organisation and connector in batches.** It asked
  for them to be loaded up front, but the cursor it read sites through ignores that, so every site
  that was due cost extra queries. It now reads sites in batches by id, which honours it. Which
  backups are requested, and when, does not change.

### Security

- **Dependencies updated for 103 published advisories.** `composer audit` reported them across fifteen
  packages: `laravel/framework`, `predis/predis`, `guzzlehttp/guzzle`, `league/commonmark`,
  `nesbot/carbon`, the passkey stack (`web-auth/webauthn-lib`, `web-auth/cose-lib`,
  `spomky-labs/cbor-php`, `spomky-labs/pki-framework`), five Symfony components (`html-sanitizer`,
  `http-kernel`, `mailer`, `routing`, `serializer`) and, in development only, `laravel/pint`.
  `composer.lock` now pins releases that carry the fixes: Laravel 13.46.0, Predis 3.8.1, Guzzle 8.7.0,
  `webauthn-lib` 5.3.19 and Symfony 8.1.14, among others. The other Symfony components, Guzzle's
  `promises` and `psr7`, and a few polyfills and contracts moved with them because the new releases
  require it. No constraint in `composer.json` changes, and nothing moved to a new major or minor line.

  No migrations, no configuration, nothing to change in your `.env`. Rebuild the image to pick the
  updates up: `docker compose up -d --build`.

  The weekly dependency check had failed every Monday since 16 November, and the container image scan
  on `main` had been failing on the same packages. Both pass again with this lockfile. This is an update
  to the latest patch releases, not an assessment of whether Manager's own code reaches each advisory,
  so treat it as worth doing promptly.

- **Dependencies updated again, for 42 advisories published since.** `composer audit` reported them
  across eleven packages: `guzzlehttp/guzzle`, `mtdowling/jmespath.php`, `vlucas/phpdotenv`, and eight
  Symfony components (`error-handler`, `html-sanitizer`, `http-foundation`, `http-kernel`, `mailer`,
  `mime`, `routing`, `serializer`). `composer.lock` now pins Guzzle 8.8.1, jmespath 2.11.0, phpdotenv
  5.8.1 and Symfony 8.2.2. The rest of Symfony, Guzzle's `psr7` and a few smaller libraries moved with
  them because the new releases require it.

  **Symfony moves from the 8.1 line to 8.2.** That is a minor line, unlike the update above, and it is
  not a choice: for most of these components the fix is not published on 8.1. `composer.json` does not
  change, because Laravel already allows it. Nothing in Manager's own code needed to change, and the
  whole test suite, static analysis and the Invariants pass on the new set.

  The front-end build tool, Vite, is updated for one critical advisory in its development server. That
  tool is used only to build `public/build`, which is committed, and the image does not contain it, so
  an installation never runs it; the JavaScript bundle's file name changes because the tool did.

  No migrations, no configuration, nothing to change in your `.env`. Rebuild the image to pick the
  updates up: `docker compose up -d --build`. The weekly dependency check failed on 21 December on
  these advisories; `composer audit --locked` and `npm audit --audit-level=high`, the two commands it
  runs, now report nothing.

- **`league/commonmark` updated to 2.11.1 for one advisory published the day after.** A small amount of
  Markdown (about 32 KB) could exhaust a 128 MB memory limit by getting round the library's limits on
  table cells and placeholders. Manager renders Markdown for the changelog screen and for the body of
  its emails, so the update is worth taking. The fix is not published on the 2.10 line. `nette/schema`
  and `nette/utils` moved with it because it requires them; `composer.json` does not change.

  No migrations, no configuration. Rebuild the image to pick it up: `docker compose up -d --build`.

## 1.11.0 — 2026-11-09

Manager now flags a site running a Craft release that a published security advisory says is
vulnerable, by comparing its version against the advisories rather than relying on Craft's update feed
to have marked something critical. One migration, no configuration. Run `php artisan migrate` after
upgrading, as `docs/upgrade.md` describes; the first advisory fetch happens within the hour, or
immediately with `php artisan manager:advisories:sync`.

**Expect new findings on sites that are behind.** A site on an old Craft release can be inside the
range of several advisories at once, and each such site gets one `craft_known_vulnerability` finding
as serious as the worst of them. Critical and high findings go out as alerts to every notification
destination that wants findings, so a fleet with sites well behind will hear about them on the first
pass. That is the feature working; it is also why this is a minor release.

### Craft vulnerabilities by version number

This week Craft's security team said that an SQL injection through the element search endpoint,
fixed in 4.18.9 and 5.11.2, had an unauthenticated route to it and that exploit attempts were being seen in the wild. A site on 5.7.5
was not flagged, because Manager's only Craft security signal was whether Craft's own update feed had
marked a release critical, and that feed is cached by each site for 24 hours and is where the flag
arrives late or not at all.

- **A new finding, `craft_known_vulnerability`.** Raised from the version the site reports against the
  advisories in Packagist's public security-advisories feed, which carries GitHub's advisory database.
  It names the advisories by identifier and severity, says which release takes the site out of all of
  them, and needs no permission to be granted. It resolves itself on update, and an acknowledgement
  reopens if a later advisory also applies.
- **It proves a version, not an exposure.** Many of these depend on configuration Manager is not told
  about, so the finding links the advisories and says to read them. It never softens its severity on a
  guess, and Manager does not retrieve or store advisory descriptions.
- **The element search injection is built in.** The advisory had not reached the feed when this was
  written, so Manager ships it directly - Craft 4 below 4.18.9 and Craft 5 below 5.11.2 - and drops its
  own copy the moment the feed carries it. The start of the Craft 5 range is assumed to be every 5.x
  release rather than stated by Craft; the Craft 4 range is as VulnCheck gives it.
- **`manager:advisories:sync`, hourly.** One request to `packagist.org` naming the package `craftcms/cms`
  and nothing else. A failed or malformed answer leaves what is stored untouched and exits non-zero, and
  an empty answer is never read as "there are no advisories". Set `MANAGER_ADVISORIES=false` to turn
  the fetch off; the finding then knows only the advisories Manager ships with.
- **Craft core only.** The feed is keyed by Composer package and the inventory reports plugin
  handles, so plugins keep the existing outstanding-security-release check until the two can be mapped.

Connector 1.16.2 closes the other half of this: the daily update report now asks Craft for a fresh
answer instead of reading its 24-hour cache, so the existing *outstanding security release* finding
arrives sooner as well. Nothing here depends on it.

## 1.10.1 — 2026-11-09

Security updates to the Symfony components Manager is built on. No migrations, no configuration, nothing
to change in your `.env`. Rebuild the image to pick them up: `docker compose up -d --build`.

### Symfony components updated for fourteen published advisories

Between 28 October and 4 November the Symfony project published fourteen security advisories against
seven components Manager depends on: `filesystem`, `html-sanitizer`, `http-foundation`, `http-kernel`,
`mime`, `routing` and `serializer`. Every one is fixed in a patch release of the 8.1 line, and
`composer.lock` now pins those releases (8.1.10 for `mime`, 8.1.11 for the rest). Two further packages
moved with them, `league/uri` and a few Symfony contracts and polyfills, because the new releases
require it.

Manager's own exposure looks small, and this is why the update is not urgent: it sets no link or media
host allow-lists on the HTML sanitizer that renders release notes, it declares no host-based routes,
it does not use the serializer's file or data-URI normalizers, and it trusts an explicit list of
proxies (`MANAGER_TRUSTED_PROXIES`) rather than the `private_ranges` shortcut. That is a reading of
Manager's code, not a test of each advisory, so update anyway.

The weekly dependency check had been failing since 2 November, first on `symfony/mime` alone and then on
all of the above. It passes again with this lockfile.

## 1.10.0 — 2026-10-22

Manager now raises a finding on every site running a PHP release with a published security
vulnerability, starting with PHP2Shell, and the Security screen can be filtered to the sites that have
a given finding. No migrations, no configuration, nothing to do on upgrade. The finding appears on the
next hourly pass, or when a site next reports.

### PHP releases with a published vulnerability

On 21 October the PHP project fixed two critical remote code execution vulnerabilities, CVE-2026-109618
and CVE-2026-109619, in PHP 8.2.35, 8.3.36, 8.4.27 and 8.5.12. Any site below those on its branch now
has a **critical** `php_known_vulnerability` finding on the Security screen, which goes out as an alert
to every notification destination that wants findings. A site on PHP 8.1 or older, which has no fixed
release, is always affected and is told to move to a supported branch.

It needs no permission to be granted: the version comes from the inventory every site already sends.
The advisories are a list in Manager, so the next one is a Manager release and nothing a site's owner
has to update.

The finding is careful about what a version number cannot prove:

- A Debian, Ubuntu or Sury package such as `8.3.6-1ubuntu1.2` may already carry the fix under the
  older number, so it is raised as **high**, asks you to check your vendor's advisory, and says to
  acknowledge it if the package is patched. A Red Hat package is also backported but carries no suffix
  and reads as critical; acknowledge it too.
- On a site whose queue runs from cron the version is the command line's, which can differ from the
  web server's. The finding says so, and says when the runtime report shows mod_php, which the PHP
  project rates the highest risk.
- The advisory's interim mitigations are listed, and never lower the severity: Manager does not
  report the two settings they turn on, so it cannot tell a mitigated site from an exposed one.

An acknowledgement covers the advisories the finding named when it was made, and reopens if a later
advisory applies to the same site.

### Which sites have this finding

Beside every finding on the Security screen there is now **Every site with this**, which lists only the
sites that have it and says how many of the fleet that is, worst first. The address is
`/security?rule=<rule>`, so it can be linked or bookmarked, and it works for every security rule. A key
that is not a security rule is ignored and the whole fleet is shown, so a mistyped one cannot read as
a clean fleet.

### Smaller

- The audit entry written when an acknowledgement is withdrawn because a finding changed subject no
  longer says "the certificate was renewed" whatever the rule was.
- Documentation: the monitoring page describes the new rule and the filter, and the rule count is
  thirty.

## 1.9.1 — 2026-10-21

Documentation only. No code, no migrations, no configuration, nothing to do on upgrade.

### The connector page still described six cron lines

Connector 1.16.0 added `php craft manager-connector/run`, one cron entry every five minutes that sends
the heartbeat and collects work every time and runs each of the other reports when it is due. The
connector's own documentation was updated with it, but that is not the documentation this site
publishes: `/docs` is built from this repository, and its connector page still told people to schedule
six separate commands and to "schedule all six".

The **Scheduling** section of the connector page now leads with the single line and the `webTrigger`
setting that goes with it, and keeps the six per-task lines as the alternative, with the warning that
one site should use one approach or the other, since the per-task commands do not share `run`'s claims
and the two together would send some reports twice. The console commands table gains `run`, and the
`system` and `logins` commands it was missing.

## 1.9.0 — 2026-10-21

You can now say how many days before a TLS certificate expires it becomes a finding, an acknowledged
certificate warning no longer silently covers the next certificate, closed findings can be read with
the reasons given for them, and Manager shows the Node.js version each site's project files ask for.
One migration, adding a nullable column to `organisations`, and every organisation keeps the 30-day
certificate window it had until it chooses otherwise. **Before you upgrade:** this release needs
`coysh-digital/manager-protocol` 1.10, so run `composer install` after checking out the tag; that is
the usual step, and nothing else is needed. Connectors do nothing different until they are on
connector 1.16. The stylesheet is rebuilt, so a browser may need a hard refresh to pick it up.

### Node.js version, as declared by the project

A site's `.nvmrc`, `.node-version` or `package.json` (`engines.node`) says which Node.js it needs, and
nothing in Manager showed it. A connector on 1.16 now sends it, and the **What this site is running**
panel on the overview, and a **Node.js (declared)** panel on Health, show it with the file it came
from, such as `20.11.0 (.nvmrc)`.

It is what the project files ask for, **not what is installed on the server**: the connector only
reads the file and runs nothing. Both screens say so under the figures.

The row has three states, because they mean different things:

- a version and its file;
- **Not declared**, when the connector looked and none of the three files names a version - nothing
  to do;
- **Not reported - connector update needed**, when the site's connector is older than 1.16 and was
  never asked.

A site that has sent no runtime report at all (`runtime:read` not granted, or nothing arrived yet)
shows no row, rather than a prompt to update a connector that may be up to date.

The report is `system.v4`, which the platform now advertises first, so a connector on 1.16 starts
sending it as soon as this release is running. `system.v1` to `system.v3` are still accepted, so
sites whose plugins have not been updated carry on reporting. The value is stored in the report's
existing payload; there is no new column.

### Set the certificate warning window (Settings)

Until now a certificate was flagged 30 days before it expired, always. A Let's Encrypt certificate
lasts 90 days and renews itself around 30 days before the end, so under that window it was flagged on
every renewal cycle until the renewal landed, and the finding taught people to acknowledge it
without reading.

**Settings → General → Warn about expiring certificates** takes a whole number of days from 1 to 90
(owners only, and it asks for your password again like the other settings on that screen). A window of
14 days flags a Let's Encrypt certificate only when a renewal has genuinely been missed. Leave it
empty to follow the installation's default, 30, which `MANAGER_CERTIFICATE_WARN_DAYS` changes for the
whole installation; a blank value there means 30 rather than zero. Saving writes an
`organisation.certificate_warn_days.updated` audit event. The hourly sweep applies a new window to
every site, so findings catch up within the hour.

The finding is rated high inside seven days, or inside the whole window if that is shorter, so a
window of 5 days does not rate a certificate as urgent before it is even a warning. The Security
tab's Expires row and the `manager:certificates:check` output use the same window.

### An acknowledgement belongs to one certificate

Acknowledging a certificate warning is a statement about that certificate. A certificate that renews
every few days is always inside the window, so its finding never resolved, and the acknowledgement
quietly covered every certificate that came after it. When the expiry date moves while the finding
stays open, the acknowledgement is now withdrawn, the finding goes back to open, and the audit log
records `finding.reopened` with the reason it had been acknowledged for. Nobody is notified a second
time: the finding never closed, so a destination has already been told about it. Acknowledging again
is one click. No other finding is affected.

### Acknowledgement comments were recorded and shown nowhere

Acknowledging a finding requires a reason, and the reason was saved on the finding and in the audit
log - and then displayed only while the finding was still open. Once it resolved, the card went with
it, and the audit log printed `finding.acknowledged` with nothing to say which finding or why.

- **Audit log.** The site's Audit tab and the fleet Activity log now show, under a finding's
  acknowledged, reopened or resolved entry, which finding it was and, for an acknowledgement, the
  reason given. Entries written before this release name the rule key instead of the title, because
  the title was not recorded then and the log cannot be edited. The title is now part of those three
  events' recorded detail; the chain still verifies, and nothing already written is touched.
- **Security tab.** "Recently resolved" now shows each finding's severity, and who acknowledged it,
  when, and why. When there are more than five, **Show all** opens the full list, newest first and
  paged, at `?history=all` on the same page.

A finding keeps one row per rule, so the Security tab's history is the latest closure of each rule.
If a rule has opened again, its earlier closure is in the audit log and not on the tab.

## 1.8.2 — 2026-10-21

The dashboard is easier to read, in dark mode above all, the Activity log says which site it is
filtered to, and the front-end build tools are updated past four published advisories. No migrations,
no configuration, nothing to do on upgrade beyond the usual `composer install` after checking out the
tag. The stylesheet and script are rebuilt, so a browser may need a hard refresh to pick them up.

### Dark mode was too dim to read comfortably

The secondary and tertiary text colours - the labels, timestamps, counts and captions that sit under
and beside the main content - were too close to the background. In dark mode the tertiary text measured
4.4:1 against a card, short of the 4.5:1 that WCAG sets for small text, and it is the colour most of
the small print is set in. They are brighter now:

| | Before | After | Contrast on a card, before and after |
|---|---|---|---|
| Dark secondary text | `#a79f9b` | `#cfc8c3` | 6.9:1 to 10.8:1 |
| Dark tertiary text | `#857d79` | `#a8a09b` | 4.4:1 to 6.9:1 |
| Dark grey (neutral badges) | `#8f8884` | `#b0a8a3` | 5.1:1 to 7.6:1 |
| Light tertiary text | `#8a847f` | `#6f6a65` | 3.7:1 to 5.4:1 |

The light theme had the same problem on the same colour, at 3.7:1, so it moves too. The alert emails
use the light value for their footer and take the same change.

### Smaller text is no longer smaller than 11.5px

Labels, captions and counts were set as small as 9px. Nothing is below 11.5px now, and what was 11px is
12px. Column headings, section labels and meta lines such as "first seen 3 days ago" are set in the
sans-serif face rather than in monospace, with the letter-spacing eased to suit; monospace stays on
what is code or an identifier - hashes, IP addresses, versions, domains, rule names and sequence
numbers.

### The activity log now shows which site it is filtered to

A site's Audit page links to **Open in the fleet log**, which opens the Activity log for that site
alone. Nothing on the Activity log said so: the page looked like the whole fleet's history, and the
only filter it offered was the outcome. Pressing **Apply** on that filter then dropped the site and
quietly widened the log to every site.

The Activity log now has a **Site** filter beside the outcome one, set to the site you came from, and
a note beside the filters reading "Showing activity for" that site. Applying either filter keeps the
other. The list offers only your own organisation's sites, and an address that matches none of them
says so rather than showing an empty log as though nothing had happened.

### The build tools had known advisories

`npm audit` reported four, two high and two critical, in `vite`, `concurrently`, `shell-quote` and
`source-map-js`. All four are development tools that build the stylesheet and script: none is part of
what an installation runs, and `public/build` is committed precisely so that a deployment needs no
Node. They were still in the tree the project is built from, and the *Supply chain* check on the
repository had been red for it.

The lockfile now resolves each past its fix, within the version ranges `package.json` already allowed,
so `package.json` itself is unchanged. Vite's bundler moved with it, which is why the compiled
stylesheet and script have new file names; their content is the same.

## 1.8.1 — 2026-10-16

A fix to one button. No migrations, no configuration, nothing to do on upgrade beyond the usual
`composer install` after checking out the tag. The stylesheet is rebuilt, so a browser may need a
hard refresh to pick it up.

### Acknowledge could not be confirmed (#105)

Clicking **Acknowledge** on a finding opens a field for the reason and a **Confirm** button. On the
Security screen, a site's Security tab and Findings, the card around the list cut that popover off
where it hung below the card, so the button was out of reach and a finding could not be acknowledged
from those rows. Which rows were affected depended on where they sat: the last row in a card lost
its button, and on a site's Security tab every finding did.

The card now clips sideways only, so the popover shows in full, and a long domain or rule name still
cannot widen the page. The two footers that sit against a card's bottom edge keep their rounded
corners. A test now fails if the popover is put back inside anything that clips vertically.

## 1.8.0 — 2026-10-16

Two limits on how much Manager can say, and one fix for saying the same thing twice.

**Before you upgrade:** a destination is now sent at most **20 notifications a day** unless you
say otherwise, where before it was sent every one. If a mailbox legitimately receives more than that,
raise it in Settings → Notifications, or set `MANAGER_NOTIFICATION_DAILY_LIMIT=0` to remove the limit
for the whole installation. Anything over the limit is not lost silently: it is listed under the
destination as "not sent". Two migrations, both adding a nullable column.

### A finding that keeps reopening emailed every time

A finding resolves when the latest report no longer shows the problem, and reopens when a later one
does. That is right, and for a setting that two reports disagree about it meant one email per
disagreement, around the clock. One site sent two an hour for as long as anybody looked.

A finding now remembers when it last sent a notification, and a reopening inside 24 hours of that is
recorded in the audit log and shown as open, but not announced again. The window is measured from the
last notification rather than from when the finding reopened, which resets every time and would never
have let the window pass. Set `MANAGER_NOTIFICATION_REOPEN_QUIET_HOURS` to change it, or `0` to
announce every reopening as before.

It does not make the underlying disagreement go away, and nothing here pretends to: a finding that
flips is telling you the site reports two different things, and that is worth finding.

### The same problem could be announced twice at once

Two reports for one site arriving together each read the findings before either had written, so both
saw the problem as resolved, both reopened it, and both sent the email. The read is now locked for
the length of the evaluation.

### A daily limit on each destination

Each destination has its own limit, shown beside it on the Notifications page and changeable there.
Leave it blank for the installation default, set a number for that destination, or `0` for none - a
zero is a decision, and the default does not apply to it. `MANAGER_NOTIFICATION_DAILY_LIMIT` sets the
default and is `20` out of the box.

Counted over a rolling 24 hours, and counting only what was sent: a failed attempt delivered nothing
and does not use any of the allowance. Being over the limit is not a failure, so it never counts
towards the ten consecutive failures that stop a destination, and it is not retried. **Send a test**
is exempt, since somebody testing a destination wants to know whether it is reachable and not whether
it has been busy.

There was previously no way to change a destination after adding it. The limit is the first setting
that can be; the rest still means removing it and adding it again.

## 1.7.4 — 2026-10-02

Dependencies only. No application code changed, no migrations. Run `composer install` after checking
out the tag, as for any release.

### Security advisories in three dependencies

`composer audit` and the container image scan both went red on `main` after advisories were published
against packages locked here, so a fresh build of 1.7.3 ships them:

- `league/commonmark` 2.9.0 → 2.10.3: denial of service through crafted code fences, reference links and
  emphasis delimiters (high), and in the SmartPunct and Attributes extensions.
- `league/flysystem` 3.35.2 → 3.36.0 (with its S3 adapter and local adapter): a malformed UTF-8 path
  bypasses the control-character check (low).
- `laravel/framework` 13.23.0 → 13.34.0: XSS in the debug page (low), which is only rendered with
  `APP_DEBUG=true`.

The framework update brought its dependencies with it, including Guzzle 7 → 8. The full test suite
passes unchanged. If you have code of your own calling Guzzle directly, read its upgrade notes first.

## 1.7.3 — 2026-10-02

Two findings that were wrong on correctly configured sites. Nothing to do on an existing
installation, no migrations, and **no connector update is needed** - both fixes are in how the
platform reads what connectors already send. Open findings of these two kinds resolve on the next
evaluation after you upgrade.

### "PHP opcache is off in production" fired on sites with opcache on

A runtime report is taken by whichever process sends it, and on most hosts that is the queue worker or
cron - the command line, which reads its own `php.ini`, where `opcache.enable_cli` is off by default.
The report therefore described the CLI's opcache and the rule read it as the web server's. Forge
exposed it first because it runs the queue under the CLI, but any host that does is affected.

The rule now says nothing when the report came from the command line, or did not say which SAPI it came
from. The Health tab shows "Not measured (CLI)" rather than an amber "Off". A site whose report arrives
from FPM or Apache is judged exactly as before.

### "Updates can be installed from the control panel" fired when admin changes were off

Craft ignores `allowUpdates` when `allowAdminChanges` is false, and the connector reports the raw
`allowUpdates` value. A site that locks down admin changes - the recommended production setup - and
never mentions `allowUpdates` was reported as allowing updates. The rule now needs both, and the
Security tab shows "No (admin changes off)" for the overridden case. A connector that does not send
`allow_admin_changes` keeps the previous behaviour.

## 1.7.2 — 2026-08-18

Documentation only. No code changed, no migrations, nothing to do on an existing installation.

### The rollback page named a version from seven releases ago

`docs/rollback.md` told you to `git checkout v1.0.0` and set `MANAGER_VERSION=1.0.0`, while
`getting-started.md` and `upgrade.md` had both moved to 1.7.1. The page is read during an incident,
by somebody who has just had an upgrade go wrong, and the worked example was a rollback across the
entire history of the project rather than the one they were almost certainly doing.

Pasted as written it does not silently corrupt anything - the schema section immediately below is
emphatic about restoring the database first - but it strands an operator on a release seven minors
behind, and it invites the reading that 1.0.0 is somehow the safe fallback. The example is now the
release before the current one, and the page says that is the rule, because an example with no
stated rule is an example that drifts.

`tests/Invariants/DocumentedVersionTest.php` now holds the four documents to the changelog. This
repository states its version in prose and in nothing a compiler reads, and it was the only one of
the four with no check at all - which is precisely why it was the one that drifted.

## 1.7.1 — 2026-08-17

Documentation only. No code changed, no migrations, and nothing to do on an existing installation —
but if you installed by following the documentation and it did not work, this is why.

### The documented install now works as written

Following `docs/install.md` exactly could not produce a running installation, and had not been able
to for some time. Nothing here changes a running installation; it is the first ten minutes that was
broken.

- **`.env.example` shipped the wrong database host.** It said `DB_HOST=db`, which is the service name
  in the local development environment, not the one in the compose file it gets copied into - that is
  `postgres`, and `db` does not resolve on the compose network. The result passed every check the
  container makes, because those checks are about a configuration being dangerous rather than
  reachable, and then failed at the first migration. `DB_DATABASE` and `DB_USERNAME` had drifted the
  same way and are now `manager`, as the environment reference always said. `DB_PASSWORD` now ships
  empty rather than as `db`, so compose stops and names the variable instead of starting Postgres on
  a password published in this repository. **An existing installation is unaffected** - this is the
  file new installs copy, and nothing reads it afterwards.
- **`MANAGER_HTTP_PORT` is in `.env.example`.** The setting is not new: the host port has been
  configurable all along, and 8080 being taken is a common enough first experience that the compose
  file has a comment about it. It was only ever written down in the environment reference, so an
  operator hitting `Bind for 127.0.0.1:8080 failed: port is already allocated` had to find it in a
  document they had no reason to be reading. It is now in the file they are already editing, and in
  [install.md](docs/install.md), [troubleshooting.md](docs/troubleshooting.md) and
  [reverse-proxy.md](docs/reverse-proxy.md).
- **The install no longer tells you to clone into `/opt/manager`.** That path needs root on a fresh
  server and on macOS, and no page mentioned `sudo`. It was never load-bearing - the compose build
  context is relative and nothing refers to the path - so the documentation now clones into a
  directory of your choosing and says so. `upgrade.md` and `rollback.md` follow.
- **The quick start in `README.md` could not have worked.** It brought the stack up before generating
  `APP_KEY`, which the container refuses to start without; it omitted the backup keypair entirely;
  and it generated keys with `exec` and no `--show`, against a container whose filesystem is
  read-only. It is now the same sequence `install.md` gives.

### Said more plainly

- **The install page no longer presents cron as a step you have to do.** It listed a crontab as
  numbered step 4 of adding a site, with no hint it was optional - while the plugin's own page said
  "Cron is optional. Everything works out of the box without it." The install page was also two
  entries short of the real crontab, which is what a second copy of something always becomes. It now
  says what cron changes - *when* a site reports, not *whether* - and links to the one page that
  carries the full schedule.
- **The documentation has stopped dating its own features.** "Since 1.1.0", "from 1.3.0", "from
  connector 1.11.0" and the paragraph about what `.env.example` used to ship were all facts about
  our release history rather than about the software somebody is running, and one of them had gone
  stale enough to be untrue. Version numbers that are a *requirement* stay, because those are
  actionable: Postgres 15+, Craft 4.4+, and a connector older than 1.13 still sending a backup in
  one request. So do the worked examples in the getting-started, upgrade and rollback pages, which
  are where this repository states the version it is on.

## 1.7.0 — 2026-08-17

Six small things, one of which changes when this platform makes a request to a managed site.

**Before you upgrade:** pressing **Refresh** on a site now also checks what that site serves to the
public, which means this installation originates a request to a customer's host on somebody's
timing rather than only on the 05:30 schedule. It is floored to once per site per ten minutes,
**Refresh all** does not do it at all, and `MANAGER_PROBE_ON_REFRESH=false` turns it off while
leaving the daily sweep exactly as it was. If your own monitoring alerts on outbound patterns, this
is the line to read. No migrations.

### Granting a site's read permissions no longer takes seven presses

A newly paired site arrives with `inventory:read` and nothing else, and the six remaining read-only
capabilities each had their own button. **Grant all read-only** does them in one press.

`backups:create` is not in it and cannot be. The request carries no capability name at all - the set
is derived on the server from the same list invariant 7 keeps backups out of - so unlike the single
grant route, there is nothing here for a crafted request to name. Taking a copy of a site's database
still needs its own confirmation, with the site's name typed out. The button says so, beside itself.

Each capability still writes its own history entry and its own audit event, so the permission log
reads the same whether somebody pressed this once or the individual buttons six times. The button is
not rendered once there is nothing left to grant, or on a site with no connector.

### What a site serves to the public can be checked now, rather than tomorrow

That panel was filled by a daily sweep and by nothing else, so a site added this morning showed
"Not checked yet" until 05:30 the next day - which is the worst moment for it to be empty, because
it is the moment somebody is correcting headers and wants to know whether it worked.

Refresh now queues that check alongside the connector jobs it already queued. It is queued rather
than done inline, so the button never waits on somebody else's server, and it is floored to once
every ten minutes per site however often the button is pressed. That floor is not a nicety: this
route answers without reloading the page, and the browser re-posts the form whenever it cannot read
the answer, so "safe to do twice" has to be true of the outbound requests and not only of the queued
jobs.

**A site with no active connector is now checked too**, where pressing Refresh previously answered
that there was nothing to do. It is the one site where the view from outside is the only view there
is, and it is exactly the site somebody presses Refresh on while they are waiting for pairing.

**Refresh all does not do this**, deliberately. One press turning into ten requests to each of two
hundred customers' servers within the same few seconds is a different thing from checking the site
you are looking at, and it would undo the staggering the daily sweep is arranged around. To sweep
the fleet on demand, run `php artisan manager:web:check`.

### Said more plainly

- **What Manager holds on this site** now says what happens to a backup, which it never did. It
  quoted a plaintext size for a copy of somebody's entire database without once mentioning
  encryption, which reads considerably worse than the truth. It now says that each backup is
  encrypted on the site and sealed to this organisation's recovery keys, so nothing held here opens
  one — **and says so only where it is true.** A backup taken before any recovery key was enrolled
  is encrypted to a key this platform can unwrap, and where a site still has one of those, the panel
  names how many rather than making a claim about the whole set.
- **The login screen mentions passkeys.** A passkey is a second factor here and never a way in on
  its own, which is a deliberate decision and is unchanged. What it left behind was a sign-in screen
  with no mention of them at all, so somebody who had registered one had no way to tell it was
  supported. It now says the passkey is offered at the next step.
- **The scheduled-tasks panel no longer names a connector version.** "Connector 1.5.0 and later" was
  a fact about our release history that a reader has no way to act on.

### Fixed

- **The second Refresh button on a site's Overview reloads the page** where the one in the header a
  few pixels above it does not. Its form was missed when that route learned to answer in place.
- The refresh message put "including an update check" after "when it next checks in", which read as
  though the update check were part of the checking in.
- The daily sweep's console output could report files as reachable on a site the screen was
  deliberately drawing no conclusion about — it read the raw list rather than the one gated on
  whether the control request succeeded. The two now answer from the same place.

## 1.6.0 — 2026-08-12

Pressing a button stops reloading the page, and a TLS certificate is judged rather than just read.

**Before you upgrade:** there are two migrations — four nullable columns on `sites`, and one new
table. Both run in well under a second on any fleet. The webhook payload is unchanged.

**Manager now makes one more set of outbound requests.** A daily check asks each site for its home
page and a fixed list of file paths, from your Manager server. If your sites sit behind a firewall
that rate-limits or alerts on repeated requests, this is the thing that will trigger it. The requests
identify themselves as `Manager/1.0 (+security-check)` in the user agent.

### Sites can now describe their Craft install, not just the disk under it

Needs **connector 1.15.0** on the site. A site running anything older keeps reporting exactly what it
reported before and none of the findings below can fire on it — the platform says which report
version it accepts and the plugin sends the newest both sides know, so neither has to move first.

- **The database size is on the Health screen, beside the disk figures.** That placement is the
  point: a backup is a dump of it, so it is the number the free-space figures exist to be read
  against. Until now the report described every asset volume and the disk underneath them while
  saying nothing about the size of the thing being backed up.

- **A site with no security key set is critical.** Craft derives every encrypted value, every CSRF
  token, every "remember me" cookie and every password reset link from it. Without one they are all
  built on an empty string, which makes session tokens forgeable — and the site keeps working, which
  is why nothing on any screen showed it. The finding warns that setting a key makes anything
  encrypted under a different one unreadable, so it is done deliberately rather than quickly.

- **Directories Craft cannot write to are reported, and the finding says what each one costs.**
  `storage` fails at the next deploy rather than now; `cpresources` fails when somebody opens an
  unstyled control panel; the project config directory accepts an administrator's change on screen
  and does not persist it. All three look fine until the moment they need not to be.

- **A missing required PHP extension is reported with its symptom.** The symptom rarely looks like
  the cause — missing `intl` presents as a date formatting bug, missing `fileinfo` as uploads failing
  for some file types, missing `zip` as updates that will not apply — so each gets investigated as an
  application bug first. This usually appears without anybody changing the site: a container rebuilt
  from a slimmer base image, or a PHP minor upgrade where an extension was not reinstalled.

- **Deprecation warnings are a finding only when they are about to matter.** Every Craft site of any
  age has some and none break anything today, so a count alone would be amber across a fleet forever.
  Deprecated code is a bill that comes due at the next major upgrade and at no other moment — so this
  is **medium** when there are warnings *and* the available Craft release is a breaking one, which is
  the window in which clearing them is cheap, and **low** when there are a great many with no upgrade
  pending. Manager holds the count, never the messages: each one names a template and a line of your
  code, and the finding says where to read them instead.

- **The control panel's address is shown and never flagged.** Craft's default is `/admin` and most
  sites leave it there, so a badge would be amber across most of a fleet to describe a choice almost
  everybody has made. The screen says whether it moved and deliberately never says where to — the
  wire schema has nowhere to carry the address, so writing it into a dashboard is not possible rather
  than merely avoided.

### A certificate is now judged, not just read

- **Three faults a browser refuses are now reported, none of which were visible before.** The check
  recorded when a certificate expires, who issued it and what name it carries, and said nothing about
  whether a browser would accept it — so a certificate issued for somebody else's domain, or served
  without the intermediate joining it to a root, showed on the fleet screen as *"expires in 88 days"*
  right up until a visitor saw an interstitial.

  A certificate for the wrong domain and a self-signed one are **high**; an incomplete chain is
  **medium**, and that ranking is deliberate rather than tidy. Desktop browsers fetch a missing
  intermediate themselves and show no warning, so the site looks healthy to whoever is testing it and
  fails on Android, on `curl`, and for anything calling it as an API. It is the shape of fault that
  survives for months because the person investigating cannot reproduce it.

- **The site's Security tab has a TLS certificate panel.** Until now the certificate appeared in the
  interface only when something was wrong with it, as a finding — so "checked this morning and fine"
  and "never checked" looked identical, which is to say they both looked like nothing.

- **A healthy site still costs one connection.** The check verifies first, and a verifying handshake
  that succeeds has already answered trust, the domain and self-signature. The second, non-verifying
  connection is opened only when the first is refused, to describe what was wrong — so the extra work
  is spent on the sites that have something to explain.

- **Nothing is guessed.** Each judgement has three states, not two, and *not determined* is never
  rendered as a pass. A site that has never been swept, a host that did not answer, and a Manager
  installation on a container with no certificate authorities all record no judgement rather than a
  failing one. Without that last case, the first sweep after deploying to a minimal container would
  have opened a high-severity finding against every site in the fleet — each one describing this
  server rather than the site it named.

### Manager now looks at what a site serves to the public

- **Once a day it makes an ordinary request to each site and records what came back.** The security
  headers, whether plain HTTP is redirected, which software the response announces, and whether a
  short fixed list of files — `.env`, `.git/config`, the lockfile, three common database dump names —
  answers over the web.

  **Checked from outside, which is the whole point.** A response header is added or removed by
  whatever serves the response, and PHP on the origin sees none of that: a site whose CDN strips a
  header the application sets looks correct from inside and is not. This is the one class of check
  a plugin running on the site itself cannot get right, and it can be wrong in both directions.

- **A header sent twice is reported.** Two values for the same header is not a stricter site, it is
  an undefined one — browsers disagree about which wins. The usual cause is the application and the
  web server each setting it without knowing about the other, which is invisible from inside the site
  because both halves are doing their job.

- **A site that answers `200` for everything is told nothing.** The sweep also asks for a path that
  certainly does not exist, and if that answers too, the file results are marked inconclusive and no
  exposure finding is raised. Without that control the sites with the loosest routing — a catch-all
  route, a single-page front end — would be the ones accused of publishing their credentials.

- **The file checks are `HEAD`, with no fallback to `GET`.** Discarding a response body still
  transfers it, and a database dump in a webroot is exactly what this looks for, so a fallback would
  pull gigabytes off a customer's server to report that the file should not be there.

- **The site's Security tab has a *Served to the public* panel**, showing what came back whether or
  not anything is wrong with it.

### Four findings from what a site serves, and the ones deliberately left out

Every rule here fires on what a visitor receives rather than on what the site believes, and none of
them takes a capability — the probe reads a public web page, and a grant would be asking a site's
permission to look at what it already serves to everybody.

- **Missing security headers, as one finding rather than three.** HSTS, `X-Content-Type-Options` and
  framing control. A site missing these is almost never missing exactly one of them — the cause is a
  server that was never configured for it — so three rows would describe one afternoon's work three
  times. **Medium** when all three are absent, **low** otherwise.

  A CSP with `frame-ancestors` counts in place of `X-Frame-Options`, because it supersedes it and
  browsers prefer it. Without that, this rule would have flagged the best-configured sites in a fleet
  and told them to go backwards.

- **A Content-Security-Policy that enforces nothing.** Fires on report-only, and **not** on absent —
  which is the opposite of the obvious version and the point of the rule. A site with no CSP has
  usually decided that on purpose. A site with a report-only policy is one where somebody wrote a
  policy, deployed it, meant to come back and enforce it, and a sprint ended: from that day it has
  looked protected to anybody reading its headers while browsers ignored every violation it
  describes. **Low**, because nothing got worse — what changed is that somebody now believes
  otherwise.

- **Plain HTTP served without a redirect.** **High** in production. This sits beside the existing
  *HTTPS is not enforced* rather than replacing it, and the pair is the clearest illustration of why
  the check exists: one is what Craft's `baseUrl` says, the other is what happens when somebody types
  the domain without a scheme. A site can fail either without failing the other, and only one of them
  is about what happens to people.

- **A disclosed software version.** `Server: nginx` is something an attacker could have guessed;
  `Server: nginx/1.24.0` is a specific build to look up in an advisory database. **The version is the
  finding, not the header** — flagging the header would fire on nearly every site on the web and be
  muted within a week, and the sites that then stopped being read are the ones publishing a patch
  level. **Low**, and it earns its row because the fix is one configuration line that lasts forever.

**`Referrer-Policy` and `Permissions-Policy` are shown and never flagged.** Every current browser
defaults `Referrer-Policy` sensibly, and almost nobody sets `Permissions-Policy` or needs to. Both
would fire across most of a fleet to say very little, which is how a findings list stops being read.

- **A file that should not be public, answering over the web, is now the most serious finding
  Manager raises.** `.env`, `.git/config` and three common database dump names are **critical**;
  `composer.json` and `composer.lock` are **high**. The distinction is whether the file *is* the harm
  or helps somebody find it — `.env` is the database password, the mail credentials and every API key
  the site holds, in one request, with no exploit to write, whereas a lockfile is the exact version of
  every dependency and therefore a shopping list of published vulnerabilities.

  The finding says to rotate the credentials rather than only to move the file, which is the part
  that gets skipped.

  **It cannot fire on a site whose answers do not support it.** The gate lives on the report model
  rather than in the rule, so the raw list is unreadable from a rule at all: a site that answered the
  control path is inconclusive, and this stays silent. Getting that wrong would send the loudest
  finding in the product — naming a customer's site and telling somebody their credentials are
  public — to sites whose only fault is a catch-all route.

The path list is a constant in the application — not configuration, and nothing a site sends can add
to it. `OutboundUrlGuard` gained a second entry point for the plain-HTTP redirect check, because that
question cannot be asked over HTTPS; it shares every address check with the existing one, and the
HTTPS-only rule on notification destinations is untouched.

### Two PHP limits that were being collected and never read

- **A site whose queue runs over HTTP is now told when its execution limit is short enough to kill a
  backup.** Craft runs its queue inside a web request unless somebody has arranged otherwise, which
  means taking a dump, encrypting it and uploading it all happen under `max_execution_time` — so on
  the PHP default of thirty seconds a backup of anything but a small database fails at a different
  point each night, having already done the expensive part, with nothing in the log that reads as a
  timeout.

  What makes this a finding rather than a preference is that the site says which it is. The runtime
  report is built by the connector's scheduler, which runs in the queue, so the SAPI in the report is
  the SAPI the queue ran under. A site reporting `cli` has its queue on cron and hears nothing; one
  reporting `fpm-fcgi` is telling us its backups happen inside a web request. **Medium**, and only
  below sixty seconds — ninety and a hundred and twenty are everywhere, and a rule firing on those
  would be amber across half a fleet on day one, which is how a findings list stops being read.

- **`max_input_vars` appears on the Health screen.** The connector has collected it since the first
  runtime report and every schema version has carried it; nothing ever rendered it. It is worth
  seeing because Craft silently truncates a large form on save when it is too low, which presents as
  content mysteriously failing to save rather than as anything resembling a PHP limit.

- **An execution limit of zero now reads as "Unlimited" rather than "0s".** Read as a number, zero is
  the shortest limit there is, so the screen was showing the sites with no limit at all as the worst
  configured ones in the fleet.

### Asking for something no longer reloads the screen

- **"Back up now", "Refresh", "Refresh all", "Check again" and "Cancel" answer where you pressed
  them.** None of these was ever synchronous — each writes a row and the request is over, because
  nothing here reaches out to a site — but each one ended in a redirect, so the screen reloaded and
  came back looking identical. A backup waits for the site to check in, which is up to five minutes
  away and longer on a site whose scheduler runs off web traffic, so for that whole time the page was
  correct and looked broken. The observable consequence was people pressing the button again, which
  is another full dump of a production database.

  The sentence that used to appear as a band across the top now appears as a message in the corner,
  and the page stays where it was.

- **A refusal is visible on screens where it was not.** Asking an unpaired site to refresh flashes
  *"Nothing to refresh: this site has no active connector"*, and five of the seven site tabs carrying
  that button had nowhere to render it — so the sentence was written and thrown away. It is now said
  out loud.

- **With JavaScript blocked, nothing changed at all.** Every one of these is still an ordinary form
  with an ordinary submit button, and still redirects and renders the band it always did. The
  enhancement is opt-in per route, and only routes it is harmless to perform twice may carry it —
  each of these is either keyed so a second press returns the job already queued, or converges on the
  same state. There is an invariant test asserting the list.

### A finished backup no longer takes the page out from under you

- **The in-progress panel updates in place, and stops reloading the document.** When a backup landed,
  the screen reloaded itself — correct, because six things change at once, and jarring, because it
  threw away the scroll position at a moment nobody chose. The panel now updates on its own, and a
  backup that stores, fails, expires or is cancelled says so in the corner with a **Reload** link
  beside it. The artifact table and the summary tiles are honestly stale until that is pressed, which
  is better than a screen that quietly looks current and is not.

- **The elapsed line stops going stale.** The panel used to be patched one attribute at a time and
  only the phase was written, so a card could read "2m at this phase" twenty minutes in. The whole
  card is now re-rendered by the server, so the elapsed time, the "No change" badge and the
  explanatory sentence all move together.

- **The sidebar count keeps up.** It was only ever correct because every action ended in a
  navigation.

## 1.5.2 — 2026-08-09

A failed-backup alert that reads like a message rather than a stack trace, and a round of corrections
to what several screens say.

Nothing to do on upgrade. No migration, no configuration, and the webhook payload is unchanged.

### Alert emails

- **The reason no longer arrives wearing an exception class.** A live alert read *"RuntimeException:
  The platform rejected the request (HTTP 422). This organisation has no room left for another
  backup. Correlation ID: 01KZK…"* — four things in one line, three of which mean nothing to the
  person whose backup did not run. What a connector reports is the message of the exception it
  caught, which is exact and is what support needs; it is not a sentence. The class name and the
  "the platform said no" framing are dropped, and the reason row now reads *"This organisation has
  no room left for another backup."*

  Anything unrecognised is passed through whole. A message trimmed into something shorter risks
  being trimmed into something misleading, and the reader has no way to tell — so this only removes
  framing it can identify.

- **The correlation identifier has a row of its own.** Being findable is the entire reason somebody
  forwarding an alert to support needs it, and the end of a sentence is the worst place for a
  reference number. An identifier the connector could not determine is dropped rather than shown as
  a row reading "unknown".

- **An alert about a storage limit now says so, and says what to do.** A backup refused for space is
  not a fault — the backup was fine, there was nowhere to put it — and the remedy is a setting:
  shorten retention on the site, or increase the storage available to the organisation. The alert
  reported the failure and left the reader to work that out. It says it now, in the HTML and in the
  plain-text part, which has to stand as a complete message on its own. No other failure gains
  advice: a guessed remedy teaches people the advice is worth ignoring.

### On screen, not only in the inbox

- **A failed backup now reads the same on the screen as it does in the alert.** The tidying above was
  applied where the email is rendered and stopped there, so the backups screen kept showing
  *"RuntimeException: The platform rejected the request (HTTP 422)…"* — which is the wrong way round:
  the screen is where somebody is standing when they go and fix it. The reason is a sentence
  everywhere it appears now, including the artifact rows, the activity log and the site's own audit.

- **The remedy list had drifted into two.** The screen kept its own list of four recognised failures
  and the email kept a separate one, so a backup refused for storage was given advice in the inbox
  and none on the screen. One list now, in `FailureReason`, and both read from it.

- **A site name on the backups screen goes to that site's backups.** It went to the site's overview,
  which meant finding the Backups tab and clicking again — on a screen whose entire subject is
  backups.

- **"The site is being asked to start it now" is now "It will start shortly."** The distinction 1.5.0
  drew is kept and still matters: the knock is queued rather than delivered, so a message saying the
  backup *has started* would claim something that has not happened, and a site that cannot be reached
  still gets the sentence it has always had. What changed is the English — the old wording described
  this platform's internal mechanics in the passive voice to somebody who pressed a button and wanted
  to know when it would happen.

**The webhook payload is unchanged.** `context.reason` still carries the failure verbatim, exactly as
1.5.1 promised — a consumer may be matching on the whole string. The tidying happens where the email
is rendered, and there is a test pinning that distinction.

### Wording

Five corrections found by reading the screens rather than the code. Nothing behind any of them
changed, and no setting, migration or payload is involved.

- **A queued test notification pointed at a delivery log that does not exist.** It said *"Check the
  delivery log below in a moment"*. There is no delivery log: a destination's last three deliveries
  are listed inside its own row, only once it has any, and nothing on the page refreshes itself. A
  first-time tester was told to watch a part of the screen that was not going to change and was not
  there. It now says the test sends in the background and names the reload.

- **The activity log explained itself in cryptography.** *"Append-only. Entries cannot be edited or
  deleted, and each one commits to the entry before it, so any alteration is detectable"* is exactly
  true and describes a hash chain to somebody who opened the page to find out who deleted a site.
  It now says that everything Manager does is recorded, that entries cannot be edited or deleted by
  anyone, and that any later attempt to change one would be visible. The guarantee is unchanged, the
  chain is unchanged, and `manager:audit:verify` still proves it.

- **The account screen said an email address cannot be changed and stopped there.** The only route it
  offered was abandoning the account: invite a new one and revoke this one. It now names the person
  to ask first - an administrator on a self-hosted installation, support on a hosted one - with the
  invite route kept as the answer that always works.

- **The single-recovery-key warning is gone.** One active key is what an organisation has the moment
  it finishes the setup instructions, so the warning fired on the ordinary case, permanently, on the
  recovery keys screen and on every backups screen behind it. A warning that is always showing is one
  people stop reading, and it was crowding the blockers beside it, which are the ones that mean a
  backup will not be taken. Nothing about the risk changed and nothing hides it: the instructions for
  making a key still say what losing the secret half costs.

- **Em dashes are gone from the interface and the documentation.** A spaced hyphen everywhere
  instead, including the dash that stands in for a value a site has not reported. Text only.

## 1.5.1 — 2026-08-08

An alert you can read at a glance on a phone, and a round of hardening around outbound destinations
and account enrolment.

No migration, no configuration, no change to what a connector sends or to what a webhook receives.
Nothing to do on upgrade unless a webhook destination of yours is reached through a NAT64 translator,
which is now refused - see **Security**.

### Alert emails

- **The facts now sit in a bordered box, tinted to match how serious the event is** — red for a
  failed backup or a serious finding, amber for a site that has gone quiet or a revoked connector,
  neutral for a permission that was confirmed. The three are the same colours the interface uses for
  the same three states, so moving from an inbox to a screen does not mean learning a second colour
  language.
- **The reason a backup failed is a labelled row of its own, in red**, rather than prose in the
  middle of a sentence. It was the one fact somebody needed to act on and the only one without a
  label, while "Environment: production" had one.
- **The opening sentence of a backup-failure alert is now the same every time** — *"A backup of X did
  not complete, so nothing new was stored. Earlier backups are unaffected."* A sentence that does not
  vary is read once and skipped afterwards, which is what lets the box carry everything that does
  vary. It also answers the first question a failed backup raises, which is what it did to the
  backups already stored: nothing.

The webhook payload is unchanged. `context.reason` still carries the failure verbatim; it is the
`summary` prose around it that moved.

### Security

- **An outbound destination is now judged by the address it names, not by how that address was
  written.** One address can be spelled more than one way, and the private-and-reserved list was
  matching the spelling: an IPv4 address presented in its IPv6 form was tested against the IPv6
  entries, which do not describe it, and never against the IPv4 entries, which do. Those forms are
  reduced to the address they carry before the list is consulted, so one list covers every notation
  rather than needing a second copy of itself. An ordinary destination is unaffected - a public
  address stays reachable however it is written.

  The NAT64 prefix is refused outright instead of being unwrapped. It is less an address than a
  doorway: what reaches the IPv4 address in its low bits is a translator this platform does not run,
  and judging that address would be trusting somebody else's routing to agree. **If a webhook
  destination of yours is reached that way it will now be refused** - give it a name that resolves to
  an address Manager can reach directly.

- **An IPv6 address written straight into a webhook URL is now checked against that list at all.**
  `parse_url` hands back `[::1]` with the brackets still on, which the address parser does not accept,
  so these were refused for failing to resolve rather than for being loopback. Refused either way,
  which is why nothing looked wrong - but every IPv6 entry in the list was unreachable on that path,
  and a rejection that happens by accident is one a later change can remove without noticing.

- **The enrolment secret for a second factor is no longer held in the session in the clear.** The
  confirmed secret is encrypted on the user record, so that column never holds a readable one. Between
  generating the secret and confirming it, though, it sat in the session - and the default session
  driver writes to the database. Anyone who could read that table, or a dump or a replica of it, had a
  working second factor for an account mid-enrolment, which is exactly what the encrypted column
  exists to deny them. It is encrypted there now, and enrolment that cannot be read back is treated as
  no enrolment rather than as an error.

- **Password reset is limited by source, not only by the address asked for.** The password broker
  bounds how often one mailbox can be sent a link, which counts addresses rather than requests: one
  source asking for a different address each time was making a first request every time, passing that
  check every time, and sending mail every time. Both submitting halves of the flow now carry a
  per-source limit as well. Login and the two-factor challenge were already limited in their
  controllers, where they can key on the account being attacked; a reset request deliberately does not
  know whether the address exists, so the source is all there is to count.

- **An oversized connector request is refused on its declared length, before its body is read.** The
  limit was enforced by measuring the body, and measuring a body means already holding it. The
  declared length is checked first now. The measurement stays, because a declared length is a claim
  and can be absent or wrong - this only refuses, for free, the callers that admit it.

- **A check now pins the set of routes that hand back a file to the one route that does.** Anything
  deciding a session may read but not write starts from the HTTP method, because that is all there is
  before dispatch, and then has to name the exceptions by hand. Both ways such a list rots are
  invisible from where it is written: an exception recorded as a route name quietly stops matching if
  the route is renamed, and a download added later was never on it. Adding a second one now fails the
  build until somebody decides what it means for callers that were told reads are safe.

### Fixed

- **`nanoid` moved to 3.3.18**, clearing a high-severity advisory
  ([GHSA-2v37-7h3g-55p8](https://github.com/advisories/GHSA-2v37-7h3g-55p8)) that arrived under
  Vite's copy of PostCSS. It is a lockfile change and nothing else; the compiled assets are
  byte-identical.

  **Nothing shipped with it and nothing needs doing.** This is a build-time dependency: the
  Dockerfile removes the whole Node toolchain and `public/build` is committed, so no running
  installation has ever had `nanoid` on it. The advisory was published after 1.5.0 was tagged, which
  is why a release that was green went red without anybody touching it — the point of running
  `npm audit` on every build rather than at release time.
- **The environment reference was missing eleven settings**, on a page that opens by saying it lists
  everything Manager reads. The most consequential was `MANAGER_NUDGE_ENABLED` — the one 1.5.0 tells
  you to set if your installation must make no outbound request to a managed site. Somebody following
  that instruction would have arrived at the reference and not found it. Also added: the enrolment
  rate limits, the heartbeat interval and grace, telemetry retention (and the older
  `MANAGER_HEARTBEAT_RETENTION_DAYS` name it still honours), `MANAGER_HSTS_SECONDS`,
  `MANAGER_SETUP_TTL`, `MANAGER_FETCH_CHANGELOGS`, `MANAGER_DIAGNOSTICS_ENDPOINT`, and the four S3
  credential variables that were named only in passing inside another row. There is now a check that
  fails the build when a variable is read but not documented.
- **The site and settings tabs scrolled up and down as well as sideways on a phone.** A thumb aiming
  along the strip nudged it out of line instead. CSS resolves an `overflow` of `visible` to `auto` as
  soon as the other axis is not, so `overflow-x-auto` alone means "scrollable both ways" — and the
  tab list deliberately puts one pixel outside the box so the active tab's underline sits on the
  container's border rather than below it. One pixel is enough to scroll. There is now a check that
  fails the build on a navigation strip that can scroll vertically.

## 1.5.0 — 2026-08-07

Seeing the state of a fleet's backups without reading every row, and seeing how far behind each site
is without opening it.

**Before you upgrade:** there is a migration, a new configuration key, and Manager now makes one
outbound request to a managed site that it did not make before. All three are described under
*Requested work starts in seconds* below. Nothing needs doing to take this - the defaults are safe and
the behaviour degrades to exactly what it did before - but an installation that must make no outbound
request to a customer's site should set `MANAGER_NUDGE_ENABLED=false` before deploying.

### Requested work starts in seconds, instead of waiting for the site to notice

Pressing **Request backup** wrote a queued row and nothing else. The site collected it on its next
check-in - up to five minutes away with cron, and on a site whose connector schedule runs off ordinary
web traffic, however long it took for somebody to visit. The screen was correct for that whole time and
looked broken. It even said so in its own source: *"For that whole time the screen is correct and looks
broken."*

Manager now knocks on the site and asks it to check in.

**The knock carries no instruction, and that is the entire design.** There is no field in it for a job,
a capability, a path or a destination. A site that receives one makes the ordinary signed claim it would
have made on its own a few minutes later, and everything that decides anything happens there: the
capability is re-checked at claim time, the recipients are the ones the site has pinned, the artifact
goes where the site derives rather than where anybody says. **So the worst outcome of a forged, replayed
or misdirected knock is one early poll.**

**The address is composed, never accepted.** The host is the site's expected domain - the one an
operator typed, and the one pairing is bound to. Only the *path* comes from the wire, and only after it
has been understood in full: anything carrying a scheme, a host, credentials, a port, a fragment, a
traversal or a control character is refused outright rather than repaired. That is deliberately the
mirror of the rule the connector applies to itself, where an upload host is derived rather than taken
from a response. Both directions now pin to something a person stated.

The request is guarded exactly as an outbound notification webhook is, because the same reasoning
applies: HTTPS only, redirects not followed, the connection pinned to the address the guard validated so
DNS cannot move underneath, a five-second timeout, and the response body discarded.

**Nothing depends on it.** A site behind NAT, an IP allowlist, a WAF, HTTP basic auth, or simply one
running a connector too old to say where to knock, is never knocked on and never told it was missed - it
finds out on its own schedule, exactly as before. After five consecutive failures Manager stops trying
until the site itself says otherwise on a claim, so an unreachable site does not collect a doomed
outbound request every time somebody presses a button.

**What the screen says changes with it, and only when it is true.** A site Manager can reach reads
*"The site is being asked to start it now"*; one it cannot keeps the sentence it has always had. Bulk
requests say how many of each. *Being asked*, not *will start* - the knock is queued, not delivered, and
whether a site answers is not something Manager knows yet.

**This is time-to-start, not time-to-finish.** A large database is still a dump, an encryption pass and
an upload, which is minutes to hours. What changes is that the row goes from *queued* to *running* while
the person who pressed the button is still looking at it.

Requires a connector on 1.14.0 or later to have any effect. Anything older never says where to knock, is
never knocked on, and behaves exactly as it does today. Requires `manager-protocol` 1.8.0.

### Backups

- **A summary above the backups list, and filters under it.** How many backups are stored, arriving
  and failed, and how many bytes storage is holding. Each count is a link that filters the table to
  it, and the filters live in the query string, so a view filtered to failures can be sent to
  whoever owns the site.
- **A status column.** The state of an artifact was previously implied by which of the other columns
  were filled in.
- **When the next backup is due, on the site's own Backups tab.** The next three runs, as dates, with
  the zone named. The tab has always said *how often* a site is backed up and never *when next*, so
  the fleet screen could answer the question and the page somebody actually opens to check could not.
  Three rather than one because three is a pattern: somebody who set "weekly on Tuesday" and meant
  Thursday sees it immediately rather than a month later. Members see it too — a member cannot change
  a schedule, but when a site is backed up is not privileged.
- **Scheduled runs.** When each schedule will next fire, and what the last few produced -
  successes as well as failures. The two panels above it are each scoped to what still needs
  somebody, so a fleet whose schedule had quietly stopped firing looked identical to a fleet with
  nothing to do. The upcoming times are projected by the same code the scheduler runs on, so the
  screen cannot promise a run the scheduler will not make.
- **The list is paginated**, fifty to a page, and the filter stays attached when you page.
- **Fixed: the "In storage" figure was measured from one page of artifacts**, not from all of them.
  Any organisation holding more than a hundred was told it was storing less than it was, on the one
  screen whose job is to say how much is being stored.

### Fleet

- **An Updates column**, showing how far behind each site is and whether any of it is a security
  release. The number was already collected and was only ever shown as an organisation-wide total in
  the sidebar, so the fleet screen could tell you there were nine updates and not which site had
  them. Sorting by it puts a security release above a larger ordinary backlog.
- **A backup that succeeded now reads as a badge**, like a backup that failed. The column carried a
  red badge for a failure and plain text for a success, which made the rows that were fine look like
  an absence of information rather than the answer.
- **A count beside Backups in the sidebar** - failures in red, work in progress quietly, nothing at
  all when there is nothing outstanding.

### Fixed

- **Two status badges have been grey since they were written.** Both asked for a tone spelled
  `amber`, which is not one the component has, so both fell back to grey while their own comments
  explained why amber was the right choice. They are the "Did not complete" and "No change" badges on
  the backup panels. There is now a check that fails the build on a tone the component cannot render.
- **Adding a column to the fleet table left every group heading one cell short.** The `colspan` was a
  literal written twenty lines from the list it had to agree with; it is derived from that list now.

## 1.4.0 — 2026-08-07

Email that looks like it came from Manager, and says what actually happened. A password gate that
asks only when it matters.

### Before you upgrade

**Read this one before you upgrade if you have written anything down about who can do what.** The
recent-authentication gate has been narrowed, and a set of actions that used to demand a password
confirmation no longer do: adding a site, issuing an enrolment code, asking for a backup (one site or
several), setting a backup schedule, acknowledging or reopening a finding, asking a site to re-check
for updates, and **downloading a backup artifact**.

Nothing changed about *who* may do any of these. Every one is still restricted by role and still
audited; what changed is only whether the password has to have been proved in the last fifteen
minutes. If your internal documentation describes the password prompt as part of one of these flows,
it is now wrong.

**The download is the one to weigh.** It hands over a complete copy of a site's database. The bytes
are ciphertext this platform cannot decrypt, sealed to recovery keys that exist only where you put
them, and the caller is still an administrator — but a session left open on an unlocked machine can
now take every artifact the organisation holds without being asked for a password. That was weighed
against the moment the button is actually pressed, which is when a site is already broken. If you
would rather it stayed gated, `MANAGER_RECENT_AUTH_MINUTES` does not help — the route is out of the
group entirely, and re-gating it is a change to `routes/web.php`.

**Nothing is required, and one thing is worth knowing.** Notification emails now arrive as HTML with
a plain-text alternative attached, where before they were plain text only. If you have a mail rule,
a helpdesk integration or a script that matches on the old shape — the aligned `Site:` / `Domain:` /
`Environment:` block, or the `Open Manager:` line — check it. The plain-text part still carries all
of the same facts in the same order, so a rule reading the text alternative keeps working; one
parsing the body of a message that is now `multipart/alternative` may not.

The subject line is unchanged, including its `[Manager]` prefix, on purpose: it is what most filters
actually match on.

### Added

- **Delete several backups at once.** Tick the boxes on the Backups screen and press **Delete
  selected**, with a tick-box in the header for all of them. Owners only, like the per-row button,
  and behind the password confirmation for the same reason — a hundred destroyed encryption keys is
  not a smaller act than one.

  It keeps the distinction the two per-row buttons make rather than flattening it. A backup that
  stored bytes is deleted and tombstoned with its key destroyed; a row for a backup that never stored
  anything is removed outright. A selection may hold both, and the summary reports the two counts
  separately instead of adding them together. Anything that had already gone by the time the button
  was pressed is named in the amber band rather than counted as done.

  The reason recorded against a bulk deletion says that it was one, so the audit log can still tell a
  backup that was chosen from one swept up with thirty-nine others.

  The per-row Delete and Remove buttons are unchanged and stay where they are. Deleting the one bad
  backup in a list should not become tick-then-press.

### Changed

- **The password gate is for changing what Manager is, not for using it.** It sat in front of one
  flat list of forty-five routes, from revoking a team member to pressing "Back up now", and the
  justification written above that list had been composed for the first kind of action and inherited
  by the second. The effect was a password prompt on the first thing anybody does with the product
  and on the thing they do most often, which is not security so much as training people to type their
  password without reading why.

  What kept the gate: settings, people, credentials, capabilities — including granting
  `backups:create`, which still also wants the site's name typed and a reason — deleting a site,
  deleting a backup, and shortening retention. The line inside backups is that creating them is
  routine and destroying them is not, so the schedule is open and retention is not.

  `tests/Invariants/RecentAuthenticationTest.php` now asserts this in both directions. It only ever
  checked that the gate had not been lost; it now also checks it has not been quietly reapplied,
  because re-gating a route is a one-word change that reads, in a diff, like somebody being careful.

- **Notification emails are branded, and this reverses a decision.** The monitoring and backup alerts
  were sent as plain text through `Mail::raw`, deliberately, on the argument that an HTML mail about
  a security finding is a phishing template somebody has been trained to click. That argument was
  real. What it missed is that the alerts were then the only mail Manager sent that did not look like
  Manager — password resets, invitations and every hosted subscription email already rendered through
  the product's own theme — so the most important message was the least recognisable one, and
  "doesn't look like the other mail from this product" is a phishing signal pointing the wrong way.

  What the old decision was really protecting is kept: an alert links to a screen and never carries a
  credential. Every link is a named route to a page that requires signing in, there are no signed or
  tokenised URLs in either part of the message, and `tests/Invariants/MailBrandingTest.php` now
  asserts all of that rather than asserting the absence of HTML.

- **An alert links to the screen the event is about.** Every alert used to end with the same URL —
  `/findings` — whatever had happened, so a backup failure pointed at a list of security findings
  that had nothing to say about it. A backup failure now opens that site's Backups tab, a silent site
  opens the site, a revoked connector opens its settings, and a confirmed permission opens the
  permissions section.

- **The password reset is written in Manager's words.** It was the framework's notification, opening
  "You are receiving this email because we received a password reset request for your account" — the
  same generic voice that invitations were moved away from, arriving at the moment somebody is
  already slightly worried. The mechanism is untouched: Laravel's broker still issues the token,
  single-use, expiring and stored hashed. Its wording is now editable wherever a hosting layer offers
  a screen for that, which the invitation's already was.

- **Emails open with a name where there is one.** "Hello Tim" rather than "Hello!", falling back to
  the old wording when the account has no name. No first name is guessed from an address.

### Fixed

- **A backup failure no longer prints its reason twice.** The reason appeared once as prose and again
  as a labelled row directly beneath it, because it is deliberately in both the event's summary and
  its context — the summary leads with it, and the webhook payload keeps it under `context.reason`.
  The email now skips any detail its own summary has already said. The webhook body is unchanged.

- **Long labels no longer run into their values** in the plain-text part, which padded every label to
  a fixed twelve characters.

## 1.3.1 — 2026-08-07

One race in 1.3.0, found within hours of it reaching a live console, which threw away a backup that
had uploaded correctly.

### Fixed

- **A job reported as failed no longer settles an artifact the platform is still assembling.**
  `POST .../assembled` hashes the whole reassembled artifact before it answers, which on a large
  database takes longer than a connector was willing to wait. The connector gave up, reported the job
  failed, and this platform then marked the artifact failed and deleted its staged parts — while its
  own assembly was still running and about to store them. Both sides agreed to discard an upload that
  had succeeded.

  Connector 1.13.1 waits, which removes the common cause. This removes the class: any client
  disconnect, at any point, can report a failure for work this platform is mid-way through finishing.
  Assembly now holds the same per-artifact lock the parts take, and the job-result path leaves an
  artifact alone while that lock is held — the assembly settles it either way, as stored if it
  completes and as failed if it does not. The job is still recorded as failed, because it was.

  The guard is deliberately narrow. An artifact nobody is assembling is settled exactly as before,
  which is what puts a reason on the backups screen instead of leaving it reading "Uploading".

- **An artifact whose parts vanish mid-assembly is refused rather than throwing.** The same race
  produced `fopen(...): No such file or directory` in the log and a 500 on the wire. It is now a
  stated rejection, the artifact is left pending rather than failed by a technicality, and the stat
  cache is cleared before the check that decides — because the file can be removed by a different
  worker, and a cached answer would let the check pass on a file that is already gone.

## 1.3.0 — 2026-08-06

Backups no longer arrive as one enormous request, which is the difference between a large database
being backed up and not.

Nothing about the artifact changes. Same encryption, same manifest, same signature, same file
`manager-restore` opens. What changes is the number of requests it takes to get here.

### Before you upgrade

**Nothing is required, and one thing is worth knowing.** If you route by path in a reverse proxy —
a `location` block for the upload route, or a rule excluding it from a body limit — it will name
`/api/connector/v1/backups/{id}/content` and will not match the two new URLs beside it. Widen it:

```nginx
# was: ^/api/connector/v1/backups/[^/]+/content$
location ~ ^/api/connector/v1/backups/[^/]+/(content(/[0-9]+)?|assembled)$ {
```

The shipped Docker image is already correct. A rule that is not widened does not break anything
immediately - parts fall through to your general handler, and if that has nginx's default 1 MB body
limit they are refused with a 413 - but it does mean you keep the failure this release exists to
remove.

### Added

- **A backup artifact is uploaded in parts.** A connector now sends bounded pieces of a few megabytes
  each and then asks the platform to assemble them, rather than holding one request open for as long
  as a customer's database takes to travel. The whole file is hashed once, on this side, against the
  checksum inside the signed manifest, and nothing reaches storage until it matches — so the
  guarantee is the one it always was, made after reassembly instead of during a single stream.

  This exists because of a specific failure. A backup was refused with an HTTP **502** carrying no
  correlation ID and no JSON, which means a web server in front of the platform ended the request
  before it reached PHP. That is a timeout, not a size limit, and it is not fixable from inside the
  application: PHP-FPM's `request_terminate_timeout` ends the process from outside, and
  `set_time_limit(0)` — which both upload routes have always called — cannot raise it. Every runbook
  in these repositories was written for a 413. Nothing anywhere mentioned a 502.

  A request that carries eight megabytes does not run into any of that, whatever size the database
  is. So the fix is not a longer request; it is not needing one.

  A part that fails is retried on its own, and a connector that loses its place is told which part to
  resume from — so a connection dropped near the end of a twenty-gigabyte artifact costs that part
  rather than the whole upload. Nothing has to be upgraded in step: the platform offers parts and a
  connector too old to know about them keeps sending the whole file exactly as before, while a newer
  connector talking to an older platform does the same.

- **`MANAGER_BACKUP_INGEST_PART_BYTES`**, 8 MB by default, and deliberately not the existing
  `MANAGER_BACKUP_PART_BYTES`. That one is 256 MB because an object store refuses a single PUT over
  5 GB; this one is small because a request must finish inside a timeout nobody here can see. The two
  numbers move in opposite directions and sharing a key would give you the failure above with extra
  steps.

- **`MANAGER_RATE_LIMIT_INGEST_SITE` and `MANAGER_RATE_LIMIT_INGEST_IP`**, 600 and 1200 a minute.
  Artifact bytes are counted against their own allowance, because a two-gigabyte backup in parts is
  two hundred and fifty requests and the ordinary limit of 60 is sized for a connector that reports
  rather than one that uploads. Separate keys rather than a larger shared number, so an upload in
  progress cannot exhaust the budget heartbeats and job claims depend on.

- **An "Upload path timeout" check in `manager:doctor`.** It reports how long one part takes on a slow
  uplink and states plainly that it cannot read PHP-FPM's `request_terminate_timeout` or nginx's
  `fastcgi_read_timeout` — the two limits that actually decide this. A check that implied otherwise
  would be worse than not having one.

### Changed

- **"Upload path ceiling" now measures against the part size, and a smaller number is enough.** The
  largest body this platform receives is one part, so `post_max_size` no longer has to be sized
  against your largest customer's database. Below the part size the check fails, because then nothing
  can be uploaded at any size by anybody. Between the part size and your configured ceiling it now
  warns instead of failing, and says who is affected: sites on a connector too old to send parts,
  which still upload the whole artifact in one request.

- **"Backup size ceiling" stopped warning about 5 GB on every self-hosted installation.** It said an
  artifact above five gigabytes could not be accepted without presigned uploads. That is no longer
  true — parts make it perfectly possible with no object store involved — so the warning now names
  the sites it is really about, which are the ones on an older connector.

- **The sweep for declarations whose bytes never arrived measures from the last part received.**
  Against the declaration alone it would write off an upload that is working, which is exactly the
  failure that had the window raised from one hour to six. Uploading in parts makes an upload longer
  than six hours genuinely possible for the first time, so this closes the same trap in its new form.

- **One failed backup no longer reads as two.** A failure writes two audit rows — the job's and the
  artifact's — because it settles two objects, and both rows stay. They were reading as unrelated
  events at the same second, because one named the connector's version and the other did not. They
  now carry the same actor, and the Activity log links a backup row through to that backup.

### Fixed

- **Six advisories in `league/commonmark`**, one of them high, all denial-of-service. It arrives
  through `laravel/framework` rather than being asked for directly, and moves 2.8.3 → 2.9.0 inside
  the constraint the framework already declares — so this is a lockfile change and nothing else.

  Unrelated to everything above, and included here because a tag cannot be changed afterwards. The
  advisories predate this release and were failing CI's *Supply chain* job on `main`; shipping a
  version of a backup product with a known high advisory in it, when the fix is a lockfile bump,
  is not a trade worth making for tidier release notes.

- **The shipped nginx configuration excluded every part of a chunked upload.** Its `location` pattern
  ended at `content$`, which does not match `content/3`, so parts would have fallen through to the
  general handler at `client_max_body_size 2m` and failed in exactly the way the single request they
  replace already did. Nothing in the test suite would have caught it, because the suite exercises
  the route and not the image.

## 1.2.0 — 2026-08-06

Four things about the console, and one of them makes an alert work that never has.

**Read *Before you upgrade* first.** Nothing here refuses to start, but the first hour after
deploying will be noisier than usual, and the reason is a fix rather than a fault.

### Before you upgrade

**Expect a burst of notifications shortly after upgrading, and read it as a backlog rather than an
incident.** Findings are now swept hourly (below), so the first run raises `site_not_reporting` for
every site that has already gone quiet and notifies every destination subscribed to it. Those sites
have been unmonitored the whole time; what changes today is that you are told. If you have sites you
know are decommissioned, archive or pause them before deploying and they are left out. A certificate
that crossed its thirty-day threshold while nobody opened the screen will surface in the same run.

**Security findings have moved off the Findings screen.** They are on a new **Security** screen in
the sidebar, listed by site rather than by rule. Nothing is hidden and nothing is deleted -
Findings states how many are outstanding and links to them - but anyone who has bookmarked Findings
as "the list of what is wrong" should know there are now two, and which is which. Acknowledgements
are untouched; they are keyed on the rule, and no rule key changed.

### Added

- **A Security screen, and a Findings screen that is no longer two things at once.** Every rule now
  declares a category, and the category decides the screen: the nine security rules are on
  **Security**, grouped by site and worst first; the nine maintenance and operational ones stay on
  **Findings**, grouped by rule. Both questions were being asked of one list ordered by severity,
  which interleaved "this client is exposed" with "this one needs a plugin update" and answered
  neither well. Nothing disappears in the split - Findings states how many security findings are
  outstanding and links to them, the two sidebar badges are disjoint by construction, and a rule key
  belonging to no category still appears on Findings rather than on nothing. Sites with no security
  findings are listed too, saying whether every rule ran or some were skipped for want of a
  capability, because an empty list is not automatically a clean bill of health. An invariant test
  fails the build if a rule is ever added without a category.
- **Back up several sites at once.** Tick-boxes on the fleet screen, with a select-all in the header
  and one per group, and a **Back up selected** button. Each site is asked separately through the
  same readiness check and the same idempotency key as the single-site button, so one site refusing
  changes nothing about the others - and what was skipped is named, with the reason, rather than
  folded into a count that says "requested". The selection survives the recent-authentication gate.
  Administrators only, like every other way of asking for a backup.
- **The site's domain is a link.** On every tab of a site, `expected_domain` now opens the actual
  site in a new tab, over HTTPS and with `rel="noopener noreferrer"`. It was inert text everywhere in
  the interface, so getting from a finding to the site it is about meant copying a hostname.
  Deliberately not on the fleet table: forty outbound links in a column people scan is forty chances
  to leave the screen by accident.
- **Notification destinations can be scoped to particular sites.** "All sites" stays the default and
  includes anything added later, so every existing destination behaves exactly as it did. Narrowing
  one is what makes "this client's alerts go to this client" possible without telling them about
  anybody else's fleet. Scope is a different question from subscription and does not narrow it: a
  scoped destination still hears about everything it asked for, and still hears anything that is
  about the installation rather than about a site. Re-checked at delivery time as well as at
  dispatch, so narrowing a destination also stops whatever was already queued. A scope that resolves
  to no recognisable site is refused rather than written, because no rows means every site and a
  scope that silently widened is the one failure worth being loud about.
- **`finding.opened` payloads carry the rule's category** alongside its severity, so a webhook
  receiver can act on exposures and file the rest without a second subscription. No new event type:
  the event strings are wire contract for receivers already deployed.
- **Findings are now evaluated on a schedule, which is what makes the "a site stops reporting" alert
  work at all.** It has been subscribable since notifications shipped and could not fire. Findings
  were only ever evaluated when a site sent a report or when somebody opened a screen, and a site
  that has stopped reporting does neither - so the one alert whose entire subject is silence was
  raised only by code paths that silence prevents from running. A destination could be correctly
  configured for it for a year and receive nothing. `manager:findings:sweep` runs hourly over every
  active site, well inside the rule's own six-hour threshold. It also gives every other
  time-dependent rule a clock to move against, and lets a fixed problem close itself without waiting
  for somebody to open a page. See *Before you upgrade*.

### Migrations

One, additive, with no backfill: `notification_destination_site`. It records which sites a
notification destination is scoped to, and **no rows means every site** - so every destination that
exists today keeps behaving exactly as it does, and there is no data step to run.

## 1.1.0 — 2026-08-06

Mostly a security release, with a set of things Manager could not see about itself now visible.

**Read *Before you upgrade* first.** One of the changes below will stop a container that started
yesterday from starting today, and that is deliberate - the configuration it refuses is the one the
old install page produced.

### Before you upgrade

**The container now refuses to boot on three settings, unconditionally.** Following
`docs/install.md` exactly used to produce a production control plane running with `APP_DEBUG` on,
because the entrypoint's checks were conditional on `APP_ENV=production` and the shipped
`.env.example` said `local`. The setting that made the configuration dangerous was the setting that
switched off the guard against it.

Check your `.env` before deploying. The image now refuses to start if:

- `DB_PASSWORD` is still the default;
- `APP_DEBUG` is true;
- `APP_ENV` is set to anything other than `production`.

`.env.example` ships `APP_ENV=production` and `APP_DEBUG=false`. Turn debug on deliberately for local
work; ddev serves development and has its own container and entrypoint. The third refusal is not a
security check - `Model::preventLazyLoading()` is enabled outside production, so a lazy load that is
merely inefficient in development throws here, and nothing in the resulting stack trace points at
`APP_ENV`.

**Backups taken before this release will still never be pruned.** `expires_at` is fixed at storage
time by design, so the retention fix below applies to future backups only. If you had set a policy
with no daily window - "no daily, four weeks, twelve months" - every artifact you hold has a null
expiry and is not eligible for pruning, and nothing in this release re-dates them. A command to
recompute them deliberately is worth having and is not here. Until then that is disk you have to
reclaim by hand.

**If you have ever run `php artisan db:seed`, delete the account it made.** The stock Laravel seeder
created `test@example.com` through `UserFactory`, whose default password is the string `password` —
on a control plane holding the keys to every managed installation. It also permanently closed
first-run setup, which returns 404 as soon as any user exists. The seeder now creates nothing, but it
cannot clean up after the version that did.

**Signing out one device now signs out every remembered device.** There is one `remember_token` per
user rather than one per device, so revoking a session rotates it for the account. The screen and the
flash message both say so. Tell anyone who uses the sessions list.

**Somebody who already belongs to another organisation can no longer be invited.** An account reaches
exactly one organisation and there is no switcher, so this was previously accepted, listed on the
team screen as having access, and silently ineffective. It is now refused with a message. This is a
product limit rather than a rule, and `SecondOrganisationRefused` names it so the two places to
revisit are findable when a switcher exists.

**Self-hosted installations lose the email catalogue screen and get nothing back.** It answered an
operator's question on a tab strip belonging to a customer, and it moves to the hosting layer's
back-office, which is the only place the wording can be edited from. The registry stays and
`EmailCatalogueTest` still fails the build on a notification class added without an entry.

### Added

- **Manager can see its own failures.** Three things it could not: `failed_jobs` had been written to
  since the first migration and nothing ever read it; the stalled-queue check answered only for
  `database` while `.env.example` ships `QUEUE_CONNECTION=redis`, so on a stock installation a
  stopped worker had no symptom at all; and `manager:audit:verify` is scheduled, so the one run most
  likely to find a broken audit chain - the unattended nightly one - reported it to nobody. Failed
  jobs warn rather than fail, because one transient error is not a reason to pull an instance out of
  rotation. A broken chain logs at `critical` with the problems included, because that is evidence
  history has been rewritten rather than a job to retry. Nothing is logged when the chains are
  intact.
- **The site's public key is shown in full, with the command to use it.** Manager signs nothing about
  where a backup came from; the site does, and `manager-restore verify --site-key` is how somebody
  checks that signature with no Manager installation, no network and no trust in us. The screen
  printed the last six characters, so the one check the zero-knowledge story rests on had no
  obtainable input. Shown to every member, not administrators only - the person holding the recovery
  key at three in the morning is not necessarily the person who can administer the site. Nothing is
  shown for a site that has never paired. `docs/restoring.md` says to copy it and keep it beside the
  recovery key, because somebody reading that page because Manager is gone cannot open this screen
  either.
- **Fleet screen: Backup and Reporting columns.** When could I last restore this, and has it been
  talking to us. Called Reporting rather than Uptime on purpose, and there is a test pinning the
  word: Manager never calls out to a site, so this measures whether the connector spoke to us, and a
  column headed Uptime would be the only place in the product making the stronger claim. Backup shows
  the last *stored* artifact - a refused backup leaves no artifact row at all - with any failure
  since riding alongside rather than replacing it. Neither column answers when it has nothing to
  answer with, and the test carries a query-count budget so neither can become a query per row.
- **Editable email copy**, as a mechanism with no screen in this edition. An email whose wording is
  genuinely editorial carries an `EmailCopyTemplate`; reverting is a delete, so there is no third
  state. Installation-scoped, because what an invitation says is a property of the installation
  sending it. Three emails are deliberately excluded and a test pins each: the monitoring alerts go
  out as plain text, because an HTML mail about a security finding is a phishing template somebody
  has been trained to click. No override can reach a link, an expiry sentence stating a number the
  code enforces, or the closing "if you were not expecting this" paragraph.

### Security

- **Password reset links could be generated on an attacker's hostname.** Laravel derives the host of
  a generated URL from the `Host` header unless told otherwise. Forcing the scheme was already here
  and closed half the problem; the host is the half an attacker controls. A request carrying
  `Host: attacker.example` produced a reset link on that host, which Manager then emailed to the
  account being taken over - and the recipient has every reason to trust it, because they asked for
  it. `forceRootUrl` fixes it where URLs are generated, so it holds for `route()`, `url()` and every
  signed URL, in a queued job and a console command as much as in a request. `TrustHosts` was
  considered and deliberately not added: it refuses the request outright, and `/up` and `/ready` exist
  to be probed by an orchestrator on a container address.
- **A TOTP code was reusable for about ninety seconds.** Valid for its own 30-second step and one
  either side, with nothing recording that a code had been spent - so within the window it simply
  worked again, shoulder-surfed or read off a lock-screen notification. The second factor stopped
  being something you have and became something briefly observable. Recovery codes were already
  single-use; the other half was not. The last accepted step is now recorded and google2fa starts its
  search past it, so a spent code is never a candidate rather than being rejected on inspection.
- **Login throttling bounded neither axis on its own.** The limiter was keyed on address and source
  together, which leaves both ordinary attacks unbounded: spraying one password across many addresses
  from one source got a fresh bucket per address, and stuffing one address from many sources got a
  fresh bucket per source. Three buckets now, the composite keeping its original job as the tightest.
  A successful sign-in clears the composite and the account buckets and never the source - somebody
  spraying will eventually guess a password that works, and clearing the source bucket then would
  hand them a reset of the limit that exists to stop them.
- **The application set no response headers at all.** Three existed in `deploy/docker/nginx.conf`
  beside a comment claiming the application set its own, which was true of nothing - and it mattered
  most where it was least visible, since the hosted console deploys through Ploi and never reads that
  file. Now set in middleware, applied globally rather than to the web group. `X-Frame-Options` is
  `DENY`, `Referrer-Policy` is `strict-origin-when-cross-origin` because a backup download URL and an
  enrolment link both carry an identifier in the path. HSTS is sent only when `APP_URL` is already
  HTTPS, for the same reason the session cookie's secure flag is keyed on it; the duration is
  `MANAGER_HSTS_SECONDS` and preload is not offered, because sending HSTS once commits every browser
  that saw it for the whole max-age. **No Content-Security-Policy, deliberately** - a useful one is
  not a one-line addition here, and a wrong directive on a live console fails as a blank screen
  rather than a warning. It is recorded as an outstanding gap rather than quietly treated as done.
- **Signing a device out left it signed in.** "Stay signed in on this device" issues a recaller
  cookie checked against `users.remember_token`, which has no relationship to the sessions table, so
  a device signed out here re-authenticated on its very next request - silently, and skipping the
  second factor, because a recaller login is not a fresh login. That matters more here than on most
  products: revoking a session is the only control Manager offers for a lost laptop or a contractor
  who has left. A revocation matching no row now rotates nothing, so nobody can sign all their own
  devices out by guessing an identifier.
- **The documented install produced an unsafe configuration**, and `manager:doctor` reported a blank
  `MANAGER_TRUSTED_PROXIES` as a clean pass. Blank is safe against forgery and is not safe for rate
  limiting: every caller then appears to come from the proxy, so the per-network connector limit and
  the pairing limit collapse into one bucket that any unauthenticated caller can exhaust, and the
  audit log records the proxy as the source of everything. Warned rather than failed - an
  installation with no proxy is correctly configured this way - and keyed on the canonical URL being
  HTTPS, which is what a proxy in front looks like from a console command with no request to inspect.
- **The stock seeder created a known-password account and closed first-run setup.** See *Before you
  upgrade*. `tests/Invariants/SeederTest.php` runs the seeder and asserts no user exists afterwards,
  so a user created indirectly - through another seeder, a factory in a callback, an observer - is
  caught the same way.

### Fixed

- **A retention policy with no daily window kept everything for ever**, while the screen read back
  the policy it thought it had set. `expiryFor()` computed expiry from the daily window alone and
  returned null when it was zero - and zero is a value the form explicitly offers, described on
  screen as "no window of this kind" rather than "keep indefinitely". Nothing with a null expiry is
  ever eligible for pruning, so the weekly and monthly windows were computed on every sweep and could
  never apply to anything. Silent, permanent accumulation of customer database dumps, on exactly the
  sites whose operator had gone to the trouble of setting a policy. Expiry now comes from the widest
  of the three windows and is null only when all three are zero.
- **Storage was admitted on one number and reported on another.** Admission control measured
  `artifact_bytes`, the whole file settled to its real size; every meter summed `ciphertext_bytes`,
  which is the encrypted stream without its envelope, is declared by the connector, and is never
  compared to anything. A connector under-declaring it would have had its storage counted as almost
  nothing while the disk filled, and self-hosted operators saw a used-storage figure on two screens
  that did not match the limit being enforced against them. Both screens now call
  `expectedUploadBytes()`; the quota check uses the same rule in SQL, because it runs on the upload
  path and must not hydrate an organisation's entire artifact history to add up a column. The v1
  fallback is kept: a v1 artifact is a bare stream with no envelope, so its ciphertext is the whole
  file.
- **Inbound connector payloads were not actually being validated.** The lockfile pinned
  `manager-protocol` 1.6.0, whose `SchemaValidator` accepted an empty JSON object against every
  published schema however many fields it declared required. Manager validates every inbound payload
  with it. Confirmed against the installed package rather than assumed: with 1.7.0 in `vendor/`, `{}`
  is now refused by `inventory.v1`, `system.v2`, `updates.v2`, `logins.v1` and `backup.v3`; on 1.6.0
  all five returned no errors. `^1.6` already admitted 1.7.0, so the diff is a single lockfile line.
- **The licence was stated four ways and one disagreed.** `composer.json` said `proprietary` on a
  public repository shipping the GNU AGPL text in `LICENSE`, explaining it in `LICENSE.md`, and
  describing itself in `README.md` as free software. It is now `AGPL-3.0-or-later`. Not a formatting
  detail: it is what Packagist, GitHub and every automated licence scanner read, none of which open
  `LICENSE` to check, and "proprietary" is the answer that stops a prospective self-hoster.
- A failed SBOM step said nothing about why; the compiled bundle was stale for the fleet columns; and
  `CanonicalUrlTest` restated what `AppServiceProvider::boot()` does instead of re-running it, so it
  passed against a local `.env` and failed in CI. The production code was right throughout - a test
  that reimplements the thing it is testing asserts its own reimplementation.

### Migrations

```
2026_08_06_000100_add_totp_replay_marker_to_users
2026_08_08_000100_create_email_copy_overrides_table
```

Both safe to run on a live installation. The first adds one nullable column and there is nothing to
backfill - a step from before the column existed was never recorded, so the honest starting position
is that the next code is the first one counted.

### Also

- Dependency advisories are scanned on a schedule rather than only when somebody opens a pull
  request, for both ecosystems. An advisory is published when it is published, not when somebody next
  happens to touch the repository; `npm audit` is there because its absence once let a high-severity
  advisory sit here, through an older Vite in the documentation toolchain.

### Requires

Unchanged from 1.0.0 except where noted.

- **PHP 8.3 or later**, PostgreSQL 15+ and Redis 7+. The Docker image ships PHP 8.4.
- **Manager Connector 1.12.2** on managed sites. 1.12.1 and older keep working; 1.12.2 is the first
  connector that cleans up after a failed encryption and refuses to follow a redirect on every
  upload path, and it is worth taking for that alone.
- **`manager-protocol` ^1.6**, which is what `composer.json` requires. The committed lockfile now
  resolves 1.7.0 and you want it - see the schema validation entry above.
- **`manager-restore` 1.1.0 or later** on the machine where you keep your recovery key. 1.1.1 changed
  no code and corrected the install instructions.

## 1.0.0 — 2026-08-05

The first release.

If you are installing Manager for the first time, there is nothing here you need to act on: the
**Before you upgrade** notes below describe moving an installation from an earlier state, and a fresh
install starts in the later one. Follow [docs/install.md](docs/install.md) and skip to **Requires** at
the end for the versions to pair against.

They do apply to anyone who has been running from a clone of `main` before this tag. That is a real
installation with real data, and the recovery-key change below will stop its backups until a key is
registered.

### Backups are now encrypted to keys you hold, and this platform cannot read them

The headline change, and the one with an upgrade action.

Previously a site sealed each backup's encryption key to *this platform's* key, and this platform
opened it on arrival. That was stated honestly at the time - the connector's documentation said in as
many words that it was not end-to-end encryption - but it meant anybody holding
`MANAGER_BACKUP_SECRET_KEY` and the object store could read every backup held.

Now the key is sealed to recovery keys the organisation generates on its own machines. This platform
stores, verifies, serves and deletes something it cannot open, and there is no column in the schema
where a recovery private key could go.

#### Before you upgrade

**Backups will stop until you add a recovery key.** That is deliberate - a backup this platform could
read is the thing being removed - but it means a fleet on a nightly schedule stops backing up the
night you deploy this. Do the following first, or straight after.

1. Install the restore tool and generate a key. It runs on your machine; nothing is generated here.

   ```bash
   composer global require coysh-digital/manager-restore
   manager-restore keygen --label="Ops laptop" --out=~/keys/recovery
   ```

2. Register the `.pub` half in **Settings → Recovery keys**, then answer the challenge it gives you:

   ```bash
   manager-restore prove --key=~/keys/recovery.secret --challenge=<paste>
   ```

3. **Pin the fingerprint on every site**, in `config/manager-connector.php`:

   ```php
   'recoveryKeyFingerprints' => ['MGRK-4F3A-9C2B-7D18-E605-2A9F-33C1'],
   ```

   This is the step that makes the rest worth anything. Without it, this platform chooses which keys
   your sites encrypt to, and a compromised installation could choose its own. See
   `docs/recovery-keys.md`.

4. **Upgrade the Craft plugin to 1.7.0** on each site. Older connectors cannot produce the new format
   and will refuse rather than quietly producing a readable backup.

5. **Keep two keys.** Losing your only one means losing every backup encrypted to it, permanently.
   There is no recovery path and no support process, by design.

#### Artifacts you already have

Untouched and still readable. They keep their old format, stay retrievable with
`php artisan manager:backups:fetch`, and are labelled as legacy on the Backups screen. Adding a
recovery key does not change them retroactively - they were readable by this platform when they were
taken, and no amount of re-sealing alters that.

`MANAGER_BACKUP_PUBLIC_KEY` and `MANAGER_BACKUP_SECRET_KEY` are now **legacy**. They exist only to
read those older artifacts. A fresh installation does not need them, and once your last legacy
artifact expires you can remove them.

### A recovery key is required before any backup, not only after the first one

The paragraph above says "Backups will stop until you add a recovery key". Until now that was only
true of organisations that already had one.

The format floor ratchets from `v1` to `v2` when the first key is activated, and the requirement was
written against the floor - so it applied to organisations that had complied with it and not to the
ones that had not. A new organisation could take a `v1` backup, sealed to *this platform's* key,
which is the arrangement the whole zero-knowledge change exists to end. Meanwhile the nightly
schedule refused those same organisations outright and the settings screen told them "No backups can
be taken yet", so three components held two rules between them and the strictest was the invisible
one.

Now: no active recovery key, no backup - manual, scheduled, or asked for by anything else. The
button is not drawn, `JobService::enqueue()` refuses regardless of caller, and a schedule cannot be
switched on until there is a key to encrypt to. Turning a schedule *off* never requires one.

**Before you upgrade** - the steps are the same as above, and `coysh-digital/manager-restore` is now
published on Packagist, so step 1 works as written. If you run a fleet with no recovery key today,
its backups stop at this deploy rather than continuing in a form we could read.

### `MANAGER_EDITION` removed

This repository is the self-hosted product. It carried an edition variable and a health check about a
managed key service, neither of which a self-hoster could use - the variable was not even in
`.env.example`, because there was nothing to set it to.

Remove `MANAGER_EDITION` from your `.env` if you have it. Nothing reads it, and nothing breaks if you
leave it.

### Retention is by period, not by count

`backup_keep_count` said "always keep the most recent N", and that rule fails in the worst direction.
A site producing bad backups produces them on a schedule: each one pushes out the oldest good copy,
until the only backups you hold are N copies of the problem. The count never drops and nothing looks
wrong.

Retention is now everything for some days, then one a week, then one a month. The oldest copy you hold
is genuinely old - from before whatever started going wrong.

Defaults are 30 days, 4 weeks, 12 months, set in **Settings → Backup retention**. `backup_keep_count`
is left in the schema and no longer read; it will be dropped in a later release.

**This can delete more than the old rule did**, on an organisation whose backups are all older than
every window. It will never leave you with nothing: if every window is empty, the newest artifact
survives regardless.

### Added

- **Scheduled backups.** Per site, daily or weekly, at an hour you choose, in your organisation's
  time zone. Refuses rather than queues when there is no recovery key to encrypt to - a nightly failed
  job whose real cause is an unset key is worse than a clear refusal.
- **TLS certificate monitoring.** Daily, with findings at 30 days, 7 days and expired. The one thing
  this platform goes and looks at itself, because a connector cannot see the certificate a visitor
  validates - TLS terminates at the edge. Guarded against loopback, private and metadata addresses.
- **Recovery key management**, with mandatory proof of possession. Almost nothing can be checked about
  a submitted public key, so the only meaningful test is a decryption - which also turns enrolling a
  key into a restore rehearsal.
- **A per-artifact timeline** (`backup_events`), separate from the audit log. Observations go there;
  decisions and accesses stay in the hash-chained log.
- **`manager:backups:schedule`** and **`manager:certificates:check`**, both scheduled.
- **Documentation.** `docs/` is now a VitePress site with a route through it, starting at
  `docs/getting-started.md`.

### Fixed

- **`MANAGER_BACKUP_DRIVER=s3` did not work.** It has been documented as supported for a while, but
  `league/flysystem-aws-s3-v3` was never a dependency, so pointing the backup disk at S3 threw
  driver-not-supported on the first upload. An operator would have found out when their first backup
  failed. Now a dependency, with tests covering AWS and custom endpoints.
- **A private package reference reached this public repository.** `composer.json` briefly declared a
  dependency on a private package and a path repository to a directory that is not here, which also
  made the repo impossible to `composer install`. No private source code was ever committed - verified
  across the full history. Removed, and `tests/Invariants/NoCloudCodeTest.php` now checks for it.
- Retention tests depended on the day of the week they ran, passing on a Thursday and failing on the
  Friday. The clock is frozen and the dates are written out.

### Migrations

Five, all additive. None drops a column or rewrites a row.

```
2026_08_05_000100_create_recovery_keys_table
2026_08_05_000200_add_backup_v2_tables
2026_08_05_000300_add_period_retention_to_organisations
2026_08_05_000400_add_backup_schedule_and_certificates
```

Safe to run on a live installation. `docs/rollback.md` covers going back; the recovery keys table is
the one that would need attention, since artifacts taken after the upgrade reference it.

### Requires

- **PHP 8.3 or later**, PostgreSQL 15+ and Redis 7+. The Docker image ships PHP 8.4.
- **Manager Connector 1.12.1** on managed sites, for the backup format described above. Older
  connectors keep working for everything else and refuse backups rather than producing readable ones.
- **`manager-protocol` ^1.6**, which is what `composer.json` requires and what the connector requires
  too — both sides of the wire resolve against the same package.
- **`manager-restore` 1.1.0** on the machine where you keep your recovery key. It is the only thing
  that can open a backup, and it is installed separately on purpose: it must keep working if this
  platform does not.

---

Older history predates this file. `git log` is the record for anything before it.
