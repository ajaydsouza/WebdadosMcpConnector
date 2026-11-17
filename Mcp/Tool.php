<?php

namespace Modules\WebdadosMcpConnector\Mcp;

use Modules\WebdadosMcpConnector\Auth\Tokens;

abstract class Tool
{
    /**
     * Key in a tool's result for extra MCP content blocks (an image, for example). The server sends
     * them after the JSON text and leaves them out of structuredContent.
     */
    const CONTENT_KEY = '_mcp_content';

    /**
     * Tool name, as the model calls it.
     *
     * @return string
     */
    abstract public function name();

    /**
     * Short human-readable title.
     *
     * @return string
     */
    abstract public function title();

    /**
     * What the tool does, for the model. Keep it short: every description is sent on every connection.
     *
     * @return string
     */
    abstract public function description();

    /**
     * JSON Schema of the arguments.
     *
     * @return array
     */
    abstract public function inputSchema();

    /**
     * Runs the tool.
     *
     * @return array Structured result.
     *
     * @throws ToolError
     */
    abstract public function handle(Context $context, array $args);

    /**
     * Scope the token needs: read, write or send.
     *
     * @return string
     */
    public function scope()
    {
        return Tokens::SCOPE_READ;
    }

    /**
     * MCP tool annotations.
     *
     * @return array
     */
    public function annotations()
    {
        return [
            'readOnlyHint'    => true,
            'destructiveHint' => false,
            'idempotentHint'  => true,
            'openWorldHint'   => false,
        ];
    }

    /**
     * Whether the tool is offered at all to this caller (scope, admin switches, installed modules).
     *
     * @return bool
     */
    public function isAvailable(Context $context)
    {
        return $context->hasScope($this->scope());
    }

    /**
     * Definition sent in tools/list.
     *
     * @return array
     */
    public function definition()
    {
        return [
            'name'        => $this->name(),
            'title'       => $this->title(),
            'description' => $this->description(),
            'inputSchema' => $this->inputSchema(),
            'annotations' => array_merge(['title' => $this->title()], $this->annotations()),
        ];
    }
}
