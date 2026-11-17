<?php

namespace Modules\WebdadosMcpConnector\Tools;

use Modules\WebdadosMcpConnector\Mcp\Context;
use Modules\WebdadosMcpConnector\Mcp\WriteTool;
use Modules\WebdadosMcpConnector\Support\CoreAjax;
use Modules\WebdadosMcpConnector\Support\Present;

class ChangeStatus extends WriteTool
{
    public function name()
    {
        return 'change_status';
    }

    public function title()
    {
        return 'Change status';
    }

    public function description()
    {
        return 'Set the status of one or more conversations: active, pending, closed or spam. Nothing is emailed to customers. Each conversation gets its own result.';
    }

    public function inputSchema()
    {
        return [
            'type'                 => 'object',
            'properties'           => static::conversationsProperties() + [
                'status' => ['type' => 'string', 'enum' => array_values(Present::STATUSES)],
            ],
            'required'             => ['status'],
            'additionalProperties' => false,
        ];
    }

    public function handle(Context $context, array $args)
    {
        list($conversations, $results) = $this->resolveConversations($context, $args);
        $status = array_search($args['status'], Present::STATUSES, true);

        foreach ($conversations as $conversation) {
            $item = ['id' => $conversation->id, 'number' => (int) $conversation->number];
            $refusal = $this->writeRefusal($context, $this->name(), $conversation->mailbox, $conversation, $args);
            if ($refusal !== null) {
                $this->audit($context, $conversation->id, false, $refusal);
                $results[] = $item + ['ok' => false, 'message' => $refusal];
                continue;
            }
            if ($conversation->status == $status) {
                $results[] = $item + ['ok' => true, 'message' => 'Already '.$args['status'].'.'];
                continue;
            }
            $response = CoreAjax::call($context->user, 'conversation_change_status', [
                'conversation_id' => $conversation->id,
                'status'          => $status,
            ]);
            $ok = CoreAjax::succeeded($response);
            $message = $ok ? 'Status set to '.$args['status'].'.' : ($response['msg'] ?? 'Not changed.');
            $this->audit($context, $conversation->id, $ok, $message, ['status' => $args['status']]);
            $results[] = $item + ['ok' => $ok, 'message' => $message, 'url' => $conversation->url()];
        }

        return ['results' => $results];
    }
}
