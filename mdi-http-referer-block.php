<?php

/**
 * Plugin Name:       Smart Traffic Source Filter for WordPress
 * Description:       Hide elements or redirect users when arriving from configured referrer domains. Supports PHP-side and client-side checks and optional notification.
 * Version:           1.0.6
 * Author:            Medium Interactive
 * Author URI:        https://mediuminteractive.com/
 * License:           GPL-2.0+
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       mdi-http-referer-block
 */

if (!defined('ABSPATH')) {
    exit;
}


/**
 * Default options
 */
function mdihtreb_get_default_options()
{
    return array(
        'show_notification' => 0,
        'enable_js_check' => 0,
        'syndicated_domains' => '',
        'element_selector' => '',
        'redirect_url' => '',
        'cookie_lifetime' => 1, // days
        'plugin_active' => 1,
        'desired_action' => 'hide',

    );
}

/**
 * Return a selector that is safe to append to a CSS rule.
 */
function mdihtreb_sanitize_selector($selector)
{
    $selector = trim(wp_strip_all_tags($selector));

    // Braces, semicolons, and markup delimiters could break out of the intended rule.
    if (preg_match('/[{};<>]/', $selector)) {
        return '';
    }

    return substr($selector, 0, 255);
}

/**
 * Queue front-end assets before WordPress prints styles and scripts.
 */
function mdihtreb_enqueue_frontend_assets()
{
    if (is_admin()) {
        return;
    }

    $options = wp_parse_args(get_option('mdihtreb_settings', array()), mdihtreb_get_default_options());
    if (empty($options['plugin_active'])) {
        return;
    }

    if (isset($_COOKIE['mdihtreb_syndicated_ref']) && '1' === $_COOKIE['mdihtreb_syndicated_ref']) {
        if ('hide' === $options['desired_action']) {
            $selector = mdihtreb_sanitize_selector($options['element_selector']);
            if ('' !== $selector) {
                wp_register_style('mdihtreb-hide-elements', false, array(), '1.0.5');
                wp_enqueue_style('mdihtreb-hide-elements');
                wp_add_inline_style('mdihtreb-hide-elements', $selector . ' { display: none !important; }');
            }
        }
    }

    if (!empty($options['enable_js_check'])) {
        $domains = array_filter(array_map('trim', explode(',', $options['syndicated_domains'])));
        $data = array(
            'domains' => array_values($domains),
            'element_selector' => 'hide' === $options['desired_action'] ? mdihtreb_sanitize_selector($options['element_selector']) : '',
            'redirect_url' => 'redirect' === $options['desired_action'] ? esc_url_raw($options['redirect_url']) : '',
            'cookie_lifetime' => max(1, (int) $options['cookie_lifetime']),
            'cookie_path' => defined('COOKIEPATH') ? COOKIEPATH : '/',
            'cookie_name' => 'mdihtreb_syndicated_ref',
        );

        wp_register_script('mdihtreb-referrer-tracker', plugins_url('assets/js/mdi-referrer-tracker.js', __FILE__), array(), '1.0.5', true);
        wp_enqueue_script('mdihtreb-referrer-tracker');
        wp_localize_script('mdihtreb-referrer-tracker', 'mdihtrebReferrerData', $data);
    }
}
add_action('wp_enqueue_scripts', 'mdihtreb_enqueue_frontend_assets');

/**
 * Check referrer and set cookie early (PHP-side)
 */
function mdihtreb_check_and_set_cookie()
{
    // Only run on front-end requests
    if (is_admin()) {
        return;
    }

    // Match an explicit campaign source first, then the HTTP referrer header.
    $referrer = isset($_GET['utm_referrer']) ? sanitize_text_field(wp_unslash($_GET['utm_referrer'])) : '';
    if ('' === $referrer && isset($_SERVER['HTTP_REFERER'])) {
        $referrer = esc_url_raw(wp_unslash($_SERVER['HTTP_REFERER']));
    }
    $referrer = trim(sanitize_text_field($referrer));

    $options = wp_parse_args(get_option('mdihtreb_settings', array()), mdihtreb_get_default_options());
    if (empty($options['plugin_active'])) {
        return;
    }

    $domains_raw = $options['syndicated_domains'];
    if (empty($domains_raw)) {
        return;
    }

    $domains = array_filter(array_map('trim', explode(',', $domains_raw)));
    if (empty($domains)) {
        return;
    }

    foreach ($domains as $domain) {
        if ('' === $domain) {
            continue;
        }

        if (stripos($referrer, $domain) !== false) {
            $lifetime = max(1, (int) $options['cookie_lifetime']) * DAY_IN_SECONDS;
            $cookie_path = defined('COOKIEPATH') ? COOKIEPATH : '/';
            $cookie_domain = defined('COOKIE_DOMAIN') ? COOKIE_DOMAIN : '';

            // secure flag - only set true if site serves over https
            $secure = is_ssl();

            // httponly true to reduce JS access; but JS check may want to set cookie itself
            setcookie('mdihtreb_syndicated_ref', '1', time() + $lifetime, $cookie_path, $cookie_domain, $secure, true);

            // Also set in global for immediate PHP checks
            $_COOKIE['mdihtreb_syndicated_ref'] = '1';

            if ('redirect' === $options['desired_action'] && !empty($options['redirect_url'])) {
                $redirect = esc_url_raw($options['redirect_url']);
                $request_uri = isset($_SERVER['REQUEST_URI']) ? wp_unslash($_SERVER['REQUEST_URI']) : '/';
                $current_url = set_url_scheme(home_url($request_uri));

                // Do not redirect a request to its own destination.
                if (!empty($redirect) && untrailingslashit($redirect) !== untrailingslashit($current_url)) {
                    wp_redirect($redirect, 302, 'Smart Traffic Source Filter');
                    exit;
                }
            }

            break;
        }
    }
}
add_action('init', 'mdihtreb_check_and_set_cookie', 1);

/**
 * Output the optional referrer notice.
 */
function mdihtreb_show_syndicated_notice()
{
    if (is_admin()) {
        return;
    }

    $options = wp_parse_args(get_option('mdihtreb_settings', array()), mdihtreb_get_default_options());
    if (empty($options['plugin_active'])) {
        return;
    }

    // Show notification — sanitize output and escape.
    if (!empty($options['show_notification']) && !empty($_SERVER['HTTP_REFERER'])) {
        $referrer = sanitize_text_field(esc_url_raw(wp_unslash($_SERVER['HTTP_REFERER'])));

        // Display only host + path, avoid showing query params or credentials
        $ref_host = wp_parse_url($referrer, PHP_URL_HOST) ? wp_parse_url($referrer, PHP_URL_HOST) : $referrer;
        $ref_path = wp_parse_url($referrer, PHP_URL_PATH) ? wp_parse_url($referrer, PHP_URL_PATH) : '';

        printf(
            '<div class="mdihtreb-referrer-notice" role="status" aria-live="polite" style="position:fixed;bottom:0;left:0;right:0;background:#f1c40f;color:#000;padding:10px;text-align:center;z-index:9999;">%s %s%s</div>',
            esc_html__('You came from:', 'mdi-http-referer-block'),
            esc_html($ref_host),
            $ref_path ? esc_html($ref_path) : ''
        );
    }

    // Assets are queued on wp_enqueue_scripts, before WordPress prints them.
}
add_action('wp_footer', 'mdihtreb_show_syndicated_notice', 20);

/**
 * Settings registration
 */
function mdihtreb_register_settings()
{
    register_setting(
        'mdihtreb_settings_group',
        'mdihtreb_settings',
        array('sanitize_callback' => 'mdihtreb_sanitize_settings')
    );

    add_settings_section(
        'mdihtreb_main_section',
        __('MDI HTTP Referer Settings', 'mdi-http-referer-block'),
        '__return_false',
        'mdihtreb-referer-settings'
    );

    add_settings_field(
        'mdihtreb_show_notification',
        __('Show Notification', 'mdi-http-referer-block'),
        'mdihtreb_field_show_notification_cb',
        'mdihtreb-referer-settings',
        'mdihtreb_main_section'
    );

    add_settings_field(
        'mdihtreb_enable_js_check',
        __('Enable JavaScript Referer Check', 'mdi-http-referer-block'),
        'mdihtreb_field_enable_js_cb',
        'mdihtreb-referer-settings',
        'mdihtreb_main_section'
    );
}
add_action('admin_init', 'mdihtreb_register_settings');

/* Settings field callbacks */
function mdihtreb_field_show_notification_cb()
{
    $options = wp_parse_args(get_option('mdihtreb_settings', array()), mdihtreb_get_default_options());
    printf(
        '<input type="checkbox" name="mdihtreb_settings[show_notification]" value="1" %s /> <span class="description">%s</span>',
        checked(1, $options['show_notification'], false),
        esc_html__('Show HTTP Referer source in a small notification at the bottom of the page.', 'mdi-http-referer-block')
    );
}

function mdihtreb_field_enable_js_cb()
{
    $options = wp_parse_args(get_option('mdihtreb_settings', array()), mdihtreb_get_default_options());
    printf(
        '<input type="checkbox" name="mdihtreb_settings[enable_js_check]" value="1" %s /> <span class="description">%s</span>',
        checked(1, $options['enable_js_check'], false),
        esc_html__('Enable client-side referrer checking (useful when referrer not present during server-side init).', 'mdi-http-referer-block')
    );
}

/**
 * Sanitize settings
 */
function mdihtreb_sanitize_settings($input)
{
    $defaults = mdihtreb_get_default_options();
    $output = array();
    // capability check
    if (!current_user_can('manage_options')) {
        return get_option('mdihtreb_settings', $defaults);
    }

    // boolean flags
    $output['show_notification'] = !empty($input['show_notification']) ? 1 : 0;
    $output['enable_js_check'] = !empty($input['enable_js_check']) ? 1 : 0;

    $output['plugin_active'] = !empty($input['plugin_active']) ? 1 : 0;
    $output['desired_action'] = isset($input['desired_action']) && 'redirect' === $input['desired_action'] ? 'redirect' : 'hide';

    // syndicated domains - keep as comma-separated list of domains/strings
    $domains_raw = isset($input['syndicated_domains']) ? sanitize_text_field(wp_unslash($input['syndicated_domains'])) : '';
    // normalize multiple commas / whitespace
    $parts = array_filter(array_map('trim', explode(',', $domains_raw)));
    $output['syndicated_domains'] = implode(', ', $parts);

    // element selector - limit length and sanitize
    $selector = isset($input['element_selector']) ? mdihtreb_sanitize_selector(wp_unslash($input['element_selector'])) : '';
    $output['element_selector'] = substr($selector, 0, 255);

    // redirect url - validate
    $redirect = isset($input['redirect_url']) ? esc_url_raw($input['redirect_url']) : '';
    $output['redirect_url'] = $redirect;

    // cookie lifetime
    $lifetime = isset($input['cookie_lifetime']) ? absint($input['cookie_lifetime']) : $defaults['cookie_lifetime'];
    $output['cookie_lifetime'] = max(1, $lifetime);

    return $output;
}

/**
 * Settings page HTML
 */
function mdihtreb_settings_page()
{
    if (!current_user_can('manage_options')) return;
    $tab = isset($_GET['tab']) ? sanitize_key(wp_unslash($_GET['tab'])) : 'settings';
    if (!in_array($tab, array('settings', 'how-to-use', 'support'), true)) $tab = 'settings';
    $base_url = admin_url('options-general.php?page=mdihtreb-referer-settings');
    $options = wp_parse_args(get_option('mdihtreb_settings', array()), mdihtreb_get_default_options());
?>
    <div class="wrap mdihtreb-settings">
        <h1><?php esc_html_e('Smart Traffic Source Filter', 'mdi-http-referer-block'); ?></h1>
        <nav class="nav-tab-wrapper" aria-label="<?php esc_attr_e('Smart Traffic Source Filter sections', 'mdi-http-referer-block'); ?>">
            <?php foreach (array('settings' => __('Settings', 'mdi-http-referer-block'), 'how-to-use' => __('How to Use', 'mdi-http-referer-block'), 'support' => __('Support', 'mdi-http-referer-block')) as $key => $label) : ?>
                <a href="<?php echo esc_url(add_query_arg('tab', $key, $base_url)); ?>" class="nav-tab <?php echo $key === $tab ? 'nav-tab-active' : ''; ?>"><?php echo esc_html($label); ?></a>
            <?php endforeach; ?>
        </nav>
        <?php if ('how-to-use' === $tab) : ?>
            <div class="card mdihtreb-card">
                <h2><?php esc_html_e('How to Use', 'mdi-http-referer-block'); ?></h2>
                <ol>
                    <li><?php esc_html_e('Enter one or more source domains in Blocked Referer Domains, separated by commas. For example: example.com, partner.example.', 'mdi-http-referer-block'); ?></li>
                    <li><?php esc_html_e('Choose Redirect or Hide Elements and enter the corresponding value.', 'mdi-http-referer-block'); ?></li>
                    <li><?php esc_html_e('Save changes and test from a configured source domain.', 'mdi-http-referer-block'); ?></li>
                </ol>
                <p class="description"><?php esc_html_e('Client-side checking is a fallback and cannot restore a referrer removed by a browser.', 'mdi-http-referer-block'); ?></p>
            </div>
        <?php elseif ('support' === $tab) : ?>
            <div class="card mdihtreb-card">
                <h2><?php esc_html_e('Get Support from Medium Interactive', 'mdi-http-referer-block'); ?></h2>
                <p><?php esc_html_e('Questions, bugs, or feature requests? Contact the team at Medium Interactive.', 'mdi-http-referer-block'); ?></p>
                <p><a href="https://mediuminteractive.com/contact/" target="_blank" rel="noopener noreferrer" class="button button-primary button-hero"><?php esc_html_e('Contact Medium Interactive', 'mdi-http-referer-block'); ?></a></p>
            </div>
        <?php else : ?>
            <div class="notice notice-warning inline">
                <p><strong><?php esc_html_e('Important:', 'mdi-http-referer-block'); ?></strong> <?php esc_html_e('This plugin can only act on a visitor referrer when the browser or server provides one. Browsers, privacy extensions, redirects, and a site’s Referrer-Policy can intentionally remove the HTTP_REFERER header or browser referrer value. When that happens, the plugin cannot identify the visitor’s source and its hide or redirect rules will not run. This is outside the plugin’s control.', 'mdi-http-referer-block'); ?></p>
            </div>
            <form method="post" action="options.php"><?php settings_fields('mdihtreb_settings_group'); ?>
                <div class="mdihtreb-grid"><label><?php esc_html_e('Activate/Deactivate', 'mdi-http-referer-block'); ?></label>
                    <div><label class="mdihtreb-switch"><input type="checkbox" name="mdihtreb_settings[plugin_active]" value="1" <?php checked(1, $options['plugin_active']); ?>><span></span></label><strong><?php esc_html_e('Plugin filter is active', 'mdi-http-referer-block'); ?></strong>
                        <p class="description"><?php esc_html_e('Turns the filter on or off for flagged visitors.', 'mdi-http-referer-block'); ?></p>
                    </div><label for="mdihtreb-domains"><?php esc_html_e('Blocked Referer Domain(s)', 'mdi-http-referer-block'); ?></label>
                    <div><textarea id="mdihtreb-domains" name="mdihtreb_settings[syndicated_domains]" rows="4"><?php echo esc_textarea($options['syndicated_domains']); ?></textarea>
                        <p class="description"><?php esc_html_e('Comma-separated list. Partial domain matches are supported (e.g. example.com, partner.example).', 'mdi-http-referer-block'); ?></p>
                    </div><label for="mdihtreb-cookie"><?php esc_html_e('Cookie Lifetime (Days)', 'mdi-http-referer-block'); ?></label>
                    <div><input id="mdihtreb-cookie" type="number" name="mdihtreb_settings[cookie_lifetime]" value="<?php echo esc_attr($options['cookie_lifetime']); ?>" min="1" class="small-text">
                        <p class="description"><?php esc_html_e('Number of days the cookie remains valid.', 'mdi-http-referer-block'); ?></p>
                    </div>
                </div>
                <section class="mdihtreb-action">
                    <div class="mdihtreb-grid mdihtreb-grid-2">
                        <label for="mdihtreb-choice"><?php esc_html_e('Desired Action', 'mdi-http-referer-block'); ?></label>
                        <div class="mdihtreb-choice">
                            <label class="mdihtreb-switch"><input type="checkbox" id="mdihtreb-action-toggle" <?php checked('redirect', $options['desired_action']); ?>><span></span></label>
                            <strong id="mdihtreb-action-name"></strong>
                            <input type="hidden" id="mdihtreb-action-value" name="mdihtreb_settings[desired_action]" value="<?php echo esc_attr($options['desired_action']); ?>">
                            <p class="description"><?php esc_html_e('This plugin has 2 options. 1. Redirect users to a desired URL. 2. Hide specific elements on a page.', 'mdi-http-referer-block'); ?></p>
                        </div>

                        <div>
                            <label id="mdihtreb-redirect-label" for="mdihtreb-redirect"><?php esc_html_e('1. Redirect URL', 'mdi-http-referer-block'); ?></label>
                            <div class="action-notice">Desired Action toggle must equal "Redirect"</div>
                        </div>
                        <div id="mdihtreb-redirect-section" class="mdihtreb-action-setting">
                            <input id="mdihtreb-redirect" type="url" name="mdihtreb_settings[redirect_url]" value="<?php echo esc_attr($options['redirect_url']); ?>" class="regular-text">
                            <p class="description"><?php esc_html_e('Optional. When set, flagged visitors will be redirected to this URL.', 'mdi-http-referer-block'); ?></p>
                        </div>

                        <div>
                            <label id="mdihtreb-selector-label" for="mdihtreb-selector"><?php esc_html_e('2. Element Selector to Hide', 'mdi-http-referer-block'); ?></label>
                            <div class="action-notice">Desired Action toggle must equal "Hide Elements"</div>
                        </div>
                        <div id="mdihtreb-selector-section" class="mdihtreb-action-setting">
                            <textarea id="mdihtreb-selector" name="mdihtreb_settings[element_selector]" rows="3"><?php echo esc_textarea($options['element_selector']); ?></textarea>
                            <p class="description"><?php esc_html_e('CSS selector to hide for flagged visitors. Example: .price, #buy-button', 'mdi-http-referer-block'); ?></p>
                        </div>
                    </div>

                </section>
                <div class="mdihtreb-grid"><label><?php esc_html_e('Show Notification', 'mdi-http-referer-block'); ?></label>
                    <div>
                        <label class="mdihtreb-switch"><input type="checkbox" name="mdihtreb_settings[show_notification]" value="1" <?php checked(1, $options['show_notification']); ?>><span></span></label>
                        <strong><?php esc_html_e('Show HTTP Referer source in a small notification at the bottom of the page.', 'mdi-http-referer-block'); ?></strong>
                        <p class="description"><?php esc_html_e('A yellow box appears at the bottom of the screen showing the referrer source (such as partner.example), if one exists.', 'mdi-http-referer-block'); ?></p>
                        <p class="description"><b><?php esc_html_e('Warning: this displays to all site visitors. Use for testing only.', 'mdi-http-referer-block'); ?></b></p>
                    </div>

                    <label><?php esc_html_e('Enable JavaScript Referer Check', 'mdi-http-referer-block'); ?></label>
                    <div><label class="mdihtreb-switch"><input type="checkbox" name="mdihtreb_settings[enable_js_check]" value="1" <?php checked(1, $options['enable_js_check']); ?>><span></span></label>
                        <strong><?php esc_html_e('Enable client-side referrer checking (useful when referrer not present during server-side init).', 'mdi-http-referer-block'); ?></strong>
                        <p class="description"><?php esc_html_e("How this works: this is a backup. If the original server request did not send a referrer, a script in the visitor's browser first checks the utm_referrer URL parameter, then the browser referrer. It cannot recover a referrer the browser has removed.", 'mdi-http-referer-block'); ?></p>
                    </div>

                    <label><?php esc_html_e('Enable Logging', 'mdi-http-referer-block'); ?></label>
                    <div><label class="mdihtreb-switch disabled"><input type="checkbox" disabled aria-disabled="true" style="display: none;"><span></span></label>
                        <strong class="disabled"><?php esc_html_e('Off', 'mdi-http-referer-block'); ?></strong>
                        <p class="description disabled"><?php esc_html_e("Coming soon.", 'mdi-http-referer-block'); ?></p>
                    </div>

                </div><?php submit_button(__('Save Changes', 'mdi-http-referer-block')); ?>
            </form>
        <?php endif; ?>
    </div>
    <style>
        .mdihtreb-settings {
            max-width: 1120px
        }

        .mdihtreb-card {
            max-width: 720px
        }

        .mdihtreb-grid {
            display: grid;
            grid-template-columns: 315px minmax(0, 1fr);
            gap: 20px 32px;
            padding: 20px 4px;
            align-items: start
        }

        .mdihtreb-grid-2 {
            grid-template-columns: 286px minmax(0, 1fr);
        }

        .mdihtreb-grid label {
            font-size: 16px;
            font-weight: 600
        }

        .mdihtreb-grid textarea {
            width: 100%;
            max-width: 600px
        }

        .mdihtreb-action {
            border-left: 6px solid #2271b1;
            background: #e6e7e9;
            padding: 2px 20px;
            margin: 20px 0
        }

        .mdihtreb-action-setting.is-inactive,
        .mdihtreb-action-setting.is-inactive input,
        .mdihtreb-action-setting.is-inactive textarea,
        .mdihtreb-grid-2 label.is-inactive {
            color: #8c8f94;
        }

        .action-notice {
            background: #fef8ee;
            padding: 5px 7px;
            margin-top: 5px;
            border: 1px solid #e7b460;
            font-weight: 600;
            font-style: italic;
            font-size: 12px;
        }

        .mdihtreb-action-setting.is-inactive {
            opacity: .55;
            pointer-events: none;
        }

        .mdihtreb-action-setting.is-inactive input,
        .mdihtreb-action-setting.is-inactive textarea {
            background-color: #f0f0f1;
            border-color: #c3c4c7;
        }

        .mdihtreb-switch {
            display: inline-block;
            vertical-align: middle;
            margin-right: 14px
        }

        .mdihtreb-switch.disabled {
            cursor: not-allowed;
            opacity: .5
        }

        .mdihtreb-switch.disabled span {
            background: #8c8f94
        }

        .mdihtreb-settings .disabled {
            color: #8c8f94
        }

        .mdihtreb-settings p.description.disabled {
            opacity: .75
        }

        .mdihtreb-switch input {
            position: absolute;
            opacity: 0
        }

        .mdihtreb-switch span {
            display: block;
            width: 58px;
            height: 30px;
            background: #8c8f94;
            border-radius: 20px;
            position: relative
        }

        p.description {
            padding-left: 20px;
            font-style: italic;
            padding-top: 2px;
        }

        .mdihtreb-switch span:after {
            content: '';
            position: absolute;
            width: 22px;
            height: 22px;
            top: 4px;
            left: 4px;
            background: #fff;
            border-radius: 50%;
            transition: .2s
        }

        .mdihtreb-switch input:checked+span {
            background: #2271b1
        }

        .mdihtreb-switch input:checked+span:after {
            left: 32px
        }

        @media(max-width:782px) {
            .mdihtreb-grid {
                grid-template-columns: 1fr;
                gap: 12px
            }

            .mdihtreb-choice {
                margin-left: 0
            }
        }
    </style>
    <script>
        document.addEventListener('DOMContentLoaded', function() {
            var t = document.getElementById('mdihtreb-action-toggle'),
                v = document.getElementById('mdihtreb-action-value'),
                n = document.getElementById('mdihtreb-action-name'),
                r = document.getElementById('mdihtreb-redirect'),
                s = document.getElementById('mdihtreb-selector'),
                rl = document.getElementById('mdihtreb-redirect-label'),
                rs = document.getElementById('mdihtreb-redirect-section'),
                sl = document.getElementById('mdihtreb-selector-label'),
                ss = document.getElementById('mdihtreb-selector-section');
            if (!t || !v || !n || !r || !s || !rl || !rs || !sl || !ss) return;

            function setInactive(element, inactive) {
                element.classList.toggle('is-inactive', inactive);
            }

            function sync() {
                var a = t.checked ? 'redirect' : 'hide';
                v.value = a;
                n.textContent = a === 'redirect' ? 'Redirect' : 'Hide Elements';
                setInactive(rl, a !== 'redirect');
                setInactive(rs, a !== 'redirect');
                setInactive(sl, a !== 'hide');
                setInactive(ss, a !== 'hide');
                // Keep both values enabled so switching actions never discards either saved setting.
            }
            t.addEventListener('change', sync);
            sync();
        });
    </script>
<?php
}

/**
 * Register admin menu
 */
function mdihtreb_register_settings_page()
{
    add_options_page(
        __('Smart Traffic Source Filter', 'mdi-http-referer-block'),
        __('Smart Traffic Source Filter', 'mdi-http-referer-block'),
        'manage_options',
        'mdihtreb-referer-settings',
        'mdihtreb_settings_page'
    );
}
add_action('admin_menu', 'mdihtreb_register_settings_page');
