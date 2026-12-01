<?php

namespace Modules\WebdadosMcpConnector\Tools;

use App\Thread;
use Modules\WebdadosMcpConnector\Mcp\Context;
use Modules\WebdadosMcpConnector\Mcp\ToolError;
use Modules\WebdadosMcpConnector\Mcp\WriteTool;
use Modules\WebdadosMcpConnector\Support\Access;
use Modules\WebdadosMcpConnector\Support\CoreAjax;

class SaveDraft extends WriteTool
{
    public function name()
    {
        return 'save_draft';
    }

    public function title()
    {
        return 'Save a reply draft';
    }

    public function description()
    {
        return 'Save a reply to the customer as a draft. It is not sent: a person reviews it in FreeScout and sends it. '
            .'Recipients are the conversation\'s customer and its CC/BCC. Give draft_id (from save_draft or get_conversation) to replace your own draft instead of adding another. '
            .'When get_conversation returns a reply_template, start the draft from it, as FreeScout\'s editor does. Plain text; blank lines separate paragraphs.';
    }

    public function inputSchema()
    {
        return [
            'type'                 => 'object',
            'properties'           => static::conversationProperties() + [
                'text'     => ['type' => 'string', 'maxLength' => 50000],
                'draft_id' => ['type' => 'integer', 'description' => 'Your existing draft in this conversation, to update it.'],
            ],
            'required'             => ['text'],
            'additionalProperties' => false,
        ];
    }

    public function handle(Context $context, array $args)
    {
        $user = $context->user;
        $conversation = Access::conversation($user, $args['id'] ?? null, $args['number'] ?? null);
        if (trim($args['text']) === '') {
            throw new ToolError('The draft is empty.');
        }
        if ($conversation->isDraft()) {
            throw new ToolError('This conversation is itself an unsent new-conversation draft: update it with save_new_conversation_draft and its id.');
        }

        $this->assertWriteAllowed($context, $conversation, ['draft_id' => $args['draft_id'] ?? null]);

        $params = [
            'conversation_id' => $conversation->id,
            'mailbox_id'      => $conversation->mailbox_id,
            'type'            => $conversation->type,
            'body'            => CoreAjax::textToHtml($args['text']),
            // The editor always posts the recipients; without them the conversation's CC and
            // BCC would be cleared.
            'to'              => $conversation->customer_email,
            'cc'              => $conversation->getCcArray(),
            'bcc'             => $conversation->getBccArray(),
        ];

        if (!empty($args['draft_id'])) {
            $draft = Thread::find($args['draft_id']);
            if (!$draft || $draft->conversation_id != $conversation->id || $draft->state != Thread::STATE_DRAFT
                || $draft->created_by_user_id != $user->id
            ) {
                throw new ToolError('draft_id is not one of your drafts in this conversation.');
            }
            $params['thread_id'] = $draft->id;
        }

        $response = CoreAjax::call($user, 'save_draft', $params);
        $ok = CoreAjax::succeeded($response);
        $message = $ok ? (isset($params['thread_id']) ? 'Draft updated.' : 'Draft saved.') : ($response['msg'] ?? 'The draft was not saved.');
        $this->audit($context, $conversation->id, $ok, $message, ['length' => mb_strlen($args['text']), 'draft_id' => $response['thread_id'] ?? null]);
        if (!$ok) {
            throw new ToolError($message);
        }

        return [
            'ok'       => true,
            'message'  => $message.' Not sent: review and send it in FreeScout.',
            'draft_id' => (int) ($response['thread_id'] ?? 0),
            'to'       => [$conversation->customer_email],
            'cc'       => $conversation->getCcArray(),
            'id'       => $conversation->id,
            'number'   => (int) $conversation->number,
            'url'      => $conversation->url(),
        ];
    }
}
