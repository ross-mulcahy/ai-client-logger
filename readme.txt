=== AI Client Logger ===
Contributors: mulcahyross
Tags: ai, ai-client, logging, audit, monitoring
Requires at least: 6.9
Tested up to: 7.0
Requires PHP: 8.1
Stable tag: 1.0.6
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Logs WordPress AI Client interactions with full metadata, token usage tracking, and audit trail.

== Description ==

AI Client Logger automatically captures every AI Client call made through WordPress's built-in AI integration, storing comprehensive metadata including provider, model, token usage, duration, and status.

Features include:

* Automatic logging of all AI Client interactions
* Admin settings page with configurable retention and privacy controls
* Filterable log viewer with CSV export
* REST API endpoints for programmatic access
* WP-CLI commands for log management
* Dashboard widget with usage charts
* Extensible logger architecture for custom destinations
* Privacy policy guidance for site owners

== Frequently Asked Questions ==

= Does this plugin collect personal data? =

AI Client Logger can store usernames, prompts, responses, and optionally IP addresses as part of each log entry. IP address logging is disabled by default, and you can disable prompt/response logging from the settings screen.

= Does AI Client Logger contact external services? =

No. AI Client Logger records AI Client interactions inside WordPress and does not send log data to external servers. If your AI Client setup uses third-party AI providers, review that provider's terms and privacy documentation separately.

= Can I submit the exact repository contents to WordPress.org? =

No. Your release zip should include the plugin runtime files only. Development-only files such as `node_modules`, `tests`, and project notes should be excluded from the submission package.

= Where is the source code maintained? =

The source repository is https://github.com/ross-mulcahy/ai-client-logger. Build instructions are maintained in the repository README.

== Installation ==

1. Upload the `ai-client-logger` directory to `/wp-content/plugins/`
2. Activate the plugin through the 'Plugins' menu in WordPress
3. Configure settings under Settings > AI Logger

== Changelog ==

= 1.0.6 =
* Rename the submitted plugin identity and package slug to avoid restricted trademark terms.
* Remove manual textdomain loading for WordPress.org-hosted translations.
* Make direct database queries easier for static analysis to verify.

= 1.0.5 =
* Tighten WordPress.org release packaging exclusions.
* Document bundled Chart.js licensing notice.
* Clarify external-service behavior and simplify directory tags.

= 1.0.4 =
* Update plugin metadata and documentation links to point to the public GitHub repository.

= 1.0.3 =
* Restore dashboard widget data when aggregate stats are unavailable by falling back to saved AI log entries.
* Move the AI Logs screen from Settings to Tools.
* Recheck and create the stats table before writing new aggregate rows.

= 1.0.2 =
* Avoid VIP/HyperDB missing-table warnings during first activation by creating the stats table before running dbDelta upgrade checks.

= 1.0.1 =
* Submission-readiness, multisite lifecycle, and logging hardening fixes.

= 1.0.0 =
* Initial release
