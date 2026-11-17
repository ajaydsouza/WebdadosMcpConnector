<?php

namespace Modules\WebdadosMcpConnector\Support;

use Modules\WebdadosMcpConnector\Auth\Tokens;
use Modules\WebdadosMcpConnector\Mcp\Context;

/**
 * Calls per connection: a runaway assistant, or a leaked token, can only do so much before it has
 * to wait. A connection is one OAuth sign-in (its access tokens rotate, the family stays) or one
 * personal token. Fixed windows in the cache.
 */
class RateLimit
{
    /** scope => [calls, seconds] */
    const LIMITS = [
        Tokens::SCOPE_READ  => [120, 60],
        Tokens::SCOPE_WRITE => [30, 60],
        Tokens::SCOPE_SEND  => [20, 3600],
    ];

    /**
     * Counts one call and returns null, or the seconds to wait when the limit is reached.
     *
     * @return int|null
     */
    public static function hit(Context $context, $scope)
    {
        $limits = \Eventy::filter('webdadosmcpconnector.rate_limits', self::LIMITS);
        if (empty($limits[$scope])) {
            return null;
        }
        list($max, $period) = $limits[$scope];
        $now = time();
        $connection = $context->token->family ?: 'p'.$context->token->id;
        $key = 'wmcp_rl_'.$scope.'_'.$connection.'_'.intdiv($now, $period);

        \Cache::add($key, 0, (int) ceil($period / 60) + 1);
        $count = \Cache::increment($key);
        if ($count <= $max) {
            return null;
        }
        if ($count == $max + 1) {
            // Once per window, in Manage > Logs.
            \Helper::log('mcp_connector', 'Limit of '.$max.' '.$scope.' calls in '.$period.' seconds reached', [
                'user_id'    => $context->user->id,
                'user'       => $context->user->getFullName(),
                'connection' => $context->token->family ? 'oauth' : 'personal token '.$context->token->id,
            ]);
        }

        return $period - $now % $period;
    }

    public static function message($scope, $wait)
    {
        $limits = \Eventy::filter('webdadosmcpconnector.rate_limits', self::LIMITS);
        list($max, $period) = $limits[$scope];
        $what = [Tokens::SCOPE_READ => 'reads', Tokens::SCOPE_WRITE => 'changes', Tokens::SCOPE_SEND => 'emails sent'][$scope] ?? 'calls';
        $per = $period >= 3600 ? 'an hour' : 'a minute';
        $in = $wait >= 120 ? ceil($wait / 60).' minutes' : $wait.' seconds';

        return 'Too many '.$what.' through this connection (limit: '.$max.' '.$per.'). Try again in '.$in.'. Do not retry before then.';
    }
}
