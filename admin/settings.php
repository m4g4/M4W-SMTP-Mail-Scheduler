<?php

namespace Ssmptms;

if (!defined('ABSPATH')) {
    exit; // Exit if accessed directly
}

if (!class_exists(__NAMESPACE__ . '\\Settings', false)) {

    class Settings {

        public function __construct() {
            add_action('admin_menu', [$this, 'register_menus']);
            add_action('m4w_mailizee_register_admin_pages_before_settings', [$this, 'register_mailizee_submenu'], 10, 2);
            add_action('admin_init', [$this, 'register_settings']);
            add_action('admin_enqueue_scripts', [$this, 'enqueue_assets']);
            add_action('wp_ajax_ssmptms-start', [$this, 'ajax_start_scheduler']);

            add_filter('plugin_action_links_' . SSMPTMS_PLUGIN, [$this, 'add_settings_link']);
        }

        public function enqueue_assets() {
            $shared_ui         = $this->shared_ui_style();
            $admin_css_version = filemtime(dirname(__FILE__) . '/css/admin.css') ?: Constants::PLUGIN_VERSION;

            wp_enqueue_style(
                'm4w-design-system',
                $shared_ui['url'],
                array(),
                $shared_ui['version']
            );

            wp_enqueue_style(
                'ssmptms-admin-css',
                plugins_url('css/admin.css', __FILE__),
                array('m4w-design-system'),
                $admin_css_version
            );

            wp_enqueue_script(
                'ssmptms-admin-js',
                plugins_url('js/admin.js', __FILE__),
                array('jquery', 'wp-i18n'),
                Constants::PLUGIN_VERSION,
                true
            );

            wp_enqueue_script(
		    	'ssmptms-utils-js',
		    	plugins_url('js/utils.js', __FILE__),
		    	array('jquery'),
				Constants::PLUGIN_VERSION,
                true
		    );

            wp_enqueue_script(
		    	'ssmptms-profile-page-js',
		    	plugins_url('js/profile_page.js', __FILE__),
		    	array('jquery', 'ssmptms-utils-js'),
				Constants::PLUGIN_VERSION,
                true
		    );

            wp_enqueue_script(
		    	'ssmptms-filters-page-js',
		    	plugins_url('js/filters_page.js', __FILE__),
		    	array('jquery', 'ssmptms-utils-js'),
				Constants::PLUGIN_VERSION,
                true
		    );

            wp_localize_script(
                'ssmptms-profile-page-js',
                'ssmptms_profile_page',
                array(
                    'text_domain' => Constants::DOMAIN,
                )
            );

            wp_localize_script( 
                'ssmptms-admin-js',
                'ssmptms_admin_ajax_params',
                array(
                    'ajax_url'       => admin_url( 'admin-ajax.php' ),
                    'start_action'   => 'ssmptms-start',
                    'text_domain'    => Constants::DOMAIN,
                    'ajax_nonce'     => wp_create_nonce( 'ssmptms-start' ),
                    'system_status_nonce' => wp_create_nonce( 'ssmptms-get-system-status' ),
                    'log_table_nonce' => wp_create_nonce( 'ssmptms-get-log-table' ),
                    'log_query_args'  => $this->get_log_query_args(),
                )
            );

            wp_localize_script(
                'ssmptms-filters-page-js',
                'ssmptms_filters_page',
                array(
                    'text_domain' => Constants::DOMAIN,
                    'nonces' => array(
                        'save'   => wp_create_nonce('ssmptms-filter-save'),
                        'toggle' => wp_create_nonce('ssmptms-filter-toggle'),
                        'delete' => wp_create_nonce('ssmptms-filter-delete'),
                    ),
                )
            );

            wp_set_script_translations('ssmptms-admin-js', Constants::DOMAIN, SSMPTMS_PLUGIN_LANG_PATH);
            wp_set_script_translations('ssmptms-filters-page-js', Constants::DOMAIN, SSMPTMS_PLUGIN_LANG_PATH);
            wp_set_script_translations('ssmptms-profile-page-js', Constants::DOMAIN, SSMPTMS_PLUGIN_LANG_PATH);
        }

        public function register_menus() {
            add_options_page(
                __('M4W SMTP Mail Scheduler', Constants::DOMAIN),
                __('M4W SMTP Mail Scheduler', Constants::DOMAIN),
                'manage_options',
                Constants::SETTINGS_PAGE,
                [$this, 'settings_page']
            );

            add_submenu_page(
                null,
                __('Edit SMTP Profile', Constants::DOMAIN),
                __('Edit SMTP', Constants::DOMAIN),
                'manage_options',
                Constants::PROFILE_EDIT_PAGE,
                [$this, 'edit_profiles']
            );
        }

        public function register_mailizee_submenu($parent_slug) {
            add_submenu_page(
                $parent_slug,
                __('Scheduler', Constants::DOMAIN),
                __('Scheduler', Constants::DOMAIN),
                'manage_options',
                Constants::MAILIZEE_SETTINGS_PAGE,
                [$this, 'settings_page']
            );
        }

        public function settings_page() {
            $active_tab = isset($_GET['tab']) ? sanitize_text_field($_GET['tab']) : 'general';

            // The following div with class "wrap" is required for WordPress admin pages to apply default styling and display admin notices.
            // Do not remove it.
            ?>
            <div class="wrap"><h1></h1></div>
            <div class="ssmptms-headline-wrap m4w_admin">
                <div class="ssmptms-headline-wrapper">
                    <div class="ssmptms-headline">
                        <h1><?php echo __('M4W SMTP Mail Scheduler', Constants::DOMAIN); ?></h1>
                        <span class="ssmptms-tooltip-icon">?</span>
                        <span class="ssmptms-tooltip-text">
                            <?php echo __('This plugin intercepts all emails sent using WordPress’s wp_mail() function and processes them according to the configured rules (scheduling, sending, logging, status tracking, etc.).<br/>Other methods of sending emails in WordPress are not affected and bypass the plugin completely.', Constants::DOMAIN); ?>
                        </span>
                    </div>
                    <?php print_system_status(); ?>
                </div>


                <h2 class="nav-tab-wrapper">
                    <a href="?page=<?php echo esc_attr(Constants::SETTINGS_PAGE); ?>&tab=general"
                       class="nav-tab <?php echo $active_tab === 'general' ? 'nav-tab-active' : ''; ?>">
                        <?php echo __('General Settings', Constants::DOMAIN); ?>
                    </a>
                    <a href="?page=<?php echo esc_attr(Constants::SETTINGS_PAGE); ?>&tab=cron"
                       class="nav-tab <?php echo $active_tab === 'cron' ? 'nav-tab-active' : ''; ?>">
                        <?php echo __('Cron', Constants::DOMAIN); ?>
                    </a>
                    <a href="?page=<?php echo esc_attr(Constants::SETTINGS_PAGE); ?>&tab=filters"
                       class="nav-tab <?php echo $active_tab === 'filters' ? 'nav-tab-active' : ''; ?>">
                        <?php echo __('Filters', Constants::DOMAIN); ?>
                    </a>
                    <a href="?page=<?php echo esc_attr(Constants::SETTINGS_PAGE); ?>&tab=log"
                       class="nav-tab <?php echo $active_tab === 'log' ? 'nav-tab-active' : ''; ?>">
                        <?php echo __('Email Log', Constants::DOMAIN); ?>
                    </a>
                    <a href="?page=<?php echo esc_attr(Constants::SETTINGS_PAGE); ?>&tab=stats"
                       class="nav-tab <?php echo $active_tab === 'stats' ? 'nav-tab-active' : ''; ?>">
                        <?php echo __('Statistics', Constants::DOMAIN); ?>
                    </a>
                    <a href="?page=<?php echo esc_attr(Constants::SETTINGS_PAGE); ?>&tab=test"
                        class="nav-tab <?php echo $active_tab === 'test' ? 'nav-tab-active' : ''; ?>">
                        <?php echo __('Email Test', Constants::DOMAIN); ?>
                    </a>
                </h2>

                <?php
                if ($active_tab === 'general') {
                    $this->render_general_settings_tab();
                } elseif ($active_tab === 'cron') {
                    Cron_Settings::get_instance()->render_tab();
                } elseif ($active_tab === 'filters') {
                    Filters_Settings::get_instance()->render_tab();
                } elseif ($active_tab === 'log') {
                    Log_Settings::get_instance()->render_tab();
                } elseif ($active_tab === 'stats') {
                    Statistics::get_instance()->render_tab();
                } elseif ($active_tab === 'test' && defined('SSMPTMS_TESTING_MODE')) {
                    Test_Settings::get_instance()->render_tab();
                }
                ?>
            </div>
            <?php
        }

        public function render_general_settings_tab() {
            General_Settings::get_instance()->render_tab();
        }

        public function register_settings() {
            General_Settings::get_instance()->register_settings();
            Cron_Settings::get_instance()->register_settings();
        }

        public function edit_profiles() {
            $profile_id = isset($_GET['profile']) ? sanitize_text_field($_GET['profile']) : null;
            Profile_Page::get_instance()->display_profile($profile_id);
        }

        public function ajax_start_scheduler() {
            check_ajax_referer('ssmptms-start', 'ajax_nonce');

            if (!current_user_can('manage_options')) {
                wp_send_json_error(['message' => 'Permission denied']);
            }
        
            schedule_cron_event();

            wp_send_json_success(['message' => 'Scheduler started successfully!']);
        }

        private function shared_ui_style(): array {
            $relative = 'm4w-mailizee/assets/src/ui/styles/m4w-design-system.css';
            $path = WP_PLUGIN_DIR . '/' . $relative;

            if (file_exists($path)) {
                return [
                    'url' => plugins_url($relative),
                    'version' => filemtime($path),
                ];
            }

            return [
                'url' => plugins_url('css/m4w-design-system.css', __FILE__),
                'version' => Constants::PLUGIN_VERSION,
            ];
        }

        private function get_log_query_args(): array {
            $keys = ['s', 'status_filter', 'profile_filter', 'orderby', 'order', 'paged'];
            $args = [];

            foreach ($keys as $key) {
                if (isset($_GET[$key])) {
                    $args[$key] = sanitize_text_field(wp_unslash($_GET[$key]));
                }
            }

            return $args;
        }

        public function add_settings_link($links) {
            $settings_link = '<a href="' . esc_url(settings_page_url()) . '">' . __('Settings', Constants::DOMAIN) . '</a>';
            array_unshift($links, $settings_link);
            return $links;
        }
    }
}

new Settings();
?>
