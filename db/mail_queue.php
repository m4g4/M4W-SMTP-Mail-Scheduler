<?php
namespace Ssmptms;

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly
}

if (!class_exists(__NAMESPACE__ . '\\Email_Queue', false)) {

    /**
     * Handles database operations for the SMTP Mail Scheduler email queue.
     */
    class Email_Queue {
        private static $instance;
        private $table_name;

        public function __construct() {
            global $wpdb;
            $this->table_name = $wpdb->prefix . Constants::QUEUE_DB_NAME;
        }

        public static function get_instance() {
		    if ( null === self::$instance ) {
                self::$instance = new self();

                // FIX
                self::$instance->db_update_fix_created_at();
                self::$instance->db_update_add_filtered_status();
                self::$instance->db_update_add_paused_cancelled_status();
                self::$instance->db_update_clean_sent_content();
		    }

		    return self::$instance;
	    }

        public function create_table() {
            global $wpdb;

            $charset_collate = $wpdb->get_charset_collate();

            $sql = "CREATE TABLE $this->table_name (
                email_id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
                recipient_email VARCHAR(255) NOT NULL,
                subject TEXT NOT NULL,
                message LONGTEXT NOT NULL,
                headers LONGTEXT DEFAULT NULL,
                attachments LONGTEXT DEFAULT NULL,
                scheduled_at DATETIME NOT NULL,
                profile_settings LONGTEXT DEFAULT NULL,
                priority INT DEFAULT 0,
                status ENUM('queued', 'processing', 'sent', 'failed', 'filtered', 'paused', 'cancelled') DEFAULT 'queued',
                retries INT UNSIGNED DEFAULT 0,
                last_attempt_at DATETIME DEFAULT NULL,
                error_message TEXT DEFAULT NULL,
                testing TINYINT(1) DEFAULT 0,
                created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
                PRIMARY KEY  (email_id)
            ) $charset_collate;";

            require_once ABSPATH . 'wp-admin/includes/upgrade.php';
            dbDelta($sql);
        }

        public function table_exists() {
            global $wpdb;
            return $wpdb->get_var("SHOW TABLES LIKE '$this->table_name'") === $this->table_name;
        }

        public function drop_table() {
            global $wpdb;
            $wpdb->query("DROP TABLE IF EXISTS $this->table_name");
        }

        /**
         * Check if there are entries (queued or failed emails) in the database.
         *
         * @return bool True if there are queued or failed emails, false otherwise.
         */
        public function has_email_entries_for_sending() {
            $count = $this->get_email_entry_count_for_sending();
            return (int) $count > 0;
        }

        public function get_email_entry_count_for_sending() {
            global $wpdb;
            return (int) $wpdb->get_var(
                $wpdb->prepare(
                    "SELECT COUNT(*) FROM $this->table_name
                    WHERE (status = %s OR (status = %s AND retries < %d))",
                    'queued',
                    'failed',
                    Constants::MAX_EMAIL_RETRIES
                )
            );
        }

        public function get_profile_labels() {
            global $wpdb;
            return $wpdb->get_col(
            "SELECT DISTINCT JSON_UNQUOTE(JSON_EXTRACT(profile_settings, '$.label')) AS label FROM $this->table_name WHERE profile_settings IS NOT NULL ORDER BY label"
            );
        }

        public function queue_email($recipient, $subject, $message, $headers = [], $attachments = [], $scheduled_at = null, $active_profile = null, $testing = false, $priority_override = null, $status = 'queued') {
            global $wpdb;

            $data = array(
                'recipient_email' => maybe_serialize($recipient),
                'subject'         => $subject,
                'message'         => $message,
                'headers'         => maybe_serialize($headers),
                'attachments'     => maybe_serialize($attachments),
                'scheduled_at'    => $scheduled_at,
                'profile_settings'=> wp_json_encode($active_profile),
                'status'          => $status,
                'testing'         => (int) $testing,
                'priority'        => $priority_override !== null ? $priority_override : 0,
            );

            $formats = array('%s','%s','%s','%s','%s','%s','%s','%s','%d','%d');

            $result = $wpdb->insert($this->table_name, $data, $formats);

            if (false === $result) {
                error_log('M4W SMTP Mail Scheduler: Failed to insert queued email. DB error: ' . $wpdb->last_error);
                return false;
            }

            return $wpdb->insert_id;
        }

        public function get_emails_to_process($emails_per_minute) {
            global $wpdb;
            // Prepared query: select queued or retryable failed emails and not testing
            $query = $wpdb->prepare(
                "SELECT * FROM {$this->table_name}
                 WHERE (status = %s OR (status = %s AND retries < %d))
                 AND testing = %d
                 ORDER BY priority DESC, created_at ASC
                 LIMIT %d",
                'queued',
                'failed',
                Constants::MAX_EMAIL_RETRIES,
                0, // testing = 0 only send real emails
                $emails_per_minute
            );

            return $wpdb->get_results($query);
        }

        private function get_emails_where($status = '', $profile = '', $search = ''): array {
            global $wpdb;

            $where_clauses = [];
            $query_params = [];

            if ($status && in_array($status, Constants::ALL_STATUSES, true)) {
                $where_clauses[] = 'status = %s';
                $query_params[] = $status;
            }

            if ($profile) {
                $where_clauses[] = "JSON_UNQUOTE(JSON_EXTRACT(profile_settings, '$.label')) = %s";
                $query_params[] = $profile;
            }

            $where_sql = '';
            if (!empty($where_clauses)) {
                $where_sql = 'WHERE ' . implode(' AND ', $where_clauses);
            }

            if (!empty($search)) {
                $like = '%' . $wpdb->esc_like($search) . '%';
                $where_clauses[] = '(subject LIKE %s OR recipient_email LIKE %s)';
                $query_params[] = $like;
                $query_params[] = $like;
            }

            $where_sql = !empty($where_clauses)
                ? 'WHERE ' . implode(' AND ', $where_clauses)
                : '';

            return [$where_sql, $query_params];
        }

        public function get_emails_count($status = '', $profile = '', $search = ''): int {
            global $wpdb;

            list($where_sql, $query_params) = $this->get_emails_where($status, $profile, $search);

            $sql = "SELECT COUNT(*) FROM $this->table_name $where_sql";

            if (!empty($query_params)) {
                $sql = $wpdb->prepare($sql, $query_params);
            }

            return (int) $wpdb->get_var($sql);
        }

        public function get_emails($per_page, $offset, $orderby, $order = 'asc', $status = '', $profile = '', $search = '', ?int $total_items = null) {
            global $wpdb;

            $orderby_sql = ($orderby === 'profile_settings')
                ? "JSON_UNQUOTE(JSON_EXTRACT(profile_settings, '$.label')) $order"
                : "$orderby $order";

            list($where_sql, $query_params) = $this->get_emails_where($status, $profile, $search);

            $query = "SELECT * FROM $this->table_name $where_sql ORDER BY $orderby_sql LIMIT %d OFFSET %d";
            $query_params[] = $per_page;
            $query_params[] = $offset;

            $result = $wpdb->get_results(
                $wpdb->prepare($query, $query_params)
            );

            if ($total_items === null) {
                $total_items = $this->get_emails_count($status, $profile, $search);
            }

            return [$result, $total_items];
        }

        public function get_emails_by_ids($email_ids) {
            global $wpdb;

            $placeholders = implode(',', array_fill(0, count($email_ids), '%d'));
            return $wpdb->get_results(
                $wpdb->prepare("SELECT * FROM $this->table_name WHERE email_id IN ($placeholders)", $email_ids)
            );
        }

        public function get_email_by_id($email_id) {
            $emails = $this->get_emails_by_ids([$email_id]);
            if (empty($emails) || count($emails) !== 1) {
                return null;
            }

            return $emails[0];
        }

        public function get_group_stats(int $group_id, string $subject = ''): array {
            global $wpdb;

            $counts = array(
                Constants::STATUS_QUEUED    => 0,
                Constants::STATUS_FAILED    => 0,
                Constants::STATUS_SENT      => 0,
                Constants::STATUS_PAUSED    => 0,
                Constants::STATUS_CANCELLED => 0,
            );

            $params = array();
            $where  = $this->group_where($group_id, $params);
            $rows   = $wpdb->get_results(
                $wpdb->prepare(
                    "SELECT status, COUNT(*) AS total FROM {$this->table_name} WHERE {$where} GROUP BY status",
                    $params
                ),
                ARRAY_A
            );

            foreach ((array) $rows as $row) {
                $status = (string) $row['status'];
                $total  = (int) $row['total'];

                if ($status === Constants::STATUS_QUEUED || $status === Constants::STATUS_PROCESSING) {
                    $counts[Constants::STATUS_QUEUED] += $total;
                } elseif (isset($counts[$status])) {
                    $counts[$status] += $total;
                }
            }

            if ('' !== $subject) {
                $sent_without_header = $wpdb->get_var(
                    $wpdb->prepare(
                        "SELECT COUNT(*) FROM {$this->table_name}
                         WHERE status = %s
                           AND testing = %d
                           AND subject = %s
                           AND (headers IS NULL OR headers = '')",
                        Constants::STATUS_SENT,
                        0,
                        $subject
                    )
                );

                $counts[Constants::STATUS_SENT] += (int) $sent_without_header;
            }

            return $counts;
        }

        public function has_group_rows(int $group_id, array $statuses): bool {
            global $wpdb;

            if (empty($statuses)) {
                return false;
            }

            $params       = array();
            $where        = $this->group_where($group_id, $params);
            $placeholders = implode(', ', array_fill(0, count($statuses), '%s'));
            $count        = $wpdb->get_var(
                $wpdb->prepare(
                    "SELECT COUNT(*) FROM {$this->table_name} WHERE {$where} AND status IN ({$placeholders})",
                    array_merge($params, $statuses)
                )
            );

            return (int) $count > 0;
        }

        public function set_group_status(int $group_id, array $from, string $to, bool $reset_retries = false): int {
            global $wpdb;

            if (empty($from)) {
                return 0;
            }

            $sets         = array('status = %s');
            $params       = array($to);
            $placeholders = implode(', ', array_fill(0, count($from), '%s'));

            if ($reset_retries) {
                $sets[]   = 'retries = 0';
                $sets[]   = 'error_message = NULL';
            }

            $where        = $this->group_where($group_id, $params);
            $set_sql      = implode(', ', $sets);
            $result       = $wpdb->query(
                $wpdb->prepare(
                    "UPDATE {$this->table_name} SET {$set_sql} WHERE {$where} AND status IN ({$placeholders})",
                    array_merge($params, $from)
                )
            );

            return $result === false ? 0 : (int) $result;
        }

        public function delete_group_pending(int $group_id, array $statuses): int {
            global $wpdb;

            if (empty($statuses)) {
                return 0;
            }

            $params       = array();
            $where        = $this->group_where($group_id, $params);
            $placeholders = implode(', ', array_fill(0, count($statuses), '%s'));
            $result       = $wpdb->query(
                $wpdb->prepare(
                    "DELETE FROM {$this->table_name} WHERE {$where} AND status IN ({$placeholders})",
                    array_merge($params, $statuses)
                )
            );

            return $result === false ? 0 : (int) $result;
        }

        private function group_where(int $group_id, array &$params): string {
            global $wpdb;

            $needle   = '%' . $wpdb->esc_like(Constants::group_header($group_id)) . '%';
            $params[] = $needle;
            $params[] = 0;

            return 'headers LIKE %s AND testing = %d';
        }

        public function get_day_emails_grouped_by_hour($date) {
            global $wpdb;
                
            $dt = new \DateTime($date);
            $start = $dt->format('Y-m-d 00:00:00');
            $end   = $dt->format('Y-m-d 23:59:59');
                
            $sql = $wpdb->prepare("
                SELECT DATE_FORMAT(last_attempt_at, '%%Y-%%m-%%d %%H:00:00') AS time_slot, 
                       COUNT(*) AS count
                FROM {$this->table_name}
                WHERE status = 'sent'
                  AND last_attempt_at BETWEEN %s AND %s
                GROUP BY time_slot
                ORDER BY time_slot ASC
            ", $start, $end);
                
            return $wpdb->get_results($sql);
        }


        public function get_status_data_by_date($date) {
            global $wpdb;

            $dt = new \DateTime($date);
            $start = $dt->format('Y-m-d 00:00:00');
            $end   = $dt->format('Y-m-d 23:59:59');

            $sql = $wpdb->prepare(
                "SELECT status, COUNT(*) as count
                 FROM {$this->table_name}
                 WHERE created_at BETWEEN %s AND %s
                 GROUP BY status",
                $start, $end
            );
        
            return $wpdb->get_results($sql);
        }


        public function retry_sending_email($email_id) {
            global $wpdb;

            $updated = $wpdb->update(
                $this->table_name,
                ['status' => 'queued', 'retries' => 0],
                ['email_id' => $email_id, 'status' => 'failed'],
                ['%s', '%d'],
                ['%d', '%s']
            );

            if ($updated !== false && $updated > 0) {
                $this->schedule_after_retry($updated);
            }
        }

        public function retry_sending_emails($email_ids) {
            global $wpdb;

            $email_ids = array_filter(array_map('absint', (array) $email_ids));
            if (empty($email_ids)) {
                return;
            }

            $placeholders = implode(',', array_fill(0, count($email_ids), '%d'));
            $updated = $wpdb->query(
                $wpdb->prepare(
                    "UPDATE $this->table_name SET status = 'queued', retries = 0 WHERE status = 'failed' AND email_id IN ($placeholders)",
                    $email_ids
                )
            );

            if ($updated !== false && $updated > 0) {
                $this->schedule_after_retry($updated);
            }
        }

        private function schedule_after_retry(int $count): void {
            update_option(Constants::CURRENT_QUEUE_COUNT, (int) get_option(Constants::CURRENT_QUEUE_COUNT, 0) + $count);
            schedule_cron_event();
        }

        public function delete_email($email_id) {
            global $wpdb;

            $wpdb->delete($this->table_name, ['email_id' => $email_id], ['%d']);
        }

        public function delete_emails($email_ids) {
            global $wpdb;

            $wpdb->query("DELETE FROM $this->table_name WHERE email_id IN (" . implode(',', $email_ids) . ")");
        }

        public function prioritize_email($email_id) {
            global $wpdb;

            $wpdb->query(
                $wpdb->prepare(
                    "UPDATE $this->table_name SET priority = priority + 1 WHERE email_id = %d",
                    $email_id
                )
            );
        }

        public function prioritize_emails($email_ids) {
            global $wpdb;
            $wpdb->query("UPDATE $this->table_name SET priority = priority + 1 WHERE email_id IN (" . implode(',', $email_ids) . ")");
        }

        public function update_email_status($email_id, $status) {
            global $wpdb;

            return $wpdb->update(
                $this->table_name,
                array('status' => 'processing', 'last_attempt_at' => current_time('mysql')),
                array('email_id' => $email_id, 'status' => $status),
                array('%s', '%s'),
                array('%d', '%s')
            );
        }

        public function update_email_sent($email_id, $last_attempt_at) {
            global $wpdb;

            $data = array(
                'status'          => 'sent',
                'last_attempt_at' => $last_attempt_at,
                'error_message'   => null,
            );

            $formats = array('%s', '%s', '%s');

            if (get_option(Constants::CLEAN_SENT_EMAIL_CONTENT, false)) {
                $data['message']     = '';
                $data['headers']     = null;
                $formats[] = '%s';
                $formats[] = '%s';
            }

            return $wpdb->update(
                $this->table_name,
                $data,
                array('email_id' => $email_id),
                $formats,
                array('%d')
            );
        }

        public function update_email_failed($email_id, $last_attempt_at, $retry_count, $error_msg) {
            global $wpdb;

            return $wpdb->update(
                $this->table_name,
                array(
                    'status'          => 'failed',
                    'retries'         => $retry_count,
                    'last_attempt_at' => $last_attempt_at,
                    'error_message'   => mb_substr($error_msg, 0, 1024), // cap length
                ),
                array('email_id' => $email_id),
                array('%s', '%d', '%s', '%s'),
                array('%d')
            );
        }

        public function get_total_emails() {
            global $wpdb;
            return (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$this->table_name}"));
        }

        public function remove_exceeding_emails($to_delete) {
            global $wpdb;

            $sql = $wpdb->prepare(
                    "DELETE FROM {$this->table_name}
                     WHERE email_id IN (
                         SELECT email_id FROM (
                             SELECT email_id FROM {$this->table_name}
                             WHERE status IN (%s, %s, %s)
                             ORDER BY created_at ASC
                             LIMIT %d
                         ) AS t
                     )",
                    'sent',
                    'failed',
                    'filtered',
                    $to_delete
                );

            $wpdb->query($sql);
        }

        public function db_update_fix_created_at() {
            global $wpdb;

            // Only run once – ever
            if (get_option('ssmptms_created_at_fixed_v2') === 'yes') {
                return;
            }
        
            $updated = $wpdb->query("
                UPDATE `{$this->table_name}`
                SET created_at = CASE
                    WHEN scheduled_at IS NOT NULL 
                         AND scheduled_at != '0000-00-00 00:00:00' 
                    THEN scheduled_at

                    WHEN scheduled_at = '0000-00-00 00:00:00' 
                         OR scheduled_at IS NULL 
                    THEN '2025-01-01 00:00:00'   -- fallback date (or use NOW() if you prefer)

                    ELSE created_at
                END
                WHERE created_at = '0000-00-00 00:00:00'
                   OR created_at IS NULL
            ");
        
            if ($updated !== false) {
                error_log("M4W SMTP Mail Scheduler: Fixed {$updated} rows with broken created_at");
            }
        
            update_option('ssmptms_created_at_fixed_v2', 'yes');
        }

        private function db_update_add_filtered_status() {
            global $wpdb;

            if (get_option('ssmptms_status_filtered_added') === 'yes') {
                return;
            }

            if (!$this->table_exists()) {
                return;
            }

            $column = $wpdb->get_row($wpdb->prepare("SHOW COLUMNS FROM {$this->table_name} LIKE %s", 'status'));
            if (!$column || empty($column->Type)) {
                return;
            }

            if (strpos($column->Type, 'filtered') !== false) {
                update_option('ssmptms_status_filtered_added', 'yes');
                return;
            }

            $updated = $wpdb->query("ALTER TABLE {$this->table_name} MODIFY status ENUM('queued', 'processing', 'sent', 'failed', 'filtered') DEFAULT 'queued'");
            if ($updated !== false) {
                update_option('ssmptms_status_filtered_added', 'yes');
            }
        }

        private function db_update_add_paused_cancelled_status() {
            global $wpdb;

            if (get_option('ssmptms_status_paused_cancelled_added') === 'yes') {
                return;
            }

            if (!$this->table_exists()) {
                return;
            }

            $column = $wpdb->get_row($wpdb->prepare("SHOW COLUMNS FROM {$this->table_name} LIKE %s", 'status'));
            if (!$column || empty($column->Type)) {
                return;
            }

            if (strpos($column->Type, Constants::STATUS_PAUSED) !== false && strpos($column->Type, Constants::STATUS_CANCELLED) !== false) {
                update_option('ssmptms_status_paused_cancelled_added', 'yes');
                return;
            }

            $statuses = implode("', '", Constants::ALL_STATUSES);
            $updated  = $wpdb->query("ALTER TABLE {$this->table_name} MODIFY status ENUM('{$statuses}') DEFAULT 'queued'");
            if ($updated !== false) {
                update_option('ssmptms_status_paused_cancelled_added', 'yes');
            }
        }

        public function db_update_clean_sent_content() {
            global $wpdb;

            if (get_option('ssmptms_sent_content_cleaned') === 'yes') {
                return;
            }

            if (!$this->table_exists()) {
                return;
            }

            $updated = $wpdb->query(
                "UPDATE {$this->table_name}
                 SET message = '',
                     headers = NULL
                 WHERE status = 'sent'
                   AND (message != '' OR headers IS NOT NULL)"
            );

            if ($updated !== false) {
                error_log("M4W SMTP Mail Scheduler: Cleaned content of {$updated} sent emails");
            }

            update_option('ssmptms_sent_content_cleaned', 'yes');
        }
    }
}

?>
