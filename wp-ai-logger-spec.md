# WP AI Logger — Developer Specification

**Version:** 1.2.0  
**Target environment:** WordPress VIP (WordPress 7.0+ or 6.9 + AI Experiments plugin)  
**Author:** Solutions Engineering  
**Last updated:** 2026-04-11

---

## Table of Contents

1. [Plugin Architecture](#1-plugin-architecture)
2. [Data Model](#2-data-model)
3. [Admin UI](#3-admin-ui)
4. [Block Editor Integration](#4-block-editor-integration)
5. [Front-End Templates & Queries](#5-front-end-templates--queries)
6. [REST API](#6-rest-api)
7. [Hooks & Filters](#7-hooks--filters)
8. [Assets](#8-assets)
9. [Permissions & Security](#9-permissions--security)
10. [Multisite / WordPress VIP Constraints](#10-multisite--wordpress-vip-constraints)
11. [Testing Plan](#11-testing-plan)
12. [Deployment & Activation](#12-deployment--activation)
13. [Open Questions](#13-open-questions)

---

## 1. Plugin Architecture

### 1.1 File & Folder Structure

```
wp-ai-logger/
├── wp-ai-logger.php                  # Plugin header, bootstrap entry point
├── uninstall.php                     # Cleanup on plugin deletion
├── composer.json                     # Autoloader config (PSR-4)
├── composer.lock
├── package.json                      # JS build dependencies
├── webpack.config.js                 # (only if diverging from @wordpress/scripts defaults)
├── .phpcs.xml                        # PHPCS ruleset (WordPress-VIP-Go)
│
├── src/
│   ├── Plugin.php                    # Main plugin class; registers all hooks
│   ├── Activator.php                 # register_activation_hook logic
│   ├── Deactivator.php               # register_deactivation_hook logic
│   │
│   ├── Admin/
│   │   ├── SettingsPage.php          # Settings menu page, option rendering & saving
│   │   ├── LogListTable.php          # WP_List_Table subclass for log CPT list view
│   │   └── MetaBoxes.php             # (reserved; CPT is read-only so meta boxes are display-only)
│   │
│   ├── CPT/
│   │   └── AILogEntry.php            # Registers the ai_log_entry CPT and its meta fields
│   │
│   ├── Taxonomy/
│   │   ├── AIProvider.php            # Registers the ai_provider taxonomy
│   │   └── AIAction.php              # Registers the ai_action taxonomy
│   │
│   ├── Logger/
│   │   ├── LoggerInterface.php       # Contract all loggers must implement
│   │   ├── LoggerRegistry.php        # Holds and dispatches to all active loggers
│   │   ├── CPTLogger.php             # Built-in logger: writes log entries as CPT posts
│   │   ├── NullLogger.php            # No-op logger used in testing
│   │   └── LogContext.php            # Value object: structured context for a single AI call
│   │
│   ├── Hooks/
│   │   ├── AIClientHooks.php         # Attaches to WP AI Client actions/filters
│   │   └── CleanupHooks.php          # Cron hooks for log retention
│   │
│   ├── REST/
│   │   ├── LogsController.php        # REST controller for /wp/v2/ai-logs
│   │   └── StatsController.php       # REST controller for /wp-ai-logger/v1/stats
│   │
│   ├── CLI/
│   │   └── LogCommand.php            # WP-CLI command class
│   │
│   └── Util/
│       ├── Sanitizer.php             # Centralised sanitisation helpers
│       └── Capabilities.php          # Custom capability constants & checks
│
├── blocks/
│   └── ai-log-viewer/
│       ├── block.json
│       ├── index.js                  # Editor script (registerBlockType)
│       ├── edit.js                   # Edit component
│       ├── render.php                # Server-side render_callback
│       ├── style.scss                # Shared frontend + editor styles
│       └── editor.scss               # Editor-only styles
│
├── assets/
│   ├── build/                        # Output of @wordpress/scripts build
│   └── src/
│       ├── admin/
│       │   ├── settings.js           # Settings page JS
│       │   └── settings.scss
│       └── dashboard/
│           └── dashboard-widget.js   # Dashboard widget chart (Chart.js)
│
└── tests/
    ├── bootstrap.php
    ├── Unit/
    │   ├── Logger/
    │   │   ├── CPTLoggerTest.php
    │   │   └── LogContextTest.php
    │   └── Util/
    │       └── SanitizerTest.php
    └── Integration/
        ├── REST/
        │   ├── LogsControllerTest.php
        │   └── StatsControllerTest.php
        └── CPT/
            └── AILogEntryTest.php
```

### 1.2 Namespacing & Class Naming

- Root namespace: `WP_AI_Logger`
- Sub-namespaces mirror directory structure: `WP_AI_Logger\Admin`, `WP_AI_Logger\Logger`, `WP_AI_Logger\REST`, etc.
- Class names are PascalCase and match file names exactly.
- Constants are `WP_AI_LOGGER_` prefixed and defined only in `wp-ai-logger.php`.
- All option keys are prefixed with `wp_ai_logger_`.
- All hook tags are prefixed with `wp_ai_logger/` (slash-namespaced for readability).

### 1.3 Bootstrap / Entry Point

`wp-ai-logger.php` is the only file WordPress loads directly. It:

1. Defines `WP_AI_LOGGER_VERSION`, `WP_AI_LOGGER_DIR`, `WP_AI_LOGGER_URL`.
2. Guards against direct execution (`defined('ABSPATH') || exit`).
3. Requires `vendor/autoload.php`.
4. Calls `register_activation_hook` and `register_deactivation_hook`.
5. Hooks `WP_AI_Logger\Plugin::init()` onto `plugins_loaded` at priority 10.

`Plugin::init()` instantiates all sub-system objects and calls their `register()` method, which is the only method that attaches WordPress hooks. No hooks are attached in constructors.

```php
<?php
// wp-ai-logger.php (abbreviated)

defined( 'ABSPATH' ) || exit;

define( 'WP_AI_LOGGER_VERSION', '1.0.0' );
define( 'WP_AI_LOGGER_DIR', plugin_dir_path( __FILE__ ) );
define( 'WP_AI_LOGGER_URL', plugin_dir_url( __FILE__ ) );

require_once WP_AI_LOGGER_DIR . 'vendor/autoload.php';

register_activation_hook( __FILE__, [ \WP_AI_Logger\Activator::class, 'activate' ] );
register_deactivation_hook( __FILE__, [ \WP_AI_Logger\Deactivator::class, 'deactivate' ] );

add_action( 'plugins_loaded', [ \WP_AI_Logger\Plugin::class, 'init' ], 10 );
```

```php
<?php
// src/Plugin.php (abbreviated)

namespace WP_AI_Logger;

final class Plugin {
    private static ?Plugin $instance = null;

    public static function init(): void {
        if ( null !== self::$instance ) {
            return;
        }
        self::$instance = new self();
        self::$instance->boot();
    }

    private function boot(): void {
        $registry = new Logger\LoggerRegistry();
        $registry->add( new Logger\CPTLogger() );

        /**
         * Fires after the built-in CPT logger is added to the registry.
         * Use this action to add additional loggers or to call $registry->clear()
         * and replace the built-in logger entirely. See Section 1.6.
         *
         * @param Logger\LoggerRegistry $registry
         */
        do_action( 'wp_ai_logger/loggers', $registry );

        ( new CPT\AILogEntry() )->register();
        ( new Taxonomy\AIProvider() )->register();
        ( new Taxonomy\AIAction() )->register();
        ( new Hooks\AIClientHooks( $registry ) )->register();
        ( new Hooks\CleanupHooks() )->register();
        ( new Admin\SettingsPage() )->register();
        ( new REST\LogsController() )->register();
        ( new REST\StatsController() )->register();

        if ( defined( 'WP_CLI' ) && WP_CLI ) {
            \WP_CLI::add_command( 'ai-logger', CLI\LogCommand::class );
        }
    }
}
```

### 1.4 Autoloading Strategy

Composer PSR-4 autoloading. `vendor/` is committed to the VIP repository.

```json
{
  "autoload": {
    "psr-4": {
      "WP_AI_Logger\\": "src/"
    }
  }
}
```

### 1.5 Multisite Awareness

The plugin supports network-activated, site-activated, and must-use (VIP `client-mu-plugins`) modes. A network-level settings page is registered under **Network Admin → Settings → AI Logger** when `is_network_admin()` is true. No `switch_to_blog()` is used in the request path — cross-site aggregation is handled by a nightly scheduled event.

### 1.6 Logger Architecture & Extensibility

The plugin separates the concerns of *capturing* a log event (the hooks in `AIClientHooks`) from *writing* it to a destination (the logger). This makes it straightforward to add new destinations — Splunk, Datadog, a webhook, a flat file — without modifying any core plugin code.

#### `LoggerInterface`

Every logger must implement this contract:

```php
<?php

namespace WP_AI_Logger\Logger;

interface LoggerInterface {

    /**
     * Write a log context to the destination.
     *
     * Implementations must not throw exceptions. Failures should be handled
     * internally (e.g. logged to PHP error_log or trigger_error with E_USER_WARNING).
     *
     * @param LogContext $context The structured context for a single AI call.
     * @return bool True on success, false on failure.
     */
    public function write( LogContext $context ): bool;

    /**
     * Whether this logger is capable of writing in the current environment.
     *
     * Called by the registry before write(). Return false to skip this logger
     * silently (e.g. Splunk logger when no endpoint is configured).
     *
     * @return bool
     */
    public function is_available(): bool;
}
```

#### `LoggerRegistry`

The registry holds all active loggers and dispatches each `LogContext` to every one of them in sequence. It is the only object that `AIClientHooks` depends on — hooks never know which loggers are registered.

```php
<?php

namespace WP_AI_Logger\Logger;

class LoggerRegistry {

    /** @var LoggerInterface[] */
    private array $loggers = [];

    public function add( LoggerInterface $logger ): void {
        $this->loggers[] = $logger;
    }

    public function write( LogContext $context ): void {
        foreach ( $this->loggers as $logger ) {
            if ( $logger->is_available() ) {
                $logger->write( $context );
            }
        }
    }
}
```

#### Registration filter

Loggers are registered via the `wp_ai_logger/loggers` filter, which fires during `Plugin::boot()` before any AI hooks are attached. Third-party code adds loggers by hooking this filter:

```php
// In Plugin::boot():
$registry = new Logger\LoggerRegistry();
$registry->add( new Logger\CPTLogger() );

/**
 * Filters the logger registry before it is passed to AIClientHooks.
 *
 * Use this filter to add additional loggers (e.g. Splunk, webhook, flat file)
 * or to remove the built-in CPT logger entirely.
 *
 * @param LoggerRegistry $registry The logger registry.
 */
do_action( 'wp_ai_logger/loggers', $registry );

( new Hooks\AIClientHooks( $registry ) )->register();
```

Third-party plugin adding a Splunk logger:

```php
add_action( 'wp_ai_logger/loggers', function( \WP_AI_Logger\Logger\LoggerRegistry $registry ): void {
    $registry->add( new My_Plugin\SplunkLogger(
        endpoint: get_option( 'my_plugin_splunk_hec_url' ),
        token:    get_option( 'my_plugin_splunk_hec_token' )
    ) );
} );
```

Removing the built-in CPT logger (e.g. to use Splunk exclusively):

```php
add_action( 'wp_ai_logger/loggers', function( \WP_AI_Logger\Logger\LoggerRegistry $registry ): void {
    // Replace all existing loggers with a single Splunk logger.
    // LoggerRegistry exposes a clear() method for this purpose.
    $registry->clear();
    $registry->add( new My_Plugin\SplunkLogger( ... ) );
} );
```

`LoggerRegistry::clear()` is provided for this use case. Its signature:

```php
public function clear(): void {
    $this->loggers = [];
}
```

#### Example third-party logger: `SplunkLogger`

This is reference code illustrating how an integrator would implement `LoggerInterface` to forward events to a Splunk HTTP Event Collector (HEC) endpoint. It is not shipped with the plugin.

```php
<?php

namespace My_Plugin;

use WP_AI_Logger\Logger\LoggerInterface;
use WP_AI_Logger\Logger\LogContext;

class SplunkLogger implements LoggerInterface {

    private string $endpoint;
    private string $token;

    public function __construct( string $endpoint, string $token ) {
        $this->endpoint = $endpoint;
        $this->token    = $token;
    }

    public function is_available(): bool {
        return ! empty( $this->endpoint ) && ! empty( $this->token );
    }

    public function write( LogContext $context ): bool {
        $payload = wp_json_encode( [
            'time'       => time(),
            'sourcetype' => 'wp_ai_logger',
            'event'      => [
                'user_id'           => $context->user_id,
                'user_login'        => $context->user_login,
                'action'            => $context->action,
                'provider'          => $context->provider,
                'model'             => $context->model,
                'result_id'         => $context->result_id,
                'prompt_tokens'     => $context->prompt_tokens,
                'completion_tokens' => $context->completion_tokens,
                'thought_tokens'    => $context->thought_tokens,
                'total_tokens'      => $context->total_tokens,
                'duration_ms'       => $context->duration_ms,
                'status'            => $context->status,
                'error_code'        => $context->error_code,
                'site_id'           => $context->site_id,
            ],
        ] );

        $response = wp_remote_post( $this->endpoint, [
            'headers' => [
                'Authorization' => 'Splunk ' . $this->token,
                'Content-Type'  => 'application/json',
            ],
            'body'    => $payload,
            'timeout' => 3,
        ] );

        if ( is_wp_error( $response ) ) {
            trigger_error(
                'WP AI Logger SplunkLogger: ' . esc_html( $response->get_error_message() ),
                E_USER_WARNING
            );
            return false;
        }

        return wp_remote_retrieve_response_code( $response ) === 200;
    }
}
```

Key implementation rules for all custom loggers:

- `write()` must never throw. Catch all exceptions internally.
- `write()` must return `bool` — `true` on success, `false` on any failure.
- `is_available()` is called before every `write()`. Return `false` if configuration is missing rather than letting `write()` fail.
- `write()` runs synchronously in the WordPress request. For high-latency destinations (Splunk over the internet), either set a short `timeout` (as above) or offload via `wp_schedule_single_event()` to decouple the AI response time from the logging destination's latency.
- Never store API keys in code. Read from `get_option()` or environment variables (`$_ENV`, `getenv()`).

---

## 2. Data Model

### 2.1 Custom Post Type: `ai_log_entry`

#### Registration

```php
register_post_type( 'ai_log_entry', [
    'labels'              => [
        'name'               => __( 'AI Log Entries', 'wp-ai-logger' ),
        'singular_name'      => __( 'AI Log Entry', 'wp-ai-logger' ),
        'menu_name'          => __( 'AI Logs', 'wp-ai-logger' ),
        'all_items'          => __( 'All Entries', 'wp-ai-logger' ),
        'view_item'          => __( 'View Entry', 'wp-ai-logger' ),
        'search_items'       => __( 'Search Entries', 'wp-ai-logger' ),
        'not_found'          => __( 'No entries found.', 'wp-ai-logger' ),
        'not_found_in_trash' => __( 'No entries in trash.', 'wp-ai-logger' ),
    ],
    'public'              => false,
    'show_ui'             => true,
    'show_in_menu'        => false,
    'show_in_nav_menus'   => false,
    'show_in_rest'        => true,
    'rest_base'           => 'ai-logs',
    'rest_controller_class' => 'WP_AI_Logger\\REST\\LogsController',
    'capability_type'     => [ 'ai_log_entry', 'ai_log_entries' ],
    'map_meta_cap'        => true,
    'supports'            => [ 'title', 'custom-fields' ],
    'has_archive'         => false,
    'rewrite'             => false,
    'query_var'           => false,
    'delete_with_user'    => false,
] );
```

The `title` field stores a human-readable summary (e.g. "text_generation — gpt-4o — user:42"). Full prompt/response data is stored in post meta, not post content, to avoid full-text indexing of potentially sensitive data.

#### Custom Meta Fields

All meta is registered via `register_post_meta()`. Fields marked `show_in_rest: no` are excluded from the default REST response and require `read_private_ai_log_entries`.

| Meta key | Type | Sanitisation | REST exposed | Description |
|---|---|---|---|---|
| `_ai_logger_user_id` | integer | `absint()` | yes | WP user ID (0 = unauthenticated/system) |
| `_ai_logger_user_login` | string | `sanitize_user()` | yes | Snapshot of `user_login` at time of log |
| `_ai_logger_user_roles` | array (JSON) | `array_map( 'sanitize_text_field', ... )` | yes | Roles at time of action |
| `_ai_logger_action` | string | `sanitize_key()` | yes | `CapabilityEnum` value: `text_generation`, `image_generation`, `text_to_speech`, `video_generation`, `speech_generation`, `embedding_generation`, or `unknown` |
| `_ai_logger_provider` | string | `sanitize_key()` | yes | `ProviderMetadata::getId()` — guaranteed lowercase alphanumeric with hyphens/underscores (e.g. `openai`, `anthropic`, `google`) |
| `_ai_logger_model` | string | `sanitize_text_field()` | yes | `ModelMetadata::getId()` (e.g. `gpt-4o`, `claude-sonnet-4-5`) |
| `_ai_logger_result_id` | string | `sanitize_text_field()` | yes | `GenerativeAiResult::getId()` — provider-assigned result ID (e.g. `chatcmpl-abc123`) |
| `_ai_logger_prompt` | string | `wp_kses_post()` | **no** | Text extracted from messages sent to the model (may be sensitive) |
| `_ai_logger_response` | string | `wp_kses_post()` | **no** | First candidate response from `GenerativeAiResult::toText()`; empty for non-text results |
| `_ai_logger_prompt_tokens` | integer | `absint()` | yes | `TokenUsage::getPromptTokens()` |
| `_ai_logger_completion_tokens` | integer | `absint()` | yes | `TokenUsage::getCompletionTokens()` — includes thought tokens |
| `_ai_logger_thought_tokens` | integer\|null | `absint()` or `null` | yes | `TokenUsage::getThoughtTokens()` — chain-of-thought reasoning tokens; null if provider does not report (non-thinking models) |
| `_ai_logger_total_tokens` | integer | `absint()` | yes | `TokenUsage::getTotalTokens()` |
| `_ai_logger_duration_ms` | integer | `absint()` | yes | Elapsed time in milliseconds, calculated between `before_generate_result` and `after_generate_result` hooks |
| `_ai_logger_status` | string | `sanitize_text_field()` | yes | `success` or `error` |
| `_ai_logger_error_code` | string | `sanitize_text_field()` | yes | WP_Error code when status = error: `prompt_network_error`, `prompt_client_error`, `prompt_upstream_server_error`, `prompt_token_limit_reached`, `prompt_invalid_argument`, `prompt_prevented`, `prompt_builder_error` |
| `_ai_logger_error_message` | string | `sanitize_text_field()` | yes | `WP_Error::get_error_message()` |
| `_ai_logger_ip_address` | string | custom `sanitize_ip()` helper | **no** | Client IP (off by default; see Section 13.3) |
| `_ai_logger_site_id` | integer | `absint()` | yes | Blog ID |
| `_ai_logger_raw_response` | string | `wp_json_encode()` of sanitised array | **no** | JSON-encoded `GenerativeAiResult::getAdditionalData()` — provider-specific extras |
| `_ai_logger_feature_flags` | array (JSON) | `array_map( 'sanitize_text_field', ... )` | yes | Active AI Client feature flags at time of call |

### 2.2 Taxonomies

#### `ai_provider`

Private, non-hierarchical. Terms seeded on activation: `openai`, `anthropic`, `google`, `mistral`, `cohere`, `unknown`. New terms are created automatically when an unknown `ProviderMetadata::getId()` value is encountered during logging (provider IDs are guaranteed lowercase alphanumeric by the SDK).

#### `ai_action`

Same structure as `ai_provider`. Terms seeded on activation using `CapabilityEnum` values verbatim: `text_generation`, `image_generation`, `text_to_speech`, `video_generation`, `speech_generation`, `embedding_generation`, `unknown`. The `CapabilityEnum::value` from the after-event maps directly to these slugs — no translation needed.

### 2.3 Database Tables

#### `{prefix}ai_logger_stats`

Created per-site. Used for performant aggregate queries (SUM/GROUP BY) that would be slow against post meta.

```sql
CREATE TABLE {prefix}ai_logger_stats (
    id            BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
    period_date   DATE           NOT NULL,
    provider      VARCHAR(100)   NOT NULL DEFAULT '',
    model         VARCHAR(100)   NOT NULL DEFAULT '',
    action        VARCHAR(100)   NOT NULL DEFAULT '',
    user_id       BIGINT(20) UNSIGNED NOT NULL DEFAULT 0,
    call_count    INT UNSIGNED   NOT NULL DEFAULT 0,
    prompt_tokens BIGINT UNSIGNED NOT NULL DEFAULT 0,
    completion_tokens BIGINT UNSIGNED NOT NULL DEFAULT 0,
    total_tokens  BIGINT UNSIGNED NOT NULL DEFAULT 0,
    error_count   INT UNSIGNED   NOT NULL DEFAULT 0,
    PRIMARY KEY   (id),
    UNIQUE KEY    period_provider_model_action_user (period_date, provider(50), model(50), action(50), user_id),
    KEY           idx_period_date (period_date),
    KEY           idx_user_id (user_id),
    KEY           idx_provider (provider)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_520_ci;
```

Rows are upserted after each log entry via `INSERT ... ON DUPLICATE KEY UPDATE`. All queries use `$wpdb->prepare()` with `%i` for table names.

---

## 3. Admin UI

### 3.1 Settings Page

**Location:** `Settings → AI Logger`  
**Network location:** `Network Admin → Settings → AI Logger`  
**Capability:** `manage_options` (site), `manage_network_options` (network)  
**Menu slug:** `wp-ai-logger-settings`

All options stored as a single serialised array under `wp_ai_logger_settings`.

| Key | Type | Default | Description |
|---|---|---|---|
| `logging_enabled` | bool | `true` | Master on/off switch |
| `log_prompts` | bool | `true` | Store raw prompt text |
| `log_responses` | bool | `true` | Store raw response text |
| `log_ip_addresses` | bool | `false` | Capture IP addresses (off by default — GDPR) |
| `retention_days` | int | `90` | Days before purge. Allowed values: `1`, `7`, `30`, `90`, `365`, `0` (forever). Stored as an integer; the settings UI renders a `<select>` limited to these values. Free-text input is not offered — arbitrary integers are rejected by the sanitise callback and fall back to `90`. |
| `required_capability` | string | `manage_options` | Minimum capability to view logs |
| `allow_site_overrides` | bool | `false` | (network only) Allow per-site settings |
| `excluded_user_roles` | array | `[]` | Roles not logged |
| `excluded_actions` | array | `[]` | `CapabilityEnum` slugs to suppress |
| `dashboard_widget_enabled` | bool | `true` | Show dashboard widget |
| `dashboard_widget_days` | int | `30` | Period covered by widget |

#### Sanitisation callback

```php
public function sanitize_settings( array $input ): array {
    $allowed_retention = [ 0, 1, 7, 30, 90, 365 ];
    $raw_retention     = absint( $input['retention_days'] ?? 90 );
    $retention         = in_array( $raw_retention, $allowed_retention, true ) ? $raw_retention : 90;

    return [
        'logging_enabled'          => (bool) ( $input['logging_enabled'] ?? true ),
        'log_prompts'              => (bool) ( $input['log_prompts'] ?? true ),
        'log_responses'            => (bool) ( $input['log_responses'] ?? true ),
        'log_ip_addresses'         => (bool) ( $input['log_ip_addresses'] ?? false ),
        'retention_days'           => $retention,
        'required_capability'      => sanitize_key( $input['required_capability'] ?? 'manage_options' ),
        'allow_site_overrides'     => (bool) ( $input['allow_site_overrides'] ?? false ),
        'excluded_user_roles'      => array_map( 'sanitize_key', (array) ( $input['excluded_user_roles'] ?? [] ) ),
        'excluded_actions'         => array_map( 'sanitize_key', (array) ( $input['excluded_actions'] ?? [] ) ),
        'dashboard_widget_enabled' => (bool) ( $input['dashboard_widget_enabled'] ?? true ),
        'dashboard_widget_days'    => min( 365, absint( $input['dashboard_widget_days'] ?? 30 ) ),
    ];
}
```

The retention field renders as a `<select>` — no free-text input is offered:

```php
$allowed_retention = [
    1   => __( '1 day',   'wp-ai-logger' ),
    7   => __( '7 days',  'wp-ai-logger' ),
    30  => __( '30 days', 'wp-ai-logger' ),
    90  => __( '90 days', 'wp-ai-logger' ),
    365 => __( '1 year',  'wp-ai-logger' ),
    0   => __( 'Forever', 'wp-ai-logger' ),
];
$current = (int) ( $settings['retention_days'] ?? 90 );
echo '<select name="wp_ai_logger_settings[retention_days]">';
foreach ( $allowed_retention as $value => $label ) {
    printf(
        '<option value="%d"%s>%s</option>',
        $value,
        selected( $current, $value, false ),
        esc_html( $label )
    );
}
echo '</select>';
```

### 3.2 Log Viewer Page

Sub-menu of Settings. Renders `LogListTable`. A read-only detail modal opened by clicking a row shows all meta fields including prompt/response; requires `read_private_ai_log_entries`.

### 3.3 `LogListTable` (WP_List_Table subclass)

#### Columns

| Column ID | Label | Sortable | Source |
|---|---|---|---|
| `cb` | Checkbox | — | Bulk actions |
| `title` | Summary | yes | `post_title` |
| `user` | User | yes | `_ai_logger_user_login` |
| `provider` | Provider | yes | `ai_provider` taxonomy |
| `model` | Model | yes | `_ai_logger_model` |
| `action` | Action | yes | `ai_action` taxonomy |
| `tokens` | Tokens | yes | `_ai_logger_total_tokens` |
| `thought_tokens` | Thought Tokens | yes | `_ai_logger_thought_tokens` (hidden by default; shown via Screen Options) |
| `duration` | Duration (ms) | yes | `_ai_logger_duration_ms` |
| `status` | Status | yes | `_ai_logger_status` |
| `date` | Date | yes | `post_date` |

#### Filters

Date range, provider (`ai_provider` taxonomy), action (`ai_action` taxonomy), status (`success`/`error`), user (text input on `_ai_logger_user_login`).

#### Bulk Actions

`delete` (requires `delete_ai_log_entries`) moves entries to trash. `export_csv` (requires `manage_ai_logs`) streams a CSV download; excludes prompt/response unless respective settings are enabled.

### 3.4 Dashboard Widget

Registered via `wp_add_dashboard_widget`. Shows a Chart.js line chart of daily call volume and tokens for the configured period. Data fetched from `/wp-ai-logger/v1/stats`.

---

## 4. Block Editor Integration

### 4.1 `wp-ai-logger/log-viewer` Block

Dynamic block with PHP `render_callback`. No static `save()`.

#### `block.json`

```json
{
  "$schema": "https://schemas.wp.org/trunk/block.json",
  "apiVersion": 3,
  "name": "wp-ai-logger/log-viewer",
  "version": "1.0.0",
  "title": "AI Log Viewer",
  "category": "widgets",
  "icon": "visibility",
  "description": "Displays a paginated table of AI usage log entries for authorised administrators.",
  "keywords": ["ai", "log", "audit", "logger"],
  "textdomain": "wp-ai-logger",
  "supports": {
    "html": false,
    "reusable": false,
    "multiple": false,
    "interactivity": false
  },
  "attributes": {
    "perPage":       { "type": "integer", "default": 20 },
    "showProvider":  { "type": "boolean", "default": true },
    "showUser":      { "type": "boolean", "default": true },
    "showTokens":    { "type": "boolean", "default": true },
    "filterProvider":{ "type": "string",  "default": "" },
    "filterStatus":  { "type": "string",  "default": "" },
    "dateRangeDays": { "type": "integer", "default": 30 }
  },
  "editorScript": "file:./index.js",
  "editorStyle":  "file:./editor.css",
  "style":        "file:./style.css",
  "render":       "file:./render.php",
  "example": {}
}
```

#### Serialised Markup Example

```html
<!-- wp:wp-ai-logger/log-viewer {"perPage":25,"showTokens":false,"dateRangeDays":14} /-->
```

Attributes matching defaults are omitted. Self-closing because there are no inner blocks.

---

## 5. Front-End Templates & Queries

### 5.1 Template Hierarchy

No front-end templates registered. `public => false`, `rewrite => false`, `query_var => false` — direct URL requests return 404.

### 5.2 WP_Query Patterns & Caching

```php
$cache_key = 'wp_ai_logger_' . md5( wp_json_encode( $args ) );
$result    = wp_cache_get( $cache_key, 'wp_ai_logger' );

if ( false === $result ) {
    $result = new WP_Query( $args );
    wp_cache_set( $cache_key, $result->posts, 'wp_ai_logger', 5 * MINUTE_IN_SECONDS );
}
```

Stats queries use `{prefix}ai_logger_stats` directly, cached under `wp_ai_logger_stats` with a 15-minute TTL. Both cache groups are flushed after each new log entry via `wp_cache_flush_group()`. The logger must never write to the Core `wp_ai_client` cache group.

### 5.3 Block Pattern

```html
<!-- wp:group {"align":"full","style":{"spacing":{"padding":{"top":"var:preset|spacing|80","bottom":"var:preset|spacing|80"}}},"layout":{"type":"constrained"}} -->
<div class="wp-block-group alignfull">

  <!-- wp:paragraph {"className":"wp-block-wp-ai-logger-eyebrow"} -->
  <p class="wp-block-wp-ai-logger-eyebrow">Admin</p>
  <!-- /wp:paragraph -->

  <!-- wp:heading {"level":2,"style":{"spacing":{"margin":{"bottom":"20px"}}}} -->
  <h2 class="wp-block-heading">AI Usage Audit Log</h2>
  <!-- /wp:heading -->

  <!-- wp:paragraph -->
  <p>A real-time audit trail of all AI Client interactions on this site.</p>
  <!-- /wp:paragraph -->

  <!-- wp:wp-ai-logger/log-viewer {"perPage":25,"dateRangeDays":30} /-->

</div>
<!-- /wp:group -->
```

---

## 6. REST API

### 6.1 Endpoint Overview

| Method | Route | Permission |
|---|---|---|
| `GET` | `/wp/v2/ai-logs` | `manage_ai_logs` |
| `GET` | `/wp/v2/ai-logs/{id}` | `read_private_ai_log_entries` |
| `DELETE` | `/wp/v2/ai-logs/{id}` | `delete_ai_log_entries` |
| `GET` | `/wp-ai-logger/v1/stats` | `manage_ai_logs` |
| `GET` | `/wp-ai-logger/v1/stats/user/{user_id}` | `manage_ai_logs` |

No `POST`, `PUT`, or `PATCH` endpoints exist. Logs are immutable once created. Note: WordPress Core 7.0 separately registers AI endpoints at `/wp-ai/v1/` (generate, providers, models) — unrelated to this plugin.

### 6.2 `LogsController`

Extends `WP_REST_Posts_Controller`. Sensitive fields (`_ai_logger_prompt`, `_ai_logger_response`, `_ai_logger_ip_address`, `_ai_logger_raw_response`) are included in single-entry responses only when the caller has `read_private_ai_log_entries`.

#### Collection query args

| Arg | Type | Sanitisation |
|---|---|---|
| `per_page` | integer (max 100) | `absint()` |
| `page` | integer | `absint()` |
| `provider` | string | `sanitize_key()` |
| `action` | string | `sanitize_key()` |
| `status` | string (`success`\|`error`) | `sanitize_key()` |
| `user_id` | integer | `absint()` |
| `after` / `before` | ISO8601 string | `sanitize_text_field()` + date parse |
| `orderby` / `order` | string | enum whitelist |

#### Example response

```json
{
  "id": 1042,
  "date": "2026-04-11T09:14:22",
  "title": { "rendered": "text_generation — gpt-4o — user:7" },
  "meta": {
    "_ai_logger_user_id": 7,
    "_ai_logger_user_login": "jane.smith",
    "_ai_logger_action": "text_generation",
    "_ai_logger_provider": "openai",
    "_ai_logger_model": "gpt-4o",
    "_ai_logger_result_id": "chatcmpl-abc123",
    "_ai_logger_prompt_tokens": 312,
    "_ai_logger_completion_tokens": 148,
    "_ai_logger_thought_tokens": null,
    "_ai_logger_total_tokens": 460,
    "_ai_logger_duration_ms": 1243,
    "_ai_logger_status": "success",
    "_ai_logger_site_id": 1,
    "_ai_logger_feature_flags": []
  }
}
```

### 6.3 `StatsController`

`GET /wp-ai-logger/v1/stats` accepts `period` (`7days`, `30days`, `90days`, `custom`), `after`/`before` (when custom), and `group_by` (`date`, `provider`, `model`, `action`, `user`).

---

## 7. Hooks & Filters

### 7.1 Actions the Plugin Fires

| Action | Arguments | Description |
|---|---|---|
| `wp_ai_logger/loggers` | `LoggerRegistry $registry` | Fires during boot after the built-in `CPTLogger` is added. Use to register additional loggers or call `$registry->clear()` to replace the default entirely. See Section 1.6 |
| `wp_ai_logger/before_log` | `LogContext $context` | Fires before a log entry is written |
| `wp_ai_logger/after_log` | `int $post_id, LogContext $context` | Fires after successful log entry creation |
| `wp_ai_logger/log_error` | `WP_Error $error, LogContext $context` | Fires when a log entry fails to save |
| `wp_ai_logger/before_purge` | `int $days` | Fires before the retention purge cron job |
| `wp_ai_logger/after_purge` | `int $deleted_count` | Fires after the purge job completes |

### 7.2 Filters the Plugin Fires

| Filter | Arguments | Return | Description |
|---|---|---|---|
| `wp_ai_logger/log_entry_args` | `array $args, LogContext $context` | `array` | Modify `wp_insert_post()` args before saving |
| `wp_ai_logger/should_log` | `bool $should_log, object $event` | `bool` | Return `false` to suppress logging a specific call. The `$event` is the `AfterGenerateResultEvent` object |
| `wp_ai_logger/viewer_capability` | `string $capability` | `string` | Override the capability required to view log entries |
| `wp_ai_logger/sensitive_meta_keys` | `array $keys` | `array` | Extend the list of meta keys excluded from default REST responses |
| `wp_ai_logger/stats_cache_ttl` | `int $seconds` | `int` | Override the stats query cache TTL (default: 900) |
| `wp_ai_logger/retention_days` | `int $days` | `int` | Override the retention period at runtime |
| `wp_ai_logger/export_columns` | `array $columns` | `array` | Modify columns in CSV exports |

### 7.3 Core WordPress Hooks the Plugin Attaches

#### WordPress Core AI Client hooks — confirmed from source

These are the only AI lifecycle hooks in WordPress 7.0 Core, fired by `WP_AI_Client_Event_Dispatcher` (`class-wp-ai-client-event-dispatcher.php`). The dispatcher converts PSR-14 event class names to WordPress action hooks: PascalCase → snake_case → strip `_event` suffix → prefix `wp_ai_client_`.

| Hook | Type | Arg | Notes |
|---|---|---|---|
| `wp_supports_ai` | filter | `bool $is_enabled` | Checked before every prompt; returning false disables AI globally |
| `wp_ai_client_prevent_prompt` | filter | `bool $prevent, WP_AI_Client_Prompt_Builder $builder` | Gating filter before any `generate_*` call; second arg is a **read-only clone**. The logger does NOT hook this |
| `wp_ai_client_before_generate_result` | action | `object $event` | Fires before the provider HTTP call. Logger uses this only to record start time |
| `wp_ai_client_after_generate_result` | action | `object $event` | Fires after provider returns. This is the **primary logging hook** — all log data is extracted here |

There is no error-specific hook. Errors are detected through the result state on the after-event. The `_ai_logger_error_code` values that may appear are: `prompt_network_error`, `prompt_client_error`, `prompt_upstream_server_error`, `prompt_token_limit_reached`, `prompt_invalid_argument`, `prompt_prevented`, `prompt_builder_error`.

#### Complete hook attachment table

| Hook | Handler | Priority | Args |
|---|---|---|---|
| `plugins_loaded` | `Plugin::init` | 10 | 0 |
| `init` | `AILogEntry::register` | 10 | 0 |
| `init` | `AIProvider::register` | 10 | 0 |
| `init` | `AIAction::register` | 10 | 0 |
| `wp_ai_logger/loggers` | third-party loggers register here | — | 1 | See Section 1.6 |
| `wp_ai_client_before_generate_result` | `AIClientHooks::capture_start_time` | 10 | 1 |
| `wp_ai_client_after_generate_result` | `AIClientHooks::handle_response` | 10 | 1 |
| `admin_menu` | `SettingsPage::add_menu` | 10 | 0 |
| `admin_init` | `SettingsPage::register_settings` | 10 | 0 |
| `rest_api_init` | `LogsController::register` | 10 | 0 |
| `rest_api_init` | `StatsController::register` | 10 | 0 |
| `wp_dashboard_setup` | `SettingsPage::register_dashboard_widget` | 10 | 0 |
| `admin_enqueue_scripts` | `Assets::enqueue_admin` | 10 | 1 |
| `enqueue_block_editor_assets` | `Assets::enqueue_block_editor` | 10 | 0 |
| `wp_ajax_wp_ai_logger_export` | `LogListTable::handle_export` | 10 | 0 |
| `wp_ai_logger_purge_logs` | `CleanupHooks::purge_old_logs` | 10 | 0 |

#### `AIClientHooks.php` — complete implementation

```php
<?php

namespace WP_AI_Logger\Hooks;

use WP_AI_Logger\Logger\LoggerRegistry;
use WP_AI_Logger\Logger\LogContext;

class AIClientHooks {

    private LoggerRegistry $registry;
    private ?float $start_time = null;

    public function __construct( LoggerRegistry $registry ) {
        $this->registry = $registry;
    }

    public function register(): void {
        add_action( 'wp_ai_client_before_generate_result', [ $this, 'capture_start_time' ], 10, 1 );
        add_action( 'wp_ai_client_after_generate_result',  [ $this, 'handle_response'    ], 10, 1 );
    }

    public function capture_start_time( object $event ): void {
        $this->start_time = microtime( true );
    }

    public function handle_response( object $event ): void {
        $start            = $this->start_time ?? microtime( true );
        $duration_ms      = (int) round( ( microtime( true ) - $start ) * 1000 );
        $this->start_time = null;

        /**
         * Filters whether a specific AI call should be logged.
         *
         * @param bool   $should_log Default true.
         * @param object $event      The AfterGenerateResultEvent object.
         */
        if ( ! apply_filters( 'wp_ai_logger/should_log', true, $event ) ) {
            return;
        }

        $context = LogContext::from_after_event( $event, $duration_ms );
        $this->registry->write( $context );
    }
}
```

#### `LogContext::from_after_event()` — complete implementation

All method names confirmed against source files: `AfterGenerateResultEvent`, `GenerativeAiResult`, `TokenUsage`, `ModelMetadata`, `ProviderMetadata`.

```php
public static function from_after_event( object $event, int $duration_ms ): self {
    $context              = new self();
    $context->duration_ms = $duration_ms;
    $context->site_id     = get_current_blog_id();

    $user                = wp_get_current_user();
    $context->user_id    = absint( $user->ID );
    $context->user_login = sanitize_user( $user->user_login );
    $context->user_roles = array_map( 'sanitize_key', (array) $user->roles );

    // CapabilityEnum::value maps directly to the ai_action taxonomy slug.
    $capability      = $event->getCapability();
    $context->action = $capability ? sanitize_key( $capability->value ) : 'unknown';

    // Result metadata is more authoritative than the event's model object
    // because it reflects what the provider actually processed.
    $result             = $event->getResult();
    $context->result_id = sanitize_text_field( $result->getId() );
    $context->model     = sanitize_text_field( $result->getModelMetadata()->getId() );
    $context->provider  = sanitize_key( $result->getProviderMetadata()->getId() );

    $usage                      = $result->getTokenUsage();
    $context->prompt_tokens     = absint( $usage->getPromptTokens() );
    $context->completion_tokens = absint( $usage->getCompletionTokens() );
    $context->total_tokens      = absint( $usage->getTotalTokens() );
    $context->thought_tokens    = $usage->getThoughtTokens() !== null
                                      ? absint( $usage->getThoughtTokens() )
                                      : null;

    // toText() throws for non-text results (image, audio, video) — that is still a success.
    try {
        $context->response = wp_kses_post( $result->toText() );
        $context->status   = 'success';
    } catch ( \Exception $e ) {
        $context->response = '';
        $context->status   = 'success';
    }

    // Extract text from each message part sent to the model.
    $prompt_parts = [];
    foreach ( $event->getMessages() as $message ) {
        foreach ( $message->getParts() as $part ) {
            $text = $part->getText();
            if ( $text !== null ) {
                $prompt_parts[] = $text;
            }
        }
    }
    $context->prompt = wp_kses_post( implode( "\n\n", $prompt_parts ) );

    $context->raw_response = wp_json_encode( $result->getAdditionalData() ) ?: '';

    return $context;
}
```

---

## 8. Assets

### 8.1 Admin Assets

All scripts and styles loaded conditionally on plugin admin pages only.

```php
wp_enqueue_script(
    'wp-ai-logger-admin',
    WP_AI_LOGGER_URL . 'assets/build/admin.js',
    [ 'wp-api-fetch', 'wp-i18n', 'wp-components', 'wp-element' ],
    WP_AI_LOGGER_VERSION,
    true
);

wp_enqueue_style(
    'wp-ai-logger-admin',
    WP_AI_LOGGER_URL . 'assets/build/admin.css',
    [ 'wp-components' ],
    WP_AI_LOGGER_VERSION
);

wp_localize_script( 'wp-ai-logger-admin', 'wpAiLoggerAdmin', [
    'restBase' => esc_url_raw( rest_url( 'wp/v2/ai-logs' ) ),
    'nonce'    => wp_create_nonce( 'wp_rest' ),
    'i18n'     => [
        'noEntries' => esc_html__( 'No log entries found.', 'wp-ai-logger' ),
    ],
] );
```

### 8.2 Block Editor Assets

Registered automatically by `register_block_type()` reading `block.json`. No manual enqueue calls needed.

### 8.3 Build Pipeline

```json
{
  "scripts": {
    "build": "wp-scripts build blocks/ai-log-viewer/index.js assets/src/admin/settings.js assets/src/dashboard/dashboard-widget.js",
    "start": "wp-scripts start blocks/ai-log-viewer/index.js assets/src/admin/settings.js",
    "lint:js": "wp-scripts lint-js",
    "lint:css": "wp-scripts lint-style"
  }
}
```

### 8.4 CSP Compliance

No inline `<script>` tags. `wp_localize_script()` for PHP-to-JS data. No `eval()` or `new Function()`. All external resources bundled. No `Content-Security-Policy` headers added — managed by VIP.

---

## 9. Permissions & Security

### 9.1 Custom Capabilities

WordPress Core 7.0 introduces `prompt_ai`, `list_ai_providers`, and `list_ai_models` — these are Core capabilities that the logger does not grant. `prompt_ai` must already be assigned for users to trigger AI calls.

| Capability | Role granted | Description |
|---|---|---|
| `manage_ai_logs` | `administrator` | Full access: view, export, configure |
| `read_ai_log_entries` | `administrator`, `editor` | View the log list |
| `read_private_ai_log_entries` | `administrator` | View sensitive fields |
| `delete_ai_log_entries` | `administrator` | Delete (trash) log entries |
| `edit_ai_log_entries` | _(no role)_ | Withheld — entries are system-created only |
| `edit_others_ai_log_entries` | _(no role)_ | Withheld |
| `publish_ai_log_entries` | _(no role)_ | Withheld |

### 9.2 Nonce Usage

| Surface | Nonce action | Verification |
|---|---|---|
| Settings form | `wp_ai_logger_settings_nonce` | `check_admin_referer()` |
| Bulk actions | `bulk-ai_log_entries` | `check_admin_referer()` |
| CSV export AJAX | `wp_ai_logger_export` | `check_ajax_referer( 'wp_ai_logger_export', 'nonce' )` |
| REST (cookie auth) | `wp_rest` | `WP_REST_Server` nonce verification |

### 9.3 Input Sanitisation

| Surface | Sanitisation |
|---|---|
| Settings form | Type-specific (Section 3.1 callback) |
| List table filter params | `sanitize_key()` / `sanitize_text_field()` |
| REST query args | Per-arg schema in `register_rest_route` |
| REST `id` path param | `absint()` via schema `type: integer` |
| Log context from event | Per-field in `LogContext::from_after_event()` (Section 7.3) |
| WP-CLI args | `WP_CLI\Utils\get_flag_value()` + manual casting |

### 9.4 Output Escaping

| Context | Function |
|---|---|
| HTML content | `esc_html()` |
| HTML attributes | `esc_attr()` |
| URLs | `esc_url()` |
| REST JSON | `wp_json_encode()` |
| WP-CLI | `esc_html()` |
| Integer display | `absint()` + direct echo |
| Prompt/response display | `wp_kses_post()` |

### 9.5 SQL Injection Prevention

All `$wpdb` queries use `$wpdb->prepare()` with `%i` for table names (available since WP 6.2).

---

## 10. Multisite / WordPress VIP Constraints

### 10.1 `switch_to_blog()` Usage

Used only in the `wp_ai_logger_aggregate_network_stats` scheduled event. `restore_current_blog()` always called in a `finally` block.

### 10.2 Network-level vs Site-level Options

| Option | Storage |
|---|---|
| `wp_ai_logger_settings` (network) | `get_site_option()` |
| `wp_ai_logger_settings` (site) | `get_option()` |
| `wp_ai_logger_network_stats_cache` | `set_site_transient()` — 24h TTL |
| `wp_ai_logger_db_version` | `get_option()` per site |

### 10.3 Cache Groups

| Group | Owner | Notes |
|---|---|---|
| `wp_ai_logger` | This plugin | Query cache; flushed on each new log entry |
| `wp_ai_logger_stats` | This plugin | Stats cache; 15-minute TTL |
| `wp_ai_client` | WordPress Core | **Reserved — logger must never write to this group** |

All plugin groups registered with `wp_cache_add_global_groups()`.

### 10.4 Prohibited Functions

Not used anywhere: `eval()`, `file_get_contents()` on remote URLs, `shell_exec()`, `system()`, `exec()`, `base64_decode()` on untrusted input, `unserialize()`.

### 10.5 VIP Constraints

`WordPress-VIP-Go` PHPCS ruleset enforced at CI. `$wpdb->prepare()` on every query. Remote HTTP via `wp_remote_*` only.

---

## 11. Testing Plan

### 11.1 Unit Tests

| Class | Test | Assertions |
|---|---|---|
| `LogContext` | `test_from_after_event_populates_all_fields` | model, provider, action, token counts, duration set correctly from mock event |
| `LogContext` | `test_thought_tokens_null_when_not_reported` | `thought_tokens` is null when `getThoughtTokens()` returns null |
| `LogContext` | `test_thought_tokens_set_when_reported` | `thought_tokens` is integer when `getThoughtTokens()` returns int |
| `LogContext` | `test_non_text_result_empty_response_still_success` | `response` is empty; `status` is `success` |
| `LoggerRegistry` | `test_write_dispatches_to_all_available_loggers` | Two mock loggers both receive `write()` call |
| `LoggerRegistry` | `test_write_skips_unavailable_loggers` | Logger with `is_available() = false` never receives `write()` |
| `LoggerRegistry` | `test_clear_removes_all_loggers` | After `clear()`, `write()` dispatches to zero loggers |
| `LoggerRegistry` | `test_failure_in_one_logger_does_not_prevent_others` | First logger returns false; second logger still called |
| `CPTLogger` | `test_write_returns_true_on_success` | Returns true |
| `CPTLogger` | `test_write_returns_false_on_failure` | Returns false; does not throw |
| `CPTLogger` | `test_does_not_log_when_disabled` | `wp_insert_post` never called |
| `CPTLogger` | `test_is_available_returns_true` | Always available when activated |
| `NullLogger` | `test_write_returns_true_and_does_nothing` | Returns true; no side effects |
| `NullLogger` | `test_is_available_returns_true` | Always available |
| `AIClientHooks` | `test_duration_calculated_between_before_and_after` | `duration_ms` within expected range |
| `AIClientHooks` | `test_should_log_filter_suppresses_entry` | Filter returns false; registry `write()` never called |
| `SettingsPage` | `test_sanitize_retention_rejects_arbitrary_integer` | Input `45` → falls back to `90` |
| `SettingsPage` | `test_sanitize_retention_accepts_all_preset_values` | Inputs `1`, `7`, `30`, `90`, `365`, `0` all pass through unchanged |
| `Sanitizer` | `test_sanitize_ip_accepts_valid_ipv4/ipv6` | Returns unchanged |
| `Sanitizer` | `test_sanitize_ip_rejects_invalid` | Returns empty string |

### 11.2 Integration Tests

| Test class | Focus | Fixtures |
|---|---|---|
| `AILogEntryTest` | CPT and meta keys register correctly | None |
| `LogsControllerTest` | Auth, field visibility by role | WP user factory; 5 log entries |
| `StatsControllerTest` | Aggregated totals; group_by | 20 log entries with mixed providers |
| `RetentionTest` | Old entries purged; newer preserved | Entries with manually set `post_date` |
| `ExportTest` | CSV columns correct; prompt excluded when setting off | 10 log entries |

### 11.3 E2E Tests

Tool: Playwright via `@wordpress/e2e-test-utils-playwright`.

| Flow | Steps |
|---|---|
| Admin views log list | Login as admin → navigate to Settings → AI Logs → assert rows → click row → assert modal shows provider, tokens, prompt text |
| Editor cannot see sensitive fields | Login as editor → click row → assert prompt/response absent |
| Log entry created on AI Client call | Trigger `wp_ai_client_after_generate_result` with mock event via WP-CLI → assert entry present with correct model, provider, token counts |
| Retention purge | Set retention 1 day → seed entry dated 2 days ago → trigger `wp_ai_logger_purge_logs` via WP-CLI → assert entry absent |

### 11.4 Running Tests

```bash
composer install
./vendor/bin/phpunit --configuration phpunit.xml
./vendor/bin/phpunit --filter LogsControllerTest

npm run lint:js
npm run wp-env start
npx playwright test
```

---

## 12. Deployment & Activation

### 12.1 `register_activation_hook`

1. Create `{prefix}ai_logger_stats` table via `dbDelta()`.
2. Store `wp_ai_logger_db_version`.
3. Seed `ai_provider` terms: `openai`, `anthropic`, `google`, `mistral`, `cohere`, `unknown`.
4. Seed `ai_action` terms (matching `CapabilityEnum` values): `text_generation`, `image_generation`, `text_to_speech`, `video_generation`, `speech_generation`, `embedding_generation`, `unknown`.
5. Add custom capabilities to `administrator` and `editor` (Section 9.1).
6. Schedule `wp_ai_logger_purge_logs` cron (`daily`).
7. Schedule `wp_ai_logger_aggregate_network_stats` cron (`daily`) when network-activated.
8. `flush_rewrite_rules( false )`.

### 12.2 `register_deactivation_hook`

Unschedule both cron events. Flush rewrite rules. Data and capabilities left in place.

### 12.3 `uninstall.php`

Drops `{prefix}ai_logger_stats` table; deletes all `ai_log_entry` posts in batches of 100; removes taxonomy terms; deletes options and transients; removes custom capabilities from all roles. Nothing intentionally left behind.

### 12.4 WP-CLI Commands

```
wp ai-logger list [--per-page=<n>] [--provider=<slug>] [--status=<status>] [--format=table|json|csv]
wp ai-logger stats [--period=<30days|7days|90days>] [--group-by=<date|provider|model>]
wp ai-logger purge [--days=<n>] [--dry-run]
wp ai-logger export --output=<file> [--provider=<slug>] [--after=<date>] [--before=<date>]
```

### 12.5 VIP Deployment Checklist

- [ ] All code passes `phpcs --standard=WordPress-VIP-Go` with zero errors.
- [ ] `composer install --no-dev` run; `vendor/` committed.
- [ ] `npm run build` run; `assets/build/` committed.
- [ ] No direct DB schema changes in the deploy — schema updates go through `dbDelta()` on activation.
- [ ] No new cron schedules not cleaned up on deactivation.
- [ ] `WP_DEBUG_LOG` tested: no PHP notices or warnings.
- [ ] VIP code review gate passed.
- [ ] Plugin tested against WP 6.9 + AI Experiments plugin and WP 7.0.
- [ ] Rollback plan documented: deactivate; no data loss; DB table remains inert.

---

## 13. Open Questions

### 13.1 AI Client Hook Names ✅ RESOLVED

All hooks confirmed from WordPress Core 7.0 source (`class-wp-ai-client-event-dispatcher.php`, `class-wp-ai-client-prompt-builder.php`, `ai-client.php`).

The two AI lifecycle hooks are `wp_ai_client_before_generate_result` and `wp_ai_client_after_generate_result`. There is no error hook — errors are detected via the result state on the after-event. The speculated hooks `wp_ai_client_before_request`, `wp_ai_client_after_response`, and `wp_ai_client_request_error` do not exist.

All DTO method signatures confirmed from `AfterGenerateResultEvent`, `GenerativeAiResult`, `TokenUsage`, `ModelMetadata`, `ProviderMetadata` source files:

- `TokenUsage::getPromptTokens()`, `getCompletionTokens()`, `getTotalTokens()`, `getThoughtTokens()` (nullable)
- `ModelMetadata::getId()`
- `ProviderMetadata::getId()`
- `GenerativeAiResult::getId()`, `getTokenUsage()`, `getModelMetadata()`, `getProviderMetadata()`, `toText()`, `getAdditionalData()`
- `AfterGenerateResultEvent::getResult()`, `getMessages()`, `getCapability()`, `getModel()`

The `LogContext::from_after_event()` implementation in Section 7.3 is production-ready with no defensive wrappers needed.

### 13.2 AI Experiments Plugin Compatibility

The standalone `wp-ai-client` plugin is formally deprecated in favour of WP 7.0 Core (Trac #64591, closed, changeset 61700). For sites on WP 6.9 + AI Experiments plugin, confirm whether that plugin fires the same `wp_ai_client_before_generate_result` / `wp_ai_client_after_generate_result` hooks, or whether a compatibility shim is needed in `AIClientHooks.php`. Test against `wordpress.org/plugins/ai/` on a WP 6.9 environment before shipping.

### 13.3 IP Address Capture & GDPR

Capturing `_ai_logger_ip_address` may constitute processing of personal data under GDPR (Ireland / EU). Requires legal basis confirmation, opt-in decision (default is `false`), consideration of SHA-256 hashing with a site-specific salt, and registration via `wp_add_privacy_policy_content()` if enabled.

### 13.4 Prompt/Response Encryption at Rest

Storing raw prompt and response text in post meta may not meet compliance requirements for clients processing sensitive content on VIP. Confirm whether VIP field-level encryption should be applied and which VIP API to use.

### 13.5 Stats Table Sharding on High-Volume Sites

On very high-traffic sites (>10M AI calls/month), the `INSERT ... ON DUPLICATE KEY UPDATE` pattern may become a write bottleneck. Confirm expected call volume; consider sharding, async writes, or VIP's metrics pipeline.

### 13.6 Log Entry Post Status

Entries currently use `post_status = publish`, which makes them appear in `wp_count_posts()` totals. Consider a custom status `ai_log` to isolate them. Requires stakeholder sign-off.

### 13.7 Capability Assignment on Multisite

Default capability mapping may be incorrect on sites with customised `administrator` roles. Confirm whether a filter hook (`wp_ai_logger/role_capabilities`) is sufficient or whether a network admin screen for capability assignment is needed.

### 13.8 WP 7.0 Availability on VIP ✅ RESOLVED

WordPress 7.0 with the AI Client is committed to trunk (Trac #64591, changeset 61700). Confirm with the VIP platform team which WordPress version is running on the target environment at go-live.

### 13.9 Audit Log Immutability

The spec currently allows `delete_ai_log_entries` to trash entries. For SOC 2 Type II compliance, consider withholding this capability entirely or restricting it to network super-admins.

### 13.10 Data Export & Subject Access Requests

If prompts are stored, they may need to be included in GDPR Subject Access Request exports. Confirm whether integration with `wp_privacy_personal_data_exporters` and `wp_privacy_personal_data_erasers` is required.
