<?php

namespace Modules\WebdadosMcpConnector\Tools;

use App\Conversation;
use Modules\WebdadosMcpConnector\Mcp\Context;
use Modules\WebdadosMcpConnector\Mcp\Tool;
use Modules\WebdadosMcpConnector\Support\Access;
use Modules\WebdadosMcpConnector\Support\Present;

class GetCustomer extends Tool
{
    public function name()
    {
        return 'get_customer';
    }

    public function title()
    {
        return 'Read a customer';
    }

    public function description()
    {
        return 'A customer\'s profile and their latest conversations in mailboxes you can access.';
    }

    public function inputSchema()
    {
        return [
            'type'                 => 'object',
            'properties'           => [
                'id'    => ['type' => 'integer'],
                'email' => ['type' => 'string', 'maxLength' => 191],
            ],
            'additionalProperties' => false,
        ];
    }

    public function handle(Context $context, array $args)
    {
        $user = $context->user;
        $customer = Access::customer($user, $args['id'] ?? null, $args['email'] ?? null);

        $query = Conversation::where('customer_id', $customer->id)
            ->whereIn('mailbox_id', Access::mailboxIds($user))
            ->where('state', Conversation::STATE_PUBLISHED)
            ->orderBy('last_reply_at', 'desc');
        if ($user->canSeeOnlyAssignedConversations()) {
            $query->where('user_id', $user->id);
        }

        return Present::customer($customer) + [
            'emails'        => $customer->emails->pluck('email')->values()->all(),
            'company'       => $customer->company ?: null,
            'job_title'     => $customer->job_title ?: null,
            'phones'        => array_values(array_filter(array_map(function ($phone) {
                return $phone['value'] ?? null;
            }, (array) $customer->getPhones()))),
            'notes'         => $customer->notes ?: null,
            'conversations' => $query->limit(10)->get()->map(function ($conversation) use ($context) {
                return Present::conversationSummary($conversation, $context->user);
            })->values()->all(),
        ];
    }
}
