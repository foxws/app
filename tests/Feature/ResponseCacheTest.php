<?php

declare(strict_types=1);

use Domain\Users\Models\User;
use Foxws\Docs\Database\Factories\DocumentFactory;
use Foxws\Docs\Database\Factories\ProjectFactory;
use Foxws\Docs\Database\Factories\VersionFactory;
use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;

beforeEach(function () {
    config(['responsecache.debug.enabled' => true]);
});

it('serves a repeat guest visit to a marketing page from cache', function () {
    $this->get('/')->assertOk()->assertHeader('X-Cache-Status', 'MISS');
    $this->get('/')->assertOk()->assertHeader('X-Cache-Status', 'HIT');
});

it('caches a repeat authenticated visit under its own key', function () {
    $user = User::factory()->create();

    $this->actingAs($user)->get('/')->assertOk()->assertHeader('X-Cache-Status', 'MISS');
    $this->actingAs($user)->get('/')->assertOk()->assertHeader('X-Cache-Status', 'HIT');
});

it('does not leak an authenticated visit into a later guest response', function () {
    $user = User::factory()->create();

    $this->actingAs($user)->get('/')->assertOk();

    // actingAs() sets the user directly on the shared auth guard, and that
    // stays resolved for the rest of the test — unlike a real request,
    // where each visitor's guard resolves independently from its own
    // session. Log out so this second call is an actual guest request.
    Auth::logout();

    $this->get('/')->assertOk()->assertHeader('X-Cache-Status', 'MISS');
});

it('serves a cached page with the nonce of its own CSP header', function () {
    $this->get('/')->assertOk()->assertHeader('X-Cache-Status', 'MISS');

    $response = $this->get('/')->assertOk()->assertHeader('X-Cache-Status', 'HIT');

    preg_match("/'nonce-([^']+)'/", $response->headers->get('Content-Security-Policy'), $matches);

    expect($matches)->not->toBeEmpty()
        ->and($response->getContent())->toContain("<meta name=\"csp-nonce\" content=\"{$matches[1]}\"");
});

it('does not serve a cached full-page document to an Inertia navigation for the same url', function () {
    // Warm the full-document cache for "/", as a direct browser visit would.
    $this->get('/')->assertOk()->assertHeader('X-Cache-Status', 'MISS');

    // The XHR request Inertia's client sends for an in-app navigation back
    // to "/", e.g. clicking Home from another page. Without X-Inertia in
    // responsecache.excluded_request_headers, this would receive the cached
    // HTML document above instead of a page object, and Inertia would
    // render it as a nested "page in a page" inside its non-Inertia-
    // response overlay.
    $response = $this->get('/', [
        'X-Inertia' => 'true',
        'X-Inertia-Version' => Inertia::getVersion(),
        'X-Requested-With' => 'XMLHttpRequest',
    ]);

    // assertInertia() reads view data via assertViewHas('page'), which only
    // exists on the full-document response — not this JSON one — so assert
    // directly on the JSON page object instead.
    $response->assertOk()
        ->assertHeaderMissing('X-Cache-Status')
        ->assertHeader('X-Inertia', 'true')
        ->assertJsonPath('component', 'HomePage');
});

it('caches links on the configured url, whatever port the request names', function (string $port, array $headers) {
    $host = parse_url(config()->string('app.url'), PHP_URL_HOST);

    $this->get("http://{$host}{$port}/sitemap.xml", $headers)->assertOk();
    $this->flushHeaders();

    $this->get("http://{$host}/sitemap.xml")
        ->assertOk()
        ->assertHeader('X-Cache-Status', 'HIT')
        ->assertDontSee(':1337', escape: false);
})->with([
    'in the host' => [':1337', []],
    'forwarded' => ['', ['X-Forwarded-Port' => '1337']],
]);

it('never caches a redirect to the referer for a version it cannot use', function (string $path) {
    $project = ProjectFactory::new()->create(['slug' => 'test-project']);
    $version = VersionFactory::new()->create(['project_id' => $project->id, 'is_default' => true]);
    DocumentFactory::new()->create(['version_id' => $version->id, 'slug' => 'installation']);

    $this->get("{$path}?version[]=x", ['Referer' => 'https://attacker.example'])->assertNotFound();
    $this->flushHeaders();

    $this->get("{$path}?version[]=x")->assertNotFound()->assertHeaderMissing('Location');
})->with(['/test-project', '/test-project/installation']);

it('serves the cached page for an unknown query string, without storing another copy', function (string $url) {
    $project = ProjectFactory::new()->create(['slug' => 'test-project']);
    $version = VersionFactory::new()->create(['project_id' => $project->id, 'is_default' => true]);
    DocumentFactory::new()->create(['version_id' => $version->id, 'slug' => 'installation']);

    $path = parse_url($url, PHP_URL_PATH);

    // Asked for first, it must not become the page that everyone else gets.
    $this->get($url)->assertOk()->assertHeader('X-Cache-Status', 'MISS');

    $clean = $this->get($path)->assertOk()->assertHeader('X-Cache-Status', 'MISS');
    expect($clean->inertiaPage()['url'])->toBe($path);

    $this->get($url)->assertOk()->assertHeader('X-Cache-Status', 'HIT')->assertDontSee('junk');
})->with([
    '/?junk=1',
    '/?utm_source=junk',
    '/test-project?junk[]=1',
    '/test-project/installation?junk=1&b=2',
]);

it('never stores a version the project does not have', function () {
    $project = ProjectFactory::new()->create(['slug' => 'test-project']);
    $version = VersionFactory::new()->create(['project_id' => $project->id, 'is_default' => true, 'name' => '1.0.0']);
    DocumentFactory::new()->create(['version_id' => $version->id, 'slug' => 'installation']);

    $this->get('/test-project?version=nope')->assertOk();
    $this->get('/test-project?version=nope')->assertOk()->assertHeader('X-Cache-Status', 'MISS');
});

it('caches each existing version under its own key', function () {
    $project = ProjectFactory::new()->create(['slug' => 'test-project']);

    foreach (['1.0.0' => true, 'latest' => false] as $name => $isDefault) {
        $version = VersionFactory::new()->create(['project_id' => $project->id, 'is_default' => $isDefault, 'name' => $name]);
        DocumentFactory::new()->create(['version_id' => $version->id, 'slug' => 'installation']);
    }

    $this->get('/test-project')->assertOk()->assertHeader('X-Cache-Status', 'MISS');
    $this->get('/test-project?version=latest')->assertOk()->assertHeader('X-Cache-Status', 'MISS');

    $cached = $this->get('/test-project?version=latest')->assertOk()->assertHeader('X-Cache-Status', 'HIT');

    expect($cached->getContent())->toContain('version=latest');
});

it('does not store a page under another spelling of its path', function (string $path) {
    $this->call('GET', $path)->assertOk();
    $this->call('GET', '/terms')->assertOk()->assertHeader('X-Cache-Status', 'MISS');
    $this->call('GET', $path)->assertOk()->assertHeader('X-Cache-Status', 'HIT');
})->with(['/%74erms']);
