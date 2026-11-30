<?php

namespace Ssmptms;

if (!defined('ABSPATH')) {
    exit; // Exit if accessed directly
}

final class Constants {

    // Do not forget to change the header in m4w-smtp-mail-scheduler as well when changing the plugin version.
    public const PLUGIN_VERSION     = '2.1.0';
    public const VERSION     = '1.2';

    /** Queue table */
    public const QUEUE_DB_NAME_OLD = 'simple_smtp_mail_scheduler_queue';
    public const QUEUE_DB_NAME     = 'ssmptms_queue';

    /** Filter rules table */
    public const FILTER_DB_NAME    = 'ssmptms_filters';

    // Plugin
    public const DOMAIN      = 'm4w-smtp-mail-scheduler';
    public const CIPHER      = 'aes-256-cbc';

    public const DB_VERSION     = 'ssmptms_db_version';

    /** Option keys */
    public const PROFILES            = 'ssmptms_profiles';

    public const PROFILE_ACTIVE      = 'ssmptms_profile_active';
    public const EMAILS_PER_UNIT     = 'ssmptms_emails_per_unit';
    public const EMAILS_UNIT         = 'ssmptms_emails_unit';
    public const DISABLE             = 'ssmptms_disable';
    public const ENABLE_SCHEDULER    = 'ssmptms_enable_scheduler';
    
    /** Stored values */
    public const EMAILS_SCHEDULER_LAST_TICK     = 'ssmptms_last_tick';

    public const EMAILS_SCHEDULER_CARRY     = 'ssmptms_carry';
    public const CURRENT_QUEUE_COUNT     = 'ssmptms_current_queue_count';

    // Limits
    public const EMAILS_LOG_MAX_ROWS = 'ssmptms_emails_log_max_rows';
    public const CLEAN_SENT_EMAIL_CONTENT = 'ssmptms_clean_sent_email_content';

    public const MAX_EMAIL_RETRIES = 3;

    // Admin pages
    public const SETTINGS_PAGE = 'ssmptms_settings';
    public const MAILIZEE_SETTINGS_PAGE = 'ssmptms_mailizee';
    public const PROFILE_EDIT_PAGE = 'ssmptms_profile_edit';

    // Admin page sections
    public const SECTION_BASIC = 'basic';
    public const SETTINGS_SECTION_BASIC = 'ssmptms_settings_' . self::SECTION_BASIC;

    public const SECTION_SCHEDULER = 'scheduler';
    public const SETTINGS_SECTION_SCHEDULER = 'ssmptms_settings_' . self::SECTION_SCHEDULER;

    public const SECTION_CRON = 'cron';
    public const SETTINGS_SECTION_CRON = 'ssmptms_settings_' . self::SECTION_CRON;

    // Option groups
    public const GENERAL_OPTION_GROUP = 'ssmptms_option_group';

    // Scheduler
    public const SCHEDULER_EVENT_NAME = 'ssmptms_send_emails_event';
    public const SCHEDULER_SCHEDULE   = 'ssmptms_every_minute';
    public const SCHEDULER_INTERVAL   = 60;
    public const SCHEDULER_LOCK       = 'ssmptms_scheduler_lock';
    public const SCHEDULER_LOCK_TTL   = 300;

    public const STATUS_QUEUED    = 'queued';
    public const STATUS_PROCESSING = 'processing';
    public const STATUS_SENT      = 'sent';
    public const STATUS_FAILED    = 'failed';
    public const STATUS_FILTERED  = 'filtered';
    public const STATUS_PAUSED    = 'paused';
    public const STATUS_CANCELLED = 'cancelled';

    public const ALL_STATUSES = [
        self::STATUS_QUEUED,
        self::STATUS_PROCESSING,
        self::STATUS_SENT,
        self::STATUS_FAILED,
        self::STATUS_FILTERED,
        self::STATUS_PAUSED,
        self::STATUS_CANCELLED,
    ];

    public const GROUP_HEADER = 'X-M4WML-Group-ID';

    public static function group_header(int $group_id): string {
        return sprintf('%s: id:%d:', self::GROUP_HEADER, absint($group_id));
    }

    public static function get_status_text(string $status): string {
        switch ($status) {
            case self::STATUS_QUEUED: return __('Queued', self::DOMAIN);
            case self::STATUS_PROCESSING: return __('Processing', self::DOMAIN);
            case self::STATUS_SENT: return __('Sent', self::DOMAIN);
            case self::STATUS_FAILED: return __('Failed', self::DOMAIN);
            case self::STATUS_FILTERED: return __('Filtered', self::DOMAIN);
            case self::STATUS_PAUSED: return __('Paused', self::DOMAIN);
            case self::STATUS_CANCELLED: return __('Cancelled', self::DOMAIN);
            default: return '';
        }
    }

    public const UNITS = [ 'minute', 'hour', 'day' ];

    public static function get_unit_text(string $status): string {
        switch ($status) {
            case 'minute': return __('per Minute', self::DOMAIN);
            case 'hour': return __('per Hour', self::DOMAIN);
            case 'day': return __('per Day', self::DOMAIN);
            default: return '';
        }
    }
}
