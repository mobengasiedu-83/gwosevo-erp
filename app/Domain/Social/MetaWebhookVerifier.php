<?php

namespace App\Domain\Social;

use Illuminate\Http\Request;
use Illuminate\Http\Response;

class MetaWebhookVerifier
{
    public function verifyChallenge(Request $request, ?string $verifyToken): Response
    {
        $token = (string) $verifyToken;
        abort_if($token === '', 503, 'Meta webhook verification is not configured.');

        $mode = $request->query('hub_mode');
        $providedToken = (string) $request->query('hub_verify_token');
        $challenge = (string) $request->query('hub_challenge');
        abort_unless($mode === 'subscribe' && hash_equals($token, $providedToken) && $challenge !== '', 403, 'Invalid Meta webhook verification request.');

        return response($challenge, 200)->header('Content-Type', 'text/plain; charset=UTF-8');
    }

    public function verifySignature(Request $request, ?string $appSecret): void
    {
        $secret = (string) $appSecret;
        abort_if($secret === '', 503, 'Meta webhook signature verification is not configured.');

        $signature = (string) $request->header('X-Hub-Signature-256');
        abort_unless(
            preg_match('/^sha256=([a-f0-9]{64})$/iD', $signature, $matches) === 1
                && hash_equals(hash_hmac('sha256', $request->getContent(), $secret), strtolower($matches[1])),
            403,
            'Invalid Meta webhook signature.'
        );
    }
}
