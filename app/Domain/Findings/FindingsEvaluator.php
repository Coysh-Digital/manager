<?php

declare(strict_types=1);

namespace App\Domain\Findings;

use App\Domain\Audit\AuditRecorder;
use App\Domain\Findings\Rules\AbandonedPlugin;
use App\Domain\Findings\Rules\AccountsLockedOut;
use App\Domain\Findings\Rules\AdminChangesInProduction;
use App\Domain\Findings\Rules\CertificateExpiring;
use App\Domain\Findings\Rules\CertificateUntrusted;
use App\Domain\Findings\Rules\ContentSecurityPolicyNotEnforced;
use App\Domain\Findings\Rules\CraftKnownVulnerability;
use App\Domain\Findings\Rules\CraftSecurityRelease;
use App\Domain\Findings\Rules\DeprecationWarnings;
use App\Domain\Findings\Rules\DevModeInProduction;
use App\Domain\Findings\Rules\DirectoriesNotWritable;
use App\Domain\Findings\Rules\DiskAlmostFull;
use App\Domain\Findings\Rules\FailedQueueJobs;
use App\Domain\Findings\Rules\HttpsNotEnforced;
use App\Domain\Findings\Rules\HttpsRedirectMissing;
use App\Domain\Findings\Rules\InvalidLicence;
use App\Domain\Findings\Rules\OpcacheDisabledInProduction;
use App\Domain\Findings\Rules\PendingMigrations;
use App\Domain\Findings\Rules\PhpEndOfLife;
use App\Domain\Findings\Rules\PhpKnownVulnerability;
use App\Domain\Findings\Rules\PluginSecurityRelease;
use App\Domain\Findings\Rules\RepeatedFailedLogins;
use App\Domain\Findings\Rules\RequiredExtensionMissing;
use App\Domain\Findings\Rules\SecurityHeadersMissing;
use App\Domain\Findings\Rules\SecurityKeyMissing;
use App\Domain\Findings\Rules\SensitiveFileExposed;
use App\Domain\Findings\Rules\ShortMaxExecutionTime;
use App\Domain\Findings\Rules\SiteNotReporting;
use App\Domain\Findings\Rules\SlowResponseTimes;
use App\Domain\Findings\Rules\SoftwareVersionDisclosed;
use App\Domain\Findings\Rules\UpdatesAllowedInProduction;
use App\Domain\Notifications\NotificationEvent;
use App\Domain\Notifications\Notifier;
use App\Models\AuditEvent;
use App\Models\Finding;
use App\Models\Site;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Turns the latest reports into findings, and keeps them honest.
 *
 * Reconciliation rather than insertion. Each run evaluates every applicable rule, then closes the gap
 * between what matched and what is already open: new matches open, continuing matches update, and
 * anything that no longer matches resolves itself.
 *
 * That self-resolving property is the whole design. A findings list that only ever grows becomes a
 * list nobody reads, and requiring somebody to tick off a fixed problem is asking them to do the
 * platform's job.
 *
 * Two things deliberately survive a run:
 *
 *  - **Acknowledgement.** Somebody saying "we know, it is deliberate here" must not be undone by the
 *    next report five minutes later.
 *  - **first_seen_at.** How long a problem has been true is often the most useful column on the
 *    screen, and it is lost the moment a finding is deleted and recreated.
 *
 * Rules whose capability is not granted are **skipped, not passed**. "We were not allowed to look"
 * and "there is nothing wrong" are different answers, and conflating them is how a real problem gets
 * a clean bill of health.
 */
final class FindingsEvaluator
{
    public function __construct(
        private readonly AuditRecorder $audit,
        private readonly Notifier $notifier,
    ) {}

    /**
     * Every rule, worst-consequence first for readability rather than for behaviour.
     *
     * @return list<Rule>
     */
    public function rules(): array
    {
        return [
            new CraftSecurityRelease,
            new CraftKnownVulnerability,
            new PluginSecurityRelease,
            new PhpKnownVulnerability,
            new SecurityKeyMissing,
            new PhpEndOfLife,
            new DiskAlmostFull,
            new SiteNotReporting,

            // Need no capability and come from the platform's own observation, like the rule above.
            // Unlike every other rule here that observation is one the platform went and made itself,
            // because the connector cannot see the certificate a visitor validates.
            //
            // Untrusted sits above expiring on purpose: a certificate for the wrong domain is failing
            // visitors now, where one expiring in three weeks is failing nobody yet.
            // The most serious thing this platform can say, so it sits at the top of the
            // observed-from-outside group: a readable .env is not a weakness that might be exploited
            // later, it is every credential the site holds, already published.
            new SensitiveFileExposed,
            new CertificateUntrusted,
            new CertificateExpiring,
            new RepeatedFailedLogins,
            new DevModeInProduction,

            // What a visitor actually gets, observed from outside. HttpsRedirectMissing sits next to
            // HttpsNotEnforced rather than replacing it: one is what the site believes about itself
            // and the other is what happens on port 80, and a site can fail either without failing
            // the other.
            new HttpsRedirectMissing,
            new HttpsNotEnforced,
            new SecurityHeadersMissing,
            new ContentSecurityPolicyNotEnforced,
            new SoftwareVersionDisclosed,
            new InvalidLicence,
            new AbandonedPlugin,
            new AdminChangesInProduction,
            new AccountsLockedOut,
            new PendingMigrations,
            new DirectoriesNotWritable,
            new RequiredExtensionMissing,
            new DeprecationWarnings,
            new FailedQueueJobs,
            new SlowResponseTimes,
            new ShortMaxExecutionTime,
            new UpdatesAllowedInProduction,
            new OpcacheDisabledInProduction,
        ];
    }

    /**
     * Evaluate one site and reconcile its findings.
     *
     * @return array{opened: int, updated: int, resolved: int, skipped: int}
     */
    public function evaluate(Site $site): array
    {
        $snapshot = new Snapshot(
            site: $site,
            inventory: $site->inventoryReports()->latest('received_at')->first(),
            updates: $site->updateReports()->latest('received_at')->first(),
            capabilities: $site->grantedCapabilities(),
            runtime: $site->runtimeReports()->latest('received_at')->first(),
            logins: $site->loginReports()->latest('received_at')->first(),

            // The one report the site did not send. Loaded here rather than read off the Site model
            // inside a rule, so a rule stays something that reads a snapshot and never becomes
            // something that issues its own query.
            probe: $site->probeReports()->latest('probed_at')->first(),
        );

        $tally = ['opened' => 0, 'updated' => 0, 'resolved' => 0, 'skipped' => 0];

        DB::transaction(function () use ($site, $snapshot, &$tally): void {
            // Locked for the length of the transaction. Two reports for one site arriving together
            // both evaluate, and without this both read "resolved", both reopen the finding and both
            // announce it - one problem, two identical emails.
            $existing = $site->findings()->lockForUpdate()->get()->keyBy('rule');
            $matchedRules = [];

            foreach ($this->rules() as $rule) {
                $capability = $rule->requiresCapability();

                if ($capability !== null && ! $snapshot->hasCapability($capability)) {
                    // Skipped, not evaluated. Anything already open for this rule is left exactly as
                    // it was rather than resolved: losing the capability tells us nothing about
                    // whether the problem went away.
                    $tally['skipped']++;
                    $matchedRules[] = $rule->key();

                    continue;
                }

                $match = $rule->evaluate($snapshot);

                if ($match === null) {
                    continue;
                }

                $matchedRules[] = $rule->key();

                $observedAt = $rule instanceof ObservedFrom
                    ? EvidenceSource::observedAt($snapshot, $rule->observedFrom())
                    : null;

                $tally[$this->record($site, $rule, $match, $existing->get($rule->key()), $observedAt) ? 'opened' : 'updated']++;
            }

            // Anything outstanding that no rule matched this time has been fixed.
            foreach ($existing as $finding) {
                if (in_array($finding->rule, $matchedRules, true) || ! $finding->isOutstanding()) {
                    continue;
                }

                $this->resolve($site, $finding);
                $tally['resolved']++;
            }

            $this->refreshSiteSummary($site);
        });

        return $tally;
    }

    /**
     * Open a new finding, or update one that is still true.
     *
     * @return bool true when newly opened
     */
    private function record(Site $site, Rule $rule, RuleMatch $match, ?Finding $existing, ?Carbon $observedAt): bool
    {
        $now = Carbon::now();

        if ($existing !== null && $existing->isOutstanding()) {
            // Still true. The severity, title and detail are refreshed because a rule may now have
            // more to say - a second plugin needing a security update, say - but the acknowledgement
            // and the first-seen date are left alone.
            $reopens = $existing->isAcknowledged()
                && $rule instanceof ResetsAcknowledgement
                && $rule->subjectChanged($existing->evidence ?? [], $match->evidence);

            $existing->forceFill([
                'severity' => $match->severity,
                'title' => $match->title,
                'detail' => $match->detail,
                'evidence' => $match->evidence,
                'last_seen_at' => $now,
                'observed_at' => $observedAt,
            ])->save();

            if ($reopens) {
                $this->reopenForNewSubject($site, $rule, $existing);
            }

            return false;
        }

        // Either brand new, or previously resolved and now back. A recurrence is a fresh occurrence:
        // the acknowledgement is cleared, because "we know about this" was said about a problem that
        // then went away.
        $finding = Finding::query()->updateOrCreate(
            ['site_id' => $site->id, 'rule' => $rule->key()],
            [
                'severity' => $match->severity,
                'title' => $match->title,
                'detail' => $match->detail,
                'evidence' => $match->evidence,
                'state' => Finding::STATE_OPEN,
                'first_seen_at' => $now,
                'last_seen_at' => $now,
                'observed_at' => $observedAt,
                'resolved_at' => null,
                'acknowledged_at' => null,
                'acknowledged_by' => null,
                'acknowledged_label' => null,
                'acknowledgement_reason' => null,
            ],
        );

        $this->audit->record(
            action: 'finding.opened',
            site: $site,
            actorType: AuditEvent::ACTOR_SYSTEM,
            actorLabel: 'Findings',
            targetType: 'finding',
            targetId: $rule->key(),
            after: [
                'severity' => $match->severity,
                'title' => $match->title,
                'evidence' => $match->evidence,
            ],
        );

        // Notified only for the severities worth interrupting somebody about. A channel that fires on
        // everything gets filtered into a folder nobody opens, at which point it looks like coverage
        // while providing none.
        //
        // And only if it has not already said so recently. `notified_at` is deliberately not in the
        // reset above, so it survives a reopen: a finding that resolves and reopens inside the quiet
        // window is recorded as reopened and not announced again. Without that a setting that flips
        // with every report - two reports disagreeing about devMode, say - sent one email per flip,
        // forever.
        if (in_array($match->severity, [Severity::CRITICAL, Severity::HIGH], true)
            && ! $this->announcedRecently($existing, $now)) {
            $finding->forceFill(['notified_at' => $now])->save();

            $this->notifier->dispatch(new NotificationEvent(
                type: $rule->key() === 'site_not_reporting'
                    ? NotificationEvent::SITE_SILENT
                    : NotificationEvent::FINDING_OPENED,
                subject: $match->title,
                summary: $match->detail,
                site: $site,

                /*
                 | The category rides along rather than becoming an event type of its own.
                 |
                 | Splitting `finding.opened` into a security variant was the obvious alternative and
                 | is the wrong trade: the event strings are wire contract for every webhook receiver
                 | already deployed, and the catalogue is short on purpose - see NotificationEvent.
                 | A receiver that wants only exposures can now filter on this without a second
                 | subscription, and one that does not care is unaffected.
                 |
                 | Still a conclusion rather than evidence: a rule key and its category say nothing
                 | about the site that the summary above does not already say.
                 */
                context: [
                    'severity' => $match->severity,
                    'rule' => $rule->key(),
                    'category' => $rule->category(),
                ],
            ));
        }

        return true;
    }

    /**
     * Withdraw an acknowledgement because the finding is now about something else.
     *
     * Not announced. The finding never closed, so to a destination this is the same problem it has
     * already been told about, and a short-lived certificate would otherwise send one message per
     * renewal for as long as it kept renewing. The change shows in the audit log and, because the
     * finding is open again, on every screen that lists the ones nobody has looked at.
     */
    private function reopenForNewSubject(Site $site, Rule $rule, Finding $finding): void
    {
        $reason = $finding->acknowledgement_reason;

        $finding->forceFill([
            'state' => Finding::STATE_OPEN,
            'acknowledged_at' => null,
            'acknowledged_by' => null,
            'acknowledged_label' => null,
            'acknowledgement_reason' => null,
        ])->save();

        $this->audit->record(
            action: 'finding.reopened',
            site: $site,
            actorType: AuditEvent::ACTOR_SYSTEM,
            actorLabel: 'Findings',
            targetType: 'finding',
            targetId: $rule->key(),
            before: ['state' => Finding::STATE_ACKNOWLEDGED, 'reason' => $reason],
            after: [
                'state' => Finding::STATE_OPEN,
                'title' => $finding->title,
                'reason' => 'What this finding is about changed, so the earlier acknowledgement no longer applies.',
                'cause' => 'subject_changed',
            ],
        );
    }

    /**
     * Whether this finding sent a notification inside the quiet window.
     *
     * Measured from the last notification rather than from when the finding was first seen. A finding
     * that reopens every hour resets its first-seen date every hour, so measuring from that would
     * never let the window elapse - and the one notification worth sending, the next day's, would
     * never be sent.
     */
    private function announcedRecently(?Finding $existing, Carbon $now): bool
    {
        $quietHours = (int) config('manager.notifications.reopen_quiet_hours');

        if ($existing?->notified_at === null || $quietHours <= 0) {
            return false;
        }

        return $existing->notified_at->greaterThan($now->copy()->subHours($quietHours));
    }

    private function resolve(Site $site, Finding $finding): void
    {
        $finding->forceFill([
            'state' => Finding::STATE_RESOLVED,
            'resolved_at' => Carbon::now(),
        ])->save();

        $this->audit->record(
            action: 'finding.resolved',
            site: $site,
            actorType: AuditEvent::ACTOR_SYSTEM,
            actorLabel: 'Findings',
            targetType: 'finding',
            targetId: $finding->rule,
            before: ['state' => Finding::STATE_OPEN, 'severity' => $finding->severity],
            after: ['state' => Finding::STATE_RESOLVED, 'title' => $finding->title],
        );
    }

    /**
     * Mirror the worst outstanding finding onto the site.
     *
     * So the fleet table can rank by urgency in one scan rather than joining and aggregating per row.
     */
    private function refreshSiteSummary(Site $site): void
    {
        $outstanding = $site->findings()
            ->whereIn('state', [Finding::STATE_OPEN, Finding::STATE_ACKNOWLEDGED])
            ->get();

        $worst = null;

        foreach ($outstanding as $finding) {
            $worst = Severity::worst($worst, $finding->severity);
        }

        $site->forceFill([
            'open_findings' => $outstanding->count(),
            'worst_finding_severity' => $worst,
        ])->save();
    }
}
