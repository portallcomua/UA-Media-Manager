<?php
if (!defined('ABSPATH')) { exit; }

/**
 * Safe media review, selection and quarantine workflow.
 * Duplicate cleanup is deliberately conservative: referenced attachments are never eligible.
 */
final class UAMM_Cleanup {
    const QUARANTINE_META = '_uamm_cleanup_quarantine';
    const MAX_SCAN = 5000;
    const MAX_DUPLICATE_FILE = 209715200;

    public static function boot() {
        add_action('uamm_settings_after', array(__CLASS__, 'render_tools'));
        add_action('uamm_render_quarantine', array(__CLASS__, 'render_quarantine'));
        add_action('wp_ajax_uamm_cleanup', array(__CLASS__, 'ajax'));
    }

    private static function bytes($bytes) {
        return size_format(max(0, (float)$bytes), 2);
    }

    public static function render_tools() {
        if (!current_user_can('manage_options')) return;
        ?>
        <hr>
        <h2><?php esc_html_e('Перевірка медіафайлів і безпечний карантин', 'ua-mediamanager'); ?></h2>
        <p><?php esc_html_e('Перегляньте мініатюри, позначте потрібні файли та перевірте загальний обсяг перед переміщенням. Карантин не звільняє місце: воно звільняється лише після остаточного видалення.', 'ua-mediamanager'); ?></p>
        <section class="uamm-cleanup-panel">
            <h3><?php esc_html_e('Знайти можливі невикористовувані', 'ua-mediamanager'); ?></h3>
            <p><?php esc_html_e('Перевіряються вкладення, вміст записів, метаполя, налаштування та зв’язок із батьківським записом. Результат усе одно потребує ручної перевірки.', 'ua-mediamanager'); ?></p>
            <button type="button" class="button button-primary" id="uamm-cleanup-scan-unused"><?php esc_html_e('Сканувати невикористовувані', 'ua-mediamanager'); ?></button>
            <div id="uamm-cleanup-unused-result"></div>
        </section>
        <section class="uamm-cleanup-panel">
            <h3><?php esc_html_e('Знайти дублікати', 'ua-mediamanager'); ?></h3>
            <p><?php esc_html_e('Порівняння за SHA-256. Файл, прив’язаний до оголошення, товару або іншого запису, захищається від карантину. Якщо посилання є на кілька копій, вони всі залишаються.', 'ua-mediamanager'); ?></p>
            <button type="button" class="button button-primary" id="uamm-cleanup-scan-duplicates"><?php esc_html_e('Сканувати дублікати', 'ua-mediamanager'); ?></button>
            <div id="uamm-cleanup-duplicates-result"></div>
        </section>
        <section class="uamm-cleanup-panel">
            <h3><?php esc_html_e('Файли в карантині', 'ua-mediamanager'); ?></h3>
            <p><?php esc_html_e('Тут можна переглянути, відновити або остаточно видалити файли. Після видалення буде показано фактично звільнений обсяг.', 'ua-mediamanager'); ?></p>
            <button type="button" class="button" id="uamm-cleanup-refresh-quarantine"><?php esc_html_e('Оновити список карантину', 'ua-mediamanager'); ?></button>
            <div id="uamm-cleanup-quarantine-result"></div>
        </section>
        <style>
        .uamm-cleanup-panel{margin:18px 0;padding:18px;background:#fff;border:1px solid #dcdcde;border-radius:8px}
        .uamm-cleanup-gallery{display:grid;grid-template-columns:repeat(auto-fill,minmax(175px,1fr));gap:12px;margin:14px 0}
        .uamm-cleanup-card{border:1px solid #dcdcde;border-radius:7px;padding:9px;min-width:0;background:#fff}
        .uamm-cleanup-card img{display:block;width:100%;height:130px;object-fit:contain;background:#f0f0f1;border-radius:4px}
        .uamm-cleanup-card a{display:block}
        .uamm-cleanup-card strong{display:block;margin:7px 0 3px;overflow-wrap:anywhere}
        .uamm-cleanup-card small{display:block;color:#646970;margin:3px 0}
        .uamm-cleanup-card label{display:flex;align-items:center;gap:6px;margin-top:8px}
        .uamm-cleanup-toolbar{display:flex;gap:12px;align-items:center;flex-wrap:wrap;margin:12px 0;padding:10px;background:#f6f7f7}
        .uamm-cleanup-summary{font-weight:600}
        .uamm-cleanup-pair{display:grid;grid-template-columns:1fr 1fr;gap:7px}
        .uamm-cleanup-pair img{height:95px}
        .uamm-cleanup-protected{color:#8a2424;font-weight:600}
        @media(max-width:600px){.uamm-cleanup-gallery{grid-template-columns:repeat(2,minmax(0,1fr))}}
        </style>
        <?php
    }

    public static function render_quarantine() {
        if (!current_user_can('delete_posts')) return;
        echo '<div class="uamm-cleanup-panel"><h2>' . esc_html__('Карантин UA MediaManager', 'ua-mediamanager') . '</h2>';
        echo '<p>' . esc_html__('Виберіть файли для відновлення або остаточного видалення. Видалення звільняє місце на диску.', 'ua-mediamanager') . '</p>';
        echo '<div id="uamm-cleanup-quarantine-page"></div></div>';
        ?>
        <style>
        #uamm-cleanup-quarantine-page .uamm-cleanup-gallery{display:grid;grid-template-columns:repeat(auto-fill,minmax(175px,1fr));gap:12px}
        #uamm-cleanup-quarantine-page .uamm-cleanup-card{background:#fff;border:1px solid #dcdcde;padding:9px;border-radius:7px}
        #uamm-cleanup-quarantine-page img{width:100%;height:130px;object-fit:contain;background:#f0f0f1}
        #uamm-cleanup-quarantine-page .uamm-cleanup-toolbar{display:flex;gap:12px;align-items:center;flex-wrap:wrap;margin:12px 0;padding:10px;background:#fff}
        </style>
        <?php
    }

    private static function guard() {
        check_ajax_referer(UA_MediaManager::NONCE, 'nonce');
        if (!current_user_can('manage_options')) {
            wp_send_json_error(array('message' => __('Потрібні права адміністратора.', 'ua-mediamanager')), 403);
        }
    }

    private static function attachment_file_paths($id) {
        $main = get_attached_file($id);
        if (!$main) return array();
        $paths = array($main);
        $meta = wp_get_attachment_metadata($id);
        if (is_array($meta)) {
            foreach (array('sizes', 'backup_sizes') as $group) {
                if (!empty($meta[$group]) && is_array($meta[$group])) {
                    foreach ($meta[$group] as $size) {
                        if (!empty($size['file'])) $paths[] = path_join(dirname($main), basename($size['file']));
                    }
                }
            }
            if (!empty($meta['original_image'])) $paths[] = path_join(dirname($main), basename($meta['original_image']));
        }
        return array_values(array_unique($paths));
    }

    private static function attachment_bytes($id) {
        $total = 0;
        foreach (self::attachment_file_paths($id) as $path) {
            if (is_file($path)) $total += (int) filesize($path);
        }
        return $total;
    }

    /**
     * Return true if any conservative WordPress-level reference is found.
     * False positives only keep a file out of quarantine; they never cause deletion.
     */
    private static function is_referenced($id) {
        global $wpdb;
        $id = absint($id);
        $parent = (int) wp_get_post_parent_id($id);
        if ($parent) {
            $parent_post = get_post($parent);
            if ($parent_post && !in_array($parent_post->post_status, array('trash', 'auto-draft'), true)) return true;
        }

        $url = wp_get_attachment_url($id);
        $relative = ltrim((string) get_post_meta($id, '_wp_attached_file', true), '/');
        $needles = array_filter(array($url, $relative, 'wp-image-' . $id));
        foreach ($needles as $needle) {
            $like = '%' . $wpdb->esc_like($needle) . '%';
            $found = $wpdb->get_var($wpdb->prepare(
                "SELECT ID FROM {$wpdb->posts}
                 WHERE post_type <> 'attachment'
                   AND post_status NOT IN ('trash','auto-draft')
                   AND (post_content LIKE %s OR post_excerpt LIKE %s)
                 LIMIT 1",
                $like, $like
            ));
            if ($found) return true;

            $found = $wpdb->get_var($wpdb->prepare(
                "SELECT meta_id FROM {$wpdb->postmeta}
                 WHERE post_id <> %d AND meta_value LIKE %s LIMIT 1",
                $id, $like
            ));
            if ($found) return true;

            $found = $wpdb->get_var($wpdb->prepare(
                "SELECT option_id FROM {$wpdb->options}
                 WHERE option_value LIKE %s LIMIT 1",
                $like
            ));
            if ($found) return true;
        }

        $thumbnail = $wpdb->get_var($wpdb->prepare(
            "SELECT post_id FROM {$wpdb->postmeta}
             WHERE meta_key = '_thumbnail_id' AND meta_value = %s LIMIT 1",
            (string) $id
        ));
        if ($thumbnail) return true;

        // Gallery and builder metadata often stores attachment IDs rather than URLs.
        $id_like = '%' . $wpdb->esc_like((string) $id) . '%';
        $meta_id = $wpdb->get_var($wpdb->prepare(
            "SELECT meta_id FROM {$wpdb->postmeta}
             WHERE post_id <> %d AND meta_value LIKE %s LIMIT 1",
            $id, $id_like
        ));
        if ($meta_id) return true;

        return false;
    }

    private static function scan_unused() {
        $attachments = get_posts(array(
            'post_type' => 'attachment',
            'post_status' => 'inherit',
            'numberposts' => self::MAX_SCAN,
            'orderby' => 'ID',
            'order' => 'ASC',
        ));
        $items = array();
        $checked = 0;
        foreach ($attachments as $attachment) {
            $id = (int) $attachment->ID;
            $checked++;
            $path = get_attached_file($id);
            if (!$path || !is_file($path) || self::is_referenced($id)) continue;
            $url = wp_get_attachment_url($id);
            $thumb = wp_get_attachment_image_url($id, 'medium');
            $items[] = array(
                'id' => $id,
                'title' => get_the_title($id) ?: wp_basename($path),
                'url' => $url,
                'thumb' => $thumb ?: $url,
                'bytes' => self::attachment_bytes($id),
                'mime' => get_post_mime_type($id),
            );
        }
        return array(
            'checked' => $checked,
            'items' => $items,
            'bytes' => array_sum(array_map(function($item) { return (int) $item['bytes']; }, $items)),
            'message' => sprintf(
                __('Перевірено вкладень: %1$d. Можливі невикористовувані файли: %2$d. Сканер перевіряє до %3$d вкладень; результати перевірте вручну.', 'ua-mediamanager'),
                $checked, count($items), self::MAX_SCAN
            ),
        );
    }

    private static function scan_duplicates() {
        $attachments = get_posts(array(
            'post_type' => 'attachment',
            'post_status' => 'inherit',
            'numberposts' => 2000,
            'fields' => 'ids',
            'orderby' => 'ID',
            'order' => 'ASC',
        ));
        $hash_groups = array();
        $checked = 0;
        foreach ($attachments as $id) {
            if (strpos((string) get_post_mime_type($id), 'image/') !== 0) continue;
            $path = get_attached_file($id);
            if (!$path || !is_file($path) || filesize($path) > self::MAX_DUPLICATE_FILE) continue;
            $hash = @hash_file('sha256', $path);
            if (!$hash) continue;
            $checked++;
            if (!isset($hash_groups[$hash])) $hash_groups[$hash] = array();
            $hash_groups[$hash][] = (int) $id;
        }

        $groups = array();
        $safe_ids = array();
        $total_bytes = 0;
        foreach ($hash_groups as $hash => $ids) {
            if (count($ids) < 2) continue;
            $referenced = array();
            foreach ($ids as $id) if (self::is_referenced($id)) $referenced[] = $id;
            sort($ids, SORT_NUMERIC);
            sort($referenced, SORT_NUMERIC);
            // Keep all referenced copies. If none is referenced, keep the oldest attachment.
            $keep_id = $referenced ? $referenced[0] : $ids[0];
            $items = array();
            foreach ($ids as $id) {
                $path = get_attached_file($id);
                $url = wp_get_attachment_url($id);
                $bytes = self::attachment_bytes($id);
                $used = in_array($id, $referenced, true);
                $eligible = ($id !== $keep_id && !$used);
                if ($eligible) {
                    $safe_ids[] = $id;
                    $total_bytes += $bytes;
                }
                $items[] = array(
                    'id' => $id,
                    'title' => get_the_title($id) ?: wp_basename((string) $path),
                    'file' => wp_basename((string) $path),
                    'url' => $url,
                    'thumb' => wp_get_attachment_image_url($id, 'medium') ?: $url,
                    'bytes' => $bytes,
                    'referenced' => $used,
                    'eligible' => $eligible,
                );
            }
            $groups[] = array('hash' => $hash, 'keep_id' => $keep_id, 'items' => $items);
        }
        return array(
            'checked' => $checked,
            'groups' => $groups,
            'safe_ids' => array_values(array_unique($safe_ids)),
            'safe_bytes' => $total_bytes,
            'message' => sprintf(
                __('Перевірено зображень: %1$d. Груп однакових файлів: %2$d. Безпечні кандидати для карантину: %3$d. Перевірка обмежена 2000 вкладеннями та файлами до 200 МБ.', 'ua-mediamanager'),
                $checked, count($groups), count($safe_ids)
            ),
        );
    }

    private static function quarantine($ids, $type) {
        $ids = array_values(array_unique(array_filter(array_map('absint', (array) $ids))));
        if (!$ids) wp_send_json_error(array('message' => __('Не вибрано жодного файла.', 'ua-mediamanager')));

        $allowed = array();
        if ($type === 'duplicates') {
            $scan = self::scan_duplicates();
            $allowed = array_map('intval', $scan['safe_ids']);
        }

        $before = 0;
        $moved = 0;
        $skipped = 0;
        foreach ($ids as $id) {
            if (get_post_type($id) !== 'attachment' || get_post_status($id) !== 'inherit' || !current_user_can('delete_post', $id)) {
                $skipped++;
                continue;
            }
            if ($type === 'duplicates') {
                if (!in_array($id, $allowed, true)) { $skipped++; continue; }
            } elseif (self::is_referenced($id)) {
                $skipped++;
                continue;
            }
            $size = self::attachment_bytes($id);
            update_post_meta($id, self::QUARANTINE_META, array('type' => $type, 'date' => current_time('mysql'), 'bytes' => $size));
            if (wp_trash_post($id)) {
                $before += $size;
                $moved++;
            } else {
                delete_post_meta($id, self::QUARANTINE_META);
                $skipped++;
            }
        }
        $after = $before; // Quarantine preserves files on disk.
        wp_send_json_success(array(
            'moved' => $moved,
            'skipped' => $skipped,
            'before' => $before,
            'after' => $after,
            'freed' => 0,
            'message' => sprintf(
                __('Було: %1$s · Стало: %2$s · У карантині: %3$d файлів (%4$s). Місце буде звільнено після остаточного видалення. Пропущено для безпеки: %5$d.', 'ua-mediamanager'),
                self::bytes($before), self::bytes($after), $moved, self::bytes($before), $skipped
            ),
        ));
    }

    private static function quarantine_items() {
        $posts = get_posts(array(
            'post_type' => 'attachment',
            'post_status' => 'trash',
            'numberposts' => 500,
            'meta_key' => self::QUARANTINE_META,
            'orderby' => 'date',
            'order' => 'DESC',
        ));
        $items = array();
        foreach ($posts as $post) {
            $id = (int) $post->ID;
            $path = get_attached_file($id);
            $url = wp_get_attachment_url($id);
            $items[] = array(
                'id' => $id,
                'title' => get_the_title($id) ?: wp_basename((string) $path),
                'url' => $url,
                'thumb' => wp_get_attachment_image_url($id, 'medium') ?: $url,
                'bytes' => self::attachment_bytes($id),
            );
        }
        return $items;
    }

    private static function shared_file_path($id) {
        global $wpdb;
        $relative = get_post_meta($id, '_wp_attached_file', true);
        if (!$relative) return false;
        return (bool) $wpdb->get_var($wpdb->prepare(
            "SELECT post_id FROM {$wpdb->postmeta}
             WHERE meta_key = '_wp_attached_file' AND meta_value = %s AND post_id <> %d LIMIT 1",
            $relative, $id
        ));
    }

    private static function quarantine_action($ids, $action) {
        $ids = array_values(array_unique(array_filter(array_map('absint', (array) $ids))));
        if (!$ids) wp_send_json_error(array('message' => __('Не вибрано файлів у карантині.', 'ua-mediamanager')));
        $before = 0;
        $after = 0;
        $done = 0;
        $skipped = 0;
        foreach ($ids as $id) {
            if (get_post_type($id) !== 'attachment' || get_post_status($id) !== 'trash' || !get_post_meta($id, self::QUARANTINE_META, true) || !current_user_can('delete_post', $id)) {
                $skipped++;
                continue;
            }
            $size = self::attachment_bytes($id);
            $before += $size;
            if ($action === 'restore') {
                if (wp_untrash_post($id)) {
                    delete_post_meta($id, self::QUARANTINE_META);
                    $after += $size;
                    $done++;
                } else {
                    $after += $size;
                    $skipped++;
                }
            } else {
                // Do not remove a physical file still referenced by another attachment record.
                if (self::shared_file_path($id)) {
                    $after += $size;
                    $skipped++;
                    continue;
                }
                $paths = self::attachment_file_paths($id);
                if (wp_delete_attachment($id, true)) {
                    $remaining = 0;
                    foreach ($paths as $path) if (is_file($path)) $remaining += (int) filesize($path);
                    $after += $remaining;
                    $done++;
                } else {
                    $after += $size;
                    $skipped++;
                }
            }
        }
        $freed = max(0, $before - $after);
        wp_send_json_success(array(
            'done' => $done,
            'skipped' => $skipped,
            'before' => $before,
            'after' => $after,
            'freed' => $freed,
            'message' => sprintf(
                __('Було: %1$s · Стало: %2$s · Звільнено: %3$s · Оброблено: %4$d · Пропущено: %5$d.', 'ua-mediamanager'),
                self::bytes($before), self::bytes($after), self::bytes($freed), $done, $skipped
            ),
        ));
    }

    public static function ajax() {
        check_ajax_referer(UA_MediaManager::NONCE, 'nonce');
        $action = sanitize_key($_POST['cleanup_action'] ?? '');
        if ($action === 'scan_unused') {
            self::guard();
            wp_send_json_success(self::scan_unused());
        }
        if ($action === 'scan_duplicates') {
            self::guard();
            wp_send_json_success(self::scan_duplicates());
        }
        if ($action === 'get_quarantine') {
            self::guard();
            wp_send_json_success(array('items' => self::quarantine_items()));
        }
        if ($action === 'quarantine_unused' || $action === 'quarantine_duplicates') {
            if (!current_user_can('delete_posts')) wp_send_json_error(array('message' => __('Недостатньо прав.', 'ua-mediamanager')), 403);
            self::quarantine($_POST['ids'] ?? array(), $action === 'quarantine_duplicates' ? 'duplicates' : 'unused');
        }
        if ($action === 'restore' || $action === 'delete') {
            if (!current_user_can('delete_posts')) wp_send_json_error(array('message' => __('Недостатньо прав.', 'ua-mediamanager')), 403);
            self::quarantine_action($_POST['ids'] ?? array(), $action);
        }
        wp_send_json_error(array('message' => __('Невідома дія.', 'ua-mediamanager')), 400);
    }
}
UAMM_Cleanup::boot();
