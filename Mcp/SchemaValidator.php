<?php

namespace Modules\WebdadosMcpConnector\Mcp;

/**
 * Validates tool arguments against the subset of JSON Schema our tools use:
 * object, required, additionalProperties false, string, integer, boolean, array of items, enum,
 * minimum, maximum, maxLength, maxItems, oneOf of required groups is left to the tool.
 */
class SchemaValidator
{
    /**
     * @return string|null Error message, or null when valid.
     */
    public static function validate(array $schema, $value, $path = 'arguments')
    {
        $type = $schema['type'] ?? null;

        if (isset($schema['enum']) && !in_array($value, $schema['enum'], true)) {
            return "$path must be one of: ".implode(', ', array_map('json_encode', $schema['enum']));
        }

        switch ($type) {
            case 'object':
                if (!is_array($value) || ($value && array_keys($value) === range(0, count($value) - 1))) {
                    return "$path must be an object";
                }
                foreach ($schema['required'] ?? [] as $required) {
                    if (!array_key_exists($required, $value)) {
                        return "$path.$required is required";
                    }
                }
                $properties = (array) ($schema['properties'] ?? []);
                foreach ($value as $key => $item) {
                    if (!isset($properties[$key])) {
                        if (($schema['additionalProperties'] ?? true) === false) {
                            return "$path.$key is not a known argument (known: ".implode(', ', array_keys($properties)).')';
                        }
                        continue;
                    }
                    $error = self::validate($properties[$key], $item, "$path.$key");
                    if ($error) {
                        return $error;
                    }
                }
                break;
            case 'string':
                if (!is_string($value)) {
                    return "$path must be a string";
                }
                if (isset($schema['maxLength']) && mb_strlen($value) > $schema['maxLength']) {
                    return "$path is longer than {$schema['maxLength']} characters";
                }
                if (isset($schema['pattern']) && !preg_match('/'.$schema['pattern'].'/u', $value)) {
                    return "$path has the wrong format";
                }
                break;
            case 'integer':
                if (!is_int($value)) {
                    return "$path must be an integer";
                }
                if (isset($schema['minimum']) && $value < $schema['minimum']) {
                    return "$path must be at least {$schema['minimum']}";
                }
                if (isset($schema['maximum']) && $value > $schema['maximum']) {
                    return "$path must be at most {$schema['maximum']}";
                }
                break;
            case 'boolean':
                if (!is_bool($value)) {
                    return "$path must be true or false";
                }
                break;
            case 'array':
                if (!is_array($value) || ($value && array_keys($value) !== range(0, count($value) - 1))) {
                    return "$path must be an array";
                }
                if (isset($schema['maxItems']) && count($value) > $schema['maxItems']) {
                    return "$path has more than {$schema['maxItems']} items";
                }
                if (isset($schema['items'])) {
                    foreach ($value as $i => $item) {
                        $error = self::validate($schema['items'], $item, $path."[$i]");
                        if ($error) {
                            return $error;
                        }
                    }
                }
                break;
        }

        return null;
    }
}
