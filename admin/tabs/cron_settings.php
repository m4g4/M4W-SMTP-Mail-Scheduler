<?php

namespace Ssmptms;

if (!defined('ABSPATH')) {
    exit;
}

if (!class_exists(__NAMESPACE__ . '\\Cron_Settings', false)) {

    class Cron_Settings {

        private static $instance;

        public static function get_instance() {
            if (null === self::$instance) {
                self::$instance = new self();
            }

            return self::$instance;
        }

        public function register_settings() {
            add_settings_section(
                Constants::SECTION_CRON,
                '',
                function() {},
                Constants::SETTINGS_SECTION_CRON
            );

            register_setting(
                Constants::GENERAL_OPTION_GROUP,
                Constants::ENABLE_SCHEDULER,
                [
                    'type'              => 'boolean',
                    'sanitize_callback' => fn($value) => (bool) $value,
                    'default'           => true,
                ]
            );
            add_settings_field(
                'enable_scheduler',
                __('Enable email scheduler', Constants::DOMAIN),
                [$this, 'enable_scheduler_callback'],
                Constants::SETTINGS_SECTION_CRON,
                Constants::SECTION_CRON
            );

            register_setting(
                Constants::GENERAL_OPTION_GROUP,
                Constants::EMAILS_PER_UNIT,
                [
                    'type'              => 'integer',
                    'sanitize_callback' => [$this, 'sanitize_emails_per_unit'],
                    'default'           => 5,
                ]
            );
            register_setting(
                Constants::GENERAL_OPTION_GROUP,
                Constants::EMAILS_UNIT,
                [
                    'type'              => 'string',
                    'sanitize_callback' => [$this, 'sanitize_emails_unit'],
                    'default'           => 'minute',
                ]
            );
            add_settings_field(
                'emails_per_unit',
                __('Emails per unit', Constants::DOMAIN),
                [$this, 'emails_per_unit_callback'],
                Constants::SETTINGS_SECTION_CRON,
                Constants::SECTION_CRON
            );
        }

        public function render_tab() {
            $wp_cron_disabled = defined('DISABLE_WP_CRON') && DISABLE_WP_CRON;
            $queueing_enabled = (bool) get_option(Constants::ENABLE_SCHEDULER, true);
            $cron_url         = site_url('wp-cron.php?doing_wp_cron');
            ?>
            <div class="wrap ssmptms-cron m4w_admin">
                <form method="post" action="options.php">
                    <?php settings_fields(Constants::GENERAL_OPTION_GROUP); ?>
                    <div class="m4w_card m4w_card_medium m4w_card_spaced">
                        <div class="m4w_card_body">
                            <h3><?php echo esc_html__('Queue processing', Constants::DOMAIN); ?></h3>
                            <p class="description"><?php echo esc_html__('These settings control how emails are queued and how fast the cron sends them. They are separate from the WordPress cron mode shown below.', Constants::DOMAIN); ?></p>
                            <?php do_settings_sections(Constants::SETTINGS_SECTION_CRON); ?>
                            <?php submit_button(); ?>
                        </div>
                    </div>
                </form>

                <?php if ($queueing_enabled) : ?>
                    <div class="ssmptms-cron-intro">
                        <h3><?php echo esc_html__('How cron should run', Constants::DOMAIN); ?></h3>
                        <p class="description"><?php echo esc_html__('Choose one approach. Both options use the same scheduler, and the DISABLE_WP_CRON setting decides which one is active.', Constants::DOMAIN); ?></p>
                    </div>

                    <div class="ssmptms-cron-grid">
                        <div class="m4w_card m4w_card_small <?php echo esc_attr($wp_cron_disabled ? '' : 'm4w_card_active'); ?>">
                            <div class="m4w_card_body">
                                <h3>
                                    <?php echo esc_html__('Option 1: WordPress cron', Constants::DOMAIN); ?>
                                    <?php if (!$wp_cron_disabled) : ?>
                                        <span class="ssmptms-cron-badge ssmptms-cron-badge--active"><?php echo esc_html__('Active', Constants::DOMAIN); ?></span>
                                    <?php endif; ?>
                                </h3>
                                <p><?php echo esc_html__('Leave DISABLE_WP_CRON unset or set it to false. WordPress will trigger scheduled tasks when visitors load pages.', Constants::DOMAIN); ?></p>
                                <ul>
                                    <li><?php echo esc_html__('No hosting provider setup is required.', Constants::DOMAIN); ?></li>
                                    <li><?php echo esc_html__('Best for sites with regular traffic.', Constants::DOMAIN); ?></li>
                                    <li><?php echo esc_html__('Low traffic can delay or prevent precise cron ticks.', Constants::DOMAIN); ?></li>
                                </ul>
                            </div>
                        </div>

                        <div class="m4w_card m4w_card_small <?php echo esc_attr($wp_cron_disabled ? 'm4w_card_active' : ''); ?>">
                            <div class="m4w_card_body">
                                <h3>
                                    <?php echo esc_html__('Option 2: System cron', Constants::DOMAIN); ?>
                                    <span class="ssmptms-cron-badge"><?php echo esc_html__('Recommended', Constants::DOMAIN); ?></span>
                                    <?php if ($wp_cron_disabled) : ?>
                                        <span class="ssmptms-cron-badge ssmptms-cron-badge--active"><?php echo esc_html__('Active', Constants::DOMAIN); ?></span>
                                    <?php endif; ?>
                                </h3>
                                <p><?php echo esc_html__('Disable WordPress page-visit cron and let the hosting provider or server run it on a fixed schedule. This is the recommended option.', Constants::DOMAIN); ?></p>
                                <p><?php echo esc_html__('Add this line to wp-config.php:', Constants::DOMAIN); ?></p>
                                <pre><code>define( 'DISABLE_WP_CRON', true );</code></pre>
                                <p><?php echo esc_html__('Create a cron job that runs every minute and calls:', Constants::DOMAIN); ?></p>
                                <pre><code><?php echo esc_html($cron_url); ?></code></pre>
                                <p><?php echo esc_html__('A typical server command is:', Constants::DOMAIN); ?></p>
                                <pre><code><?php echo esc_html(sprintf('wget -q -O /dev/null %s >/dev/null 2>&1', $cron_url)); ?></code></pre>
                                <p><?php echo esc_html__('WP-CLI alternative for the cron job:', Constants::DOMAIN); ?></p>
                                <pre><code>wp cron event run --due-now</code></pre>
                                <?php if ($wp_cron_disabled) : ?>
                                    <div class="ssmptms-cron-notice">
                                        <h4><?php echo esc_html__('Important', Constants::DOMAIN); ?></h4>
                                        <p><?php echo esc_html__('If DISABLE_WP_CRON is enabled but no system cron job is configured, queued emails will not be sent. Only disable WordPress cron after the external job is running.', Constants::DOMAIN); ?></p>
                                    </div>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                <?php endif; ?>
            </div>
            <?php
        }

        public function enable_scheduler_callback() {
            $value = get_option(Constants::ENABLE_SCHEDULER, true);
            ?>
            <label class="ssmptms-checkbox">
                <input type="checkbox" name="<?php echo esc_attr(Constants::ENABLE_SCHEDULER); ?>"
                       value="1" <?php checked($value, true); ?> />
                <?php echo esc_html__('When enabled, emails will be queued and sent according to the scheduler settings. When disabled, emails will be sent immediately.', Constants::DOMAIN); ?>
            </label>
            <?php
        }

        public function emails_per_unit_callback() {
            $value = (int) get_option(Constants::EMAILS_PER_UNIT, 5);
            $unit  = get_option(Constants::EMAILS_UNIT, 'minute');
            ?>
            <div class="ssmptms-field-row">
                <div class="ssmptms-field ssmptms-field--sm">
                    <input class="ssmptms-input ssmptms-input--sm" type="number" name="<?php echo esc_attr(Constants::EMAILS_PER_UNIT); ?>" value="<?php echo esc_attr($value); ?>" min="1" />
                </div>
                <div class="ssmptms-field">
                    <select class="ssmptms-select" name="<?php echo esc_attr(Constants::EMAILS_UNIT); ?>">
                        <?php
                        foreach (Constants::UNITS as $unit_key) {
                            printf(
                                '<option value="%s" %s>%s</option>',
                                esc_attr($unit_key),
                                selected($unit, $unit_key, false),
                                esc_html(Constants::get_unit_text($unit_key))
                            );
                        }
                        ?>
                    </select>
                </div>
            </div>
            <p class="description"><?php echo esc_html__('Maximum number of emails that can be sent per time unit.', Constants::DOMAIN); ?></p>
            <?php
        }

        public function sanitize_emails_per_unit($value): int {
            $value = absint($value);
            if ($value < 1) {
                add_settings_error(
                    Constants::EMAILS_PER_UNIT,
                    'invalid_emails_per_unit',
                    __('Emails per unit must be a positive number.', Constants::DOMAIN),
                    'error'
                );
                return (int) get_option(Constants::EMAILS_PER_UNIT, 5);
            }

            return $value;
        }

        public function sanitize_emails_unit($value): string {
            if (!in_array($value, Constants::UNITS, true)) {
                add_settings_error(
                    Constants::EMAILS_UNIT,
                    'invalid_emails_unit',
                    __('Invalid time unit selected.', Constants::DOMAIN),
                    'error'
                );
                return get_option(Constants::EMAILS_UNIT, 'minute');
            }

            return $value;
        }
    }
}
