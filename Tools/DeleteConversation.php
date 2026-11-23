<?php

namespace Modules\WebdadosMcpConnector\Tools;

use App\Conversation;
use Modules\WebdadosMcpConnector\Mcp\Context;
use Modules\WebdadosMcpConnector\Mcp\ToolError;
use Modules\WebdadosMcpConnector\Mcp\WriteTool;
use Modules\WebdadosMcpConnector\Support\CoreAjax;

/**
 * FreeScout's own Delete: the conversation goes to the mailbox's Deleted folder, where it can be
 * restored. Deleting forever is deliberately not offered.
 */
class DeleteConversation extends WriteTool
{
    public function name()
    {
        return 'delete_conversation';
    }

    public function title()
    {
        return 'Delete conversations';
    }

    public function description()
    {
        return 'Move one or more conversations to their mailbox\'s Deleted folder, as FreeScout\'s Delete does; they can be restored from there in FreeScout. Before calling, show the user which conversations will be deleted (number and subject) and call only after they confirm, with confirm_delete: true. Needs FreeScout\'s permission to delete conversations. Each conversation gets its own result.';
    }

    public function annotations()
    {
        return ['destructiveHint' => true] + parent::annotations();
    }

    public function inputSchema()
    {
        return [
            'type'                 => 'object',
            'properties'           => static::conversationsProperties() + [
                'confirm_delete' => ['type' => 'boolean', 'description' => 'Must be true: set it only after the user has confirmed deleting these exact conversations.'],
            ],
            'required'             => ['confirm_delete'],
            'additionalProperties' => false,
        ];
    }

    public function handle(Context $context, array $args)
    {
        if (($args['confirm_delete'] ?? false) !== true) {
            throw new ToolError('Not deleted: confirm_delete must be true. Show the user the conversations first, and delete only when they confirm.');
        }

        list($conversations, $results) = $this->resolveConversations($context, $args);

        foreach ($conversations as $conversation) {
            $item = ['id' => $conversation->id, 'number' => (int) $conversation->number];
            $refusal = $this->writeRefusal($context, $this->name(), $conversation->mailbox, $conversation, $args);
            if ($refusal === null && $conversation->state == Conversation::STATE_DRAFT) {
                $refusal = 'This is a new conversation that is still a draft; discard it in FreeScout.';
            }
            if ($refusal === null && !$context->user->can('delete', $conversation)) {
                $refusal = 'You are not allowed to delete this conversation in FreeScout.';
            }
            if ($refusal !== null) {
                $this->audit($context, $conversation->id, false, $refusal);
                $results[] = $item + ['ok' => false, 'message' => $refusal];
                continue;
            }
            if ($conversation->state == Conversation::STATE_DELETED) {
                $results[] = $item + ['ok' => true, 'message' => 'Already deleted.', 'url' => $conversation->url()];
                continue;
            }
            $response = CoreAjax::call($context->user, 'delete_conversation', [
                'conversation_id' => $conversation->id,
            ]);
            $ok = CoreAjax::succeeded($response);
            $message = $ok ? 'Moved to Deleted.' : ($response['msg'] ?? 'Not deleted.');
            $this->audit($context, $conversation->id, $ok, $message);
            $results[] = $item + ['ok' => $ok, 'message' => $message, 'url' => $conversation->url()];
        }

        return ['results' => $results];
    }
}
