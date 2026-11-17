<?php

namespace Modules\WebdadosMcpConnector\Tools;

use App\Conversation;
use App\User;
use Modules\WebdadosMcpConnector\Mcp\Context;
use Modules\WebdadosMcpConnector\Mcp\ToolError;
use Modules\WebdadosMcpConnector\Mcp\WriteTool;
use Modules\WebdadosMcpConnector\Support\CoreAjax;

class Assign extends WriteTool
{
    public function name()
    {
        return 'assign';
    }

    public function title()
    {
        return 'Assign conversations';
    }

    public function description()
    {
        return 'Assign one or more conversations to "me", to a user id (from list_users), or to nobody with "unassigned". The user must have access to the mailbox.';
    }

    public function inputSchema()
    {
        return [
            'type'                 => 'object',
            'properties'           => static::conversationsProperties() + [
                'assignee' => ['type' => 'string', 'pattern' => '^(me|unassigned|[0-9]+)$', 'description' => '"me", "unassigned", or a user id.'],
            ],
            'required'             => ['assignee'],
            'additionalProperties' => false,
        ];
    }

    public function handle(Context $context, array $args)
    {
        if ($args['assignee'] == 'me') {
            $user_id = $context->user->id;
        } elseif ($args['assignee'] == 'unassigned') {
            $user_id = Conversation::USER_UNASSIGNED;
        } else {
            $user_id = (int) $args['assignee'];
            if (!User::where('id', $user_id)->where('status', User::STATUS_ACTIVE)->exists()) {
                throw new ToolError('No active user with id '.$user_id.'. Use list_users.');
            }
        }

        list($conversations, $results) = $this->resolveConversations($context, $args);

        foreach ($conversations as $conversation) {
            $item = ['id' => $conversation->id, 'number' => (int) $conversation->number];
            $refusal = $this->writeRefusal($context, $this->name(), $conversation->mailbox, $conversation, $args);
            if ($refusal !== null) {
                $this->audit($context, $conversation->id, false, $refusal);
                $results[] = $item + ['ok' => false, 'message' => $refusal];
                continue;
            }
            if ((int) $conversation->user_id == $user_id || (!$conversation->user_id && $user_id == Conversation::USER_UNASSIGNED)) {
                $results[] = $item + ['ok' => true, 'message' => 'Already assigned that way.'];
                continue;
            }
            $response = CoreAjax::call($context->user, 'conversation_change_user', [
                'conversation_id' => $conversation->id,
                'user_id'         => $user_id,
            ]);
            $ok = CoreAjax::succeeded($response);
            $message = $ok ? 'Assignee updated.' : ($response['msg'] ?? 'Not changed.');
            $this->audit($context, $conversation->id, $ok, $message, ['user_id' => $user_id]);
            $results[] = $item + ['ok' => $ok, 'message' => $message, 'url' => $conversation->url()];
        }

        return ['results' => $results];
    }
}
