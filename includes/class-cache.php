<?php
/**
 * キャッシュ管理クラス（WordPress Transients APIを使用）
 */

if (!defined('ABSPATH')) {
    exit;
}

class WPECB_Cache
{
    private $ttl;
    private $prefix = 'wpecb_';

    public function __construct()
    {
        $settings  = get_option('wpecb_settings', []);
        $this->ttl = (int) ($settings['cache_ttl'] ?? 3600);
    }

    /**
     * キャッシュから取得
     */
    public function get($key)
    {
        if ($this->ttl <= 0) {
            return false;
        }
        return get_transient($this->prefix . $key);
    }

    /**
     * キャッシュに保存
     */
    public function set($key, $value, $ttl = null)
    {
        $ttl = $ttl ?? $this->ttl;
        if ($ttl <= 0) {
            return false;
        }
        return set_transient($this->prefix . $key, $value, $ttl);
    }

    /**
     * キャッシュを削除
     */
    public function delete($key)
    {
        return delete_transient($this->prefix . $key);
    }

    /**
     * 全キャッシュをクリア
     */
    public function flush()
    {
        global $wpdb;
        $wpdb->query("DELETE FROM {$wpdb->options} WHERE option_name LIKE '_transient_{$this->prefix}%'");
        $wpdb->query("DELETE FROM {$wpdb->options} WHERE option_name LIKE '_transient_timeout_{$this->prefix}%'");
    }
}
