<?php
defined('PHPWG_ROOT_PATH') or die('Hacking attempt!');

/*
 * Database access of Community Plus. The rules themselves are in
 * functions_logic.inc.php.
 */

/**
 * Albums with the fields the rules need.
 *
 * @param int[] $cat_ids
 * @return array cat_id => array('id', 'name', 'id_uppercat', 'uppercats', 'status', 'visible' (bool), 'permalink')
 */
function community_plus_albums($cat_ids)
{
  $cat_ids = array_filter(array_map('intval', $cat_ids));
  if (empty($cat_ids))
  {
    return array();
  }
  $query = '
SELECT id, name, id_uppercat, uppercats, status, visible, permalink
  FROM '.CATEGORIES_TABLE.'
  WHERE id IN ('.implode(',', $cat_ids).')
;';
  $albums = array();
  foreach (query2array($query) as $row)
  {
    $row['id'] = (int)$row['id'];
    $row['visible'] = ('true' == $row['visible']);
    $albums[$row['id']] = $row;
  }
  return $albums;
}

/**
 * Album ids from the top album down to the album itself.
 *
 * @param int $cat_id
 * @return int[] empty if the album does not exist
 */
function community_plus_chain($cat_id)
{
  $albums = community_plus_albums(array($cat_id));
  if (empty($albums))
  {
    return array();
  }
  return array_map('intval', explode(',', $albums[(int)$cat_id]['uppercats']));
}

/**
 * Explicit entries on the given albums.
 *
 * @param int[] $cat_ids
 * @return array cat_id => (subject_key => role)
 */
function community_plus_acl($cat_ids)
{
  $cat_ids = array_filter(array_map('intval', $cat_ids));
  if (empty($cat_ids))
  {
    return array();
  }
  $query = '
SELECT cat_id, subject_type, subject_id, role
  FROM '.COMMUNITY_PLUS_ACL_TABLE.'
  WHERE cat_id IN ('.implode(',', $cat_ids).')
;';
  $acl = array();
  foreach (query2array($query) as $row)
  {
    $key = community_plus_subject_key($row['subject_type'], $row['subject_id']);
    $acl[(int)$row['cat_id']][$key] = (int)$row['role'];
  }
  return $acl;
}

/**
 * All entries of the plugin, for the takeover from Community.
 *
 * @return array cat_id => (subject_key => role)
 */
function community_plus_all_acl()
{
  $acl = array();
  $query = 'SELECT cat_id, subject_type, subject_id, role FROM '.COMMUNITY_PLUS_ACL_TABLE.';';
  foreach (query2array($query) as $row)
  {
    $acl[(int)$row['cat_id']][community_plus_subject_key($row['subject_type'], $row['subject_id'])] = (int)$row['role'];
  }
  return $acl;
}

/**
 * Writes, changes or removes one entry.
 *
 * @param int $cat_id
 * @param string $subject_key
 * @param int $role 0 removes the entry
 * @return bool false for an invalid subject or role
 */
function community_plus_write_acl($cat_id, $subject_key, $role)
{
  $subject = community_plus_parse_subject($subject_key);
  if (null === $subject or ($role !== 0 and !community_plus_valid_role($role)))
  {
    return false;
  }

  $where = '
  WHERE cat_id = '.(int)$cat_id.'
    AND subject_type = \''.$subject['type'].'\'
    AND subject_id = '.(int)$subject['id'];

  if (0 === $role)
  {
    pwg_query('DELETE FROM '.COMMUNITY_PLUS_ACL_TABLE.$where.';');
    return true;
  }

  pwg_query('
INSERT INTO '.COMMUNITY_PLUS_ACL_TABLE.' (cat_id, subject_type, subject_id, role)
  VALUES ('.(int)$cat_id.', \''.$subject['type'].'\', '.(int)$subject['id'].', '.(int)$role.')
  ON DUPLICATE KEY UPDATE role = '.(int)$role.'
;');
  return true;
}

/**
 * @param int $user_id
 * @return int[]
 */
function community_plus_user_groups($user_id)
{
  $query = '
SELECT group_id
  FROM '.USER_GROUP_TABLE.'
  WHERE user_id = '.(int)$user_id.'
;';
  return array_map('intval', query2array($query, null, 'group_id'));
}

/**
 * Status of a user (guest, generic, normal, admin, webmaster).
 *
 * @param int $user_id
 * @return string
 */
function community_plus_user_status($user_id)
{
  $query = '
SELECT status
  FROM '.USER_INFOS_TABLE.'
  WHERE user_id = '.(int)$user_id.'
;';
  $rows = query2array($query, null, 'status');
  return empty($rows) ? 'guest' : $rows[0];
}

/**
 * Trash albums of all users: they inherit nothing (7.2).
 *
 * @return int[]
 */
function community_plus_trash_albums()
{
  static $ids = null;
  if (null === $ids)
  {
    $query = '
SELECT trash_cat_id
  FROM '.COMMUNITY_PLUS_USER_ALBUM_TABLE.'
  WHERE trash_cat_id IS NOT NULL
;';
    $ids = array_map('intval', query2array($query, null, 'trash_cat_id'));
  }
  return $ids;
}

/**
 * Subjects of a user, see community_plus_user_subjects().
 *
 * @param int $user_id
 * @return string[]
 */
function community_plus_subjects_of($user_id)
{
  global $conf;

  $groups = community_plus_user_groups($user_id);
  $is_member = community_plus_is_member(community_plus_user_status($user_id), $groups, $conf['community_plus']);
  return community_plus_user_subjects($user_id, $groups, $is_member);
}

/**
 * Effective role of the current user at an album. Admins and webmasters
 * may always do everything (KONZEPT.md 5.1).
 *
 * @param int $cat_id
 * @return int
 */
function community_plus_current_role($cat_id)
{
  global $user;

  if (is_admin())
  {
    return COMMUNITY_PLUS_ROLE_OWNER;
  }
  if (is_a_guest() or 'generic' == $user['status'])
  {
    return COMMUNITY_PLUS_ROLE_NONE;
  }

  $chain = community_plus_chain($cat_id);
  if (empty($chain))
  {
    return COMMUNITY_PLUS_ROLE_NONE;
  }
  $result = community_plus_effective_role(
    $chain,
    community_plus_acl($chain),
    community_plus_subjects_of($user['id']),
    in_array((int)$cat_id, community_plus_trash_albums())
    );
  return $result['role'];
}

/**
 * Members: users who get a home album by the settings (5.3), or all
 * registered users without home albums.
 *
 * @return array user_id => name, sorted by name
 */
function community_plus_members()
{
  global $conf;

  $query = '
SELECT u.'.$conf['user_fields']['id'].' AS id, u.'.$conf['user_fields']['username'].' AS name, ui.status
  FROM '.USERS_TABLE.' AS u
    INNER JOIN '.USER_INFOS_TABLE.' AS ui ON ui.user_id = u.'.$conf['user_fields']['id'].'
  WHERE ui.status IN (\'normal\', \'admin\', \'webmaster\')
;';
  $users = query2array($query);

  $groups_of = array();
  $query = 'SELECT user_id, group_id FROM '.USER_GROUP_TABLE.';';
  foreach (query2array($query) as $row)
  {
    $groups_of[(int)$row['user_id']][] = (int)$row['group_id'];
  }

  $members = array();
  foreach ($users as $row)
  {
    $groups = isset($groups_of[(int)$row['id']]) ? $groups_of[(int)$row['id']] : array();
    if (community_plus_is_member($row['status'], $groups, $conf['community_plus']))
    {
      $members[(int)$row['id']] = $row['name'];
    }
  }
  natcasesort($members);
  return $members;
}

/**
 * @return array group_id => array('name', 'count'), sorted by name
 */
function community_plus_groups()
{
  $query = '
SELECT g.id, g.name, COUNT(ug.user_id) AS count
  FROM `'.GROUPS_TABLE.'` AS g
    LEFT JOIN '.USER_GROUP_TABLE.' AS ug ON ug.group_id = g.id
  GROUP BY g.id, g.name
;';
  $groups = array();
  foreach (query2array($query) as $row)
  {
    $groups[(int)$row['id']] = array('name' => $row['name'], 'count' => (int)$row['count']);
  }
  uasort($groups, function ($a, $b) { return strnatcasecmp($a['name'], $b['name']); });
  return $groups;
}

/**
 * Private albums granted to a user, directly or through his groups.
 *
 * @param int $user_id
 * @return int[]
 */
function community_plus_granted_to_user($user_id)
{
  $query = '
SELECT cat_id FROM '.USER_ACCESS_TABLE.' WHERE user_id = '.(int)$user_id.'
UNION
SELECT ga.cat_id
  FROM '.GROUP_ACCESS_TABLE.' AS ga
    INNER JOIN '.USER_GROUP_TABLE.' AS ug ON ug.group_id = ga.group_id
  WHERE ug.user_id = '.(int)$user_id.'
;';
  return array_map('intval', query2array($query, null, 'cat_id'));
}

/**
 * Private albums granted to a group.
 *
 * @param int $group_id
 * @return int[]
 */
function community_plus_granted_to_group($group_id)
{
  $query = '
SELECT cat_id
  FROM '.GROUP_ACCESS_TABLE.'
  WHERE group_id = '.(int)$group_id.'
;';
  return array_map('intval', query2array($query, null, 'cat_id'));
}

// +-----------------------------------------------------------------------+
// | Clean-up                                                              |
// +-----------------------------------------------------------------------+

/**
 * Event handler: albums are deleted.
 *
 * @param int[] $ids
 */
function community_plus_delete_categories($ids)
{
  $ids = array_filter(array_map('intval', (array)$ids));
  if (empty($ids))
  {
    return;
  }
  $list = implode(',', $ids);
  pwg_query('DELETE FROM '.COMMUNITY_PLUS_ACL_TABLE.' WHERE cat_id IN ('.$list.');');
  pwg_query('DELETE FROM '.COMMUNITY_PLUS_ADDED_TABLE.' WHERE cat_id IN ('.$list.');');
  pwg_query('DELETE FROM '.COMMUNITY_PLUS_TRASH_TABLE.' WHERE trash_cat_id IN ('.$list.');');
  // a deleted home album comes back on the next page view (7.1)
  pwg_query('DELETE FROM '.COMMUNITY_PLUS_USER_ALBUM_TABLE.' WHERE home_cat_id IN ('.$list.');');
  pwg_query('UPDATE '.COMMUNITY_PLUS_USER_ALBUM_TABLE.' SET trash_cat_id = NULL WHERE trash_cat_id IN ('.$list.');');
}

/**
 * Event handler: photos are deleted.
 *
 * @param int[] $ids
 */
function community_plus_delete_elements($ids)
{
  $ids = array_filter(array_map('intval', (array)$ids));
  if (empty($ids))
  {
    return;
  }
  $list = implode(',', $ids);
  pwg_query('DELETE FROM '.COMMUNITY_PLUS_ADDED_TABLE.' WHERE image_id IN ('.$list.');');
  pwg_query('DELETE FROM '.COMMUNITY_PLUS_TRASH_TABLE.' WHERE image_id IN ('.$list.');');
  pwg_query('DELETE FROM '.COMMUNITY_PLUS_CHECKSUM_TABLE.' WHERE image_id IN ('.$list.');');
}

/**
 * Event handler: a user is deleted. His photos stay in their albums (5.3).
 *
 * @param int $user_id
 */
function community_plus_delete_user($user_id)
{
  pwg_query('DELETE FROM '.COMMUNITY_PLUS_ACL_TABLE.' WHERE subject_type = \'user\' AND subject_id = '.(int)$user_id.';');
  pwg_query('DELETE FROM '.COMMUNITY_PLUS_USER_ALBUM_TABLE.' WHERE user_id = '.(int)$user_id.';');
}

/**
 * Event handler: groups are deleted.
 *
 * @param int[] $group_ids
 */
function community_plus_delete_group($group_ids)
{
  $ids = array_filter(array_map('intval', (array)$group_ids));
  if (!empty($ids))
  {
    pwg_query('DELETE FROM '.COMMUNITY_PLUS_ACL_TABLE.' WHERE subject_type = \'group\' AND subject_id IN ('.implode(',', $ids).');');
  }
}
