<?php
/*
Plugin Name: Community Plus
Version: 0.1.0
Description: Members manage photos and albums through roles at albums, without admin rights. An independent plugin that replaces Community; not by the authors of Community.
Plugin URI:
Author: Tilmann Haeberle
Has Settings: true
*/

defined('PHPWG_ROOT_PATH') or die('Hacking attempt!');

global $prefixeTable;

define('COMMUNITY_PLUS_ID', basename(dirname(__FILE__)));
define('COMMUNITY_PLUS_PATH', PHPWG_PLUGINS_PATH . COMMUNITY_PLUS_ID . '/');
define('COMMUNITY_PLUS_ADMIN', get_root_url() . 'admin.php?page=plugin-' . COMMUNITY_PLUS_ID);

define('COMMUNITY_PLUS_ACL_TABLE', $prefixeTable . 'community_plus_acl');
define('COMMUNITY_PLUS_ADDED_TABLE', $prefixeTable . 'community_plus_added');
define('COMMUNITY_PLUS_USER_ALBUM_TABLE', $prefixeTable . 'community_plus_user_album');
define('COMMUNITY_PLUS_TRASH_TABLE', $prefixeTable . 'community_plus_trash');
define('COMMUNITY_PLUS_SNAPSHOT_TABLE', $prefixeTable . 'community_plus_album_snapshot');
define('COMMUNITY_PLUS_CHECKSUM_TABLE', $prefixeTable . 'community_plus_checksum');

include_once(COMMUNITY_PLUS_PATH . 'include/functions_logic.inc.php');
include_once(COMMUNITY_PLUS_PATH . 'include/functions_db.inc.php');

add_event_handler('init', 'community_plus_init');

// clean-up of the plugin tables
add_event_handler('delete_categories', 'community_plus_delete_categories');
add_event_handler('delete_elements', 'community_plus_delete_elements');
add_event_handler('delete_user', 'community_plus_delete_user');
add_event_handler('delete_group', 'community_plus_delete_group');

// web service: rights dialog
add_event_handler('ws_add_methods', 'community_plus_ws_add_methods',
  EVENT_HANDLER_PRIORITY_NEUTRAL, COMMUNITY_PLUS_PATH . 'include/ws.inc.php');

// album page: "Rights" in the toolbar of the theme
add_event_handler('loc_end_index', 'community_plus_index_buttons',
  EVENT_HANDLER_PRIORITY_NEUTRAL, COMMUNITY_PLUS_PATH . 'include/rights_ui.inc.php');

/**
 * Loads the plugin configuration and language files.
 */
function community_plus_init()
{
  global $conf;

  $stored = isset($conf['community_plus']) ? safe_unserialize($conf['community_plus']) : array();
  $conf['community_plus'] = community_plus_normalize_conf($stored);

  load_language('plugin.lang', COMMUNITY_PLUS_PATH);

  // The core reads local/language/<code>.lang.php before this event, so the
  // plugin texts would overwrite it. Reading it again lets a webmaster change
  // any text of the plugin per language (LocalFilesEditor).
  load_language('lang', PHPWG_ROOT_PATH.PWG_LOCAL_DIR, array('no_fallback' => true, 'local' => true));
}
