<?php

namespace Modules\WebdadosMcpConnector\Tools;

use App\Thread;
use Modules\WebdadosMcpConnector\Mcp\Context;
use Modules\WebdadosMcpConnector\Mcp\ToolError;
use Modules\WebdadosMcpConnector\Mcp\WriteTool;
use Modules\WebdadosMcpConnector\Support\Access;
use Modules\WebdadosMcpConnector\Support\CoreAjax;

class DiscardDraft extends WriteTool
{
    public function name()
    {
        return 'discard_draft';
    }

    public function title()
    {
        return 'Discard a reply draft';
    }

    public function description()
    {
        return 'Delete one of your own unsent reply drafts. Sent messages and other people\'s drafts cannot be discarded.';
    }

    public function annotations()
    {
        return ['destructiveHint' => true] + parent::annotations();
    }

    public function inputSchema()
    {
        return [
            'type'                 => 'object',
            'properties'           => [
                'draft_id' => ['type' => 'integer'],
            ],
            'required'             => ['draft_id'],
            'additionalProperties' => false,
        ];
    }

    public function handle(Context $context, array $args)
    {
        $user = $context->user;
        $draft = Thread::find($args['draft_id']);
        if (!$draft || $draft->state != Thread::STATE_DRAFT || $draft->created_by_user_id != $user->id) {
            throw new ToolError('Not one of your unsent drafts.');
        }
        $conversation = Access::conversation($user, $draft->conversation_id, null);
        // On a conversation that is itself a draft, core deletes the whole conversation.
        if ($conversation->isDraft()) {
            throw new ToolError('This draft is a whole new conversation; discard it in FreeScout.');
        }

        $this->assertWriteAllowed($context, $conversation, ['draft_id' => $draft->id]);

        $response = CoreAjax::call($user, 'discard_draft', ['thread_id' => $draft->id]);
        $ok = CoreAjax::succeeded($response);
        $message = $ok ? 'Draft discarded.' : ($response['msg'] ?? 'The draft was not discarded.');
        $this->audit($context, $conversation->id, $ok, $message, ['draft_id' => $draft->id]);
        if (!$ok) {
            throw new ToolError($message);
        }

        return ['ok' => true, 'message' => $message, 'id' => $conversation->id, 'number' => (int) $conversation->number];
    }
}
