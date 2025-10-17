<?php
/**
 * Plugin Name: WP Search Tracker Enhanced
 * Description: Tracks user search queries with filters, counts, sorting, AJAX updates, CSV export, and auto refresh.
 * Version: 2.1
 * Author: Sandip
 */

// Create table on activation
register_activation_hook(__FILE__, function () {
    global $wpdb;
    $table = $wpdb->prefix . 'search_queries';
    $charset = $wpdb->get_charset_collate();
    $sql = "CREATE TABLE IF NOT EXISTS $table (
        id BIGINT AUTO_INCREMENT PRIMARY KEY,
        search_term VARCHAR(255),
        user_id BIGINT DEFAULT 0,
        ip_address VARCHAR(100),
        search_time DATETIME DEFAULT CURRENT_TIMESTAMP
    ) $charset;";
    require_once(ABSPATH . 'wp-admin/includes/upgrade.php');
    dbDelta($sql);
});

// Track search queries
add_action('pre_get_posts', function ($query) {
    if (!is_admin() && $query->is_search() && $query->is_main_query()) {
        global $wpdb;
        $term = sanitize_text_field($query->get('s'));
        if (!empty($term)) {
            $wpdb->insert($wpdb->prefix . 'search_queries', [
                'search_term' => $term,
                'user_id' => get_current_user_id(),
                'ip_address' => $_SERVER['REMOTE_ADDR'],
            ]);
        }
    }
});

// Admin page
add_action('admin_menu', function () {
    add_menu_page('Search Tracker', 'Search Tracker', 'manage_options', 'search-tracker', 'wpst_admin_page', 'dashicons-search', 30);
});

function wpst_admin_page() {
    ?>
    <div class="wrap">
        <h1>🔍 Search Query Tracker</h1>
        <div id="wpst-table-container">
            <?php wpst_render_table(); ?>
        </div>
    </div>
    <script>
        jQuery(document).ready(function ($) {
            function loadTable(params = {}) {
                $.post(ajaxurl, { action: 'wpst_load_table', ...params }, function (response) {
                    $('#wpst-table-container').html(response);
                });
            }

            // Sort columns
            $(document).on('click', '.wpst-sortable', function () {
                const sort_by = $(this).data('sort');
                const order = $(this).data('order') === 'asc' ? 'desc' : 'asc';
                loadTable({ sort_by, order });
            });

            // Clear logs
            $(document).on('click', '#wpst-clear', function () {
                if (confirm('Are you sure you want to clear all search terms?')) {
                    $.post(ajaxurl, { action: 'wpst_clear_logs' }, function () {
                        loadTable();
                    });
                }
            });

            // Export CSV
            $(document).on('click', '#wpst-export', function () {
                window.location.href = ajaxurl + '?action=wpst_export_csv';
            });

            // Manual refresh
            $(document).on('click', '#wpst-refresh', function () {
                loadTable();
            });

            // Auto refresh every 30 seconds
            setInterval(() => {
                loadTable();
            }, 30000);
        });
    </script>
    <?php
}

// Render table (AJAX callable)
function wpst_render_table($sort_by = 'id', $order = 'DESC') {
    global $wpdb;
    $table = $wpdb->prefix . 'search_queries';
    $query = "SELECT search_term, COUNT(*) as count, MIN(id) as id, MIN(user_id) as user_id, MIN(ip_address) as ip_address, MAX(search_time) as search_time 
              FROM $table GROUP BY search_term ORDER BY $sort_by $order";
    $rows = $wpdb->get_results($query);

    echo '<div style="margin-top:20px;">';
    echo '<button id="wpst-export" class="button button-primary">⬇️ Export CSV</button> ';
    echo '<button id="wpst-refresh" class="button">🔄 Refresh</button> ';
    echo '<button id="wpst-clear" class="button">🧹 Clear All Search Terms</button>';
    echo '</div><br>';

    echo '<table class="widefat fixed striped">';
    echo '<thead><tr>';
    echo '<th class="wpst-sortable" data-sort="id" data-order="' . ($order === 'asc' ? 'desc' : 'asc') . '">ID</th>';
    echo '<th class="wpst-sortable" data-sort="search_term" data-order="' . ($order === 'asc' ? 'desc' : 'asc') . '">Search Term</th>';
    echo '<th class="wpst-sortable" data-sort="count" data-order="' . ($order === 'asc' ? 'desc' : 'asc') . '">Count</th>';
    echo '<th>User ID</th><th>IP</th>';
    echo '<th class="wpst-sortable" data-sort="search_time" data-order="' . ($order === 'asc' ? 'desc' : 'asc') . '">Last Searched</th>';
    echo '</tr></thead><tbody>';

    if ($rows) {
        foreach ($rows as $row) {
            echo '<tr>';
            echo '<td>' . esc_html($row->id) . '</td>';
            echo '<td>' . esc_html($row->search_term) . '</td>';
            echo '<td>' . esc_html($row->count) . '</td>';
            echo '<td>' . esc_html($row->user_id) . '</td>';
            echo '<td>' . esc_html($row->ip_address) . '</td>';
            echo '<td>' . esc_html($row->search_time) . '</td>';
            echo '</tr>';
        }
    } else {
        echo '<tr><td colspan="6">No search records found.</td></tr>';
    }

    echo '</tbody></table>';
}

// AJAX reload for table
add_action('wp_ajax_wpst_load_table', function () {
    $sort_by = sanitize_text_field($_POST['sort_by'] ?? 'id');
    $order = sanitize_text_field($_POST['order'] ?? 'DESC');
    wpst_render_table($sort_by, $order);
    wp_die();
});

// AJAX clear logs
add_action('wp_ajax_wpst_clear_logs', function () {
    global $wpdb;
    $wpdb->query("TRUNCATE TABLE {$wpdb->prefix}search_queries");
    wp_die();
});

// Export CSV
add_action('wp_ajax_wpst_export_csv', function () {
    global $wpdb;
    $table = $wpdb->prefix . 'search_queries';
    $rows = $wpdb->get_results("SELECT * FROM $table ORDER BY id DESC", ARRAY_A);

    header('Content-Type: text/csv');
    header('Content-Disposition: attachment; filename=\"search_logs.csv\"');

    $output = fopen('php://output', 'w');
    fputcsv($output, ['ID', 'Search Term', 'User ID', 'IP', 'Time']);
    foreach ($rows as $row) {
        fputcsv($output, $row);
    }
    fclose($output);
    exit;
});
