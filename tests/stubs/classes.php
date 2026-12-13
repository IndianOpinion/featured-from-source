<?php

declare(strict_types=1);

// phpcs:ignoreFile

if (!class_exists('WP_Post')) {
    class WP_Post
    {
        public int $ID = 0;
        public string $post_type = 'post';
        public string $post_status = 'draft';
        public string $post_title = '';
        public string $post_name = '';
        public string $post_content = '';
        public string $post_excerpt = '';
        public string $post_mime_type = '';
        public string $post_date = '2026-11-01 00:00:00';
        public int $post_parent = 0;
    }
}

if (!class_exists('WP_Error')) {
    class WP_Error
    {
        /** @param array<string, mixed> $data */
        public function __construct(public string $code = '', public string $message = '', public array $data = [])
        {
        }

        public function get_error_message(): string
        {
            return $this->message;
        }

        public function get_error_code(): string
        {
            return $this->code;
        }
    }
}

if (!class_exists('WP_REST_Request')) {
    class WP_REST_Request
    {
        /** @var array<string, mixed> */
        private array $params = [];
        /** @var array<string, string> */
        private array $headers = [];

        public function set_param(string $key, mixed $value): void
        {
            $this->params[$key] = $value;
        }

        public function get_param(string $key): mixed
        {
            return $this->params[$key] ?? null;
        }

        public function set_header(string $key, string $value): void
        {
            $this->headers[strtolower($key)] = $value;
        }

        public function get_header(string $key): ?string
        {
            return $this->headers[strtolower($key)] ?? null;
        }
    }
}

if (!class_exists('WP_REST_Response')) {
    class WP_REST_Response
    {
        public function __construct(public mixed $data = null, public int $status = 200)
        {
        }

        public function get_data(): mixed
        {
            return $this->data;
        }
    }
}

if (!class_exists('WP_CLI_Halt')) {
    class WP_CLI_Halt extends RuntimeException
    {
    }
}

if (!class_exists('WP_CLI')) {
    class WP_CLI
    {
        /** @var list<string> */
        public static array $out = [];
        /** @var list<array<int, array<string, mixed>>> */
        public static array $tables = [];

        public static function add_command(string $name, mixed $callable): void
        {
        }

        public static function log(string $m): void
        {
            self::$out[] = $m;
        }

        public static function line(string $m = ''): void
        {
            self::$out[] = $m;
        }

        public static function success(string $m): void
        {
            self::$out[] = 'Success: ' . $m;
        }

        public static function warning(string $m): void
        {
            self::$out[] = 'Warning: ' . $m;
        }

        public static function error(string $m, bool $exit = true): void
        {
            self::$out[] = 'Error: ' . $m;
        }

        public static function halt(int $code): void
        {
            throw new WP_CLI_Halt('halt', $code);
        }
    }
}

if (!class_exists('wpdb')) {
    class wpdb
    {
        public string $options = 'wp_options';
        /** @var (\Closure(string): void)|null runs before each query(), to simulate another process */
        public ?\Closure $beforeQuery = null;

        /**
         * The statements Lock uses, run against the option stub: INSERT
         * IGNORE, UPDATE and DELETE on one option row. Returns rows affected.
         */
        public function query(string $query): int|bool
        {
            if ($this->beforeQuery !== null) {
                ($this->beforeQuery)($query);
            }
            $options = &\IndianOpinion\FeaturedFromSource\Tests\Stubs\WP::$options;
            $v = self::literals($query);
            if (str_starts_with($query, 'INSERT IGNORE INTO')) {
                if (array_key_exists($v[0], $options)) {
                    return 0;
                }
                $options[$v[0]] = $v[1];
                return 1;
            }
            if (str_starts_with($query, 'UPDATE')) {
                if (array_key_exists($v[1], $options) && (string) $options[$v[1]] === $v[2]) {
                    $options[$v[1]] = $v[0];
                    return 1;
                }
                return 0;
            }
            if (str_starts_with($query, 'DELETE FROM')) {
                if (array_key_exists($v[0], $options) && (string) $options[$v[0]] === $v[1]) {
                    unset($options[$v[0]]);
                    return 1;
                }
                return 0;
            }
            return false;
        }

        public function get_var(string $query): ?string
        {
            $options = \IndianOpinion\FeaturedFromSource\Tests\Stubs\WP::$options;
            $v = self::literals($query);
            if (str_starts_with($query, 'SELECT option_value') && array_key_exists($v[0], $options)) {
                return (string) $options[$v[0]];
            }
            return null;
        }

        /** @return list<string> */
        private static function literals(string $query): array
        {
            preg_match_all("/'((?:[^'\\\\]|\\\\.)*)'/", $query, $m);
            return array_map('stripslashes', $m[1]);
        }

        public function esc_like(string $text): string
        {
            return addcslashes($text, '_%\\');
        }

        public function prepare(string $query, mixed ...$args): string
        {
            foreach ($args as $arg) {
                $query = preg_replace_callback('/%[si]/', static function (array $m) use ($arg): string {
                    return $m[0] === '%i' ? '`' . $arg . '`' : "'" . str_replace("'", "\\'", (string) $arg) . "'";
                }, $query, 1) ?? $query;
            }
            return $query;
        }

        /** @return list<string> */
        public function get_col(string $query): array
        {
            preg_match_all("/LIKE '((?:[^'\\\\]|\\\\.)*)'/", $query, $m);
            $out = [];
            foreach (array_keys(\IndianOpinion\FeaturedFromSource\Tests\Stubs\WP::$options) as $name) {
                foreach ($m[1] as $pattern) {
                    $regex = '/^' . strtr(preg_quote(stripslashes(str_replace(['\\_', '\\%'], ["\x01", "\x02"], $pattern)), '/'), ['%' => '.*', '_' => '.', "\x01" => '_', "\x02" => '%']) . '$/s';
                    if (preg_match($regex, (string) $name) === 1) {
                        $out[] = (string) $name;
                        break;
                    }
                }
            }
            return $out;
        }
    }
}
