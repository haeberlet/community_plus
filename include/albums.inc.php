<?php
defined('PHPWG_ROOT_PATH') or die('Hacking attempt!');

/*
 * Albums (milestone 2): creating albums, home albums, empty albums.
 */

/**
 * Creates an album through the core and makes the given user its owner.
 * Core permissions are taken from the parent (KONZEPT.md 6), the photos are
 * sorted manually (6, "Reihenfolge aus Lightroom").
 *
 * @param string $name already cleaned
 * @param int $parent_id 0 for the top level
 * @param int $owner_id user who becomes owner
 * @return array|string the new album ('id', 'name', 'permalink') or an error text
 */
function community_plus_create_album($name, $parent_id, $owner_id)
{
  include_once(PHPWG_ROOT_PATH.'admin/include/functions.php');

  $created = create_virtual_category($name, $parent_id > 0 ? (int)$parent_id : null, array('inherit' => true));
  if (isset($created['error']))
  {
    return $created['error'];
  }
  $cat_id = (int)$created['id'];

  // quoted as the core does: MySQL 8 reserves the word rank
  single_update(CATEGORIES_TABLE, array('image_order' => '`rank` ASC'), array('id' => $cat_id));
  community_plus_write_acl($cat_id, community_plus_subject_key('user', $owner_id), COMMUNITY_PLUS_ROLE_OWNER);
  invalidate_user_cache();

  return array('id' => $cat_id, 'name' => $name, 'permalink' => null);
}

/**
 * Creates the home album of a user (KONZEPT.md 7.1): named like the user,
 * at the configured location, the user is its owner. If the album is
 * private (inherited from the location), the user gets access to it.
 *
 * @param array $user_row 'id', 'username'
 * @return int|null id of the new album
 */
function community_plus_create_home_album($user_row)
{
  global $conf;

  $name = community_plus_clean_album_name($user_row['username']);
  if ('' === $name)
  {
    $name = '#'.(int)$user_row['id'];
  }
  $album = community_plus_create_album($name, $conf['community_plus']['home_parent'], $user_row['id']);
  if (!is_array($album))
  {
    return null;
  }

  $infos = community_plus_albums(array($album['id']));
  if (!empty($infos) and 'private' == $infos[$album['id']]['status'])
  {
    pwg_query('
INSERT IGNORE INTO '.USER_ACCESS_TABLE.' (user_id, cat_id)
  VALUES ('.(int)$user_row['id'].', '.(int)$album['id'].')
;');
    invalidate_user_cache();
  }

  pwg_query('DELETE FROM '.COMMUNITY_PLUS_USER_ALBUM_TABLE.' WHERE user_id = '.(int)$user_row['id'].';');
  pwg_query('
INSERT INTO '.COMMUNITY_PLUS_USER_ALBUM_TABLE.' (user_id, home_cat_id)
  VALUES ('.(int)$user_row['id'].', '.(int)$album['id'].')
;');
  return $album['id'];
}

/**
 * Event handler (user_init): home album of the current user, then the empty
 * albums he may see. Runs at every page view, because the user cache of the
 * core has no hook (NOTES.md P4).
 */
function community_plus_user_init()
{
  global $user, $conf;

  // deleted photos whose time is up, at most once a day (7.5)
  if (!isset($conf['community_plus_trash_checked']) or $conf['community_plus_trash_checked'] != date('Y-m-d'))
  {
    include_once(COMMUNITY_PLUS_PATH.'include/actions.inc.php');
    community_plus_trash_housekeeping();
  }

  if (is_a_guest() or 'generic' == $user['status'])
  {
    return;
  }

  community_plus_ensure_home_album();

  if (is_admin())
  {
    community_plus_admin_empty_albums();
  }
  else
  {
    community_plus_show_empty_albums();
  }
}

/**
 * Admins may open every album, empty ones as well, but the core shows no
 * tile for an album without photos, not even to admins
 * (include/category_cats.inc.php). The empty albums of their user cache are
 * listed like those of the members.
 */
function community_plus_admin_empty_albums()
{
  global $user, $community_plus_empty_albums;

  $query = '
SELECT cat_id
  FROM '.USER_CACHE_CATEGORIES_TABLE.'
  WHERE user_id = '.(int)$user['id'].'
    AND count_images = 0
;';
  $empty = array_map('intval', query2array($query, null, 'cat_id'));
  $community_plus_empty_albums = array_values(array_diff($empty, array(community_plus_storage_album())));
}

/**
 * Creates or recreates the home album of the current user if needed.
 */
function community_plus_ensure_home_album()
{
  global $user, $conf;

  $settings = $conf['community_plus'];
  if (!$settings['home_albums'])
  {
    return;
  }

  $query = '
SELECT ua.home_cat_id, c.id AS found
  FROM '.COMMUNITY_PLUS_USER_ALBUM_TABLE.' AS ua
    LEFT JOIN '.CATEGORIES_TABLE.' AS c ON c.id = ua.home_cat_id
  WHERE ua.user_id = '.(int)$user['id'].'
;';
  $rows = query2array($query);
  $has_row = !empty($rows);
  $album_exists = ($has_row && null !== $rows[0]['found']);
  if ($album_exists)
  {
    return;
  }

  $parent_exists = true;
  if ($settings['home_parent'] > 0)
  {
    $parent_exists = count(community_plus_albums(array($settings['home_parent']))) > 0;
  }
  $is_member = community_plus_is_member($user['status'], community_plus_user_groups($user['id']), $settings);
  $community_album = community_plus_community_album($user['id']);

  $action = community_plus_home_album_action($settings, $is_member, $has_row, $album_exists, $parent_exists,
    null !== $community_album, community_plus_community_creates_albums());
  if ('none' == $action or 'wait' == $action)
  {
    return;
  }
  if ('adopt' == $action)
  {
    community_plus_adopt_home_album($user['id'], $community_album);
    return;
  }

  $cat_id = community_plus_create_home_album(array('id' => $user['id'], 'username' => $user['username']));
  if (null !== $cat_id)
  {
    // the core computed the forbidden albums before: the new one is empty
    // and not on the list, so it is reachable on this page view already
    global $community_plus_new_home;
    $community_plus_new_home = $cat_id;
  }
}

/**
 * Takes the empty albums the current user has a role at off his list of
 * forbidden albums, so that he can open them, and remembers them for the
 * album page.
 */
function community_plus_show_empty_albums()
{
  global $user, $community_plus_empty_albums;

  $subjects = community_plus_subjects_of($user['id']);
  $conditions = array();
  foreach ($subjects as $key)
  {
    $subject = community_plus_parse_subject($key);
    $conditions[] = '(subject_type = \''.$subject['type'].'\' AND subject_id = '.(int)$subject['id'].')';
  }
  $query = '
SELECT DISTINCT cat_id
  FROM '.COMMUNITY_PLUS_ACL_TABLE.'
  WHERE '.implode(' OR ', $conditions).'
;';
  $role_albums = array_map('intval', query2array($query, null, 'cat_id'));
  if (empty($role_albums) or empty($user['forbidden_categories']))
  {
    return;
  }

  $forbidden = array_filter(array_map('intval', explode(',', $user['forbidden_categories'])));
  $really_forbidden = array_map('intval', explode(',', calculate_permissions($user['id'], $user['status'])));
  $candidates = array_diff($forbidden, $really_forbidden);
  if (empty($candidates))
  {
    return;
  }

  $uppercats = array();
  foreach (community_plus_albums($candidates) as $cat_id => $album)
  {
    $uppercats[$cat_id] = array_map('intval', explode(',', $album['uppercats']));
  }

  $visible = community_plus_visible_empty_albums($forbidden, $really_forbidden, $uppercats, $role_albums, array(community_plus_storage_album()));
  if (empty($visible))
  {
    return;
  }

  $remaining = array_diff($forbidden, $visible);
  $user['forbidden_categories'] = empty($remaining) ? '0' : implode(',', $remaining);
  $community_plus_empty_albums = $visible;
}

/**
 * User album that Community created for a user, if any.
 *
 * @param int $user_id
 * @return int|null
 */
function community_plus_community_album($user_id)
{
  $column = pwg_query('SHOW COLUMNS FROM '.CATEGORIES_TABLE.' LIKE \'community_user\';');
  if (0 == pwg_db_num_rows($column))
  {
    return null;
  }
  $query = '
SELECT id
  FROM '.CATEGORIES_TABLE.'
  WHERE community_user = '.(int)$user_id.'
  ORDER BY id
  LIMIT 1
;';
  $rows = query2array($query, null, 'id');
  return empty($rows) ? null : (int)$rows[0];
}

/**
 * Whether Community is active and creates user albums itself.
 *
 * @return bool
 */
function community_plus_community_creates_albums()
{
  global $pwg_loaded_plugins, $conf;

  if (!isset($pwg_loaded_plugins['community']) or empty($conf['community']))
  {
    return false;
  }
  $community = is_string($conf['community']) ? safe_unserialize($conf['community']) : $conf['community'];
  return is_array($community) and !empty($community['user_albums']);
}

/**
 * Takes over a user album of Community as home album, with an owner entry.
 *
 * @param int $user_id
 * @param int $cat_id
 */
function community_plus_adopt_home_album($user_id, $cat_id)
{
  pwg_query('DELETE FROM '.COMMUNITY_PLUS_USER_ALBUM_TABLE.' WHERE user_id = '.(int)$user_id.';');
  pwg_query('
INSERT INTO '.COMMUNITY_PLUS_USER_ALBUM_TABLE.' (user_id, home_cat_id)
  VALUES ('.(int)$user_id.', '.(int)$cat_id.')
;');
  community_plus_write_acl($cat_id, community_plus_subject_key('user', $user_id), COMMUNITY_PLUS_ROLE_OWNER);
}
