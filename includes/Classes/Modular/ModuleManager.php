<?php

namespace WISECAMPAIGN\Classes\Modular;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * ModuleManager
 * 
 * Handles the modular architecture for WiseCampaign features.
 * Allows registering independent React/Vite modules and enqueuing their assets.
 */
class ModuleManager
{
    private static $instance = null;
    private $modules = [];
    private $extensions = [];
    private $plugin_path;
    private $plugin_url;

    private function __construct()
    {
        $this->plugin_path = defined('WISECAMPAIGN_DIR_PATH') ? WISECAMPAIGN_DIR_PATH : plugin_dir_path(dirname(dirname(dirname(dirname(__FILE__)))));
        $plugin_url_full = defined('WISECAMPAIGN_DIR_URL') ? WISECAMPAIGN_DIR_URL : plugin_dir_url(dirname(dirname(dirname(dirname(__FILE__)))));
        $this->plugin_url = trailingslashit($plugin_url_full);

        // Hook into admin menu and scripts
        add_action('admin_enqueue_scripts', [$this, 'enqueue_module_assets']);
    }

    public static function get_instance()
    {
        if (null === self::$instance) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    /**
     * Register a new module
     * 
     * @param string $id Unique module ID
     * @param array $config Configuration (name, menu_slug, path, etc). wiseCampaign Pro passes base_path and
     *                      base_url to load a module that ships with Pro from its own folder.
     */
    public function register_module($id, $config)
    {
        $defaults = [
            'name' => '',
            'menu_slug' => $id,
            'module_path' => 'modules/' . $id,
            'entry_point' => 'src/main.jsx',
            'handle' => 'wise-' . $id . '-app',
            'dev_port' => 5173,
            'base_path' => $this->plugin_path,
            'base_url' => $this->plugin_url,
        ];

        $module = array_merge($defaults, $config);
        $module['base_path'] = trailingslashit($module['base_path']);
        $module['base_url'] = trailingslashit($module['base_url']);
        $this->modules[$id] = $module;
    }

    /**
     * Register an add-on script for a module's app (see modules/shared/extensions.js).
     * It loads right after the app's own script, from the add-on plugin's Vite build.
     *
     * @param string $module_id The module the add-on extends
     * @param array  $config    base_path, base_url and module_path of the add-on build; entry_point
     */
    public function register_extension($module_id, $config)
    {
        $extension = array_merge([
            'entry_point' => 'src/main.jsx',
        ], $config);
        $extension['base_path'] = trailingslashit($extension['base_path']);
        $extension['base_url'] = trailingslashit($extension['base_url']);
        $extension['handle'] = 'wise-' . $module_id . '-ext-' . count($this->extensions[$module_id] ?? []);
        $this->extensions[$module_id][] = $extension;
    }

    /**
     * Get all registered modules
     */
    public function get_modules()
    {
        return $this->modules;
    }

    /**
     * Enqueue assets for a specific module if we are on its admin page
     */
    public function enqueue_module_assets($hook)
    {
        // The Freemius opt-in screen replaces the page, so there is nothing for the app to load into
        if (\WISECAMPAIGN\Classes\OptIn::is_showing()) {
            return;
        }

        foreach ($this->modules as $id => $module) {
            // Check if we are on this module's admin page
            if (strpos($hook, $module['menu_slug']) === false) {
                continue;
            }


            // Enqueue WordPress Media
            wp_enqueue_media();

            $module_dist_path = $module['base_path'] . $module['module_path'] . '/dist/';
            $module_dist_url = $module['base_url'] . $module['module_path'] . '/dist/';

            $manifest = $this->get_manifest($module_dist_path);

            if ($manifest && isset($manifest[$module['entry_point']])) {
                $entry = $manifest[$module['entry_point']];

                // Enqueue CSS; the Inter font is bundled with the plugin (assets/fonts)
                if (isset($entry['css'])) {
                    foreach ($entry['css'] as $css_file) {
                        wp_enqueue_style(
                            $module['handle'] . '-style-' . md5($css_file),
                            $module_dist_url . $css_file,
                            [\WISECAMPAIGN\Classes\Fonts::register('Inter')],
                            WISECAMPAIGN_VERSION
                        );
                    }
                }

                // Enqueue JS
                wp_enqueue_script(
                    $module['handle'],
                    $module_dist_url . $entry['file'],
                    self::react_deps(),
                    WISECAMPAIGN_VERSION,
                    true
                );

                // Add module type
                add_filter('script_loader_tag', function ($tag, $handle, $src) use ($module) {
                    if ($handle === $module['handle']) {
                        return self::module_script_tag($tag);
                    }
                    return $tag;
                }, 10, 3);

                $this->enqueue_extensions($id, $module['handle']);

            } else {
                // Development only: the Vite dev server, when WISECAMPAIGN_VITE_DEV is true in wp-config.php
                if (self::vite_dev()) {
                    $dev_port = isset($module['dev_port']) ? $module['dev_port'] : 5173;
                    $dev_url = "http://localhost:{$dev_port}/";

                    wp_enqueue_script('vite-client-' . $id, $dev_url . '@vite/client', self::react_deps(), WISECAMPAIGN_VERSION, true);

                    wp_enqueue_script(
                        $module['handle'] . '-dev',
                        $dev_url . $module['entry_point'],
                        ['vite-client-' . $id],
                        WISECAMPAIGN_VERSION,
                        true
                    );

                    add_filter('script_loader_tag', function ($tag, $handle, $src) use ($module, $id) {
                        if (in_array($handle, [$module['handle'] . '-dev', 'vite-client-' . $id])) {
                            return self::module_script_tag($tag);
                        }
                        return $tag;
                    }, 10, 3);
                }
            }

            // Localize for module
            $localization_handle = (self::vite_dev() && !($manifest && isset($manifest[$module['entry_point']])))
                ? $module['handle'] . '-dev'
                : $module['handle'];

            if (!function_exists('is_plugin_active')) {
                require_once ABSPATH . 'wp-admin/includes/plugin.php';
            }
            $is_wc_active = class_exists('WooCommerce') || is_plugin_active('woocommerce/woocommerce.php');
            $is_wc_installed = file_exists(WP_PLUGIN_DIR . '/woocommerce/woocommerce.php');

            $wc_install_url = wp_nonce_url(
                self_admin_url('update.php?action=install-plugin&plugin=woocommerce'),
                'install-plugin_woocommerce'
            );
            $wc_activate_url = wp_nonce_url(
                self_admin_url('plugins.php?action=activate&plugin=woocommerce/woocommerce.php'),
                'activate-plugin_woocommerce/woocommerce.php'
            );

            $is_pro_active = is_plugin_active('wisecampaign-pro/wisecampaign-pro.php');
            $is_pro_installed = file_exists(WP_PLUGIN_DIR . '/wisecampaign-pro/wisecampaign-pro.php');
            $is_license_active = false;

            if ($is_pro_active && class_exists('\WISECAMPAIGNPRO\Classes\ProPluginLicense')) {
                $is_license_active = \WISECAMPAIGNPRO\Classes\ProPluginLicense::getInstance()->is_activated();
            }

            wp_localize_script($localization_handle, 'wiseModuleData', [
                'apiUrl' => rest_url('wisecampaign/v1/'),
                'pluginUrl' => $this->plugin_url,
                'version' => defined('WISECAMPAIGN_VERSION') ? WISECAMPAIGN_VERSION : '2.2.0',
                'nonce' => wp_create_nonce('wp_rest'),

                'moduleId' => $id,
                // Storefront links that show a design to this admin only, before it goes live
                'previewUrls' => class_exists('\\WISECAMPAIGN\\Classes\\StorefrontPreview') ? \WISECAMPAIGN\Classes\StorefrontPreview::urls() : (object) [],
                'wc' => [
                    'isActive' => $is_wc_active,
                    'isInstalled' => $is_wc_installed,
                    'installUrl' => html_entity_decode($wc_install_url),
                    'activateUrl' => html_entity_decode($wc_activate_url)
                ],
                'pro' => [
                    'isInstalled' => $is_pro_installed,
                    'isActive' => $is_pro_active && $is_license_active,
                    'isLicenseActive' => $is_license_active,
                    'licensePageUrl' => admin_url('admin.php?page=wisecampaign_plugin_license')
                ]
            ]);
        }
    }

    /**
     * Add-on scripts run after the app's script (module scripts run in document order), so the
     * app has shared its React before an add-on uses it. Admin pages call this for each module;
     * a module's storefront app (wiseBanner) calls it after enqueuing its own script.
     *
     * @param string $module_id  The module the add-ons extend
     * @param string $app_handle The app script's handle
     */
    public function enqueue_extensions($module_id, $app_handle)
    {
        foreach ($this->extensions[$module_id] ?? [] as $extension) {
            $dist_path = $extension['base_path'] . $extension['module_path'] . '/dist/';
            $dist_url = $extension['base_url'] . $extension['module_path'] . '/dist/';
            $manifest = $this->get_manifest($dist_path);
            if (!$manifest || !isset($manifest[$extension['entry_point']])) {
                continue;
            }
            $entry = $manifest[$extension['entry_point']];
            foreach ($entry['css'] ?? [] as $css_file) {
                wp_enqueue_style($extension['handle'] . '-style-' . md5($css_file), $dist_url . $css_file, [], WISECAMPAIGN_VERSION);
            }
            wp_enqueue_script($extension['handle'], $dist_url . $entry['file'], [$app_handle], WISECAMPAIGN_VERSION, true);
            $handle = $extension['handle'];
            add_filter('script_loader_tag', function ($tag, $tag_handle, $src) use ($handle) {
                if ($tag_handle === $handle) {
                    return self::module_script_tag($tag);
                }
                return $tag;
            }, 10, 3);
        }
    }

    /**
     * Script dependencies of the apps: the React that WordPress ships (the bundles are built
     * against it, see modules/shared/wpReact.js). react-jsx-runtime came with WordPress 6.6.
     */
    public static function react_deps()
    {
        $deps = ['react', 'react-dom'];
        if (wp_script_is('react-jsx-runtime', 'registered')) {
            $deps[] = 'react-jsx-runtime';
        }
        return $deps;
    }

    /**
     * Whether the apps load from the Vite dev server (development only).
     */
    private static function vite_dev()
    {
        return defined('WISECAMPAIGN_VITE_DEV') && WISECAMPAIGN_VITE_DEV;
    }

    /**
     * Turns WordPress's tag for an enqueued script into a JavaScript module tag: adds
     * type="module" to the tag that loads the file and drops an older type attribute.
     * Used from script_loader_tag filters.
     */
    public static function module_script_tag($tag)
    {
        $tag = preg_replace('/\stype=(["\'])text\/javascript\1/', '', $tag);
        return preg_replace('/<script(?=[^>]*\ssrc=)/', '<script type="module"', $tag, 1);
    }

    private function get_manifest($dist_path)
    {
        $paths = [
            $dist_path . '.vite/manifest.json',
            $dist_path . 'manifest.json'
        ];

        foreach ($paths as $path) {
            if (file_exists($path)) {
                return json_decode(file_get_contents($path), true);
            }
        }
        return null;
    }
}
