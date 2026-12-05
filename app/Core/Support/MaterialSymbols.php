<?php

namespace App\Core\Support;

/**
 * ⭐ Material রূপের চিহ্ন — Google-এর নিজের Material Symbols (Outlined), Lucide নামের বদলে (মালিক, ৩ ডিসেম্বর ২০২৬:
 * "ম্যাটেরিয়াল Google-এর নিয়মে 100%, আইকনসহ")। মেনুর তথ্যে (resources/menu-look.php) চিহ্নের নাম Lucide-এর; এই রূপে
 * সেটা Google-এর সবচেয়ে কাছের চিহ্নে বদলায়। হরফ: @fontsource-variable/material-symbols-outlined 5.3.9 (OFL-1.1; চিহ্ন Apache-2.0)।
 * ⓘ তালিকায় না থাকা নাম পায় একটা নিরপেক্ষ চিহ্ন — পাতা ভাঙে না, শুধু চিহ্নটা সাধারণ দেখায়।
 */
final class MaterialSymbols
{
    public const FALLBACK = 'radio_button_unchecked';

    /** Lucide নাম => Material Symbols লিগেচার নাম */
    public const MAP = [
        'activity' => 'monitor_heart', 'alarm-clock' => 'alarm', 'archive' => 'archive', 'armchair' => 'chair',
        'arrow-down-to-line' => 'download', 'arrow-down-up' => 'swap_vert', 'arrow-left-right' => 'swap_horiz', 'arrow-up-from-line' => 'upload',
        'award' => 'workspace_premium', 'badge' => 'badge', 'badge-check' => 'verified', 'badge-percent' => 'percent', 'ban' => 'block',
        'banknote' => 'payments', 'barcode' => 'barcode', 'battery-low' => 'battery_2_bar', 'bell' => 'notifications', 'bell-ring' => 'notifications_active',
        'bike' => 'pedal_bike', 'blocks' => 'widgets', 'book-marked' => 'bookmark', 'book-open' => 'menu_book', 'book-open-text' => 'auto_stories',
        'book-text' => 'book', 'boxes' => 'inventory_2', 'brain' => 'psychology', 'brick-wall' => 'fence', 'briefcase' => 'work',
        'briefcase-business' => 'business_center', 'bug' => 'bug_report', 'building' => 'apartment', 'building-2' => 'domain',
        'calculator' => 'calculate', 'calendar' => 'calendar_today', 'calendar-arrow-down' => 'event_upcoming', 'calendar-check' => 'event_available',
        'calendar-clock' => 'schedule', 'calendar-cog' => 'edit_calendar', 'calendar-days' => 'calendar_month', 'calendar-off' => 'event_busy',
        'calendar-range' => 'date_range', 'calendar-x' => 'event_busy', 'car' => 'directions_car', 'chart-bar' => 'bar_chart',
        'chart-candlestick' => 'candlestick_chart', 'chart-column' => 'insert_chart', 'chart-line' => 'show_chart', 'chart-pie' => 'pie_chart',
        'chart-spline' => 'monitoring', 'check-check' => 'done_all', 'chef-hat' => 'skillet', 'circle-arrow-up' => 'arrow_circle_up',
        'circle-check-big' => 'check_circle', 'circle-play' => 'play_circle', 'circle-plus' => 'add_circle', 'circle-x' => 'cancel',
        'clipboard-check' => 'assignment_turned_in', 'clipboard-copy' => 'content_paste', 'clipboard-list' => 'assignment', 'clipboard-pen-line' => 'edit_note',
        'clock' => 'schedule', 'cog' => 'settings', 'coins' => 'toll', 'columns-3' => 'view_column', 'concierge-bell' => 'room_service',
        'contact' => 'contacts', 'container' => 'deployed_code', 'cooking-pot' => 'soup_kitchen', 'credit-card' => 'credit_card', 'crosshair' => 'my_location',
        'crown' => 'crown', 'database' => 'database', 'database-backup' => 'backup', 'door-open' => 'door_open', 'factory' => 'factory',
        'file-check' => 'task', 'file-clock' => 'pending_actions', 'file-diff' => 'difference', 'file-input' => 'input', 'file-minus' => 'remove_circle_outline',
        'file-output' => 'output', 'file-pen' => 'edit_document', 'file-pen-line' => 'edit_document', 'file-plus' => 'note_add', 'file-search' => 'find_in_page',
        'file-text' => 'description', 'file-user' => 'contact_page', 'file-warning' => 'warning', 'file-x' => 'scan_delete', 'files' => 'file_copy',
        'filter' => 'filter_alt', 'flag' => 'flag', 'folder-kanban' => 'view_kanban', 'folder-open' => 'folder_open', 'folder-tree' => 'account_tree',
        'forward' => 'forward', 'gauge' => 'speed', 'gift' => 'redeem', 'git-branch' => 'fork_right', 'git-compare' => 'compare_arrows',
        'git-compare-arrows' => 'compare_arrows', 'git-merge' => 'merge', 'globe' => 'public', 'goal' => 'flag_circle', 'hand-coins' => 'volunteer_activism',
        'handshake' => 'handshake', 'heart-pulse' => 'ecg_heart', 'history' => 'history', 'hourglass' => 'hourglass_empty', 'house' => 'home',
        'id-card' => 'badge', 'import' => 'download', 'inbox' => 'inbox', 'key-round' => 'key', 'landmark' => 'account_balance', 'layers' => 'layers',
        'layout-dashboard' => 'dashboard', 'layout-grid' => 'grid_view', 'layout-template' => 'space_dashboard', 'library' => 'local_library',
        'life-buoy' => 'support', 'link' => 'link', 'list-checks' => 'checklist', 'list-filter' => 'filter_list', 'list-ordered' => 'format_list_numbered',
        'list-plus' => 'playlist_add', 'list-todo' => 'checklist_rtl', 'list-tree' => 'account_tree', 'lock' => 'lock', 'log-in' => 'login', 'logs' => 'receipt_long',
        'mail-open' => 'drafts', 'map' => 'map', 'map-pin' => 'location_on', 'map-pinned' => 'pin_drop', 'megaphone' => 'campaign',
        'message-circle-question' => 'contact_support', 'messages-square' => 'forum', 'microscope' => 'biotech', 'milestone' => 'signpost',
        'monitor' => 'desktop_windows', 'moon' => 'dark_mode', 'network' => 'lan', 'notebook' => 'book_2', 'notebook-pen' => 'stylus_note',
        'notebook-tabs' => 'import_contacts', 'octagon-alert' => 'report', 'octagon-pause' => 'pause_circle', 'package' => 'package_2',
        'package-check' => 'inventory', 'package-minus' => 'remove_shopping_cart', 'package-open' => 'unarchive', 'package-plus' => 'add_box',
        'package-x' => 'disabled_by_default', 'palette' => 'palette', 'pencil' => 'edit', 'percent' => 'percent', 'piggy-bank' => 'savings',
        'printer' => 'print', 'radio-tower' => 'cell_tower', 'receipt' => 'receipt', 'receipt-text' => 'receipt_long', 'refresh-cw' => 'refresh',
        'refrigerator' => 'kitchen', 'rotate-ccw' => 'undo', 'route' => 'route', 'ruler' => 'straighten', 'sandwich' => 'lunch_dining', 'scale' => 'balance',
        'scan-barcode' => 'barcode_scanner', 'scan-search' => 'document_scanner', 'scan-text' => 'document_scanner', 'scroll-text' => 'history_edu',
        'search' => 'search', 'send' => 'send', 'send-horizontal' => 'send', 'server' => 'dns', 'settings' => 'settings', 'share-2' => 'share',
        'sheet' => 'table_chart', 'shield-alert' => 'gpp_maybe', 'shield-check' => 'verified_user', 'shield-off' => 'gpp_bad', 'shopping-bag' => 'shopping_bag',
        'shopping-cart' => 'shopping_cart', 'signature' => 'signature', 'signpost' => 'signpost', 'sliders-horizontal' => 'tune', 'snail' => 'slow_motion_video',
        'sparkles' => 'auto_awesome', 'split' => 'call_split', 'spray-can' => 'format_paint', 'star' => 'star', 'sticky-note' => 'sticky_note_2', 'store' => 'storefront',
        'tag' => 'sell', 'tags' => 'sell', 'target' => 'target', 'text-cursor-input' => 'text_fields', 'ticket' => 'confirmation_number', 'timer' => 'timer',
        'trash-2' => 'delete', 'trending-down' => 'trending_down', 'trending-up' => 'trending_up', 'triangle-alert' => 'warning', 'truck' => 'local_shipping',
        'turtle' => 'slow_motion_video', 'umbrella' => 'beach_access', 'undo-2' => 'undo', 'upload' => 'upload', 'user-check' => 'how_to_reg',
        'user-plus' => 'person_add', 'user-round' => 'person', 'user-x' => 'person_remove', 'users' => 'group', 'users-round' => 'groups',
        'utensils' => 'restaurant', 'vault' => 'lock', 'volume-x' => 'volume_off', 'wallet' => 'account_balance_wallet', 'warehouse' => 'warehouse',
        'waves' => 'waves', 'wifi' => 'wifi', 'workflow' => 'schema', 'wrench' => 'build', 'zap' => 'bolt',
        // রেলের মডিউলের নিজস্ব চিহ্ন (shell.chrome.material-এর মানচিত্র)
        'copilot-mark' => 'auto_awesome',
    ];

    public static function for(?string $lucide): string
    {
        return self::MAP[(string) $lucide] ?? self::FALLBACK;
    }
}
