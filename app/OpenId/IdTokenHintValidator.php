<?php

namespace App\OpenId;

use Laravel\Passport\Passport;
use Lcobucci\JWT\Encoding\JoseEncoder;
use Lcobucci\JWT\Signer\Key\InMemory;
use Lcobucci\JWT\Signer\Rsa\Sha256;
use Lcobucci\JWT\Token\Parser;
use Lcobucci\JWT\UnencryptedToken;
use Lcobucci\JWT\Validation\Constraint\IssuedBy;
use Lcobucci\JWT\Validation\Constraint\SignedWith;
use Lcobucci\JWT\Validation\Validator;
use OpenIDConnect\Laravel\LaravelCurrentRequestService;
use OpenIDConnect\Services\IssuedByGetter;

/**
 * Checks an id_token_hint sent to the end-session endpoint: signed with this
 * provider's key and issued by it. Expiry is not checked, because OIDC
 * RP-initiated logout allows a client to send an ID token that has expired.
 */
class IdTokenHintValidator
{
    public function subject(string $hint): ?string
    {
        try {
            $token = (new Parser(new JoseEncoder))->parse($hint);

            if (! $token instanceof UnencryptedToken) {
                return null;
            }

            $valid = (new Validator)->validate(
                $token,
                new SignedWith(new Sha256, $this->publicKey()),
                new IssuedBy($this->issuer()),
            );

            if (! $valid) {
                return null;
            }

            $subject = $token->claims()->get('sub');

            return is_string($subject) && $subject !== '' ? $subject : null;
        } catch (\Throwable) {
            return null;
        }
    }

    private function publicKey(): InMemory
    {
        $key = str_replace('\\n', "\n", (string) config('passport.public_key'));

        return $key !== ''
            ? InMemory::plainText($key)
            : InMemory::file(Passport::keyPath('oauth-public.key'));
    }

    private function issuer(): string
    {
        return IssuedByGetter::get(app(LaravelCurrentRequestService::class), config('openid.issuedBy', 'laravel'));
    }
}
