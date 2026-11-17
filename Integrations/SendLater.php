<?php

namespace Modules\WebdadosMcpConnector\Integrations;

use Modules\WebdadosMcpConnector\Support\Present;

/**
 * Send Later (official FreeScout module). A scheduled reply is a published thread whose date is
 * in its "sl.schedule" meta, so without this it reads as already sent. Active only while Send
 * Later is installed and active, checked when results are built.
 */
class SendLater
{
    const ALIAS = 'sendlater';
    const PROVIDER = '\Modules\SendLater\Providers\SendLaterServiceProvider';

    /** @var bool|null */
    protected static $active = null;

    public static function register()
    {
        \Eventy::addFilter('webdadosmcpconnector.present.thread', [self::class, 'presentThread'], 10, 3);
        \Eventy::addFilter('webdadosmcpconnector.present.conversation', [self::class, 'presentConversation'], 10, 3);
        \Eventy::addFilter('webdadosmcpconnector.tools', function ($tools) {
            $tools[] = SendLaterCancel::class;
            $tools[] = SendLaterSendNow::class;

            return $tools;
        }, 10, 1);
    }

    public static function active()
    {
        if (self::$active === null) {
            self::$active = class_exists(self::PROVIDER) && \App\Module::isActive(self::ALIAS);
        }

        return self::$active;
    }

    /**
     * "scheduled_for" on a reply that has not gone out yet. Send Later's own helper returns null
     * once the date has passed.
     */
    public static function presentThread($data, $thread = null, $viewer = null)
    {
        if (!self::active() || !$thread) {
            return $data;
        }
        $provider = self::PROVIDER;
        $date = $provider::threadDateToCarbon($thread);
        if ($date) {
            $data['scheduled_for'] = Present::date($date);
        }

        return $data;
    }

    public static function presentConversation($data, $conversation = null, $viewer = null)
    {
        if (self::active() && $conversation && !empty($conversation->scheduled)) {
            $data['has_scheduled_reply'] = true;
        }

        return $data;
    }

    /**
     * Version that checks access in its own send now / cancel actions (our report, fixed in
     * 1.0.26). Scheduling and the scheduled-reply tools are only offered from it.
     */
    const MIN_VERSION_FOR_ACTIONS = '1.0.26';

    public static function supportsActions()
    {
        if (!self::active()) {
            return false;
        }
        $module = \Module::findByAlias(self::ALIAS);

        return $module && version_compare((string) $module->get('version'), self::MIN_VERSION_FOR_ACTIONS, '>=');
    }

    /**
     * Replies in a conversation still waiting to go out.
     *
     * @return array [['thread_id' => int, 'scheduled_for' => ISO 8601], ...]
     */
    public static function scheduledReplies($conversation, $excluding_thread_id = null)
    {
        if (!self::active() || !$conversation || empty($conversation->scheduled)) {
            return [];
        }
        $provider = self::PROVIDER;
        $waiting = [];
        foreach ($conversation->threads()->where('type', \App\Thread::TYPE_MESSAGE)->where('state', \App\Thread::STATE_PUBLISHED)->get() as $thread) {
            if ($thread->id == $excluding_thread_id) {
                continue;
            }
            $date = $provider::threadDateToCarbon($thread);
            if ($date) {
                $waiting[] = ['thread_id' => $thread->id, 'scheduled_for' => Present::date($date)];
            }
        }

        return $waiting;
    }

    /**
     * send_at ("YYYY-MM-DD HH:MM", in the user's time zone, as in the editor's date picker) to
     * the value Send Later reads from the reply form.
     *
     * @throws \Modules\WebdadosMcpConnector\Mcp\ToolError
     */
    public static function scheduleParam($send_at, $user)
    {
        if (!self::supportsActions()) {
            throw new \Modules\WebdadosMcpConnector\Mcp\ToolError('Scheduling needs the Send Later module, version '.self::MIN_VERSION_FOR_ACTIONS.' or newer.');
        }
        $timezone = $user->timezone ?: config('app.timezone');
        try {
            $date = \Carbon\Carbon::createFromFormat('Y-m-d H:i', trim($send_at), $timezone);
        } catch (\Exception $e) {
            $date = null;
        }
        if (!$date || !$date->greaterThan(now())) {
            throw new \Modules\WebdadosMcpConnector\Mcp\ToolError('send_at must be a future date and time as YYYY-MM-DD HH:MM, in your time zone ('.$timezone.').');
        }

        return $date->format('Y-m-d H:i:00');
    }

    /**
     * Line for the server instructions, only while Send Later is active.
     */
    public static function instructions()
    {
        return self::active()
            ? '- A reply with "scheduled_for" has not been sent yet: the customer has not received it. "has_scheduled_reply" marks conversations with one waiting.'
            : null;
    }
}
