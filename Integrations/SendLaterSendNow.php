<?php

namespace Modules\WebdadosMcpConnector\Integrations;

use App\Thread;
use Modules\WebdadosMcpConnector\Mcp\Context;
use Modules\WebdadosMcpConnector\Mcp\SendTool;
use Modules\WebdadosMcpConnector\Mcp\ToolError;
use Modules\WebdadosMcpConnector\Support\Access;

/**
 * Sends now a reply Send Later is holding, as with the "Send now" link in FreeScout.
 */
class SendLaterSendNow extends SendTool
{
    public function name()
    {
        return 'send_scheduled_now';
    }

    public function title()
    {
        return 'Send a scheduled reply now';
    }

    public function description()
    {
        return 'Send now a reply that Send Later is holding to send later. The customer receives it right away.';
    }

    public function inputSchema()
    {
        return [
            'type'                 => 'object',
            'properties'           => ['thread_id' => ['type' => 'integer']] + static::confirmProperty(),
            'required'             => ['thread_id', 'confirm_send'],
            'additionalProperties' => false,
        ];
    }

    public function isAvailable(Context $context)
    {
        return parent::isAvailable($context) && SendLater::supportsActions();
    }

    public function handle(Context $context, array $args)
    {
        $this->assertConfirmed($args);
        $thread = Thread::find($args['thread_id']);
        $conversation = $thread ? Access::conversation($context->user, $thread->conversation_id, null) : null;
        $provider = SendLater::PROVIDER;
        if (!$thread || !$provider::threadDateToCarbon($thread)) {
            throw new ToolError('That is not a reply waiting to be sent.');
        }
        $this->assertWriteAllowed($context, $conversation, ['thread_id' => $thread->id]);

        $provider::sendThreadNow($thread);
        $this->audit($context, $conversation->id, true, 'Scheduled reply released to send now.', ['thread_id' => $thread->id]);

        return ['ok' => true, 'message' => 'Released: FreeScout sends it within a minute.', 'thread_id' => $thread->id, 'id' => $conversation->id, 'number' => (int) $conversation->number];
    }
}
