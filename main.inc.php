<?php
/*
Plugin Name: Community Plus
Version: 0.3.4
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
define('COMMUNITY_PLUS_TRASH_ALBUM_TABLE', $prefixeTable . 'community_plus_trash_album');
define('COMMUNITY_PLUS_CHECKSUM_TABLE', $prefixeTable . 'community_plus_checksum');

include_once(COMMUNITY_PLUS_PATH . 'include/functions_logic.inc.php');
include_once(COMMUNITY_PLUS_PATH . 'include/functions_db.inc.php');

// The configuration is needed from "user_init" on, which comes before
// "init"; the core loads it from the database before the plugins.
global $conf;
$conf['community_plus'] = community_plus_normalize_conf(
  (isset($conf['community_plus']) and is_string($conf['community_plus'])) ? safe_unserialize($conf['community_plus'])
    : (isset($conf['community_plus']) ? $conf['community_plus'] : array())
  );

add_event_handler('init', 'community_plus_init');

// clean-up of the plugin tables
add_event_handler('delete_categories', 'community_plus_delete_categories');
add_event_handler('delete_elements', 'community_plus_delete_elements');
add_event_handler('delete_user', 'community_plus_delete_user');
add_event_handler('delete_group', 'community_plus_delete_group');

// web service: rights dialog
add_event_handler('ws_add_methods', 'community_plus_ws_add_methods',
  EVENT_HANDLER_PRIORITY_NEUTRAL, COMMUNITY_PLUS_PATH . 'include/ws.inc.php');

// every page view: home album of the member, empty albums he may see
add_event_handler('user_init', 'community_plus_user_init',
  EVENT_HANDLER_PRIORITY_NEUTRAL, COMMUNITY_PLUS_PATH . 'include/albums.inc.php');

// album page: buttons in the toolbar of the theme, empty sub-albums
add_event_handler('loc_end_index', 'community_plus_index_buttons',
  EVENT_HANDLER_PRIORITY_NEUTRAL, COMMUNITY_PLUS_PATH . 'include/toolbar.inc.php');

// name of the theme as a class of the page: icons on one line with the theme
add_event_handler('loc_begin_page_header', 'community_plus_theme_class',
  EVENT_HANDLER_PRIORITY_NEUTRAL, COMMUNITY_PLUS_PATH . 'include/toolbar.inc.php');

// pages of their own: "Meine Fotos", "Alle Fotos", "Gelöschte Fotos" (7.2, 7.5)
add_event_handler('loc_end_section_init', 'community_plus_section_init',
  EVENT_HANDLER_PRIORITY_NEUTRAL, COMMUNITY_PLUS_PATH . 'include/sections.inc.php');

// photo page of a photo in no album: no storage album in the list of albums
add_event_handler('loc_end_picture', 'community_plus_picture_albums',
  EVENT_HANDLER_PRIORITY_NEUTRAL, COMMUNITY_PLUS_PATH . 'include/sections.inc.php');

// caption in the album (5.4): thumbnails (before RV Thumb Scroller, 55),
// photo page, list of the theme for slideshow and filmstrip (after it, 50)
add_event_handler('loc_end_index_thumbnails', 'community_plus_caption_thumbnails',
  40, COMMUNITY_PLUS_PATH . 'include/captions.inc.php');
add_event_handler('picture_pictures_data', 'community_plus_caption_picture',
  EVENT_HANDLER_PRIORITY_NEUTRAL, COMMUNITY_PLUS_PATH . 'include/captions.inc.php');
add_event_handler('loc_end_index', 'community_plus_caption_theme_list',
  60, COMMUNITY_PLUS_PATH . 'include/captions.inc.php');
add_event_handler('loc_end_picture', 'community_plus_caption_theme_list',
  60, COMMUNITY_PLUS_PATH . 'include/captions.inc.php');

// photo page: pencil, remove, delete; side panel (12.6)
add_event_handler('loc_end_picture', 'community_plus_picture_tools',
  EVENT_HANDLER_PRIORITY_NEUTRAL, COMMUNITY_PLUS_PATH . 'include/picture.inc.php');

// entries in the name menu of the theme (7.1)
add_event_handler('loc_begin_page_tail', 'community_plus_name_menu',
  EVENT_HANDLER_PRIORITY_NEUTRAL, COMMUNITY_PLUS_PATH . 'include/sections.inc.php');

// Like & Bravo: no feedback on photos in the own trash, photos in no album
// open from "Meine Fotos", names lead to home albums (KONZEPT.md 10)
add_event_handler('like_bravo_feedback_own_photos', 'community_plus_feedback_own_photos',
  EVENT_HANDLER_PRIORITY_NEUTRAL, COMMUNITY_PLUS_PATH . 'include/sections.inc.php');
add_event_handler('like_bravo_feedback_photo_urls', 'community_plus_feedback_photo_urls',
  EVENT_HANDLER_PRIORITY_NEUTRAL, COMMUNITY_PLUS_PATH . 'include/sections.inc.php');
add_event_handler('like_bravo_home_albums', 'community_plus_feedback_home_albums',
  EVENT_HANDLER_PRIORITY_NEUTRAL, COMMUNITY_PLUS_PATH . 'include/sections.inc.php');
// Like & Bravo: photos only in the storage album have no rating (10)
add_event_handler('like_bravo_mode_ignored_albums', 'community_plus_mode_ignored_albums',
  EVENT_HANDLER_PRIORITY_NEUTRAL, COMMUNITY_PLUS_PATH . 'include/sections.inc.php');

// batch manager: prefilter "Photos of deleted users" (7.7)
add_event_handler('get_batch_manager_prefilters', 'community_plus_batch_prefilters',
  EVENT_HANDLER_PRIORITY_NEUTRAL, COMMUNITY_PLUS_PATH . 'include/sections.inc.php');
add_event_handler('perform_batch_manager_prefilters', 'community_plus_batch_perform',
  EVENT_HANDLER_PRIORITY_NEUTRAL, COMMUNITY_PLUS_PATH . 'include/sections.inc.php');

/**
 * Loads the language files.
 */
function community_plus_init()
{
  load_language('plugin.lang', COMMUNITY_PLUS_PATH);

  // The core reads local/language/<code>.lang.php before this event, so the
  // plugin texts would overwrite it. Reading it again lets a webmaster change
  // any text of the plugin per language (LocalFilesEditor).
  load_language('lang', PHPWG_ROOT_PATH.PWG_LOCAL_DIR, array('no_fallback' => true, 'local' => true));
}
