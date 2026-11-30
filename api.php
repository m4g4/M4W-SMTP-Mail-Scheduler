<?php

if (!defined('ABSPATH')) {
    exit; // Exit if accessed directly
}

if (!function_exists('ssmptms_queue_api_version')) {
    function ssmptms_queue_api_version(): string {
        return Ssmptms\Constants::PLUGIN_VERSION;
    }
}

if (!function_exists('ssmptms_get_group_queue_stats')) {
    function ssmptms_get_group_queue_stats($group_id, $subject = ''): array {
        return Ssmptms\Email_Queue::get_instance()->get_group_stats(absint($group_id), (string) $subject);
    }
}

if (!function_exists('ssmptms_has_group_queue_rows')) {
    function ssmptms_has_group_queue_rows($group_id, $statuses = []): bool {
        return Ssmptms\Email_Queue::get_instance()->has_group_rows(absint($group_id), (array) $statuses);
    }
}

if (!function_exists('ssmptms_pause_group_queue')) {
    function ssmptms_pause_group_queue($group_id): int {
        $updated = Ssmptms\Email_Queue::get_instance()->set_group_status(
            absint($group_id),
            [Ssmptms\Constants::STATUS_QUEUED, Ssmptms\Constants::STATUS_FAILED],
            Ssmptms\Constants::STATUS_PAUSED
        );

        ssmptms_refresh_group_queue_state();

        return $updated;
    }
}

if (!function_exists('ssmptms_resume_group_queue')) {
    function ssmptms_resume_group_queue($group_id): int {
        $updated = Ssmptms\Email_Queue::get_instance()->set_group_status(
            absint($group_id),
            [Ssmptms\Constants::STATUS_PAUSED],
            Ssmptms\Constants::STATUS_QUEUED,
            true
        );

        ssmptms_refresh_group_queue_state();

        return $updated;
    }
}

if (!function_exists('ssmptms_cancel_group_queue')) {
    function ssmptms_cancel_group_queue($group_id): int {
        $updated = Ssmptms\Email_Queue::get_instance()->set_group_status(
            absint($group_id),
            [
                Ssmptms\Constants::STATUS_QUEUED,
                Ssmptms\Constants::STATUS_FAILED,
                Ssmptms\Constants::STATUS_PAUSED,
            ],
            Ssmptms\Constants::STATUS_CANCELLED
        );

        ssmptms_refresh_group_queue_state();

        return $updated;
    }
}

if (!function_exists('ssmptms_delete_group_queue')) {
    function ssmptms_delete_group_queue($group_id): int {
        $deleted = Ssmptms\Email_Queue::get_instance()->delete_group_pending(
            absint($group_id),
            [
                Ssmptms\Constants::STATUS_QUEUED,
                Ssmptms\Constants::STATUS_FAILED,
                Ssmptms\Constants::STATUS_PAUSED,
            ]
        );

        ssmptms_refresh_group_queue_state();

        return $deleted;
    }
}

if (!function_exists('ssmptms_refresh_group_queue_state')) {
    function ssmptms_refresh_group_queue_state(): void {
        $queue = Ssmptms\Email_Queue::get_instance();

        update_option(Ssmptms\Constants::CURRENT_QUEUE_COUNT, $queue->get_email_entry_count_for_sending());

        if ($queue->has_email_entries_for_sending()) {
            Ssmptms\schedule_cron_event();
        } else {
            Ssmptms\unschedule_cron_event();
        }
    }
}
