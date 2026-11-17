<?php

namespace Modules\WebdadosMcpConnector\Tools;

use Modules\WebdadosMcpConnector\Mcp\Context;
use Modules\WebdadosMcpConnector\Mcp\Tool;
use Modules\WebdadosMcpConnector\Support\Access;
use Modules\WebdadosMcpConnector\Support\Present;

class ListUsers extends Tool
{
    public function name()
    {
        return 'list_users';
    }

    public function title()
    {
        return 'List users of a mailbox';
    }

    public function description()
    {
        return 'Agents who can be assigned conversations in a mailbox.';
    }

    public function inputSchema()
    {
        return [
            'type'                 => 'object',
            'properties'           => [
                'mailbox_id' => ['type' => 'integer', 'description' => 'Mailbox id, from list_mailboxes.'],
            ],
            'required'             => ['mailbox_id'],
            'additionalProperties' => false,
        ];
    }

    public function handle(Context $context, array $args)
    {
        $mailbox = Access::mailbox($context->user, $args['mailbox_id']);

        return [
            'mailbox' => Present::mailbox($mailbox),
            'users'   => $mailbox->usersAssignable()->map(function ($user) use ($context) {
                return Present::user($user) + ['is_you' => $user->id == $context->user->id];
            })->values()->all(),
        ];
    }
}
