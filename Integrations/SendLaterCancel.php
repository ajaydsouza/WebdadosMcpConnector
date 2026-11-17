<?php

namespace Modules\WebdadosMcpConnector\Integrations;

use App\Thread;
use Modules\WebdadosMcpConnector\Mcp\Context;
use Modules\WebdadosMcpConnector\Mcp\ToolError;
use Modules\WebdadosMcpConnector\Mcp\WriteTool;
use Modules\WebdadosMcpConnector\Support\Access;

/**
 * Cancels a reply Send Later is holding: it goes back to being a draft, as with the Cancel link
 * in FreeScout. Nothing is sent.
 */
class SendLaterCancel extends WriteTool
{
    public function name()
    {
        return 'cancel_scheduled_reply';
    }

    public function title()
    {
        return 'Cancel a scheduled reply';
    }

    public function description()
    {
        return 'Stop a reply that Send Later is holding to send later. It becomes a draft again and is not sent.';
    }

    public function inputSchema()
    {
        return [
            'type'                 => 'object',
            'properties'           => ['thread_id' => ['type' => 'integer', 'description' => 'The scheduled reply (thread with scheduled_for).']],
            'required'             => ['thread_id'],
            'additionalProperties' => false,
        ];
    }

    public function isAvailable(Context $context)
    {
        return parent::isAvailable($context) && SendLater::supportsActions();
    }

    public function handle(Context $context, array $args)
    {
        $thread = Thread::find($args['thread_id']);
        $conversation = $thread ? Access::conversation($context->user, $thread->conversation_id, null) : null;
        $provider = SendLater::PROVIDER;
        if (!$thread || !$provider::threadDateToCarbon($thread)) {
            throw new ToolError('That is not a reply waiting to be sent.');
        }
        $this->assertWriteAllowed($context, $conversation, ['thread_id' => $thread->id]);

        $provider::cancelThreadSending($thread);
        $this->audit($context, $conversation->id, true, 'Scheduled reply cancelled.', ['thread_id' => $thread->id]);

        return ['ok' => true, 'message' => 'Cancelled: the reply is a draft again and was not sent.', 'draft_id' => $thread->id, 'id' => $conversation->id, 'number' => (int) $conversation->number];
    }
}
