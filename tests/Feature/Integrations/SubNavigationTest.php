<?php

use App\Filament\Resources\Integrations\IntegrationResource;
use App\Models\Integration;
use App\Models\User;
use Spatie\Permission\Models\Role;
use Timatic\Bitbucket\Filament\Pages\SettingsPage as BitbucketSettingsPage;
use Timatic\ExactGlobe\Filament\Pages\LedgerMappingPage;
use Timatic\GitHub\Filament\Pages\SettingsPage as GitHubSettingsPage;
use Timatic\Jira\Filament\Pages\ProjectMappingPage;
use Timatic\Nmbrs\Filament\Pages\SettingsPage as NmbrsSettingsPage;
use Timatic\Rework\Filament\Pages\SettingsPage as ReworkSettingsPage;
use Timatic\Tempo\Filament\Pages\SettingsPage as TempoSettingsPage;

it('shows the pages of an integration as a menu with the current page active', function (string $type, string $page, array $menu, string $activeLabel) {
    $user = User::factory()->create();
    $user->assignRole(Role::findOrCreate('super_admin'));
    $this->actingAs($user);
    app()->setLocale('nl');
    $integration = Integration::factory()->create(['type' => $type]);

    $response = $this->get($page::getUrl(['record' => $integration], panel: 'admin'));

    $document = new DOMDocument;
    @$document->loadHTML('<?xml encoding="UTF-8">'.$response->assertOk()->getContent());
    $links = collect(new DOMXPath($document)->query('//ul[@class="fi-page-sub-navigation-sidebar"]//a'));
    $renderedMenu = $links->mapWithKeys(fn (DOMElement $link): array => [basename($link->getAttribute('href')) => trim($link->textContent)]);
    $activeLabels = $links
        ->filter(fn (DOMElement $link): bool => $link->getAttribute('aria-current') === 'page')
        ->map(fn (DOMElement $link): string => trim($link->textContent))
        ->values();

    expect($renderedMenu->all())->toBe($menu)
        ->and($activeLabels->all())->toBe([$activeLabel]);
})->with([
    'bitbucket' => ['bitbucket', BitbucketSettingsPage::class, [
        'bitbucket-settings' => 'Instellingen',
        'bitbucket-repositories' => 'Repository mapping',
    ], 'Instellingen'],
    'exact globe' => ['exact-globe', LedgerMappingPage::class, [
        'exact-globe-settings' => 'Settings',
        'exact-globe-ledger-mapping' => 'Ledger mapping',
    ], 'Ledger mapping'],
    'github' => ['github', GitHubSettingsPage::class, [
        'github-settings' => 'Instellingen',
        'github-repositories' => 'Repository mapping',
        'github-people' => 'Personen',
    ], 'Instellingen'],
    'jira' => ['jira', ProjectMappingPage::class, [
        'jira-settings' => 'Instellingen',
        'jira-projects' => 'Project mapping',
        'jira-epics' => 'Epic mapping',
        'jira-users' => 'Gebruikers koppelen',
    ], 'Project mapping'],
    'nmbrs' => ['nmbrs', NmbrsSettingsPage::class, [
        'nmbrs-settings' => 'Instellingen',
        'nmbrs-employee-mapping' => 'Medewerkers',
        'nmbrs-overtime-sync' => 'Overwerk synchronisatie',
    ], 'Instellingen'],
    'rework' => ['rework', ReworkSettingsPage::class, [
        'rework-settings' => 'Instellingen',
        'rework-user-mapping' => 'Gebruikers',
    ], 'Instellingen'],
]);

it('shows no menu for an integration with a single page', function () {
    $user = User::factory()->create();
    $user->assignRole(Role::findOrCreate('super_admin'));
    $this->actingAs($user);
    $integration = Integration::factory()->create(['type' => 'tempo']);

    $response = $this->get(TempoSettingsPage::getUrl(['record' => $integration], panel: 'admin'));

    $response->assertOk()->assertDontSee('fi-page-sub-navigation');
});

it('opens an integration on its landing page', function (string $type, string $landingPage) {
    $user = User::factory()->create();
    $user->assignRole(Role::findOrCreate('super_admin'));
    $this->actingAs($user);
    $integration = Integration::factory()->create(['type' => $type]);

    $response = $this->get(IntegrationResource::getUrl('index', panel: 'admin'));

    $response->assertOk()->assertSee("/integrations/{$integration->id}/{$landingPage}\"", false);
})->with([
    'bitbucket' => ['bitbucket', 'bitbucket-repositories'],
    'exact globe' => ['exact-globe', 'exact-globe-ledger-mapping'],
]);
