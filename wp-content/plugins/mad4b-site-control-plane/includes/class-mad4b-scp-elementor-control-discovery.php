<?php
if (!defined('ABSPATH')) exit;

/** Read-only discovery of native Elementor control definitions. */
final class MAD4B_SCP_Elementor_Control_Discovery {
    public static function definitions($provider): array {
        if (!is_object($provider) || !is_callable([$provider,'get_controls'])) return [];
        $controls=$provider->get_controls();
        $controls=is_array($controls)?$controls:[];
        // Modern Elementor separates declared style controls in its native stack.
        // get_style_controls() is deprecated and filters by active settings.
        if (is_callable([$provider,'get_stack'])) {
            $stack=$provider->get_stack();
            if (is_array($stack)) {
                foreach (['controls','style_controls'] as $section) {
                    if (is_array($stack[$section]??null)) $controls += $stack[$section];
                }
            }
        }
        return array_filter($controls,static fn($definition,$key)=>is_string($key)&&is_array($definition),ARRAY_FILTER_USE_BOTH);
    }

    public static function responsive(array $definition): bool {
        return !empty($definition['is_responsive']) || !empty($definition['responsive']);
    }

    /** Derive only observed storage keys on actual active devices, for read evidence.
     * An explicit native definition always wins; an alias is not write admission.
     */
    public static function observed_storage(array $controls,array $keys,array $devices): array {
        foreach ($keys as $key) {
            if (!is_string($key) || array_key_exists($key,$controls)) continue;
            foreach ($devices as $device) {
                if (!is_string($device)||$device==='desktop'||!preg_match('/^[a-z0-9_]+$/D',$device)) continue;
                $suffix='_'.$device;
                if (strlen($key)<=strlen($suffix)||substr($key,-strlen($suffix))!==$suffix) continue;
                $base=substr($key,0,-strlen($suffix));
                $definition=$controls[$base]??null;
                if (!is_array($definition)||empty($definition['is_responsive'])||isset($definition['mad4b_observed_storage_base'])) continue;
                $allowed=$definition['responsive']['devices']??null;
                if (is_array($allowed)&&!in_array($device,$allowed,true)) continue;
                $controls[$key]=$definition;
                $controls[$key]['mad4b_observed_storage_base']=$base;
                $controls[$key]['mad4b_observed_storage_device']=$device;
                break;
            }
        }
        return $controls;
    }

    public static function with_observed_storage(array $controls,array $keys): array {
        $manager=class_exists('\\Elementor\\Plugin',false)?(\Elementor\Plugin::$instance->breakpoints??null):null;
        $devices=is_object($manager)&&is_callable([$manager,'get_active_devices_list'])?$manager->get_active_devices_list():[];
        return self::observed_storage($controls,$keys,is_array($devices)?$devices:[]);
    }
}
