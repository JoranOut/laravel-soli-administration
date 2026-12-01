<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\OpenId\IdTokenHintValidator;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

/**
 * End-session endpoint for the OIDC clients. A GET only logs out when it
 * carries an id_token_hint for the logged-in user; any other GET asks the
 * user to confirm with a CSRF-protected POST.
 */
class OidcLogoutController extends Controller
{
    public function __construct(private IdTokenHintValidator $hints) {}

    public function show(Request $request): Response
    {
        $redirectUri = $this->allowedRedirect($request->query('post_logout_redirect_uri') ?? $request->query('redirect_uri'));
        $user = $request->user();

        if (! $user) {
            return redirect($redirectUri ?? '/');
        }

        $hint = $request->query('id_token_hint');

        if (is_string($hint) && $this->hints->subject($hint) === (string) $user->getAuthIdentifier()) {
            return $this->logout($request, $redirectUri);
        }

        return Inertia::render('auth/oauth-logout', [
            'redirectUri' => $redirectUri,
        ])->toResponse($request);
    }

    public function store(Request $request): Response
    {
        return $this->logout($request, $this->allowedRedirect($request->input('redirect_uri')));
    }

    private function logout(Request $request, ?string $redirectUri): Response
    {
        auth()->guard('web')->logout();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        // Inertia::location, because a form-POST redirect to another origin would hit the CSP form-action.
        return Inertia::location($redirectUri ?? url('/'));
    }

    private function allowedRedirect(mixed $uri): ?string
    {
        if (! is_string($uri) || ! filter_var($uri, FILTER_VALIDATE_URL)) {
            return null;
        }

        $scheme = parse_url($uri, PHP_URL_SCHEME);
        $host = parse_url($uri, PHP_URL_HOST);

        if (! in_array($scheme, ['http', 'https'], true) || ! is_string($host)) {
            return null;
        }

        return $host === 'soli.nl' || str_ends_with($host, '.soli.nl') ? $uri : null;
    }
}
