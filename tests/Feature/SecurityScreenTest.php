<?php

declare(strict_types=1);

use App\Domain\Findings\FindingsEvaluator;
use App\Domain\Findings\Severity;
use App\Models\CapabilityGrant;
use App\Models\Connector;
use App\Models\Finding;
use App\Models\Membership;
use App\Models\Organisation;
use App\Models\Site;
use App\Models\UpdateReport;
use App\Models\User;

/*
 * The Security screen, and what Findings stopped showing.
 *
 * The two are one table split by rule category, so the tests that matter are the ones about the
 * seam: that nothing appears twice, that nothing disappears, and that a reader on the old screen is
 * told where the rest went.
 */

beforeEach(function (): void {
    $this->organisation = Organisation::factory()->create(['name' => 'Coysh Digital']);
    $this->owner = User::factory()->create(['name' => 'Tim Coysh', 'email_verified_at' => now()]);
    Membership::factory()->for($this->owner)->for($this->organisation)->owner()->create();

    $this->site = Site::factory()->for($this->organisation)->connected()->create(['name' => 'Example Site']);
    Connector::factory()->for($this->site)->create();

    $this->recentAuth = ['auth.password_confirmed_at' => now()->timestamp];
});

it('lists a security finding on Security and not on Findings', function (): void {
    Finding::factory()->for($this->site)->rule('dev_mode_in_production')->severity(Severity::HIGH)->create([
        'title' => 'Development mode is on in production',
    ]);

    $this->actingAs($this->owner)
        ->get('/security')
        ->assertOk()
        ->assertSee('Development mode is on in production');

    $this->actingAs($this->owner)
        ->get('/findings')
        ->assertOk()
        ->assertDontSee('Development mode is on in production');
});

it('lists a maintenance finding on Findings and not on Security', function (): void {
    Finding::factory()->for($this->site)->rule('pending_migrations')->create([
        'title' => 'Migrations are waiting to run',
    ]);

    $this->actingAs($this->owner)
        ->get('/findings')
        ->assertOk()
        ->assertSee('Migrations are waiting to run');

    $this->actingAs($this->owner)
        ->get('/security')
        ->assertOk()
        ->assertDontSee('Migrations are waiting to run');
});

it('tells a reader on Findings how many security findings are elsewhere', function (): void {
    // The whole reason the split is safe. A count that quietly drops because one screen stopped
    // counting it is indistinguishable from a problem being fixed.
    Finding::factory()->for($this->site)->rule('dev_mode_in_production')->create();
    Finding::factory()->for($this->site)->rule('https_not_enforced')->create();

    $this->actingAs($this->owner)
        ->get('/findings')
        ->assertOk()
        ->assertSee('security findings')
        ->assertSee('2');
});

it('says nothing about a screen with nothing on it', function (): void {
    Finding::factory()->for($this->site)->rule('pending_migrations')->create();

    $this->actingAs($this->owner)
        ->get('/findings')
        ->assertOk()
        ->assertDontSee('are on the Security screen');
});

it('lists a site with no security findings rather than omitting it', function (): void {
    /*
     | A screen that listed only sites with problems could not distinguish "nothing is wrong here"
     | from "nothing has been checked here", and a rule whose capability is not granted is skipped
     | rather than passed. The clean site has to be on the page for that sentence to have anywhere
     | to go.
     */
    CapabilityGrant::factory()->for($this->site)->capability('security:read')->create();
    CapabilityGrant::factory()->for($this->site)->capability('logins:read')->create();
    CapabilityGrant::factory()->for($this->site)->capability('updates:read')->create();

    $this->actingAs($this->owner)
        ->get('/security')
        ->assertOk()
        ->assertSee('Example Site')
        ->assertSee('No security findings');
});

it('says which security checks could not run rather than reporting a clean site', function (): void {
    // No capability granted at all, so every rule that needs one was skipped. An empty list here
    // means "we were not allowed to look", and saying so is the point.
    $this->actingAs($this->owner)
        ->get('/security')
        ->assertOk()
        ->assertSee('could not run on this site')
        ->assertSee('dev_mode_in_production');
});

it('orders the worst site first', function (): void {
    $quiet = Site::factory()->for($this->organisation)->connected()->create(['name' => 'Aaa Quiet Site']);
    Finding::factory()->for($quiet)->rule('accounts_locked_out')->severity(Severity::MEDIUM)->create();
    Finding::factory()->for($this->site)->rule('craft_security_release')->severity(Severity::CRITICAL)->create();

    $html = $this->actingAs($this->owner)->get('/security')->assertOk()->getContent();

    // Alphabetically the quiet site sorts first. Somebody opened this screen because something was
    // wrong, so severity has to win.
    expect(strpos($html, 'Example Site'))->toBeLessThan(strpos($html, 'Aaa Quiet Site'));
});

it('acknowledges a security finding from the Security screen', function (): void {
    $finding = Finding::factory()->for($this->site)->rule('https_not_enforced')->create();

    $this->actingAs($this->owner)
        ->withSession($this->recentAuth)
        ->from('/security')
        ->post("/findings/{$finding->getRouteKey()}/acknowledge", ['reason' => 'Behind a proxy that terminates TLS'])
        ->assertRedirect('/security');

    expect($finding->fresh()->state)->toBe(Finding::STATE_ACKNOWLEDGED);
});

it('shows no other organisation\'s sites', function (): void {
    $other = Organisation::factory()->create(['name' => 'Someone Else']);
    Site::factory()->for($other)->connected()->create(['name' => 'Not Yours']);

    $this->actingAs($this->owner)
        ->get('/security')
        ->assertOk()
        ->assertDontSee('Not Yours');
});

it('hides resolved security findings unless asked for', function (): void {
    Finding::factory()->for($this->site)->rule('certificate_expiring')->resolved()->create([
        'title' => 'Certificate was renewed',
    ]);

    $this->actingAs($this->owner)->get('/security')->assertOk()->assertDontSee('Certificate was renewed');
    $this->actingAs($this->owner)->get('/security?resolved=1')->assertOk()->assertSee('Certificate was renewed');
});

/*
 * Filtering to one rule: "which of my sites have this".
 *
 * Asked when a vulnerability has just been published, so the answer is a list to work through. The
 * tests that matter are the ones about what the filter refuses to do - match nothing silently, or
 * let a short list read as a short fleet.
 */
describe('filtered to one rule', function (): void {
    beforeEach(function (): void {
        $this->other = Site::factory()->for($this->organisation)->connected()->create(['name' => 'Unaffected Site']);
        Connector::factory()->for($this->other)->create();

        Finding::factory()->for($this->site)->rule('php_known_vulnerability')->severity(Severity::CRITICAL)->create([
            'title' => 'PHP is vulnerable to PHP2Shell',
        ]);

        Finding::factory()->for($this->other)->rule('dev_mode_in_production')->create([
            'title' => 'Development mode is on in production',
        ]);
    });

    it('lists only the sites that have the finding, and says how many of the fleet', function (): void {
        $this->actingAs($this->owner)
            ->get('/security?rule=php_known_vulnerability')
            ->assertOk()
            ->assertSee('Example Site')
            ->assertSee('PHP is vulnerable to PHP2Shell')
            ->assertSee('1 of 2 sites')
            ->assertSee('php_known_vulnerability')
            ->assertDontSee('Unaffected Site')
            ->assertDontSee('Development mode is on in production')
            ->assertSee('Show every site');
    });

    it('shows the whole fleet with a link into the filter on each finding when it is not filtered', function (): void {
        $this->actingAs($this->owner)
            ->get('/security')
            ->assertOk()
            ->assertSee('Example Site')
            ->assertSee('Unaffected Site')
            ->assertSee('Every site with this')
            ->assertSee('security?rule=php_known_vulnerability', false);
    });

    it('ignores a key that is not a security rule rather than matching nothing', function (string $rule): void {
        // A filter that quietly matched nothing would read as a clean fleet.
        $this->actingAs($this->owner)
            ->get('/security?rule='.$rule)
            ->assertOk()
            ->assertSee('Example Site')
            ->assertSee('Unaffected Site')
            ->assertDontSee('Show every site');
    })->with(['a typo' => 'php_known_vulnerabilty', 'a maintenance rule' => 'pending_migrations', 'nothing' => '']);

    it('ignores an array where a key is expected', function (): void {
        $this->actingAs($this->owner)
            ->get('/security?rule[]=php_known_vulnerability')
            ->assertOk()
            ->assertSee('Unaffected Site');
    });

    it('says so in words when no site has the finding', function (): void {
        Finding::query()->where('rule', 'php_known_vulnerability')->delete();

        $this->actingAs($this->owner)
            ->get('/security?rule=php_known_vulnerability')
            ->assertOk()
            ->assertSee('No site has this finding.')
            ->assertDontSee('No sites yet.')
            ->assertDontSee('Unaffected Site');
    });

    it('carries the filter through the resolved toggle', function (): void {
        $this->actingAs($this->owner)
            ->get('/security?rule=php_known_vulnerability')
            ->assertOk()
            ->assertSee('rule=php_known_vulnerability&amp;resolved=1', false);
    });

    it('filters resolved findings as well', function (): void {
        Finding::query()->where('rule', 'php_known_vulnerability')->update([
            'state' => Finding::STATE_RESOLVED,
            'resolved_at' => now(),
        ]);

        $this->actingAs($this->owner)
            ->get('/security?rule=php_known_vulnerability&resolved=1')
            ->assertOk()
            ->assertSee('Example Site')
            ->assertSee('1 of 2 sites')
            ->assertDontSee('Unaffected Site');
    });
});

/*
 * "Last seen" is the time of the report, not of the last evaluation. The hourly sweep re-runs every
 * rule against what is already stored, so a time taken from that would read as fresh on a site that
 * has said nothing since it was updated.
 */
it('dates a finding from the report behind it, however often it is re-evaluated', function (): void {
    CapabilityGrant::factory()->for($this->site)->capability('updates:read')->create();

    $report = UpdateReport::factory()->for($this->site)->create([
        'craft_security_release' => true,
        'received_at' => now()->subDays(3),
    ]);

    app(FindingsEvaluator::class)->evaluate($this->site->refresh());
    $this->travel(2)->hours();
    app(FindingsEvaluator::class)->evaluate($this->site->refresh());

    $finding = Finding::query()->where('rule', 'craft_security_release')->sole();

    expect($finding->observed_at->timestamp)->toBe($report->fresh()->received_at->timestamp)
        ->and($finding->last_seen_at->gt($finding->observed_at))->toBeTrue();

    $this->actingAs($this->owner)->get('/security')->assertOk()->assertSee('last seen 3d ago');
    $this->actingAs($this->owner)->get("/sites/{$this->site->getRouteKey()}/security")->assertOk()->assertSee('last seen 3d ago');
});

it('says nothing about last seen on a finding with no recorded observation', function (): void {
    Finding::factory()->for($this->site)->rule('dev_mode_in_production')->create();

    $this->actingAs($this->owner)->get('/security')->assertOk()->assertDontSee('last seen');
});

it('counts each severity in a site\'s heading and marks critical apart from high', function (): void {
    Finding::factory()->for($this->site)->rule('craft_security_release')->severity(Severity::CRITICAL)->create();
    Finding::factory()->for($this->site)->rule('dev_mode_in_production')->severity(Severity::HIGH)->create();
    Finding::factory()->for($this->site)->rule('https_not_enforced')->severity(Severity::HIGH)->create();

    $this->actingAs($this->owner)
        ->get('/security')
        ->assertOk()
        ->assertSee('1 Critical')
        ->assertSee('2 High')
        ->assertSee('bg-danger text-surface', false)
        ->assertSee('bg-danger-bg text-danger', false);
});

describe('filtered by severity', function (): void {
    beforeEach(function (): void {
        $this->other = Site::factory()->for($this->organisation)->connected()->create(['name' => 'Minor Site']);
        Connector::factory()->for($this->other)->create();

        Finding::factory()->for($this->site)->rule('craft_security_release')->severity(Severity::CRITICAL)->create([
            'title' => 'Craft has an outstanding security release',
        ]);
        Finding::factory()->for($this->other)->rule('accounts_locked_out')->severity(Severity::MEDIUM)->create([
            'title' => 'Accounts are locked out',
        ]);
    });

    it('lists only sites with something that bad, and says how many of the fleet', function (): void {
        $this->actingAs($this->owner)
            ->get('/security?severity=high')
            ->assertOk()
            ->assertSee('Craft has an outstanding security release')
            ->assertSee('1 of 2 sites')
            ->assertDontSee('Minor Site')
            ->assertDontSee('Accounts are locked out');
    });

    it('ignores a severity that does not exist', function (): void {
        $this->actingAs($this->owner)
            ->get('/security?severity=bogus')
            ->assertOk()
            ->assertSee('Minor Site')
            ->assertDontSee('Show every site');
    });

    it('combines with a rule and survives the resolved toggle', function (): void {
        $this->actingAs($this->owner)
            ->get('/security?rule=craft_security_release&severity=critical')
            ->assertOk()
            ->assertSee('1 of 2 sites')
            ->assertSee('rule=craft_security_release&amp;severity=critical&amp;resolved=1', false);
    });

    it('says so in words when nothing is that bad', function (): void {
        Finding::query()->where('severity', Severity::CRITICAL)->delete();

        $this->actingAs($this->owner)
            ->get('/security?severity=critical')
            ->assertOk()
            ->assertSee('No site has a finding that is critical.')
            ->assertDontSee('No sites yet.');
    });
});
