<?php

namespace Modules\WebdadosMcpConnector\Mcp;

use Modules\WebdadosMcpConnector\Auth\Tokens;
use Modules\WebdadosMcpConnector\Entities\AuditEntry;
use Modules\WebdadosMcpConnector\Support\Access;
use Modules\WebdadosMcpConnector\Support\Settings;

/**
 * A tool that changes something in FreeScout. Offered only when an administrator turned writes
 * on and the connection was granted the write scope. Every call is recorded in the audit log.
 */
abstract class WriteTool extends Tool
{
    const MAX_CONVERSATIONS = 50;

    /**
     * Operations that put email on the wire, for the "webdadosmcpconnector.write_allowed" filter.
     */
    const SENDING_OPERATIONS = ['send_draft', 'send_reply', 'send_scheduled_now', 'send_new_conversation'];

    /**
     * Operations that need FreeScout's Reply button, or its Note button.
     */
    const REPLY_OPERATIONS = ['save_draft', 'send_draft', 'send_reply'];
    const NOTE_OPERATIONS = ['add_note'];

    public function scope()
    {
        return Tokens::SCOPE_WRITE;
    }

    public function isAvailable(Context $context)
    {
        return Settings::writesEnabled() && $context->hasScope($this->scope());
    }

    public function annotations()
    {
        return [
            'readOnlyHint'    => false,
            'destructiveHint' => false,
            'idempotentHint'  => true,
            'openWorldHint'   => false,
        ];
    }

    /**
     * Schema properties for tools that act on several conversations at once.
     */
    protected static function conversationsProperties()
    {
        return [
            'ids'     => ['type' => 'array', 'items' => ['type' => 'integer'], 'maxItems' => self::MAX_CONVERSATIONS, 'description' => 'Internal conversation ids.'],
            'numbers' => ['type' => 'array', 'items' => ['type' => 'integer'], 'maxItems' => self::MAX_CONVERSATIONS, 'description' => 'Ticket numbers as shown in FreeScout.'],
        ];
    }

    /**
     * Schema properties for tools that act on one conversation.
     */
    protected static function conversationProperties()
    {
        return [
            'id'     => ['type' => 'integer', 'description' => 'Internal conversation id.'],
            'number' => ['type' => 'integer', 'description' => 'Ticket number as shown in FreeScout.'],
        ];
    }

    /**
     * Resolves "ids" and "numbers" to conversations the user can see. Ones that cannot be found
     * are returned as errors, so the others still go ahead.
     *
     * @return array [Conversation[] $found, array $errors]
     *
     * @throws ToolError When nothing was given.
     */
    protected function resolveConversations(Context $context, array $args)
    {
        $ids = array_values(array_unique($args['ids'] ?? []));
        $numbers = array_values(array_unique($args['numbers'] ?? []));
        if (!$ids && !$numbers) {
            throw new ToolError('Give the conversations in "ids" or "numbers".');
        }
        if (count($ids) + count($numbers) > self::MAX_CONVERSATIONS) {
            throw new ToolError('At most '.self::MAX_CONVERSATIONS.' conversations at a time.');
        }

        $found = [];
        $errors = [];
        foreach ($ids as $id) {
            try {
                $conversation = Access::conversation($context->user, $id, null);
                $found[$conversation->id] = $conversation;
            } catch (ToolError $e) {
                $errors[] = ['id' => $id, 'ok' => false, 'message' => $e->getMessage()];
            }
        }
        foreach ($numbers as $number) {
            try {
                $conversation = Access::conversation($context->user, null, $number);
                $found[$conversation->id] = $conversation;
            } catch (ToolError $e) {
                $errors[] = ['number' => $number, 'ok' => false, 'message' => $e->getMessage()];
            }
        }

        return [array_values($found), $errors];
    }

    /**
     * Why a write may not happen, or null when it may. Applies FreeScout's own Reply and Note
     * button rules (so any module that hides those buttons is respected), then lets modules
     * refuse through the "webdadosmcpconnector.write_allowed" filter: return true to allow, a
     * string to refuse with that message, or false to refuse with a generic one.
     *
     * @return string|null
     */
    protected function writeRefusal(Context $context, $operation, \App\Mailbox $mailbox, ?\App\Conversation $conversation = null, array $args = [])
    {
        if ($conversation && in_array($operation, self::REPLY_OPERATIONS, true)) {
            if ($conversation->isPhone() && !($conversation->customer && $conversation->customer->getMainEmail())) {
                return 'This phone conversation has no customer email to reply to.';
            }
            if (!\Eventy::filter('conversation.reply_button.enabled', true, $conversation)) {
                return 'Replying is not available on this conversation, in FreeScout either.';
            }
        }
        if ($conversation && in_array($operation, self::NOTE_OPERATIONS, true)
            && !\Eventy::filter('conversation.note_button.enabled', true, $conversation)
        ) {
            return 'Notes are not available on this conversation, in FreeScout either.';
        }

        $allowed = \Eventy::filter(
            'webdadosmcpconnector.write_allowed',
            true,
            $operation,
            $mailbox,
            $conversation,
            $context->user,
            in_array($operation, self::SENDING_OPERATIONS, true),
            $args
        );
        if ($allowed === true) {
            return null;
        }

        return is_string($allowed) && $allowed !== '' ? $allowed : 'This action is not allowed on this conversation.';
    }

    /**
     * For single-conversation tools: refuses (and records the refusal) or returns quietly.
     *
     * @throws ToolError
     */
    protected function assertWriteAllowed(Context $context, \App\Conversation $conversation, array $args = [])
    {
        $refusal = $this->writeRefusal($context, $this->name(), $conversation->mailbox, $conversation, $args);
        if ($refusal !== null) {
            $this->audit($context, $conversation->id, false, $refusal);

            throw new ToolError($refusal);
        }
    }

    /**
     * Records a write. Never stores message bodies, only their length.
     */
    protected function audit(Context $context, $conversation_id, $success, $message, array $details = [])
    {
        $entry = new AuditEntry();
        $entry->user_id = $context->user->id;
        $entry->token_id = $context->token->id;
        $entry->client = $context->token->name;
        $entry->tool = $this->name();
        $entry->conversation_id = $conversation_id;
        $entry->details = $details ? json_encode($details, JSON_UNESCAPED_UNICODE) : null;
        $entry->success = (bool) $success;
        $entry->message = mb_substr((string) $message, 0, 255);
        $entry->created_at = now();
        $entry->save();
    }
}
