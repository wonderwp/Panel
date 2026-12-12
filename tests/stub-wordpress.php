<?php

declare(strict_types=1);

// Minimal WordPress function stubs needed to unit-test PostFieldPanel in isolation,
// without loading WordPress itself. is_serialized() is copied verbatim from WordPress core
// (wp-includes/functions.php), because its exact edge-case behavior (the "legacy double
// serialization" shape read by formatFromDb()) is load-bearing for PANEL-002/D3.

// Minimal stand-ins for the WordPress functions wonderwp/sanitizer calls on every value
// (Sanitizer::sanitizeData() routes through these before deciding a value is plain text).
if (!function_exists('is_email')) {
    function is_email($email)
    {
        return (bool) preg_match('/^[^@\s]+@[^@\s]+\.[^@\s]+$/', (string) $email);
    }
}

if (!function_exists('absint')) {
    function absint($value)
    {
        return abs((int) $value);
    }
}

if (!function_exists('sanitize_text_field')) {
    function sanitize_text_field($value)
    {
        // Approximates WordPress core: line breaks are collapsed to spaces, unlike
        // sanitize_textarea_field(), which keeps them. This distinction is load-bearing for
        // PANEL-004 (a TextAreaField must not be sanitized as plain text).
        return trim(str_replace(["\r", "\n", "\t"], ' ', (string) $value));
    }
}

if (!function_exists('sanitize_textarea_field')) {
    function sanitize_textarea_field($value)
    {
        // Unlike sanitize_text_field(), WordPress's own version keeps line breaks.
        return trim((string) $value);
    }
}

if (!function_exists('wp_kses_post')) {
    function wp_kses_post($value)
    {
        return (string) $value;
    }
}

if (!function_exists('wp_editor')) {
    function wp_editor($content, $editorId)
    {
        echo '<div id="' . $editorId . '">' . $content . '</div>';
    }
}

if (!function_exists('get_option')) {
    function get_option($name, $default = false)
    {
        return $GLOBALS['wwp_test_options'][$name] ?? ($name === 'blog_charset' ? 'UTF-8' : $default);
    }
}

if (!function_exists('esc_url')) {
    function esc_url($url)
    {
        return (string) $url;
    }
}

if (!function_exists('wp_slash')) {
    function wp_slash($value)
    {
        if (is_array($value)) {
            return array_map('wp_slash', $value);
        }
        return is_string($value) ? addslashes($value) : $value;
    }
}

if (!function_exists('wp_unslash')) {
    function wp_unslash($value)
    {
        if (is_array($value)) {
            return array_map('wp_unslash', $value);
        }
        return is_string($value) ? stripslashes($value) : $value;
    }
}

if (!function_exists('wp_json_encode')) {
    function wp_json_encode($data, $options = 0, $depth = 512)
    {
        return json_encode($data, $options, $depth);
    }
}

if (!function_exists('__')) {
    function __($text, $domain = 'default')
    {
        return $text;
    }
}

if (!class_exists('WP_Post')) {
    class WP_Post
    {
        public $ID;
        public $post_type = 'post';

        public function __construct($id = 0, $postType = 'post')
        {
            $this->ID        = $id;
            $this->post_type = $postType;
        }
    }
}

// Minimal post meta store, backed by $GLOBALS['wwp_test_post_meta'][$postId][$key] = $value.
// add_post_meta()/delete_post_meta() are spies: they also record every call, for assertions.
if (!function_exists('get_post_meta')) {
    function get_post_meta($postId, $key = '', $single = false)
    {
        $value = $GLOBALS['wwp_test_post_meta'][$postId][$key] ?? '';
        return $single ? $value : [$value];
    }
}

if (!function_exists('add_post_meta')) {
    function add_post_meta($postId, $key, $value, $unique = false)
    {
        // Real WordPress's add_metadata() always calls wp_unslash() before storing
        // (wp-includes/meta.php): the spy records the value as it actually lands in the DB.
        $value = wp_unslash($value);
        $GLOBALS['wwp_test_add_post_meta_calls'][] = ['post_id' => $postId, 'key' => $key, 'value' => $value];
        $GLOBALS['wwp_test_post_meta'][$postId][$key] = $value;
        return true;
    }
}

if (!function_exists('delete_post_meta')) {
    function delete_post_meta($postId, $key, $value = '')
    {
        $GLOBALS['wwp_test_delete_post_meta_calls'][] = ['post_id' => $postId, 'key' => $key];
        unset($GLOBALS['wwp_test_post_meta'][$postId][$key]);
        return true;
    }
}

if (!function_exists('metadata_exists')) {
    function metadata_exists($type, $objectId, $metaKey)
    {
        return isset($GLOBALS['wwp_test_post_meta'][$objectId]) && array_key_exists($metaKey, $GLOBALS['wwp_test_post_meta'][$objectId]);
    }
}

if (!function_exists('update_post_meta')) {
    function update_post_meta($postId, $key, $value)
    {
        $GLOBALS['wwp_test_update_post_meta_calls'][] = ['post_id' => $postId, 'key' => $key, 'value' => $value];
        $GLOBALS['wwp_test_post_meta'][$postId][$key] = $value;
        return true;
    }
}

if (!function_exists('get_post')) {
    function get_post($postId)
    {
        return $GLOBALS['wwp_test_posts'][$postId] ?? null;
    }
}

// current_user_can('edit_post', $postId) reads $GLOBALS['wwp_test_caps'][$postId] (bool).
// Any other capability (e.g. 'edit_page') is looked up the same way, keyed by its own id.
if (!function_exists('current_user_can')) {
    function current_user_can($capability, $objectId = 0)
    {
        return $GLOBALS['wwp_test_caps'][$objectId] ?? false;
    }
}

if (!function_exists('wp_is_post_autosave')) {
    function wp_is_post_autosave($postId)
    {
        return in_array($postId, $GLOBALS['wwp_test_autosave_ids'] ?? [], true);
    }
}

if (!function_exists('wp_is_post_revision')) {
    function wp_is_post_revision($postId)
    {
        return in_array($postId, $GLOBALS['wwp_test_revision_ids'] ?? [], true);
    }
}

// A valid nonce for $action is the fixed string 'n-' . $action: keeps tests focused on
// PanelManager's own logic instead of reimplementing WordPress's nonce algorithm.
if (!function_exists('wp_verify_nonce')) {
    function wp_verify_nonce($nonce, $action)
    {
        return $nonce === 'n-' . $action;
    }
}

if (!function_exists('wp_create_nonce')) {
    function wp_create_nonce($action)
    {
        return 'n-' . $action;
    }
}

if (!function_exists('wp_nonce_field')) {
    function wp_nonce_field($action = -1, $name = '_wpnonce', $referer = true, $echo = true)
    {
        $field = '<input type="hidden" name="' . $name . '" value="' . wp_create_nonce($action) . '" />';
        if ($echo) {
            echo $field;
        }
        return $field;
    }
}

if (!function_exists('add_filter')) {
    function add_filter($hook, $callback, $priority = 10, $acceptedArgs = 1)
    {
        $GLOBALS['wwp_test_add_filter_calls'][] = ['hook' => $hook, 'callback' => $callback];
    }
}

// Records every add_meta_box() call so D5 (context/priority/callbackArgs forwarded) can be
// asserted on. Reset $GLOBALS['wwp_test_add_meta_box_calls'] = [] in each test's setUp().
if (!function_exists('add_meta_box')) {
    function add_meta_box($id, $title, $callback, $screen = null, $context = 'advanced', $priority = 'default', $callback_args = null)
    {
        $GLOBALS['wwp_test_add_meta_box_calls'][] = [
            'id'            => $id,
            'title'         => $title,
            'callback'      => $callback,
            'screen'        => $screen,
            'context'       => $context,
            'priority'      => $priority,
            'callback_args' => $callback_args,
        ];
    }
}

if (!function_exists('is_serialized')) {
    function is_serialized($data, $strict = true)
    {
        if (!is_string($data)) {
            return false;
        }
        $data = trim($data);
        if ('N;' === $data) {
            return true;
        }
        if (strlen($data) < 4) {
            return false;
        }
        if (':' !== $data[1]) {
            return false;
        }
        if ($strict) {
            $lastc = substr($data, -1);
            if (';' !== $lastc && '}' !== $lastc) {
                return false;
            }
        } else {
            $semicolon = strpos($data, ';');
            $brace     = strpos($data, '}');
            if (false === $semicolon && false === $brace) {
                return false;
            }
            if (false !== $semicolon && $semicolon < 3) {
                return false;
            }
            if (false !== $brace && $brace < 4) {
                return false;
            }
        }
        $token = $data[0];
        switch ($token) {
            case 's':
                if ($strict) {
                    if ('"' !== substr($data, -2, 1)) {
                        return false;
                    }
                } elseif (false === strpos($data, '"')) {
                    return false;
                }
                // no break
            case 'a':
            case 'O':
            case 'E':
                return (bool) preg_match("/^{$token}:[0-9]+:/s", $data);
            case 'b':
            case 'i':
            case 'd':
                $end = $strict ? '$' : '';
                return (bool) preg_match("/^{$token}:[0-9.E+-]+;$end/", $data);
        }
        return false;
    }
}
