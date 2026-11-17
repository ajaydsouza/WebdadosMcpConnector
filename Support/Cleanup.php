<?php

namespace Modules\WebdadosMcpConnector\Support;

use Modules\WebdadosMcpConnector\Entities\OAuthClient;
use Modules\WebdadosMcpConnector\Entities\OAuthCode;
use Modules\WebdadosMcpConnector\Entities\RefreshToken;
use Modules\WebdadosMcpConnector\Entities\Token;

/**
 * Daily removal of what can no longer be used: expired sign-in codes, expired refresh tokens,
 * expired app access tokens, and app registrations with no connection left that have not been
 * used for a long time. Personal tokens and the audit log are never touched.
 */
class Cleanup
{
    /** Days an app registration with no connection is kept after its last use. */
    const CLIENT_UNUSED_DAYS = 90;

    /** Days an expired or revoked app access token is kept. */
    const ACCESS_TOKEN_DAYS = 7;

    /**
     * @return array Rows removed, by kind.
     */
    public static function run()
    {
        $removed = [
            'codes'          => OAuthCode::where('expires_at', '<', now())->delete(),
            // Used refresh tokens are kept until they expire: presenting one again revokes the
            // whole sign-in, as a stolen token would.
            'refresh_tokens' => RefreshToken::where('expires_at', '<', now())->delete(),
            // The newest one of each sign-in stays: it holds the "last used" date the profile shows.
            'access_tokens'  => Token::where('type', Token::TYPE_OAUTH)->where(function ($query) {
                $query->where('expires_at', '<', now()->subDays(self::ACCESS_TOKEN_DAYS))
                    ->orWhere('revoked_at', '<', now()->subDays(self::ACCESS_TOKEN_DAYS));
            })->whereNotIn('id', Token::where('type', Token::TYPE_OAUTH)->whereNotNull('family')
                ->groupBy('family')->selectRaw('max(id) as newest')->pluck('newest')->all()
            )->delete(),
            'clients'        => 0,
        ];

        $cutoff = now()->subDays(self::CLIENT_UNUSED_DAYS);
        $clients = OAuthClient::where(function ($query) use ($cutoff) {
            $query->where('last_used_at', '<', $cutoff)
                ->orWhere(function ($query) use ($cutoff) {
                    $query->whereNull('last_used_at')->where('created_at', '<', $cutoff);
                });
        })->get();
        foreach ($clients as $client) {
            if (RefreshToken::where('client_id', $client->client_id)->exists()
                || OAuthCode::where('client_id', $client->client_id)->exists()
            ) {
                continue;
            }
            $client->delete();
            $removed['clients']++;
        }

        return $removed;
    }
}
