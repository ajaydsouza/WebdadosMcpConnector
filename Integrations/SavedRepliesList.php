<?php

namespace Modules\WebdadosMcpConnector\Integrations;

use Modules\WebdadosMcpConnector\Mcp\Context;
use Modules\WebdadosMcpConnector\Mcp\Tool;
use Modules\WebdadosMcpConnector\Support\Access;

class SavedRepliesList extends Tool
{
    public function name()
    {
        return 'list_saved_replies';
    }

    public function title()
    {
        return 'List saved replies';
    }

    public function description()
    {
        return 'The saved replies (approved answers) offered in a mailbox\'s reply editor, in the same order and folders. Read one with get_saved_reply.';
    }

    public function inputSchema()
    {
        return [
            'type'                 => 'object',
            'properties'           => ['mailbox_id' => ['type' => 'integer']],
            'required'             => ['mailbox_id'],
            'additionalProperties' => false,
        ];
    }

    public function isAvailable(Context $context)
    {
        return parent::isAvailable($context) && SavedReplies::active();
    }

    public function handle(Context $context, array $args)
    {
        $mailbox = Access::mailbox($context->user, $args['mailbox_id']);

        return [
            'mailbox_id'    => $mailbox->id,
            'saved_replies' => SavedReplies::offered($mailbox)->map(function ($reply) use ($mailbox) {
                return [
                    'id'               => $reply->id,
                    'name'             => (string) $reply->name,
                    'parent_id'        => $reply->parent_saved_reply_id ? (int) $reply->parent_saved_reply_id : null,
                    'global'           => (bool) $reply->global,
                    'from_mailbox_id'  => (int) $reply->mailbox_id,
                    'default_template' => (bool) $reply->auto_load,
                    'has_attachments'  => !empty($reply->attachments) && $reply->attachments !== '[]',
                ];
            })->all(),
        ];
    }
}
