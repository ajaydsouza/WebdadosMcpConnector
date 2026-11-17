<?php

namespace Modules\WebdadosMcpConnector\Tools;

use Modules\WebdadosMcpConnector\Mcp\Context;
use Modules\WebdadosMcpConnector\Mcp\Tool;
use Modules\WebdadosMcpConnector\Support\Access;
use Modules\WebdadosMcpConnector\Support\Present;

class ListMailboxes extends Tool
{
    public function name()
    {
        return 'list_mailboxes';
    }

    public function title()
    {
        return 'List mailboxes';
    }

    public function description()
    {
        return 'Mailboxes you can access, with their folders and the same conversation counts FreeScout shows in its sidebar. Archived mailboxes are closed: they are kept for reference.';
    }

    public function inputSchema()
    {
        return ['type' => 'object', 'properties' => new \stdClass(), 'additionalProperties' => false];
    }

    public function handle(Context $context, array $args)
    {
        $result = [];
        $ids = Access::mailboxIds($context->user);
        foreach ($context->user->mailboxesCanView() as $mailbox) {
            if (!in_array((int) $mailbox->id, $ids, true)) {
                continue;
            }
            $folders = $mailbox->getAssesibleFolders($context->user);
            $result[] = Present::extend('webdadosmcpconnector.present.mailbox', [
                'id'       => $mailbox->id,
                'name'     => $mailbox->name,
                'email'    => $mailbox->email,
                'archived' => (bool) $mailbox->isArchived(),
                'folders'  => $folders->map(function ($folder) use ($folders) {
                    return [
                        'id'    => $folder->id,
                        'name'  => $folder->getTypeName(),
                        'count' => (int) $folder->getCount($folders),
                        'total' => (int) $folder->total_count,
                    ];
                })->values()->all(),
            ], $mailbox, $context->user);
        }

        return ['mailboxes' => $result];
    }
}
