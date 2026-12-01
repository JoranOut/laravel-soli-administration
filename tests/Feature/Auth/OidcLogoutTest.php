<?php

use App\Models\OauthClientSetting;
use App\Models\User;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Laravel\Passport\ClientRepository;
use Laravel\Passport\Passport;
use Lcobucci\JWT\Configuration;
use Lcobucci\JWT\Signer\Key\InMemory;
use Lcobucci\JWT\Signer\Rsa\Sha256;

function idTokenHint(string $subject, array $overrides = []): string
{
    $privateKey = $overrides['private_key'] ?? file_get_contents(Passport::keyPath('oauth-private.key'));

    $config = Configuration::forAsymmetricSigner(
        new Sha256,
        InMemory::plainText($privateKey),
        InMemory::file(Passport::keyPath('oauth-public.key')),
    );

    $now = new DateTimeImmutable($overrides['issued_at'] ?? 'now');

    return $config->builder()
        ->withHeader('kid', 'soli-passport-key')
        ->issuedBy($overrides['issuer'] ?? rtrim(url('/'), '/'))
        ->permittedFor('some-client')
        ->issuedAt($now)
        ->expiresAt($now->modify('+1 hour'))
        ->relatedTo($subject)
        ->getToken($config->signer(), $config->signingKey())
        ->toString();
}

function otherPrivateKey(): string
{
    $key = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
    openssl_pkey_export($key, $pem);

    return $pem;
}

test('a cross-site GET without a hint leaves the session intact', function () {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->get('/oauth/logout?redirect_uri='.urlencode('https://soli.nl/'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('auth/oauth-logout')
            ->where('redirectUri', 'https://soli.nl/'));

    $this->assertAuthenticatedAs($user);
});

test('a GET with a valid hint for the logged-in user logs out and redirects', function () {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->get('/oauth/logout?'.http_build_query([
            'id_token_hint' => idTokenHint((string) $user->id),
            'post_logout_redirect_uri' => 'https://soli.nl/wp-login.php?loggedout=true',
        ]))
        ->assertRedirect('https://soli.nl/wp-login.php?loggedout=true');

    $this->assertGuest();
});

test('an expired hint still counts, as OIDC allows', function () {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->get('/oauth/logout?id_token_hint='.idTokenHint((string) $user->id, ['issued_at' => '-1 week']))
        ->assertRedirect('/');

    $this->assertGuest();
});

test('a hint that does not prove the session user does not log out', function (string $case) {
    $user = User::factory()->create();
    $other = User::factory()->create();

    $hint = match ($case) {
        'another user' => idTokenHint((string) $other->id),
        'bad signature' => idTokenHint((string) $user->id, ['private_key' => otherPrivateKey()]),
        'other issuer' => idTokenHint((string) $user->id, ['issuer' => 'https://evil.example']),
        'not a token' => 'garbage',
    };

    $this->actingAs($user)
        ->get('/oauth/logout?id_token_hint='.urlencode($hint))
        ->assertOk()
        ->assertInertia(fn ($page) => $page->component('auth/oauth-logout'));

    $this->assertAuthenticatedAs($user);
})->with(['another user', 'bad signature', 'other issuer', 'not a token']);

test('a GET from a guest redirects without touching anything', function () {
    $this->get('/oauth/logout?redirect_uri='.urlencode('https://muzitheek.soli.nl'))
        ->assertRedirect('https://muzitheek.soli.nl');
});

test('the confirmation POST logs out and redirects', function () {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->post('/oauth/logout', ['redirect_uri' => 'https://muzitheek.soli.nl'])
        ->assertRedirect('https://muzitheek.soli.nl');

    $this->assertGuest();
});

test('the confirmation POST is CSRF protected', function () {
    // The middleware skips itself under unit tests; this subclass does not.
    app()->bind(PreventRequestForgery::class, fn ($app) => new class($app, $app['encrypter']) extends PreventRequestForgery
    {
        protected function runningUnitTests()
        {
            return false;
        }
    });

    $user = User::factory()->create();

    $this->actingAs($user)
        ->withHeader('Sec-Fetch-Site', 'cross-site')
        ->post('/oauth/logout', ['redirect_uri' => 'https://soli.nl'])
        ->assertStatus(419);

    $this->assertAuthenticatedAs($user);
});

test('the redirect allow-list still holds', function (string $target, string $expected) {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->post('/oauth/logout', ['redirect_uri' => $target])
        ->assertRedirect($expected);

    $this->actingAs($user)
        ->get('/oauth/logout?'.http_build_query([
            'id_token_hint' => idTokenHint((string) $user->id),
            'post_logout_redirect_uri' => $target,
        ]))
        ->assertRedirect($expected);
})->with([
    'apex' => ['https://soli.nl/', 'https://soli.nl/'],
    'subdomain' => ['https://winkel.soli.nl/x', 'https://winkel.soli.nl/x'],
    'lookalike' => ['https://evilsoli.nl/', '/'],
    'suffix trick' => ['https://soli.nl.evil.example/', '/'],
    'javascript scheme' => ['javascript://soli.nl/%0aalert(1)', '/'],
    'not a url' => ['/dashboard', '/'],
]);

test('an ID token issued by the token endpoint is accepted as hint', function () {
    $user = User::factory()->create();
    $client = app(ClientRepository::class)->createAuthorizationCodeGrantClient('WordPress', ['https://soli.nl/callback']);
    OauthClientSetting::create(['client_id' => $client->id, 'type' => 'wordpress', 'skip_authorization' => true]);

    $authorize = $this->actingAs($user)->get('/oauth/authorize?'.http_build_query([
        'client_id' => $client->id,
        'redirect_uri' => 'https://soli.nl/callback',
        'response_type' => 'code',
        'scope' => 'openid',
        'state' => 'xyz',
    ]));
    parse_str(parse_url($authorize->headers->get('Location'), PHP_URL_QUERY), $query);

    $idToken = $this->post('/oauth/token', [
        'grant_type' => 'authorization_code',
        'client_id' => $client->id,
        'client_secret' => $client->plainSecret,
        'redirect_uri' => 'https://soli.nl/callback',
        'code' => $query['code'],
    ])->assertOk()->json('id_token');

    $this->actingAs($user)
        ->get('/oauth/logout?'.http_build_query([
            'id_token_hint' => $idToken,
            'post_logout_redirect_uri' => 'https://soli.nl/',
        ]))
        ->assertRedirect('https://soli.nl/');

    $this->assertGuest();
});
