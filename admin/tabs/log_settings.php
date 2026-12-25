<?php
namespace Ssmptms;

if (!defined('ABSPATH')) {
    exit; // Exit if accessed directly
}

if (!class_exists(__NAMESPACE__ . '\\Log_Settings', false)) {

    class Log_Settings {

        private static $instance;
        public static function get_instance() {
		    if ( null === self::$instance ) {
			    self::$instance = new self();
		    }

		    return self::$instance;
	    }
        public function handle_log_actions() {
            $action   = sanitize_text_field($_GET['action'] ?? '');
            $email_id = isset($_GET['email_id']) ? intval($_GET['email_id']) : 0;

            if (!$action || !$email_id) {
                return;
            }

            if (!isset($_GET['_wpnonce']) || !wp_verify_nonce($_GET['_wpnonce'], $action . '_' . $email_id)) {
                wp_die(__('Security check failed.', Constants::DOMAIN));
            }

            $queue = Email_Queue::get_instance();

            $email = $queue->get_email_by_id($email_id);
            if (!$email) {
                wp_die(__('Email not found.', Constants::DOMAIN));
            }

            $status = $email->status ?? '';

            switch ($action) {
                case 'ssmptms_retry':
                    if ($status === 'failed') {
                        $queue->retry_sending_email($email_id);
                    }
                    break;

                case 'ssmptms_remove':
                    if ($status !== 'processing') {
                        $queue->delete_email($email_id);
                    }
                    break;

                case 'ssmptms_front':
                    if ($status === 'queued') {
                        $queue->prioritize_email($email_id);
                    }
                    break;
                case 'ssmptms_send_now':
                    if ($status === 'queued') {
                        Mailer::get_instance()->send_email_by_id($email_id);
                    }
                    break;
            }

            // Redirect to prevent action re-execution on page refresh
            wp_safe_redirect(remove_query_arg(['action', 'email_id', '_wpnonce']));
            exit;
        }

        public function handle_bulk_actions() {
            if (empty($_GET['email_ids']) || !is_array($_GET['email_ids'])) {
                return;
            }

            $action = sanitize_text_field($_GET['action'] ?? '');
            if ($action === '' || $action === '-1') {
                $action = sanitize_text_field($_GET['action2'] ?? '');
            }

            if ($action === '' || $action === '-1') {
                return;
            }

            if (!current_user_can('manage_options')) {
                wp_die(__('Security check failed.', Constants::DOMAIN));
            }

            $nonce_action = 'bulk-' . sanitize_key(__('Emails', Constants::DOMAIN));
            if (!isset($_GET['_wpnonce']) || !wp_verify_nonce($_GET['_wpnonce'], $nonce_action)) {
                wp_die(__('Security check failed.', Constants::DOMAIN));
            }

            $ids = array_filter(array_map('absint', $_GET['email_ids']));
            if (empty($ids)) {
                return;
            }

            $records = Email_Queue::get_instance()->get_emails_by_ids($ids);

            if (empty($records)) {
                return;
            }

            switch ($action) {
                case 'retry':
                    $failed_ids = array_column(
                        array_filter($records, fn($r) => $r->status === 'failed'),
                        'email_id'
                    );
                    if ($failed_ids) {
                        Email_Queue::get_instance()->retry_sending_emails($failed_ids);
                    }
                    break;

                case 'delete':
                    Email_Queue::get_instance()->delete_emails($ids);
                    break;

                case 'front':
                    $queued_ids = array_column(
                        array_filter($records, fn($r) => $r->status === 'queued'),
                        'email_id'
                    );
                    if ($queued_ids) {
                        Email_Queue::get_instance()->prioritize_emails($queued_ids);
                    }
                    break;
            }

            // Redirect to prevent action re-execution on page refresh
            wp_safe_redirect(remove_query_arg(['action', 'action2', 'email_ids', 'order', '_wpnonce']));
            exit;
        }

        public function render_log_table_html(array $request_args = [], bool $include_container = true): string {
            $log_table = new Log_Table($request_args);
            $log_table->prepare_items();

            $settings_url = settings_page_url();
            $original_request_uri = $_SERVER['REQUEST_URI'] ?? '';
            $request_uri_args = array_merge(
                ['page' => Constants::SETTINGS_PAGE, 'tab' => 'log'],
                $request_args
            );
            $_SERVER['REQUEST_URI'] = wp_parse_url($settings_url, PHP_URL_PATH)
                . '?' . http_build_query($request_uri_args);

            ob_start();

            try {
                if ($include_container) {
                    echo '<div id="ssmptms-log-table-container" class="ssmptms-log-table-container">';
                }
                echo '<form method="get" action="' . esc_url($settings_url) . '">';
                echo '<input type="hidden" name="page" value="' . Constants::SETTINGS_PAGE . '" />';
                echo '<input type="hidden" name="tab" value="log" />';
                $log_table->display();
                echo '</form>';
                if ($include_container) {
                    echo '</div>';
                }
            } finally {
                $_SERVER['REQUEST_URI'] = $original_request_uri;
            }

            return (string) ob_get_clean();
        }

        public function render_tab() {
            $this->handle_log_actions();
            $this->handle_bulk_actions();

            echo '<div class="wrap">';
            echo '<h2>' . esc_html__('Mail Log', Constants::DOMAIN) . '</h2>';
            echo $this->render_log_table_html(wp_unslash($_GET));
            echo '</div>';
        }
    }
}
