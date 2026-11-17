<?php

namespace Modules\WebdadosMcpConnector\Tools;

use Modules\WebdadosMcpConnector\Mcp\Context;
use Modules\WebdadosMcpConnector\Mcp\Tool;
use Modules\WebdadosMcpConnector\Support\Present;
use Modules\WebdadosMcpConnector\Support\Settings;

class WhoAmI extends Tool
{
    public function name()
    {
        return 'whoami';
    }

    public function title()
    {
        return 'Who am I';
    }

    public function description()
    {
        return 'The FreeScout user you act as, their role, and what this connection may do (read, write, send).';
    }

    public function inputSchema()
    {
        return ['type' => 'object', 'properties' => new \stdClass(), 'additionalProperties' => false];
    }

    public function handle(Context $context, array $args)
    {
        $user = $context->user;

        return [
            'user'                       => Present::user($user),
            'role'                       => $user->isAdmin() ? 'admin' : 'user',
            'only_assigned_conversations' => (bool) $user->canSeeOnlyAssignedConversations(),
            'connection'                 => [
                'scopes'        => $context->token->getScopesArray(),
                'writes_allowed' => Settings::writesEnabled() && $context->hasScope('write'),
                'sending_allowed' => Settings::sendingEnabled() && $context->hasScope('send'),
            ],
            'freescout_url'              => rtrim(config('app.url'), '/'),
            'timezone'                   => $user->timezone ?: config('app.timezone'),
        ];
    }
}
