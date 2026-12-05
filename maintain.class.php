<?php
defined('PHPWG_ROOT_PATH') or die('Hacking attempt!');

include_once(dirname(__FILE__) . '/include/functions_logic.inc.php');

class community_plus_maintain extends PluginMaintain
{
  private $tables;
  private $old_tables;

  function __construct($plugin_id)
  {
    parent::__construct($plugin_id);

    global $prefixeTable;
    $this->tables = array(
      'acl' => $prefixeTable . 'community_plus_acl',
      'added' => $prefixeTable . 'community_plus_added',
      'user_album' => $prefixeTable . 'community_plus_user_album',
      'trash' => $prefixeTable . 'community_plus_trash',
      'trash_album' => $prefixeTable . 'community_plus_trash_album',
      'checksum' => $prefixeTable . 'community_plus_checksum',
      );
    // tables of earlier versions, removed on update and uninstall
    $this->old_tables = array(
      'snapshot' => $prefixeTable . 'community_plus_album_snapshot',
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

    // up to 0.3.0: manual order stored as "rank ASC", which MySQL 8 refuses
    // (rank is a reserved word there); the core writes "`rank` ASC"
    pwg_query('UPDATE '.CATEGORIES_TABLE.' SET image_order = \'`rank` ASC\' WHERE image_order = \'rank ASC\';');

    // home album of each user (7.1)
    pwg_query('
CREATE TABLE IF NOT EXISTS `'.$this->tables['user_album'].'` (
  `user_id` mediumint(8) unsigned NOT NULL,
  `home_cat_id` smallint(5) unsigned NOT NULL,
  PRIMARY KEY (`user_id`),
  KEY `home_cat_id` (`home_cat_id`)
)
;');
    // up to 0.1.x: trash albums per user
    if ($this->has_column($this->tables['user_album'], 'trash_cat_id'))
    {
      pwg_query('ALTER TABLE `'.$this->tables['user_album'].'` DROP COLUMN `trash_cat_id`;');
    }

    // up to 0.1.x the trash was an album per user; its rows cannot be
    // carried over (the photos stay in those albums)
    if ($this->has_column($this->tables['trash'], 'trash_cat_id'))
    {
      pwg_query('DROP TABLE `'.$this->tables['trash'].'`;');
    }

    // one entry per photo and person who deleted it (7.5)
    pwg_query('
CREATE TABLE IF NOT EXISTS `'.$this->tables['trash'].'` (
  `image_id` mediumint(8) unsigned NOT NULL,
  `user_id` mediumint(8) unsigned NOT NULL,
  `deleted_on` datetime NOT NULL,
  PRIMARY KEY (`image_id`, `user_id`),
  KEY `user_id` (`user_id`)
)
;');

    // the albums a deleted photo was taken out of: place, way of lying and
    // caption, and the name of the album for the label in the trash (7.4)
    pwg_query('
CREATE TABLE IF NOT EXISTS `'.$this->tables['trash_album'].'` (
  `image_id` mediumint(8) unsigned NOT NULL,
  `user_id` mediumint(8) unsigned NOT NULL,
  `cat_id` smallint(5) unsigned NOT NULL,
  `cat_name` varchar(255) NOT NULL default \'\',
  `rank` mediumint(8) unsigned default NULL,
  `added` enum(\'true\',\'false\') NOT NULL default \'false\',
  `name` varchar(255) default NULL,
  `comment` text,
  PRIMARY KEY (`image_id`, `user_id`, `cat_id`)
)
;');

    foreach ($this->old_tables as $table)
    {
      pwg_query('DROP TABLE IF EXISTS `'.$table.'`;');
    }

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
   * permissions stay as they are, the storage album too (7.8): photos
   * without album then show up as orphans in the batch manager.
   */
  function uninstall()
  {
    foreach (array_merge($this->tables, $this->old_tables) as $table)
    {
      pwg_query('DROP TABLE IF EXISTS `'.$table.'`;');
    }
    conf_delete_param(array('community_plus', 'community_plus_storage', 'community_plus_trash_checked'));
  }

  /**
   * @param string $table
   * @param string $column
   * @return bool false also when the table does not exist
   */
  private function has_column($table, $column)
  {
    $tables = pwg_query('SHOW TABLES LIKE \''.$table.'\';');
    if (0 == pwg_db_num_rows($tables))
    {
      return false;
    }
    return pwg_db_num_rows(pwg_query('SHOW COLUMNS FROM `'.$table.'` LIKE \''.$column.'\';')) > 0;
  }
}
