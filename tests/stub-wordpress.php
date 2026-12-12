<?php

declare(strict_types=1);

// Minimal WordPress function stubs needed to unit-test PostFieldPanel in isolation,
// without loading WordPress itself. is_serialized() is copied verbatim from WordPress core
// (wp-includes/functions.php), because its exact edge-case behavior (the "legacy double
// serialization" shape read by formatFromDb()) is load-bearing for PANEL-002/D3.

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

if (!function_exists('get_post')) {
    function get_post($postId)
    {
        return $GLOBALS['wwp_test_posts'][$postId] ?? null;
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
