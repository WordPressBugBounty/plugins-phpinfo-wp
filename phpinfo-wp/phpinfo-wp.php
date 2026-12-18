<?php
/*
Plugin Name: phpinfo() WP
Plugin URI:  https://phpinfowp.com
Description: WordPress server health audit - PHP EOL timeline, config grader, security headers, SSL monitor, OPcache, error log, audit reports for clients. Free phpinfo viewer & .htaccess editor included.
Version:     8.0.11
Requires PHP: 7.3
Author:      Exeebit
Author URI:  https://phpinfowp.com
License:     GPLv3
License URI:  https://www.gnu.org/licenses/gpl-3.0.html
Text Domain: phpinfo-wp
Domain Path: /languages
*/

defined('ABSPATH') or die('Unauthorized Access');

define('PHPINFOWP_VERSION', '8.0.11');
define('PHPINFOWP_DIR',     plugin_dir_path(__FILE__));
define('PHPINFOWP_URL',     plugin_dir_url(__FILE__));
define('PHPINFOWP_SLUG_PREFIX', 'piwp');
// Runtime Engine Safety Gate: halt before loading modern PHP 7.3+ class files
if (version_compare(PHP_VERSION, '7.3', '<')) {
    add_action('admin_notices', function() {
        echo '<div class="notice notice-error"><p>' .
            sprintf(esc_html__('phpinfo() WP requires PHP 7.3 or higher. Your server is running PHP %s.', 'phpinfo-wp'), esc_html(PHP_VERSION)) .
            '</p></div>';
    });
    return;
}

require_once PHPINFOWP_DIR . 'includes/class-license.php';
require_once PHPINFOWP_DIR . 'includes/class-eol.php';
require_once PHPINFOWP_DIR . 'includes/class-cve-audit.php';
require_once PHPINFOWP_DIR . 'includes/class-security-headers.php';
require_once PHPINFOWP_DIR . 'includes/class-snapshots.php';
require_once PHPINFOWP_DIR . 'includes/class-error-log.php';
require_once PHPINFOWP_DIR . 'includes/class-opcache.php';
require_once PHPINFOWP_DIR . 'includes/class-object-cache.php';
require_once PHPINFOWP_DIR . 'includes/class-config-grader.php';
require_once PHPINFOWP_DIR . 'includes/class-alerts.php';
require_once PHPINFOWP_DIR . 'includes/class-ssl.php';
require_once PHPINFOWP_DIR . 'includes/class-site-health.php';
require_once PHPINFOWP_DIR . 'includes/class-compat.php';
require_once PHPINFOWP_DIR . 'includes/class-update-audit.php';
require_once PHPINFOWP_DIR . 'includes/class-update-guard.php';
require_once PHPINFOWP_DIR . 'includes/class-update-history.php';
require_once PHPINFOWP_DIR . 'includes/class-db-health.php';
require_once PHPINFOWP_DIR . 'includes/class-cron-monitor.php';
require_once PHPINFOWP_DIR . 'includes/class-mail-check.php';
require_once PHPINFOWP_DIR . 'includes/class-report.php';
require_once PHPINFOWP_DIR . 'includes/class-network.php';
require_once PHPINFOWP_DIR . 'includes/class-cli.php';
require_once PHPINFOWP_DIR . 'includes/class-admin-bar.php';
require_once PHPINFOWP_DIR . 'includes/class-admin-nav.php';
require_once PHPINFOWP_DIR . 'includes/class-safemode.php';
require_once PHPINFOWP_DIR . 'includes/class-config-grader-fixer.php';
require_once PHPINFOWP_DIR . 'includes/class-abilities.php';
require_once PHPINFOWP_DIR . 'includes/class-ai-explain.php';
require_once PHPINFOWP_DIR . 'includes/class-upgrade-notice.php';
require_once PHPINFOWP_DIR . 'includes/class-deactivate-modal.php';
require_once PHPINFOWP_DIR . 'includes/class-api-monitor.php';
require_once PHPINFOWP_DIR . 'includes/class-permissions.php';
require_once PHPINFOWP_DIR . 'includes/class-whats-new-notice.php';
require_once PHPINFOWP_DIR . 'includes/class-activity-log.php';
require_once PHPINFOWP_DIR . 'includes/class-background-scan.php';
require_once PHPINFOWP_DIR . 'includes/fn-feature-lock.php';

if (!class_exists('Phpinfo_wp')):

class Phpinfo_wp {

    public function register(): void {
        Phpinfo_WP_Activity_Log::init();
        Phpinfo_WP_Background_Scan::init();
        add_action('admin_menu',                  [$this, 'add_admin_pages']);
        add_action('admin_bar_menu',              [$this, 'admin_bar_indicator'], 100);
        add_action('admin_enqueue_scripts',       [$this, 'enqueue']);
        add_action('admin_notices',               [$this, 'eol_admin_notice']);
        add_action('wp_dashboard_setup',          [$this, 'register_dashboard_widget'], 999);
        add_action('phpinfowp_license_ping',      ['Phpinfo_WP_License', 'cron_ping']);
        add_action('phpinfowp_license_ping_async',['Phpinfo_WP_License', 'cron_ping']);
        add_action('wp_ajax_phpinfowp_activate_license',   ['Phpinfo_WP_License', 'ajax_activate']);
        add_action('wp_ajax_phpinfowp_deactivate_license', ['Phpinfo_WP_License', 'ajax_deactivate']);
        add_action('wp_ajax_phpinfowp_dismiss_server_bottleneck', ['Phpinfo_WP_Config_Grader', 'ajax_dismiss_bottleneck']);
        add_action('wp_ajax_phpinfowp_dismiss_autofix_notice',    ['Phpinfo_WP_Config_Grader_Fixer', 'ajax_dismiss_notice']);
        add_action('phpinfowp_weekly_maintenance',['Phpinfo_WP_Alerts', 'cron_weekly']);
        add_action('phpinfowp_daily_monitoring',  ['Phpinfo_WP_Alerts', 'cron_daily']);
        add_filter('clean_url',                   [$this, 'script_async'], 11, 1);
        add_filter('plugin_row_meta',             [$this, 'meta'], 10, 2);
        add_filter('plugin_action_links',         [$this, 'action_links'], 10, 2);
        add_filter('admin_body_class',            [$this, 'admin_body_class']);
        // When viewing a leaf page (e.g. Config Grader), highlight its group
        // (Audit) in the WP submenu - the actual leaf <li> is CSS-hidden, so
        // without this nothing in the submenu appears active.
        add_filter('submenu_file',                [$this, 'fix_submenu_file']);
        // hovering Audit/Tools/Reports reveals all their leaf pages. Loaded
        // on every admin page because users hover from anywhere in admin.
        add_action('admin_footer',                [$this, 'render_sidebar_flyouts']);
        // Leaf-hiding CSS must load early (not in admin_footer) because WP 7.0
        // View Transitions can skip footer scripts on cross-doc navigations.
        add_action('admin_enqueue_scripts',       [$this, 'enqueue_sidebar_css']);
        // Suppress 3rd-party notices on our admin screens
        add_action('in_admin_header',             [$this, 'clean_third_party_notices'], 1);
        add_action('admin_print_styles',          [$this, 'clean_third_party_notices'], 1);
        // Topbar (logo + page title + CTA) above every plugin page.
        add_action('in_admin_header',             [$this, 'render_topbar']);
        Phpinfo_WP_Site_Health::register();
        Phpinfo_WP_Network::register();
        Phpinfo_WP_Safemode::register();
        Phpinfo_WP_Compat::register();
        Phpinfo_WP_Update_Audit::register();
        Phpinfo_WP_Update_Guard::register();
        Phpinfo_WP_Update_History::register();
        Phpinfo_WP_Abilities::register();
        Phpinfo_WP_AI_Explain::register();
        Phpinfo_WP_Upgrade_Notice::register();
        Phpinfo_WP_Deactivate_Modal::register();
        Phpinfo_WP_API_Monitor::register();
        Phpinfo_WP_Permissions::register();
        Phpinfo_WP_Security_Headers::register();
        Phpinfo_WP_SSL::register();
        Phpinfo_WP_DB_Health::register();
        Phpinfo_WP_Mail_Check::register();
        Phpinfo_WP_Report::register();
        Phpinfo_WP_Whats_New_Notice::register();
        Phpinfo_WP_CVE_Audit::register();

        // Auto-render the tab bar above every grouped page (priority 5 so
        // it sits at the top of the .wrap before any other admin notices).
        add_action('admin_notices', ['Phpinfo_WP_Admin_Nav', 'auto_render'], 5);

        Phpinfo_WP_Admin_Bar::init();
        if (is_admin()) {
            register_shutdown_function(['Phpinfo_WP_Admin_Bar', 'record_memory_peak']);
        }
        add_action('init', [$this, 'load_textdomain']);
        add_action('admin_init', [$this, 'admin_init_migrations']);
        add_action('admin_init', [$this, 'redirect_group_landings']);
        add_action('admin_init', [$this, 'maybe_redirect_on_activation']);
        add_filter('admin_footer_text', [$this, 'custom_admin_footer_text']);
        add_action('in_plugin_update_message-' . plugin_basename(__FILE__), [$this, 'show_update_notice'], 10, 2);
    }

    public function redirect_group_landings(): void {
        if (!is_admin()) return;
        $page = sanitize_key($_GET['page'] ?? '');

        // ── Legacy slug shim (pre-rename backward compat) ──────────────────
        // Old slugs contained "phpinfo" and were blocked by 8G/BBQ/ModSec WAFs.
        // Silently redirect any saved bookmark or admin-bar link to the new slug.
        $legacy = [
            'phpinfo-wp'               => 'piwp',
            'phpinfowp-performance'    => 'piwp-performance',
            'phpinfowp-audit'          => 'piwp-audit',
            'phpinfowp-tools'          => 'piwp-tools',
            'phpinfowp-reports'        => 'piwp-reports',
            'phpinfowp-license'        => 'piwp-license',
            'phpinfowp-support'        => 'piwp-support',
            'phpinfowp-config-grader'  => 'piwp-config-grader',
            'phpinfowp-eol'            => 'piwp-eol',
            'phpinfowp-compat'         => 'piwp-compat',
            'phpinfowp-update-audit'   => 'piwp-update-audit',
            'phpinfowp-security-headers' => 'piwp-security-headers',
            'phpinfowp-ssl'            => 'piwp-ssl',
            'phpinfowp-opcache'        => 'piwp-opcache',
            'phpinfowp-object-cache'   => 'piwp-object-cache',
            'phpinfowp-db-health'      => 'piwp-db-health',
            'phpinfowp-api-monitor'    => 'piwp-api-monitor',
            'phpinfowp-permissions'    => 'piwp-permissions',
            'phpinfowp-htaccess'       => 'piwp-htaccess',
            'phpinfowp-safemode'       => 'piwp-safemode',
            'phpinfowp-viewer'         => 'piwp-viewer',
            'phpinfowp-extensions'     => 'piwp-extensions',
            'phpinfowp-info'           => 'piwp-info',
            'phpinfowp-snapshots'      => 'piwp-snapshots',
            'phpinfowp-cron'           => 'piwp-cron',
            'phpinfowp-mail'           => 'piwp-mail',
            'phpinfowp-error-log'      => 'piwp-error-log',
            'phpinfowp-log'            => 'piwp-log',
            'phpinfowp-report'         => 'piwp-report',
            'phpinfowp-alerts'         => 'piwp-alerts',
            'phpinfowp-network'        => 'piwp-network',  // Multisite network admin
        ];
        if (isset($legacy[$page])) {
            wp_safe_redirect(admin_url('admin.php?page=' . $legacy[$page]));
            exit;
        }

        // ── Group-landing redirects (group slug → first real tab) ───────────
        $redirects = [
            'piwp-performance' => 'piwp-config-grader',
            'piwp-audit'       => 'piwp-eol',
            'piwp-tools'       => 'piwp-viewer',
            'piwp-reports'     => 'piwp-log',
        ];
        if (isset($redirects[$page])) {
            wp_safe_redirect(admin_url('admin.php?page=' . $redirects[$page]));
            exit;
        }
    }

    public function maybe_redirect_on_activation(): void {
        if (!get_transient('phpinfowp_activation_redirect')) {
            return;
        }

        delete_transient('phpinfowp_activation_redirect');

        // Guardrails: Never redirect on bulk actions, CLI, cron, AJAX, or multisite network activations
        if (
            !is_admin() ||
            !current_user_can('manage_options') ||
            wp_doing_ajax() ||
            wp_doing_cron() ||
            (defined('WP_CLI') && WP_CLI) ||
            isset($_GET['activate-multi'])
        ) {
            return;
        }

        wp_safe_redirect(admin_url('admin.php?page=piwp'));
        exit;
    }


    public function load_textdomain(): void {
        load_plugin_textdomain('phpinfo-wp', false, dirname(plugin_basename(__FILE__)) . '/languages');
    }

    public function admin_init_migrations(): void {
        $b = get_option('phpinfowp_report_branding');
        if (is_array($b) && isset($b['tagline']) && $b['tagline'] === 'Yearly Report') {
            $b['tagline'] = 'Server Health Audit';
            update_option('phpinfowp_report_branding', $b);
        }
    }

    public function show_update_notice(array $plugin_data, object $response): void {
        echo '<style>.update-message p:empty, .update-message p:empty:before, .piwp-update-notice *::before { display: none !important; content: none !important; }</style>';
        echo '<span class="piwp-update-notice" style="display: block; margin-top: 10px; padding: 12px 14px; background: #f6f9fc; border-left: 4px solid #777BB3; font-size: 13px; color: #2c3338; border-radius: 0 4px 4px 0; box-shadow: 0 1px 2px rgba(0,0,0,0.03);">';
        echo '<span style="display: block; margin: 0 0 6px; font-weight: 600; color: #1d2327;">';
        echo '✨ ' . esc_html__('What’s new in this release:', 'phpinfo-wp');
        echo '</span>';
        echo '<span style="display: block; margin: 0 0 8px; color: #475569; line-height: 1.45;">';
        echo esc_html__('Live Server Overview Dashboard to monitor peak memory and stop silent slowdowns, Update Guard to catch plugin conflict risks before you update, smart PHP 8.4 compatibility checks, and instant 1-Click server optimizations with automatic rollback safety.', 'phpinfo-wp');
        echo '</span>';
        echo '<span style="display: block; margin: 0; font-size: 12px; color: #64748b; font-style: italic;">';
        echo esc_html__('💡 Safe & Seamless: Tested for 100% backward compatibility with WordPress 7.1+. As a standard best practice, keeping a fresh backup ensures total peace of mind.', 'phpinfo-wp');
        echo '</span>';
        echo '</span>';
    }

    public function add_admin_pages(): void {
        // Top-level: opens the Dashboard storefront. The old top-level slug
        // 'phpinfo-wp' (plugin file name) is kept for SEO + backward compatibility,
        // but now lands on Dashboard instead of phpinfo() output.
        add_menu_page(
            'phpinfo() WP', 'phpinfo() WP', 'manage_options',
            'piwp', [$this, 'view_dashboard'],
            self::menu_icon(), 99
        );

        // The 5 VISIBLE sidebar items. Everything else is registered below
        // as a hidden submenu so direct ?page=X links still resolve.
        add_submenu_page('piwp', 'Dashboard', 'Dashboard',
            'manage_options', 'piwp', [$this, 'view_dashboard']);

        add_submenu_page('piwp', 'Performance', 'Performance',
            'manage_options', 'piwp-performance', [$this, 'view_performance_group']);

        add_submenu_page('piwp', 'Security & Core', 'Security & Core',
            'manage_options', 'piwp-audit', [$this, 'view_audit_group']);

        add_submenu_page('piwp', 'Tools', 'Tools',
            'manage_options', 'piwp-tools', [$this, 'view_tools_group']);

        add_submenu_page('piwp', 'Reports', 'Reports',
            'manage_options', 'piwp-reports', [$this, 'view_reports_group']);

        add_submenu_page('piwp', 'License', 'License',
            'manage_options', 'piwp-license', [$this, 'view_license']);

        add_submenu_page('piwp', 'Support', 'Support',
            'manage_options', 'piwp-support', [$this, 'view_support']);

        // Hidden registrations - these slugs work as direct URLs (admin bar,
        // dashboard widget, admin notices) but never appear in the sidebar.
        // Passing null as the parent is the WP-canonical way to register a
        // hidden admin page (supported since WP 5.3): the page is registered
        // in $_registered_pages and the action hook is bound, but it isn't
        // appended to $submenu so it never clutters the sidebar.
        $hidden = [
            // Audit group
            ['piwp-config-grader',     'Config Grader',     'view_config_grader'],
            ['piwp-eol',               'PHP EOL',           'view_eol'],
            ['piwp-cve',               'Vulnerability Scanner','view_cve_audit'],
            ['piwp-compat',            'PHP Compatibility', 'view_compat'],
            ['piwp-update-audit',      'Update Guard',      'view_update_audit'],
            ['piwp-security-headers',  'Security Headers',  'view_security_headers'],
            ['piwp-ssl',               'SSL Monitor',       'view_ssl'],
            ['piwp-opcache',           'OPcache',           'view_opcache'],
            ['piwp-object-cache',      'Object Cache',      'view_object_cache'],
            ['piwp-db-health',         'Database Health',   'view_db_health'],
            ['piwp-api-monitor',       'API Monitor',       'view_api_monitor'],
            ['piwp-permissions',       'Permissions Audit', 'view_permissions'],
            // Tools group
            ['piwp-htaccess',          'PHP Config',        'view_htaccess'],
            ['piwp-safemode',          'Troubleshooting',   'view_safemode'],
            ['piwp-viewer',            'phpinfo() Viewer',  'view_phpinfo'],
            ['piwp-extensions',        'Extensions',        'view_extensions'],
            ['piwp-info',              'Basic Info',        'view_info'],
            ['piwp-snapshots',         'Config Snapshots',  'view_snapshots'],
            ['piwp-cron',              'WP Cron Monitor',   'view_cron'],
            ['piwp-mail',              'Mail',              'view_mail'],
            ['piwp-error-log',         'Error Log',         'view_error_log'],
            // Reports group
            ['piwp-log',               'Operations Log',    'view_log'],
            ['piwp-admin-log',         'Admin Log',         'view_admin_log'],
            ['piwp-report',            'Audit Report',      'view_report'],
            ['piwp-alerts',            'Alerts',            'view_alerts'],
            // Documentation fallback redirect
            ['piwp-docs',              'Documentation',     'redirect_docs'],
        ];
        // Register every leaf page as a real child of phpinfo-wp so WP
        // natively highlights the toplevel + its submenu on every leaf
        // (parent_file/submenu_file filters were unreliable here). We hide
        // the extra <li>s from the visible sidebar via JS in render_sidebar_flyouts
        // - only the 5 grouped items above stay visible.
        foreach ($hidden as [$slug, $title, $cb]) {
            add_submenu_page('piwp', $title, $title, 'manage_options', $slug, [$this, $cb]);
        }
    }

    // --- Top-level + group routers ---
    public function view_dashboard(): void     { require PHPINFOWP_DIR . 'views/dashboard.php'; }
    public function view_performance_group(): void { Phpinfo_WP_Admin_Nav::render_group('performance'); }
    public function view_audit_group(): void   { Phpinfo_WP_Admin_Nav::render_group('audit'); }
    public function view_tools_group(): void   { Phpinfo_WP_Admin_Nav::render_group('tools'); }
    public function view_reports_group(): void { Phpinfo_WP_Admin_Nav::render_group('reports'); }

    // --- Free views ---
    public function view_phpinfo(): void  { self::thankyou(); require PHPINFOWP_DIR . 'views/phpinfo.php'; }
    public function view_htaccess(): void { require PHPINFOWP_DIR . 'views/htaccess.php'; }
    public function view_extensions(): void { require PHPINFOWP_DIR . 'views/extension.php'; }
    public function view_info(): void     { require PHPINFOWP_DIR . 'views/info.php'; }
    public function view_log(): void      { require PHPINFOWP_DIR . 'views/log.php'; }
    public function view_admin_log(): void { require PHPINFOWP_DIR . 'views/admin-log.php'; }
    public function view_safemode(): void { require PHPINFOWP_DIR . 'views/safemode.php'; }

    // --- Pro views ---
    public function view_eol(): void             { require PHPINFOWP_DIR . 'views/pro/eol.php'; }
    public function view_cve_audit(): void       { require PHPINFOWP_DIR . 'views/pro/cve-audit.php'; }
    public function view_security_headers(): void{ require PHPINFOWP_DIR . 'views/pro/security-headers.php'; }
    public function view_snapshots(): void       { require PHPINFOWP_DIR . 'views/pro/snapshots.php'; }
    public function view_error_log(): void       { require PHPINFOWP_DIR . 'views/pro/error-log.php'; }
    public function view_opcache(): void         { require PHPINFOWP_DIR . 'views/pro/opcache.php'; }
    public function view_object_cache(): void    { require PHPINFOWP_DIR . 'views/pro/object-cache.php'; }
    public function view_config_grader(): void   { require PHPINFOWP_DIR . 'views/pro/config-grader.php'; }
    public function view_alerts(): void          { require PHPINFOWP_DIR . 'views/pro/alerts.php'; }
    public function view_ssl(): void             { require PHPINFOWP_DIR . 'views/pro/ssl.php'; }
    public function view_compat(): void          { require PHPINFOWP_DIR . 'views/pro/compat.php'; }
    public function view_update_audit(): void    { require PHPINFOWP_DIR . 'views/pro/update-audit.php'; }
    public function view_db_health(): void       { require PHPINFOWP_DIR . 'views/pro/db-health.php'; }
    public function view_cron(): void            { require PHPINFOWP_DIR . 'views/pro/cron.php'; }
    public function view_mail(): void            { require PHPINFOWP_DIR . 'views/pro/mail.php'; }
    public function view_report(): void          { require PHPINFOWP_DIR . 'views/pro/report.php'; }
    public function view_license(): void         { require PHPINFOWP_DIR . 'views/pro/license.php'; }
    public function view_api_monitor(): void     { require PHPINFOWP_DIR . 'views/pro/api-monitor.php'; }
    public function view_permissions(): void     { require PHPINFOWP_DIR . 'views/pro/permissions.php'; }
    public function view_support(): void         { require PHPINFOWP_DIR . 'views/pro/support.php'; }
    public function redirect_docs(): void        { wp_redirect('https://phpinfowp.com/docs'); exit; }

    public function admin_bar_indicator(WP_Admin_Bar $bar): void {
        Phpinfo_WP_Admin_Bar::render($bar);
    }

    public function register_dashboard_widget(): void {
        wp_add_dashboard_widget(
            'phpinfowp_health',
            'PHP Health · phpinfo() WP',
            [$this, 'render_dashboard_widget'],
            null,
            null,
            'normal',
            'high'
        );

        // Position the widget as #1 at the top of the dashboard.
        // 1. Array order in $wp_meta_boxes (for default/unset dashboard layouts).
        global $wp_meta_boxes;
        if (isset($wp_meta_boxes['dashboard']['normal']['high']['phpinfowp_health'])) {
            $ours = ['phpinfowp_health' => $wp_meta_boxes['dashboard']['normal']['high']['phpinfowp_health']];
            unset($wp_meta_boxes['dashboard']['normal']['high']['phpinfowp_health']);
            $wp_meta_boxes['dashboard']['normal']['high'] = $ours + $wp_meta_boxes['dashboard']['normal']['high'];
        }

        // 2. Force it first once in the user's saved meta-box-order so it appears at
        // the very top even if the user had previously rearranged their dashboard.
        // After this initial placement, the user is free to drag & drop reorganize it.
        $user_id = get_current_user_id();
        if ($user_id && !get_user_meta($user_id, 'phpinfowp_dashboard_widget_forced', true)) {
            $order = get_user_option('meta-box-order_dashboard', $user_id);
            if (is_array($order)) {
                // Strip from all columns to avoid duplicate IDs
                foreach ($order as $col => $items) {
                    if (is_string($items)) {
                        $list = array_filter(array_map('trim', explode(',', $items)));
                        $list = array_values(array_diff($list, ['phpinfowp_health']));
                        $order[$col] = implode(',', $list);
                    } elseif (is_array($items)) {
                        $order[$col] = array_values(array_diff($items, ['phpinfowp_health']));
                    }
                }
                // Prepend to the normal column
                if (isset($order['normal'])) {
                    if (is_string($order['normal'])) {
                        $normal = array_filter(array_map('trim', explode(',', $order['normal'])));
                        array_unshift($normal, 'phpinfowp_health');
                        $order['normal'] = implode(',', $normal);
                    } elseif (is_array($order['normal'])) {
                        array_unshift($order['normal'], 'phpinfowp_health');
                    }
                } else {
                    $order['normal'] = 'phpinfowp_health';
                }
                update_user_option($user_id, 'meta-box-order_dashboard', $order, true);
            }

            // Ensure the widget is visible (not hidden in Screen Options)
            $hidden = get_user_option('metaboxhidden_dashboard', $user_id);
            if (is_array($hidden) && in_array('phpinfowp_health', $hidden, true)) {
                $hidden = array_values(array_diff($hidden, ['phpinfowp_health']));
                update_user_option($user_id, 'metaboxhidden_dashboard', $hidden, true);
            }

            // Mark as forced so user's subsequent manual reorganizations are preserved
            update_user_meta($user_id, 'phpinfowp_dashboard_widget_forced', 1);
        }
    }

    public function render_dashboard_widget(): void {
        $eol    = Phpinfo_WP_EOL::status();
        $is_pro = Phpinfo_WP_License::is_valid();

        switch ($eol['status']) {
            case 'eol':
                $eol_bg    = '#FEE2E2';
                $eol_fg    = '#B91C1C';
                $eol_label = __('End of Life', 'phpinfo-wp');
                break;
            case 'warning':
                $eol_bg    = '#FEF3C7';
                $eol_fg    = '#B45309';
                $eol_label = __('Expiring Soon', 'phpinfo-wp');
                break;
            default:
                $eol_bg    = '#DCFCE7';
                $eol_fg    = '#15803D';
                $eol_label = __('Supported', 'phpinfo-wp');
                break;
        }

        $mem_used_raw  = memory_get_usage(true);
        $mem_limit_raw = self::_parse_bytes(ini_get('memory_limit'));
        $mem_used_fmt  = size_format($mem_used_raw);
        $mem_limit_fmt = ini_get('memory_limit');
        $mem_pct       = $mem_limit_raw > 0 ? min(100, round($mem_used_raw / $mem_limit_raw * 100)) : 0;
        $mem_bar_color = $mem_pct > 85 ? '#DC2626' : ($mem_pct > 65 ? '#D97706' : '#5B609B');

        $grade_summary    = $is_pro ? Phpinfo_WP_Config_Grader::run() : Phpinfo_WP_Config_Grader::summary();
        $grade_score      = (int) ($grade_summary['score_controllable'] ?? ($grade_summary['score'] ?? 0));
        $grade_letter     = $grade_summary['grade_controllable'] ?? ($grade_summary['grade'] ?? 'F');
        $grade_score_raw  = (int) ($grade_summary['score'] ?? $grade_score);
        $grade_letter_raw = $grade_summary['grade'] ?? $grade_letter;
        $is_capped        = !empty($grade_summary['is_capped']);
        $grade_eff        = $grade_summary['grade_effective'] ?? $grade_letter;
        $score_eff        = (int) ($grade_summary['score_effective'] ?? $grade_score);
        $widget_show_dual = ($grade_score !== $grade_score_raw);

        $grade_display = $is_capped ? ($grade_eff . '*') : $grade_eff;
        $grade_num     = $score_eff;
        if ($grade_num >= 85) {
            $grade_bg = '#DCFCE7';
            $grade_fg = '#15803D';
        } elseif ($grade_num >= 65) {
            $grade_bg = '#FEF3C7';
            $grade_fg = '#B45309';
        } else {
            $grade_bg = '#FEE2E2';
            $grade_fg = '#B91C1C';
        }
        $widget_sub = $widget_show_dual ? sprintf(__('Server: %s', 'phpinfo-wp'), $grade_letter_raw) : '';
        ?>
        <div style="font-family:-apple-system,BlinkMacSystemFont,'Segoe UI',Roboto,sans-serif;font-variant-numeric:tabular-nums;color:#0F172A;margin:-4px 0;">

            <div style="display:flex;justify-content:space-between;align-items:center;gap:12px;padding:10px 0 12px;">
                <div style="display:flex;align-items:center;gap:10px;">
                    <span style="width:34px;height:34px;border-radius:9px;background:#EEF0F8;display:inline-flex;align-items:center;justify-content:center;flex-shrink:0;">
                        <img src="<?php echo esc_url(PHPINFOWP_URL . 'images/icon-purple.svg'); ?>" width="20" height="18" alt="">
                    </span>
                    <div>
                        <div style="font-size:18px;font-weight:700;letter-spacing:-0.01em;line-height:1.2;color:#0F172A;">
                            PHP <?php echo esc_html(PHP_VERSION); ?>
                        </div>
                        <div style="font-size:11.5px;color:#64748B;margin-top:2px;">
                            SAPI: <?php echo esc_html(PHP_SAPI); ?>
                            <?php if (!empty($eol['eol'])): ?>
                                &middot; EOL <?php echo esc_html($eol['eol']); ?>
                                <?php if ($eol['status'] !== 'eol' && $eol['days'] !== null): ?>
                                    (<?php echo esc_html(number_format_i18n((int) $eol['days'])); ?>d)
                                <?php endif; ?>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
                <span style="display:inline-flex;align-items:center;gap:6px;padding:4px 10px;border-radius:999px;font-size:11px;font-weight:700;background:<?php echo esc_attr($eol_bg); ?>;color:<?php echo esc_attr($eol_fg); ?>;white-space:nowrap;">
                    <span style="width:6px;height:6px;border-radius:50%;background:currentColor;"></span>
                    <?php echo esc_html($eol_label); ?>
                </span>
            </div>

            <div style="display:grid;grid-template-columns:1fr 1fr;gap:10px;margin-bottom:12px;">
                <div style="padding:12px;border-radius:10px;background:#F8FAFC;border:1px solid #E2E8F0;">
                    <div style="display:flex;justify-content:space-between;align-items:baseline;margin-bottom:8px;">
                        <span style="font-size:11px;font-weight:700;text-transform:uppercase;letter-spacing:0.04em;color:#64748B;"><?php _e('Memory', 'phpinfo-wp'); ?></span>
                        <span style="font-size:12px;font-weight:700;color:#0F172A;"><?php echo esc_html($mem_used_fmt); ?> / <?php echo esc_html($mem_limit_fmt); ?></span>
                    </div>
                    <div style="background:#E2E8F0;border-radius:999px;height:6px;overflow:hidden;">
                        <div style="width:<?php echo (int) $mem_pct; ?>%;height:6px;background:<?php echo esc_attr($mem_bar_color); ?>;border-radius:999px;"></div>
                    </div>
                    <div style="font-size:11px;color:#64748B;margin-top:6px;"><?php echo (int) $mem_pct; ?>% <?php _e('of PHP limit used', 'phpinfo-wp'); ?></div>
                </div>

                <a href="<?php echo esc_url(admin_url('admin.php?page=piwp-config-grader')); ?>" style="display:block;text-decoration:none;padding:12px;border-radius:10px;background:#F8FAFC;border:1px solid #E2E8F0;">
                    <div style="font-size:11px;font-weight:700;text-transform:uppercase;letter-spacing:0.04em;color:#64748B;margin-bottom:6px;"><?php _e('Config Grade', 'phpinfo-wp'); ?></div>
                    <div style="display:flex;align-items:center;justify-content:space-between;gap:8px;">
                        <span style="display:inline-flex;align-items:center;justify-content:center;min-width:28px;height:28px;padding:0 8px;border-radius:7px;font-size:14px;font-weight:800;background:<?php echo esc_attr($grade_bg); ?>;color:<?php echo esc_attr($grade_fg); ?>;">
                            <?php echo esc_html($grade_display); ?>
                        </span>
                        <div style="text-align:right;">
                            <div style="font-size:14px;font-weight:700;color:#0F172A;line-height:1.1;"><?php echo (int) $grade_num; ?>/100</div>
                            <?php if ($widget_sub !== ''): ?>
                                <div style="font-size:10.5px;color:#64748B;margin-top:2px;"><?php echo esc_html($widget_sub); ?></div>
                            <?php endif; ?>
                        </div>
                    </div>
                </a>
            </div>

            <?php if ($is_pro): ?>
                <div style="display:flex;flex-direction:column;gap:6px;margin-bottom:12px;">
                    <?php if (Phpinfo_WP_OPcache::is_available()):
                        $oc = Phpinfo_WP_OPcache::status();
                        if ($oc && $oc['enabled'] && $oc['hit_rate'] !== null): ?>
                        <div style="display:flex;justify-content:space-between;align-items:center;padding:8px 12px;border-radius:8px;background:#F8FAFC;border:1px solid #E2E8F0;font-size:12.5px;">
                            <span style="color:#475569;font-weight:600;">OPcache</span>
                            <span style="font-weight:700;color:<?php echo $oc['hit_rate'] >= 90 ? '#15803D' : ($oc['hit_rate'] >= 70 ? '#B45309' : '#B91C1C'); ?>;">
                                <?php echo esc_html($oc['hit_rate']); ?>% hit rate
                            </span>
                        </div>
                    <?php endif; endif; ?>

                    <?php
                    $ssl_results = Phpinfo_WP_SSL::check_all();
                    $ssl_worst   = null;
                    foreach ($ssl_results as $r) {
                        if (!empty($r['error'])) continue;
                        if ($ssl_worst === null || $r['days'] < $ssl_worst['days']) $ssl_worst = $r;
                    }
                    if ($ssl_worst): ?>
                        <div style="display:flex;justify-content:space-between;align-items:center;padding:8px 12px;border-radius:8px;background:#F8FAFC;border:1px solid #E2E8F0;font-size:12.5px;">
                            <span style="color:#475569;font-weight:600;">SSL <span style="font-weight:400;color:#64748B;">(<?php echo esc_html($ssl_worst['host']); ?>)</span></span>
                            <span style="font-weight:700;color:<?php echo esc_attr(Phpinfo_WP_SSL::status_color($ssl_worst['status'])); ?>;">
                                <?php echo $ssl_worst['days'] < 0 ? 'EXPIRED' : esc_html($ssl_worst['days']) . ' days'; ?>
                            </span>
                        </div>
                    <?php endif; ?>
                </div>
            <?php else:
                $fails = (int) ($grade_summary['fails'] ?? 0);
                if ($eol['status'] === 'eol') {
                    $callout = sprintf(__('PHP %s reached end-of-life on %s. Pro scans plugins for compatibility.', 'phpinfo-wp'), $eol['minor'], $eol['eol']);
                } elseif ($fails > 0) {
                    $callout = sprintf(_n('%d failing config check. Pro shows what to change and where.', '%d failing config checks. Pro shows what to change and where.', $fails, 'phpinfo-wp'), $fails);
                } else {
                    $callout = __('Track SSL expiry, security headers, OPcache, and weekly digests with Pro.', 'phpinfo-wp');
                }
            ?>
                <div style="display:flex;align-items:center;justify-content:space-between;gap:12px;padding:10px 12px;border-radius:10px;background:#EEF0F8;border:1px solid #D7DCF0;margin-bottom:12px;">
                    <span style="font-size:12px;color:#3B3F6E;line-height:1.4;font-weight:500;"><?php echo esc_html($callout); ?></span>
                    <a href="https://phpinfowp.com/pricing" target="_blank" rel="noopener" style="background:#5B609B;color:#fff;padding:5px 11px;border-radius:7px;font-size:11.5px;font-weight:600;text-decoration:none;white-space:nowrap;flex-shrink:0;">
                        <?php _e('Upgrade to Pro →', 'phpinfo-wp'); ?>
                    </a>
                </div>
            <?php endif; ?>

            <div style="display:flex;gap:6px;flex-wrap:wrap;padding-top:4px;">
                <a href="<?php echo esc_url(admin_url('admin.php?page=piwp')); ?>" style="padding:5px 10px;border-radius:7px;background:#F1F5F9;color:#334155;font-size:12px;font-weight:600;text-decoration:none;"><?php _e('Overview', 'phpinfo-wp'); ?></a>
                <a href="<?php echo esc_url(admin_url('admin.php?page=piwp-viewer')); ?>" style="padding:5px 10px;border-radius:7px;background:#F1F5F9;color:#334155;font-size:12px;font-weight:600;text-decoration:none;"><?php _e('phpinfo()', 'phpinfo-wp'); ?></a>
                <a href="<?php echo esc_url(admin_url('admin.php?page=piwp-eol')); ?>" style="padding:5px 10px;border-radius:7px;background:#F1F5F9;color:#334155;font-size:12px;font-weight:600;text-decoration:none;"><?php _e('PHP EOL', 'phpinfo-wp'); ?></a>
                <a href="<?php echo esc_url(admin_url('admin.php?page=piwp-config-grader')); ?>" style="padding:5px 10px;border-radius:7px;background:#F1F5F9;color:#334155;font-size:12px;font-weight:600;text-decoration:none;"><?php _e('Config Grader', 'phpinfo-wp'); ?></a>
                <?php if ($is_pro): ?>
                    <a href="<?php echo esc_url(admin_url('admin.php?page=piwp-report')); ?>" style="padding:5px 10px;border-radius:7px;background:#F1F5F9;color:#334155;font-size:12px;font-weight:600;text-decoration:none;"><?php _e('Audit Report', 'phpinfo-wp'); ?></a>
                    <a href="<?php echo esc_url(admin_url('admin.php?page=piwp-alerts')); ?>" style="padding:5px 10px;border-radius:7px;background:#F1F5F9;color:#334155;font-size:12px;font-weight:600;text-decoration:none;"><?php _e('Alerts', 'phpinfo-wp'); ?></a>
                <?php endif; ?>
            </div>

        </div>
        <?php
    }

    // Custom SVG menu icon: stroke-style ElePHPant matching WordPress 7.2 sidebar icons
    public static function menu_icon(): string {
        return PHPINFOWP_URL . 'images/menu-icon.svg?ver=' . PHPINFOWP_VERSION;
    }


    private static function _parse_bytes(string $val): int {
        $val  = trim($val);
        $last = strtolower(substr($val, -1));
        $num  = (int) $val;
        switch ($last) {
            case 'g':
                return $num * 1073741824;
            case 'm':
                return $num * 1048576;
            case 'k':
                return $num * 1024;
            default:
                return $num;
        }
    }

    // EOL notice - free feature, only on plugin admin pages
    public function eol_admin_notice(): void {
        if (!class_exists('Phpinfo_WP_Admin_Nav') || !Phpinfo_WP_Admin_Nav::is_plugin_page()) return;
        Phpinfo_WP_EOL::admin_notice();
    }

    public function enqueue($hook = ''): void {
        $hook = (string) $hook;
        if (!class_exists('Phpinfo_WP_Admin_Nav') || (!Phpinfo_WP_Admin_Nav::is_plugin_page() && $hook !== 'plugins.php')) return;

        $suffix = (defined('SCRIPT_DEBUG') && SCRIPT_DEBUG) ? '' : '.min';

        $css_file = "css/style{$suffix}.css";
        $js_file  = "js/scripts{$suffix}.js";

        if (!file_exists(PHPINFOWP_DIR . $css_file)) $css_file = 'css/style.css';
        if (!file_exists(PHPINFOWP_DIR . $js_file))  $js_file  = 'js/scripts.js';

        $css_path = PHPINFOWP_DIR . $css_file;
        $js_path  = PHPINFOWP_DIR . $js_file;
        $css_ver  = file_exists($css_path) ? (string) filemtime($css_path) : PHPINFOWP_VERSION;
        $js_ver   = file_exists($js_path)  ? (string) filemtime($js_path)  : PHPINFOWP_VERSION;

        wp_enqueue_style('phpinfowp', PHPINFOWP_URL . $css_file, ['dashicons'], $css_ver);
        wp_enqueue_script('phpinfowp', PHPINFOWP_URL . $js_file . '#async', [], $js_ver, true);

        if (Phpinfo_WP_AI_Explain::available()) {
            $ai_file = "js/ai-explain{$suffix}.js";
            if (!file_exists(PHPINFOWP_DIR . $ai_file)) $ai_file = 'js/ai-explain.js';
            $ai_path = PHPINFOWP_DIR . $ai_file;
            $ai_ver  = file_exists($ai_path) ? (string) filemtime($ai_path) : PHPINFOWP_VERSION;
            wp_enqueue_script('phpinfowp-ai-explain', PHPINFOWP_URL . $ai_file, [], $ai_ver, true);
            wp_localize_script('phpinfowp-ai-explain', 'phpinfowpAI', Phpinfo_WP_AI_Explain::js_config());
        }
    }

    /**
     * Inject sidebar leaf-hiding + flyout CSS on every admin page via
     * wp_add_inline_style. This fires during admin_enqueue_scripts
     * (not admin_footer) so the CSS is present before the first paint
     * and survives WP 7.0 View Transition navigations.
     */
    public function enqueue_sidebar_css(): void {
        $groups = Phpinfo_WP_Admin_Nav::groups();

        // Build leaf-hiding selectors for every tab slug.
        $leaf_css = [];
        foreach ($groups as $group) {
            foreach ($group['tabs'] as $slug => $tab) {
                if ($slug === $group['slug']) continue;
                $leaf_css[] = '#toplevel_page_piwp .wp-submenu li:has(> a[href$="page=' . $slug . '"])';
                $leaf_css[] = '#toplevel_page_piwp .wp-submenu li:has(> a[href*="page=' . $slug . '&"])';
            }
        }

        $css = '';
        if ($leaf_css) {
            $css .= "@supports selector(:has(*)) {\n";
            $css .= implode(",\n", $leaf_css);
            $css .= " { display: none !important; }\n}\n";
        }

        // Flyout panel base styles (structure + WP 7.0 native colors).
        $css .= <<<'FLYOUT'
#toplevel_page_piwp .wp-submenu li.phpinfowp-has-flyout { position: relative; }
#toplevel_page_piwp .wp-submenu li.phpinfowp-has-flyout > a { padding-right: 22px; }
#toplevel_page_piwp .wp-submenu li.phpinfowp-has-flyout > a::after {
    content: "\203A"; position: absolute; right: 10px; top: 50%;
    transform: translateY(-50%); opacity: .55; font-size: 16px; line-height: 1;
}
.phpinfowp-wpnav-flyout {
    display: none; position: fixed; min-width: 210px;
    max-height: calc(100vh - 40px); overflow-y: auto;
    background-color: rgb(12.15,12.15,12.15); padding: 6px 0;
    z-index: 9999; box-shadow: 0 3px 5px rgba(0,0,0,.2);
}
#toplevel_page_piwp .wp-submenu li.phpinfowp-has-flyout:hover > .phpinfowp-wpnav-flyout,
#toplevel_page_piwp .wp-submenu li.phpinfowp-has-flyout:focus-within > .phpinfowp-wpnav-flyout {
    display: block;
}
#toplevel_page_piwp .wp-submenu li.phpinfowp-has-flyout .phpinfowp-wpnav-flyout a {
    display: flex !important; align-items: center; justify-content: space-between;
    gap: 8px; margin: 0; padding: 5px 12px !important;
    color: rgba(240,246,252,0.7) !important; text-decoration: none !important;
    font-size: 13px !important; line-height: 1.4 !important; font-weight: 400 !important;
}
#toplevel_page_piwp .wp-submenu li.phpinfowp-has-flyout .phpinfowp-wpnav-flyout a:hover,
#toplevel_page_piwp .wp-submenu li.phpinfowp-has-flyout .phpinfowp-wpnav-flyout a:focus {
    color: #7b90ff !important; background: none !important;
    box-shadow: inset 4px 0 0 0 currentColor; transition: box-shadow .1s linear;
}
#toplevel_page_piwp .wp-submenu li.phpinfowp-has-flyout .phpinfowp-wpnav-flyout a.phpinfowp-flyout-active,
#toplevel_page_piwp .wp-submenu li.phpinfowp-has-flyout .phpinfowp-wpnav-flyout a.phpinfowp-flyout-active:hover,
#toplevel_page_piwp .wp-submenu li.phpinfowp-has-flyout .phpinfowp-wpnav-flyout a.phpinfowp-flyout-active:focus {
    color: #7b90ff !important; background: none !important;
    box-shadow: inset 4px 0 0 0 currentColor;
}
.phpinfowp-wpnav-flyout-pro {
    display: inline-block; background: #777BB3; color: #fff;
    font-size: 9px; font-weight: 700; letter-spacing: .4px;
    padding: 1px 5px; border-radius: 3px;
}
body.folded #toplevel_page_piwp .phpinfowp-wpnav-flyout { display: none !important; }
#toplevel_page_piwp .wp-menu-image {
    background-image: none !important;
}
#toplevel_page_piwp .wp-menu-image img {
    width: 20px !important;
    height: 20px !important;
    padding: 7px 0 0 !important;
    opacity: 0.95 !important;
    transition: opacity 0.15s ease;
}
#toplevel_page_piwp:hover .wp-menu-image img,
#toplevel_page_piwp.current .wp-menu-image img,
#toplevel_page_piwp.wp-has-current-submenu .wp-menu-image img {
    opacity: 1 !important;
}


#toplevel_page_piwp .wp-submenu > li > a:hover,
#toplevel_page_piwp .wp-submenu > li > a:focus,
#toplevel_page_piwp .wp-submenu > li.current > a,
#toplevel_page_piwp .wp-submenu > li.current > a:hover,
#toplevel_page_piwp .wp-submenu > li.current > a:focus {
    color: #7b90ff !important;
}
FLYOUT;

        // Attach to WP's built-in common stylesheet - always loaded.
        wp_add_inline_style('common', $css);
    }

    public function script_async($url = '') {
        if (!is_string($url) || strpos($url, '#async') === false) return $url;
        return str_replace('#async', '', $url) . "' async='async";
    }

    public function meta(array $links, string $file): array {
        if (strpos($file, 'phpinfo-wp/phpinfo-wp.php') === false) return $links;
        if (Phpinfo_WP_License::is_valid()) {
            $links[] = '<span style="color:#00a32a;font-weight:600">&#10003; Pro Active</span>';
        } else {
            $links[] = '<a href="https://phpinfowp.com/pricing" target="_blank" style="color:#777BB3;font-weight:600">Upgrade to Pro</a>';
        }
        return $links;
    }

    public function action_links(array $links, string $plugin_file): array {
        if (plugin_basename(__FILE__) !== $plugin_file) return $links;
        // Order: Dashboard | …WP defaults (Deactivate)… | Get Pro
        array_unshift($links, '<a href="' . admin_url('admin.php?page=piwp') . '">Dashboard</a>');
        if (!Phpinfo_WP_License::is_valid()) {
            $links[] = '<a href="https://phpinfowp.com/pricing" target="_blank" style="color:#777BB3;font-weight:600">Get Pro</a>';
        }
        return $links;
    }

    // Inject hover-flyout panels into the WP admin sidebar for the three
    // grouped items (Audit / Tools / Reports). The toplevel <li> is found
    // by id (#toplevel_page_piwp); each group's submenu <li> is found
    // by its admin.php?page= slug. CSS handles the actual hover reveal.
    public function render_sidebar_flyouts(): void {
        $groups = Phpinfo_WP_Admin_Nav::groups();
        $is_pro = Phpinfo_WP_License::is_valid();

        $data = [];
        foreach ($groups as $key => $group) {
            // Do not generate a flyout for single-item navigation links
            if (count($group['tabs']) <= 1) {
                continue;
            }
            $items = [];
            foreach ($group['tabs'] as $slug => $tab) {
                $items[] = [
                    'url'      => !empty($tab['url']) ? $tab['url'] : admin_url('admin.php?page=' . $slug),
                    'label'    => $tab['label'],
                    'pro'      => !empty($tab['pro']) && !$is_pro,
                    'external' => !empty($tab['external']),
                ];
            }
            $data[$group['slug']] = ['label' => $group['label'], 'items' => $items];
        }
        ?>
        <style id="phpinfowp-wpnav-flyout-css">
        /* Duplicate of enqueue_sidebar_css - kept as fallback for edge cases
           where admin_enqueue_scripts didn't fire (e.g. mu-plugin conflicts).
           The browser deduplicates identical declarations, so no harm. */
        <?php
        $leaf_css = [];
        foreach ($groups as $group) {
            foreach ($group['tabs'] as $lslug => $ltab) {
                if ($lslug === $group['slug']) continue;
                $leaf_css[] = '#toplevel_page_piwp .wp-submenu li:has(> a[href$="page=' . $lslug . '"])';
                $leaf_css[] = '#toplevel_page_piwp .wp-submenu li:has(> a[href*="page=' . $lslug . '&"])';
            }
        }
        if ($leaf_css) {
            echo "@supports selector(:has(*)) {\n";
            echo implode(",\n", $leaf_css);
            echo " { display: none !important; }\n}\n";
        }
        ?>
        </style>
        <script>
        (function() {
            var data = <?php echo wp_json_encode($data); ?>;
            var root = document.getElementById('toplevel_page_piwp');
            if (!root) return;
            // Hide every submenu <li> that isn't one of the 5 visible group items.
            // The leaf pages are registered as real submenus (so WP highlights the
            // toplevel natively) - we just suppress them in the sidebar list.
            var visible = ['piwp','piwp-performance','piwp-audit','piwp-tools','piwp-reports','piwp-license','piwp-support'];
            root.querySelectorAll('.wp-submenu li > a').forEach(function(a) {
                var href = a.getAttribute('href') || '';
                if (href.indexOf('phpinfowp.com/docs') !== -1) {
                    a.setAttribute('target', '_blank');
                    a.setAttribute('rel', 'noopener noreferrer');
                    return;
                }
                var m = href.match(/[?&]page=([\w-]+)/);
                if (!m) return;
                if (visible.indexOf(m[1]) === -1) {
                    a.parentNode.style.display = 'none';
                }
            });
            // Reposition a flyout so it never overflows the viewport. Uses
            // position:fixed coords (set on .phpinfowp-wpnav-flyout). Anchors
            // to the right edge of the parent <li>; flips upward when there
            // isn't enough room below.
            function position(li, flyout) {
                var liRect = li.getBoundingClientRect();
                var vh     = window.innerHeight;
                flyout.style.left = liRect.right + 'px';
                // Measure natural height by temporarily clearing top + showing
                var fh = flyout.offsetHeight; // already display:block via :hover
                var topPreferred = liRect.top - 6; // default: align near top of <li>
                var maxTop       = vh - fh - 8;    // keep 8px from bottom edge
                var minTop       = 40;             // keep below WP admin bar
                var top = Math.max(minTop, Math.min(topPreferred, maxTop));
                flyout.style.top = top + 'px';
            }

            Object.keys(data).forEach(function(slug) {
                var grp = data[slug];
                var anchor = root.querySelector('.wp-submenu a[href*="page=' + slug + '"]');
                if (!anchor) return;
                var li = anchor.parentNode;
                if (li.classList.contains('phpinfowp-has-flyout')) return;
                li.classList.add('phpinfowp-has-flyout');
                var flyout = document.createElement('div');
                flyout.className = 'phpinfowp-wpnav-flyout';
                var curMatch = location.search.match(/[?&]page=([\w-]+)/);
                var currentPage = curMatch ? curMatch[1] : '';
                grp.items.forEach(function(it) {
                    var a = document.createElement('a');
                    a.href = it.url;
                    if (it.external) {
                        a.setAttribute('target', '_blank');
                        a.setAttribute('rel', 'noopener noreferrer');
                    }
                    var pm = it.url.match(/[?&]page=([\w-]+)/);
                    if (pm && pm[1] === currentPage) {
                        a.classList.add('phpinfowp-flyout-active');
                        li.classList.add('current');
                    }
                    var label = document.createElement('span');
                    label.textContent = it.label;
                    a.appendChild(label);
                    if (it.pro) {
                        var badge = document.createElement('span');
                        badge.className = 'phpinfowp-wpnav-flyout-pro';
                        badge.textContent = 'PRO';
                        a.appendChild(badge);
                    }
                    flyout.appendChild(a);
                });
                li.appendChild(flyout);

                // Reposition on hover (and again on window resize while open
                // so a viewport change doesn't strand the flyout off-screen).
                var isHovered = false;
                li.addEventListener('mouseenter', function() {
                    isHovered = true;
                    position(li, flyout);
                });
                li.addEventListener('mouseleave', function() {
                    isHovered = false;
                });
                li.addEventListener('focusin',    function() { position(li, flyout); });
                window.addEventListener('resize', function() {
                    if (isHovered || li.contains(document.activeElement)) position(li, flyout);
                });
            });
        })();
        </script>
        <?php
    }

    // Body classes for layout:
    //   .phpinfowp-page         - on every plugin admin page (topbar + margins)
    //   .phpinfowp-has-sidenav  - only on grouped pages (Audit/Tools/Reports)
    public function admin_body_class($classes = ''): string {
        $classes = (string) $classes;
        if ($this->is_plugin_page()) {
            $classes .= ' phpinfowp-page piwp-admin-page';
        }
        if (Phpinfo_WP_Admin_Nav::is_group_page()) {
            $classes .= ' phpinfowp-has-sidenav';
        }
        return $classes;
    }

    // Highlight the correct group submenu item (Audit/Tools/Reports) when on
    // any of its leaf pages. Returning the group's slug tells WP which
    // submenu <li> to mark current. ?string in/out - WP can pass null.
    public function fix_submenu_file(?string $submenu_file): ?string {
        $page = sanitize_key($_GET['page'] ?? '');
        $info = Phpinfo_WP_Admin_Nav::find($page);
        if ($info) return $info['group_info']['slug'];
        return $submenu_file;
    }

    // True when we're on any phpinfo() WP admin page (toplevel, group, or
    // hidden leaf). Checks $_GET['page'] and current screen ID.
    public function is_plugin_page(): bool {
        $page = sanitize_key($_GET['page'] ?? '');
        if (!$page && function_exists('get_current_screen')) {
            $screen = get_current_screen();
            if ($screen && !empty($screen->id)) {
                $page = $screen->id;
            }
        }
        return strpos($page, 'piwp') !== false || strpos($page, 'phpinfowp') !== false;
    }

    /**
     * Suppress 3rd-party theme & plugin notices on phpinfo() WP admin screens
     * to keep our dashboard and audit screens clean and professional.
     */
    public function clean_third_party_notices(): void {
        if (!$this->is_plugin_page()) return;

        remove_all_actions('admin_notices');
        remove_all_actions('all_admin_notices');
        remove_all_actions('user_admin_notices');
        remove_all_actions('network_admin_notices');

        // Re-register our own plugin notices
        add_action('admin_notices', ['Phpinfo_WP_Admin_Nav', 'auto_render'], 5);
        add_action('admin_notices', ['Phpinfo_WP_Whats_New_Notice', 'render'], 10);
        add_action('admin_notices', ['Phpinfo_WP_CVE_Audit', 'admin_notice'], 10);
        add_action('admin_notices', ['Phpinfo_WP_Update_History', 'maybe_show_health_alert'], 10);
        add_action('admin_notices', [$this, 'eol_admin_notice'], 10);
    }

    // Render the dark topbar above every plugin page: logo + plugin name +
    // current page title (left), Pro CTA / status (right). Hooked to
    // in_admin_header so it appears above #wpbody-content's normal content.
    public function render_topbar(): void {
        if (!$this->is_plugin_page()) return;
        $page   = sanitize_key($_GET['page'] ?? '');
        $title  = $this->resolve_page_title($page);
        $is_pro = Phpinfo_WP_License::is_valid();
        ?>
        <div class="phpinfowp-topbar" role="banner">
            <div class="phpinfowp-topbar-brand">
                <span class="phpinfowp-topbar-logo" aria-hidden="true">
                    <img src="<?php echo esc_url(PHPINFOWP_URL . 'images/icon.svg'); ?>" width="24" height="22" alt="" class="phpinfowp-topbar-logo-img">
                </span>
                <span class="phpinfowp-topbar-name">phpinfo() WP</span>
                <?php if ($title): ?>
                    <span class="phpinfowp-topbar-sep" aria-hidden="true">/</span>
                    <span class="phpinfowp-topbar-title"><?php echo esc_html($title); ?></span>
                <?php endif; ?>
            </div>
            <div class="phpinfowp-topbar-actions">
                <?php if ($is_pro): ?>
                    <span class="phpinfowp-topbar-pro-active">&#10003; Pro active</span>
                <?php else: ?>
                    <a href="https://phpinfowp.com/pricing" target="_blank" rel="noopener"
                       class="phpinfowp-topbar-cta">Unlock Pro &rarr;</a>
                <?php endif; ?>
            </div>
        </div>
        <?php
    }

    private function resolve_page_title(string $page): string {
        if ($page === 'piwp')        return 'Dashboard';
        if ($page === 'piwp-license') return 'License';
        $info = Phpinfo_WP_Admin_Nav::find($page);
        if ($info) return $info['tab_info']['label'];
        // Group landing slugs like phpinfowp-audit / -tools / -reports.
        foreach (Phpinfo_WP_Admin_Nav::groups() as $g) {
            if ($g['slug'] === $page) return $g['label'];
        }
        return '';
    }

    public function custom_admin_footer_text($text = '') {
        if (!$this->is_plugin_page()) {
            return $text;
        }

        $logo_img = '<img src="' . esc_url(PHPINFOWP_URL . 'images/icon-purple.svg') . '" width="18" height="16" alt="" style="vertical-align:-3px;display:inline-block;margin-right:6px;" aria-hidden="true">';

        $is_pro = Phpinfo_WP_License::is_valid();
        if ($is_pro) {
            return sprintf(
                '<span>%s<strong>%s</strong> - <span style="color:#00a32a;font-weight:600;">&#10003; %s</span> %s · <a href="%s" target="_blank" rel="noopener" style="color:#777BB3;text-decoration:none;font-weight:500;">%s</a></span>',
                $logo_img,
                esc_html__('phpinfo() WP Pro', 'phpinfo-wp'),
                esc_html__('Active & Protected:', 'phpinfo-wp'),
                esc_html__('Your server health, security headers, and automated audits are running smoothly.', 'phpinfo-wp'),
                'https://wordpress.org/support/plugin/phpinfo-wp/reviews/#new-post',
                esc_html__('Leave a ★★★★★ Review', 'phpinfo-wp')
            );
        }

        return sprintf(
            '<span>%s<strong><a href="%s" target="_blank" rel="noopener" style="color:#777BB3;font-weight:700;text-decoration:none;">%s</a></strong> - %s %s <a href="%s" target="_blank" rel="noopener" style="display:inline-block;margin-left:8px;background:#777BB3;color:#fff;padding:3px 10px;border-radius:4px;font-size:11.5px;font-weight:700;text-decoration:none;letter-spacing:0.2px;box-shadow:0 1px 2px rgba(119,123,179,0.25);">%s &rarr;</a></span>',
            $logo_img,
            'https://phpinfowp.com/pricing',
            esc_html__('phpinfo() WP Pro', 'phpinfo-wp'),
            esc_html__('Boost server speed & audit security.', 'phpinfo-wp'),
            esc_html__('Unlock 1-Click Fixes, SSL Monitor & White-Label PDF Reports.', 'phpinfo-wp'),
            'https://phpinfowp.com/pricing',
            esc_html__('Buy Pro License', 'phpinfo-wp')
        );
    }

    public static function thankyou(): void {
        // Backwards compatibility no-op
    }

    public function activate(): void {
        flush_rewrite_rules();
        set_transient('phpinfowp_activation_redirect', true, 60);
        Phpinfo_WP_Snapshots::install_table();
        Phpinfo_WP_Activity_Log::maybe_create_table();
        Phpinfo_WP_License::schedule_remote_check_event();
        if (!wp_next_scheduled('phpinfowp_weekly_maintenance')) {
            wp_schedule_event(time() + DAY_IN_SECONDS, 'weekly', 'phpinfowp_weekly_maintenance');
        }
        if (!wp_next_scheduled('phpinfowp_daily_monitoring')) {
            wp_schedule_event(time() + 60, 'daily', 'phpinfowp_daily_monitoring');
        }
    }

    public function deactivate(): void {
        flush_rewrite_rules();
        wp_clear_scheduled_hook('phpinfowp_license_ping');
        wp_clear_scheduled_hook('phpinfowp_weekly_maintenance');
        wp_clear_scheduled_hook('phpinfowp_daily_monitoring');
        wp_clear_scheduled_hook('phpinfowp_deferred_health_check');
        // Clean up safemode artifacts - leaving an orphaned mu-plugin behind
        // could keep filtering plugins even after this one is gone.
        // Skip uninstalling mu-plugin on deactivate for multisite, since other subsites may need it.
        // (It gets removed globally on uninstall).
        Phpinfo_WP_Safemode::stop();
        if (!is_multisite()) {
            Phpinfo_WP_Safemode::uninstall_mu_plugin();
        }
    }
}

$phpinfo_wp = new Phpinfo_wp();
$phpinfo_wp->register();

register_activation_hook(__FILE__,   [$phpinfo_wp, 'activate']);
register_deactivation_hook(__FILE__, [$phpinfo_wp, 'deactivate']);

endif;
