<?php

namespace Modules\WebdadosMcpConnector\Support;

use App\Conversation;
use App\Mailbox;
use App\User;

/**
 * Status and assignee a reply gets, chosen as the reply editor pre-selects them
 * (resources/views/conversations/editor_bottom_toolbar.blade.php), from the mailbox's
 * "Status after replying" and "Assign after replying" settings.
 */
class ReplyDefaults
{
    public static function status(Conversation $conversation)
    {
        $setting = (int) $conversation->mailbox->ticket_status;

        return $setting == Mailbox::TICKET_STATUS_KEEP_CURRENT ? (int) $conversation->status : $setting;
    }

    /**
     * @return int A user id, or -1 for nobody.
     */
    public static function assignee(Conversation $conversation, User $user)
    {
        $setting = (int) $conversation->mailbox->ticket_assignee;
        $current = (int) $conversation->user_id;

        if ($setting == Mailbox::TICKET_ASSIGNEE_ANYONE) {
            return -1;
        }
        if ($setting == Mailbox::TICKET_ASSIGNEE_REPLYING
            || ($setting == Mailbox::TICKET_ASSIGNEE_REPLYING_UNASSIGNED && !$current)
        ) {
            return $user->id;
        }

        // Keep current (and "replying, if unassigned" on an assigned conversation).
        return $current ?: -1;
    }
}
