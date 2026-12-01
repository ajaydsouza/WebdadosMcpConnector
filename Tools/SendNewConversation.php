<?php

namespace Modules\WebdadosMcpConnector\Tools;

use App\Conversation;
use App\Thread;
use Modules\WebdadosMcpConnector\Integrations\SendLater;
use Modules\WebdadosMcpConnector\Mcp\Context;
use Modules\WebdadosMcpConnector\Mcp\SendTool;
use Modules\WebdadosMcpConnector\Mcp\ToolError;
use Modules\WebdadosMcpConnector\Support\Access;
use Modules\WebdadosMcpConnector\Support\CoreAjax;
use Modules\WebdadosMcpConnector\Support\NewConversation;

/**
 * Starts a new conversation and emails the customer, as New Conversation > Send does: either from
 * the fields given, or by sending a draft saved with save_new_conversation_draft exactly as it is.
 */
class SendNewConversation extends SendTool
{
    public function name()
    {
        return 'send_new_conversation';
    }

    public function title()
    {
        return 'Send a new conversation';
    }

    public function description()
    {
        return 'Start a new email conversation with a customer from a mailbox and send it, from the mailbox\'s address and with its signature. '
            .'Either give mailbox_id, to, subject and text, or give only "id" to send one of your new-conversation drafts exactly as it is now (including edits made in FreeScout). '
            .'Prefer save_new_conversation_draft unless the user asked to send. To answer a conversation that already exists, use send_reply instead.';
    }

    public function inputSchema()
    {
        $properties = ['id' => ['type' => 'integer', 'description' => 'Your new-conversation draft to send as it is. Give nothing else with it.']] + NewConversation::properties();
        if (SendLater::supportsActions()) {
            $properties['send_at'] = ['type' => 'string', 'pattern' => '^\d{4}-\d{2}-\d{2} \d{2}:\d{2}$', 'description' => 'Schedule instead of sending now: YYYY-MM-DD HH:MM in the user\'s time zone (Send Later).'];
        }

        return [
            'type'                 => 'object',
            'properties'           => $properties + static::confirmProperty(),
            'required'             => ['confirm_send'],
            'additionalProperties' => false,
        ];
    }

    public function handle(Context $context, array $args)
    {
        $this->assertConfirmed($args);
        $user = $context->user;

        if (!empty($args['id'])) {
            foreach (['mailbox_id', 'to', 'cc', 'bcc', 'subject', 'text'] as $field) {
                if (array_key_exists($field, $args)) {
                    throw new ToolError('With "id" the draft is sent exactly as it is: leave "'.$field.'" out, or update the draft first with save_new_conversation_draft.');
                }
            }
            list($conversation, $draft) = NewConversation::ownDraft($user, $args['id']);
            $mailbox = $conversation->mailbox;
            $to = $draft->getToArray();
            $fields = NewConversation::fields([
                'to'      => $to ? $to[0] : '',
                'cc'      => $draft->getCcArray(),
                'bcc'     => $draft->getBccArray(),
                'subject' => (string) $conversation->subject,
                'text'    => trim(strip_tags((string) $draft->body)),
            ]);
            // Sent as saved, not as reformatted from its text.
            $fields['body'] = $draft->body;
        } else {
            if (empty($args['mailbox_id'])) {
                throw new ToolError('Give "mailbox_id" (list_mailboxes), or "id" to send one of your drafts.');
            }
            $mailbox = Access::mailbox($user, $args['mailbox_id']);
            $fields = NewConversation::fields($args);
            $conversation = null;
            $draft = null;
        }

        $details = ['length' => $fields['length']] + ($draft ? ['draft_id' => $draft->id] : []);
        $refusal = $this->writeRefusal($context, $this->name(), $mailbox, null, $details);
        if ($refusal !== null) {
            $this->audit($context, $conversation ? $conversation->id : null, false, $refusal, $details);

            throw new ToolError($refusal);
        }
        $this->assertNotRepeatNew($context, $mailbox, $fields, $conversation);

        list($status, $assignee) = NewConversation::defaults($mailbox, $user);
        $params = [
            'mailbox_id' => $mailbox->id,
            'is_create'  => 1,
            'type'       => Conversation::TYPE_EMAIL,
            'to'         => [$fields['to']],
            'cc'         => $fields['cc'],
            'bcc'        => $fields['bcc'],
            'subject'    => $fields['subject'],
            'body'       => $fields['body'],
            'status'     => $status,
            'user_id'    => $assignee,
        ];
        if ($draft) {
            $params['conversation_id'] = $conversation->id;
            $params['thread_id'] = $draft->id;
        }
        if (!empty($args['send_at'])) {
            $params['sl_schedule_date'] = SendLater::scheduleParam($args['send_at'], $user);
        }

        $before = (int) Conversation::max('id');
        $response = CoreAjax::call($user, 'send_reply', $params);
        $ok = CoreAjax::succeeded($response);

        $sent = $draft ? Conversation::find($conversation->id) : Conversation::where('id', '>', $before)
            ->where('mailbox_id', $mailbox->id)->where('created_by_user_id', $user->id)->where('subject', $fields['subject'])
            ->orderBy('id', 'desc')->first();
        $thread = $sent ? $sent->threads()->where('type', Thread::TYPE_MESSAGE)->where('state', Thread::STATE_PUBLISHED)
            ->where('created_by_user_id', $user->id)->orderBy('id', 'desc')->first() : null;

        if (!$ok && !$thread) {
            $message = $response['msg'] ?? 'The email was not sent.';
            $this->audit($context, $sent ? $sent->id : null, false, $message, $details);

            throw new ToolError('Not sent: '.$message);
        }
        if (!$ok) {
            $message = 'FreeScout saved the conversation ('.$sent->id.') but reported: '.($response['msg'] ?? 'an error').'. Check it in FreeScout before trying again: it may already have been sent.';
            $this->audit($context, $sent->id, false, $message, $details + ['thread_id' => $thread->id]);

            return ['ok' => false, 'possibly_sent' => true, 'message' => $message, 'id' => (int) $sent->id, 'url' => $sent->url()];
        }

        $scheduled = !empty($params['sl_schedule_date']);
        $message = $scheduled
            ? 'Scheduled: Send Later sends it at '.$params['sl_schedule_date'].' ('.($user->timezone ?: config('app.timezone')).').'
            : 'Sent: FreeScout emails it to '.$fields['to'].' from '.$mailbox->email.' within a minute (it can still be undone in FreeScout for '.Conversation::UNDO_TIMOUT.' seconds).';
        $this->audit($context, $sent ? $sent->id : null, true, $scheduled ? 'New conversation scheduled.' : 'New conversation sent.', $details + ['thread_id' => $thread ? $thread->id : null]);

        return [
            'ok'        => true,
            'message'   => $message,
            'id'        => $sent ? (int) $sent->id : null,
            'number'    => $sent ? (int) $sent->number : null,
            'thread_id' => $thread ? (int) $thread->id : null,
            'mailbox'   => ['id' => (int) $mailbox->id, 'name' => $mailbox->name, 'email' => $mailbox->email],
            'to'        => [$fields['to']],
            'cc'        => $fields['cc'],
            'bcc'       => $fields['bcc'],
            'subject'   => $fields['subject'],
            'url'       => $sent ? $sent->url() : null,
        ];
    }

    /**
     * Refuses the same new conversation (recipient, subject and text) started by the same user in
     * the same mailbox moments ago, so a retried call does not email the customer twice.
     *
     * @throws ToolError
     */
    protected function assertNotRepeatNew(Context $context, \App\Mailbox $mailbox, array $fields, ?Conversation $excluding = null)
    {
        $recent = Conversation::where('mailbox_id', $mailbox->id)->where('created_by_user_id', $context->user->id)
            ->where('state', Conversation::STATE_PUBLISHED)->where('customer_email', $fields['to'])->where('subject', $fields['subject'])
            ->where('created_at', '>', now()->subMinutes(self::REPEAT_MINUTES));
        if ($excluding) {
            $recent->where('id', '!=', $excluding->id);
        }
        $text = trim(strip_tags((string) $fields['body']));
        foreach ($recent->orderBy('id', 'desc')->get() as $conversation) {
            $first = $conversation->threads()->where('type', Thread::TYPE_MESSAGE)->orderBy('id')->first();
            if ($first && trim(strip_tags((string) $first->body)) === $text) {
                throw new ToolError('Not sent: you started this same conversation with '.$fields['to'].' a few minutes ago (id '.$conversation->id.'). If it really has to go again, change the text.');
            }
        }
    }
}
