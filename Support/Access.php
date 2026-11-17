<?php

namespace Modules\WebdadosMcpConnector\Support;

use App\Conversation;
use App\Customer;
use App\Mailbox;
use App\User;
use Modules\WebdadosMcpConnector\Mcp\ToolError;

/**
 * Finds records the connected user may see, through FreeScout's own policies.
 */
class Access
{
    /** @var array user id => int[] */
    protected static $mailbox_ids = [];

    /**
     * Mailboxes the user may reach through the connector: FreeScout's own list, which other
     * modules can narrow (never widen) with the "webdadosmcpconnector.mailbox_ids" filter.
     *
     * @return int[]
     */
    public static function mailboxIds(User $user)
    {
        if (!isset(self::$mailbox_ids[$user->id])) {
            $core = array_map('intval', $user->mailboxesIdsCanView());
            $ids = \Eventy::filter('webdadosmcpconnector.mailbox_ids', $core, $user);
            self::$mailbox_ids[$user->id] = array_values(array_intersect($core, array_map('intval', (array) $ids)));
        }

        return self::$mailbox_ids[$user->id];
    }

    /**
     * A conversation by id or by number.
     *
     * @throws ToolError
     */
    public static function conversation(User $user, $id = null, $number = null)
    {
        if (($id === null) === ($number === null)) {
            throw new ToolError('Give either "id" or "number", not both.');
        }

        if ($id !== null) {
            $conversation = Conversation::find($id);
        } else {
            $candidates = Conversation::where(Conversation::numberFieldName(), $number)->get()->filter(function ($conversation) use ($user) {
                return $user->can('view', $conversation);
            });
            if ($candidates->count() > 1) {
                throw new ToolError('More than one conversation has number '.$number.'. Use "id" instead: '.$candidates->pluck('id')->implode(', '));
            }
            $conversation = $candidates->first();
        }

        if (!$conversation || !$user->can('view', $conversation)
            || !in_array((int) $conversation->mailbox_id, self::mailboxIds($user), true)
        ) {
            throw new ToolError('Conversation not found, or you have no access to it.');
        }
        // A new conversation that is still a draft belongs to the agent writing it.
        if ($conversation->state == Conversation::STATE_DRAFT && $conversation->created_by_user_id != $user->id) {
            throw new ToolError('Conversation not found, or you have no access to it.');
        }

        return $conversation;
    }

    /**
     * @throws ToolError
     */
    public static function mailbox(User $user, $mailbox_id)
    {
        $mailbox = Mailbox::find($mailbox_id);
        if (!$mailbox || !in_array((int) $mailbox->id, self::mailboxIds($user), true)) {
            throw new ToolError('Mailbox not found, or you have no access to it.');
        }

        return $mailbox;
    }

    /**
     * A customer by id or email. Customers are shared across mailboxes in FreeScout, so any user
     * may look one up, but only conversations they can see are listed with it.
     *
     * @throws ToolError
     */
    public static function customer(User $user, $id = null, $email = null)
    {
        if (($id === null) === ($email === null)) {
            throw new ToolError('Give either "id" or "email", not both.');
        }
        $customer = $id !== null ? Customer::find($id) : Customer::getByEmail($email);
        if (!$customer || !$user->can('view', $customer)) {
            throw new ToolError('Customer not found.');
        }

        return $customer;
    }
}
