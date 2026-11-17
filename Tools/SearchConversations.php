<?php

namespace Modules\WebdadosMcpConnector\Tools;

use App\Conversation;
use App\Customer;
use Modules\WebdadosMcpConnector\Mcp\Context;
use Modules\WebdadosMcpConnector\Mcp\Tool;
use Modules\WebdadosMcpConnector\Mcp\ToolError;
use Modules\WebdadosMcpConnector\Support\Access;
use Modules\WebdadosMcpConnector\Support\Present;

class SearchConversations extends Tool
{
    const MAX_PER_PAGE = 50;

    public function name()
    {
        return 'search_conversations';
    }

    public function title()
    {
        return 'Search conversations';
    }

    public function description()
    {
        return 'Find conversations with FreeScout\'s own search: "query" matches subject, ticket number, customer name or email, and message text. '
            .'Combine with filters. Without status, all statuses are returned. Newest reply first.';
    }

    public function inputSchema()
    {
        return [
            'type'                 => 'object',
            'properties'           => [
                'query'           => ['type' => 'string', 'maxLength' => 200, 'description' => 'Words to look for.'],
                'mailbox_id'      => ['type' => 'integer'],
                'status'          => ['type' => 'array', 'items' => ['type' => 'string', 'enum' => array_values(Present::STATUSES)], 'description' => 'For example ["active", "pending"] for open work.'],
                'assignee'        => ['type' => 'string', 'pattern' => '^(me|unassigned|[0-9]+)$', 'description' => '"me", "unassigned", or a user id.'],
                'customer_email'  => ['type' => 'string', 'maxLength' => 191],
                'subject'         => ['type' => 'string', 'maxLength' => 200],
                'after'           => ['type' => 'string', 'pattern' => '^\d{4}-\d{2}-\d{2}$', 'description' => 'Created on or after, YYYY-MM-DD.'],
                'before'          => ['type' => 'string', 'pattern' => '^\d{4}-\d{2}-\d{2}$', 'description' => 'Created on or before, YYYY-MM-DD.'],
                'has_attachments' => ['type' => 'boolean'],
                'page'            => ['type' => 'integer', 'minimum' => 1],
                'per_page'        => ['type' => 'integer', 'minimum' => 1, 'maximum' => self::MAX_PER_PAGE, 'description' => 'Default 20.'],
            ],
            'additionalProperties' => false,
        ];
    }

    public function handle(Context $context, array $args)
    {
        $user = $context->user;
        $filters = [
            // Never list other agents' unsent new conversations or deleted ones.
            'state' => [Conversation::STATE_PUBLISHED],
        ];

        if (isset($args['mailbox_id'])) {
            $filters['mailbox'] = Access::mailbox($user, $args['mailbox_id'])->id;
        }
        if (!empty($args['status'])) {
            $filters['status'] = array_values(array_unique(array_map(function ($name) {
                return array_search($name, Present::STATUSES, true);
            }, $args['status'])));
        }
        if (isset($args['assignee'])) {
            if ($args['assignee'] == 'me') {
                $filters['assigned'] = $user->id;
            } elseif ($args['assignee'] == 'unassigned') {
                $filters['assigned'] = Conversation::USER_UNASSIGNED;
            } else {
                $filters['assigned'] = (int) $args['assignee'];
            }
        }
        if (isset($args['customer_email'])) {
            $customer = Customer::getByEmail($args['customer_email']);
            if (!$customer) {
                return $this->empty($args);
            }
            $filters['customer'] = $customer->id;
        }
        if (isset($args['subject'])) {
            $filters['subject'] = $args['subject'];
        }
        if (isset($args['after'])) {
            $filters['after'] = $args['after'];
        }
        if (isset($args['before'])) {
            $filters['before'] = $args['before'];
        }
        if (isset($args['has_attachments'])) {
            $filters['attachments'] = $args['has_attachments'] ? 'yes' : 'no';
        }

        // Same as ConversationsController::searchQuery(): a module may take over the search, and
        // users limited to assigned conversations only see theirs.
        $q = trim($args['query'] ?? '');
        $per_page = $args['per_page'] ?? 20;
        $page = $args['page'] ?? 1;

        if ($user->canSeeOnlyAssignedConversations()) {
            if (isset($filters['assigned']) && $filters['assigned'] != $user->id) {
                return $this->empty($args);
            }
            $filters['assigned'] = $user->id;
        }

        $query = Conversation::search($q, $filters, $user);
        $query->whereIn('conversations.mailbox_id', Access::mailboxIds($user));
        $total = $this->count($query);
        $conversations = $query->forPage($page, $per_page)->get();

        return [
            'total'         => $total,
            'page'          => $page,
            'per_page'      => $per_page,
            'has_more'      => $page * $per_page < $total,
            'conversations' => $conversations->map(function ($conversation) use ($context) {
                return array_merge(Present::conversationSummary($conversation, $context->user), [
                    'preview' => (string) $conversation->preview,
                ]);
            })->values()->all(),
        ];
    }

    /**
     * Counts a grouped query (core groups by conversations.id).
     */
    protected function count($query)
    {
        $sub = clone $query;
        $sub->getQuery()->orders = null;

        return (int) \DB::table(\DB::raw('('.$sub->toSql().') as c'))->mergeBindings($sub->getQuery())->count();
    }

    protected function empty(array $args)
    {
        return [
            'total'         => 0,
            'page'          => $args['page'] ?? 1,
            'per_page'      => $args['per_page'] ?? 20,
            'has_more'      => false,
            'conversations' => [],
        ];
    }
}
