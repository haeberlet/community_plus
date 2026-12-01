<?php
defined('PHPWG_ROOT_PATH') or die('Hacking attempt!');

include_once(dirname(__FILE__) . '/include/functions_logic.inc.php');

class community_plus_maintain extends PluginMaintain
{
  private $tables;

  function __construct($plugin_id)
  {
    parent::__construct($plugin_id);

    global $prefixeTable;
    $this->tables = array(
      'acl' => $prefixeTable . 'community_plus_acl',
      'added' => $prefixeTable . 'community_plus_added',
      'user_album' => $prefixeTable . 'community_plus_user_album',
      'trash' => $prefixeTable . 'community_plus_trash',
      'snapshot' => $prefixeTable . 'community_plus_album_snapshot',
      'checksum' => $prefixeTable . 'community_plus_checksum',
      );
  }

  /**
   * Creates the tables of the data model (KONZEPT.md 5.6) and stores the
   * default configuration. Safe to run repeatedly; Piwigo also runs it
   * through update() when the version in main.inc.php rises.
   */
  function install($plugin_version, &$errors=array())
  {
    global $conf;

    // roles at albums: one row per album and subject; "all" has subject_id 0
    pwg_query('
CREATE TABLE IF NOT EXISTS `'.$this->tables['acl'].'` (
  `cat_id` smallint(5) unsigned NOT NULL,
  `subject_type` enum(\'user\',\'group\',\'all\') NOT NULL,
  `subject_id` mediumint(8) unsigned NOT NULL default 0,
  `role` tinyint(1) unsigned NOT NULL,
  PRIMARY KEY (`cat_id`, `subject_type`, `subject_id`),
  KEY `subject` (`subject_type`, `subject_id`)
)
;');

    // photos added to an album, with their own caption there (5.4);
    // photos without a row are "placed" there and use the core caption
    pwg_query('
CREATE TABLE IF NOT EXISTS `'.$this->tables['added'].'` (
  `image_id` mediumint(8) unsigned NOT NULL,
  `cat_id` smallint(5) unsigned NOT NULL,
  `name` varchar(255) default NULL,
  `comment` text,
  PRIMARY KEY (`image_id`, `cat_id`),
  KEY `cat_id` (`cat_id`)
)
;');

    // home album and trash of each user (7.1, 7.2)
    pwg_query('
CREATE TABLE IF NOT EXISTS `'.$this->tables['user_album'].'` (
  `user_id` mediumint(8) unsigned NOT NULL,
  `home_cat_id` smallint(5) unsigned NOT NULL,
  `trash_cat_id` smallint(5) unsigned default NULL,
  PRIMARY KEY (`user_id`),
  KEY `home_cat_id` (`home_cat_id`)
)
;');

    // one row per photo and trash (7.3)
    pwg_query('
CREATE TABLE IF NOT EXISTS `'.$this->tables['trash'].'` (
  `image_id` mediumint(8) unsigned NOT NULL,
  `trash_cat_id` smallint(5) unsigned NOT NULL,
  `from_cat_id` smallint(5) unsigned NOT NULL,
  `from_rank` mediumint(8) unsigned default NULL,
  `added` enum(\'true\',\'false\') NOT NULL default \'false\',
  `name` varchar(255) default NULL,
  `comment` text,
  `deleted_on` datetime NOT NULL,
  PRIMARY KEY (`image_id`, `trash_cat_id`),
  KEY `trash_cat_id` (`trash_cat_id`)
)
;');

    // snapshot of a deleted album, kept while a trash row points to it (7.4)
    pwg_query('
CREATE TABLE IF NOT EXISTS `'.$this->tables['snapshot'].'` (
  `cat_id` smallint(5) unsigned NOT NULL,
  `data` mediumtext NOT NULL,
  `deleted_by` mediumint(8) unsigned NOT NULL,
  `deleted_on` datetime NOT NULL,
  PRIMARY KEY (`cat_id`)
)
;');

    // checksum of the original file of an upload, before any conversion (6)
    pwg_query('
CREATE TABLE IF NOT EXISTS `'.$this->tables['checksum'].'` (
  `image_id` mediumint(8) unsigned NOT NULL,
  `md5sum` char(32) NOT NULL,
  PRIMARY KEY (`image_id`),
  KEY `md5sum` (`md5sum`)
)
;');

    $stored = isset($conf['community_plus']) ? $conf['community_plus'] : array();
    if (is_string($stored))
    {
      $stored = safe_unserialize($stored);
    }
    conf_update_param('community_plus', community_plus_normalize_conf($stored), true);
  }

  function activate($plugin_version, &$errors=array())
  {
  }

  function deactivate()
  {
  }

  function update($old_version, $new_version, &$errors=array())
  {
    $this->install($new_version, $errors);
  }

  /**
   * Removes the tables and the configuration. Albums, photos and their core
   * permissions stay as they are.
   */
  function uninstall()
  {
    foreach ($this->tables as $table)
    {
      pwg_query('DROP TABLE IF EXISTS `'.$table.'`;');
    }
    conf_delete_param('community_plus');
  }
}
