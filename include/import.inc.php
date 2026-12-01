<?php
defined('PHPWG_ROOT_PATH') or die('Hacking attempt!');

/*
 * Takeover from Community (KONZEPT.md 4, 12.11): reads the data of
 * Community, shows a preview, writes roles and home albums. Community itself
 * stays unchanged. The plan is a pure function (community_plus_import_plan).
 */

/**
 * Whether Community left data to take over.
 *
 * @return bool
 */
function community_plus_import_available()
{
  global $prefixeTable;

  $table = pwg_db_real_escape_string($prefixeTable.'community_permissions');
  if (0 == pwg_db_num_rows(pwg_query('SHOW TABLES LIKE \''.$table.'\';')))
  {
    return false;
  }
  $data = community_plus_import_read();
  return count($data['permissions']) > 0 || count($data['user_albums']) > 0;
}

/**
 * Data of Community, read once per request.
 *
 * @return array 'permissions', 'user_albums', 'conf', 'names' (users, groups, albums)
 */
function community_plus_import_read()
{
  global $prefixeTable, $conf;
  static $data = null;
  if (null !== $data)
  {
    return $data;
  }

  $data = array('permissions' => array(), 'user_albums' => array(), 'conf' => array('user_albums' => false, 'user_albums_parent' => 0),
    'names' => array('users' => array(), 'groups' => array(), 'albums' => array()));

  $table = pwg_db_real_escape_string($prefixeTable.'community_permissions');
  if (0 == pwg_db_num_rows(pwg_query('SHOW TABLES LIKE \''.$table.'\';')))
  {
    return $data;
  }

  $query = '
SELECT p.id, p.type, p.user_id, p.group_id, p.category_id, p.user_album, p.recursive,
    p.create_subcategories, p.moderated, p.nb_photos, p.storage, c.id AS cat_found
  FROM `'.$prefixeTable.'community_permissions` AS p
    LEFT JOIN '.CATEGORIES_TABLE.' AS c ON c.id = p.category_id
  ORDER BY p.id
;';
  foreach (query2array($query) as $row)
  {
    $type = $row['type'];
    $data['permissions'][] = array(
      'id' => (int)$row['id'],
      'type' => $type,
      'subject_id' => 'user' == $type ? (int)$row['user_id'] : ('group' == $type ? (int)$row['group_id'] : null),
      'category_id' => null === $row['category_id'] ? null : (int)$row['category_id'],
      'cat_exists' => null !== $row['cat_found'],
      'recursive' => 'true' == $row['recursive'],
      'create_subcategories' => 'true' == $row['create_subcategories'],
      'moderated' => 'true' == $row['moderated'],
      // -1 or empty means "no limit" in Community
      'limited' => ((int)$row['nb_photos'] > 0 || (int)$row['storage'] > 0),
      'user_album' => 'true' == $row['user_album'],
      );
  }

  $column = pwg_query('SHOW COLUMNS FROM '.CATEGORIES_TABLE.' LIKE \'community_user\';');
  if (pwg_db_num_rows($column) > 0)
  {
    $query = '
SELECT id, community_user
  FROM '.CATEGORIES_TABLE.'
  WHERE community_user IS NOT NULL
  ORDER BY id
;';
    foreach (query2array($query) as $row)
    {
      $data['user_albums'][] = array('user_id' => (int)$row['community_user'], 'cat_id' => (int)$row['id']);
    }
  }

  if (isset($conf['community']))
  {
    $community = safe_unserialize($conf['community']);
    if (is_array($community))
    {
      $data['conf']['user_albums'] = !empty($community['user_albums']);
      $data['conf']['user_albums_parent'] = isset($community['user_albums_parent']) ? (int)$community['user_albums_parent'] : 0;
    }
  }

  // names for the preview
  $user_ids = array();
  $group_ids = array();
  $cat_ids = array($data['conf']['user_albums_parent']);
  foreach ($data['permissions'] as $perm)
  {
    if ('user' == $perm['type']) { $user_ids[] = $perm['subject_id']; }
    if ('group' == $perm['type']) { $group_ids[] = $perm['subject_id']; }
    if (null !== $perm['category_id']) { $cat_ids[] = $perm['category_id']; }
  }
  foreach ($data['user_albums'] as $album)
  {
    $user_ids[] = $album['user_id'];
    $cat_ids[] = $album['cat_id'];
  }
  $user_ids = array_filter(array_unique($user_ids));
  if (!empty($user_ids))
  {
    $query = '
SELECT '.$conf['user_fields']['id'].' AS id, '.$conf['user_fields']['username'].' AS name
  FROM '.USERS_TABLE.'
  WHERE '.$conf['user_fields']['id'].' IN ('.implode(',', $user_ids).')
;';
    $data['names']['users'] = query2array($query, 'id', 'name');
  }
  $group_ids = array_filter(array_unique($group_ids));
  if (!empty($group_ids))
  {
    $query = 'SELECT id, name FROM `'.GROUPS_TABLE.'` WHERE id IN ('.implode(',', $group_ids).');';
    $data['names']['groups'] = query2array($query, 'id', 'name');
  }
  foreach (community_plus_albums($cat_ids) as $cat_id => $album)
  {
    $data['names']['albums'][$cat_id] = trigger_change('render_category_name', $album['name'], 'community_plus_import');
  }

  return $data;
}

/**
 * Users who already have a home album.
 *
 * @return int[]
 */
function community_plus_home_users()
{
  $query = 'SELECT user_id FROM '.COMMUNITY_PLUS_USER_ALBUM_TABLE.';';
  return array_map('intval', query2array($query, null, 'user_id'));
}

/**
 * Plan of the takeover with the current state of the plugin.
 *
 * @return array see community_plus_import_plan()
 */
function community_plus_import_current_plan()
{
  $data = community_plus_import_read();
  return community_plus_import_plan(
    $data['permissions'],
    $data['user_albums'],
    $data['conf'],
    community_plus_all_acl(),
    community_plus_home_users()
    );
}

/**
 * Rows of the preview table, as texts.
 *
 * @param array $plan
 * @return array list of ('community', 'plus', 'notes' (texts), 'status', 'label')
 */
function community_plus_import_preview($plan)
{
  $data = community_plus_import_read();
  $names = $data['names'];
  $album = function ($cat_id) use ($names) {
    return isset($names['albums'][$cat_id]) ? $names['albums'][$cat_id] : '#'.$cat_id;
  };
  $subject = function ($perm) use ($names) {
    switch ($perm['type'])
    {
      case 'any_visitor': return l10n('Guests');
      case 'any_registered_user': return l10n('All registered users');
      case 'group':
        $name = isset($names['groups'][$perm['subject_id']]) ? $names['groups'][$perm['subject_id']] : '#'.$perm['subject_id'];
        return l10n('Group "%s"', $name);
      default:
        return isset($names['users'][$perm['subject_id']]) ? $names['users'][$perm['subject_id']] : '#'.$perm['subject_id'];
    }
  };
  $note_texts = array(
    'guests' => l10n('Guests cannot upload in Community Plus.'),
    'whole_gallery' => l10n('Applies to the whole gallery; roles exist only at albums.'),
    'missing_album' => l10n('The album no longer exists.'),
    'not_recursive' => l10n('Applies from now on to the sub-albums as well, because roles are always inherited.'),
    'no_subalbums' => l10n('Creating sub-albums is part of "Contribute".'),
    'moderation' => l10n('No moderation.'),
    'limits' => l10n('No limits for number of photos or storage.'),
    'single_user_home' => l10n('Home albums exist for all registered users or for groups only.'),
    );
  $labels = array(
    'ok' => l10n('taken over'),
    'extended' => l10n('extended'),
    'simplified' => l10n('simplified'),
    'skipped' => l10n('not taken over'),
    'done' => l10n('already taken over'),
    );

  $rows = array();
  foreach ($plan['rows'] as $row)
  {
    $ref = $row['ref'];
    if ('user_album' == $row['kind'])
    {
      $user = isset($names['users'][$ref['user_id']]) ? $names['users'][$ref['user_id']] : '#'.$ref['user_id'];
      $community = l10n('User album "%s" of %s', $album($ref['cat_id']), $user);
      $plus = l10n('Home album, %s is its owner', $user);
    }
    elseif ('home_rule' == $row['kind'])
    {
      $community = l10n('User albums, location "%s"', $album($data['conf']['user_albums_parent']));
      if ('skipped' == $row['status'])
      {
        $plus = '–';
      }
      else
      {
        $for = $plan['settings']['home_for'] == 'all' ? l10n('all registered users') : implode(', ', array_map(function ($id) use ($names) {
          return isset($names['groups'][$id]) ? $names['groups'][$id] : '#'.$id; }, $plan['settings']['home_groups']));
        $plus = l10n('Setting "Home albums": for %s, location "%s"', $for, $album($plan['settings']['home_parent']));
      }
    }
    elseif ('user_album_permission' == $row['kind'])
    {
      $community = $subject($ref).' · '.l10n('own user album');
      $plus = l10n('Part of the home album');
    }
    else
    {
      $where = null === $ref['category_id'] ? l10n('whole gallery') : '"'.$album($ref['category_id']).'"';
      $flags = array();
      if (!$ref['recursive']) { $flags[] = l10n('without sub-albums'); }
      if (!$ref['create_subcategories']) { $flags[] = l10n('no new sub-albums'); }
      if ($ref['moderated']) { $flags[] = l10n('moderated'); }
      if ($ref['limited']) { $flags[] = l10n('with limits'); }
      $community = $subject($ref).' · '.$where.(empty($flags) ? '' : ' · '.implode(', ', $flags));
      if ('skipped' == $row['status'])
      {
        $plus = '–';
      }
      else
      {
        $who = 'any_registered_user' == $ref['type'] ? l10n('All members').': ' : ('group' == $ref['type'] ? $subject($ref).': ' : $subject($ref).': ');
        $plus = $who.l10n('"%s" at "%s"', l10n('Contribute (role)'), $album($ref['category_id']));
      }
    }
    $notes = array();
    foreach ($row['notes'] as $note)
    {
      $notes[] = $note_texts[$note];
    }
    $rows[] = array(
      'community' => $community,
      'plus' => $plus,
      'notes' => $notes,
      'status' => $row['status'],
      'label' => $labels[$row['status']],
      );
  }
  return $rows;
}

/**
 * Writes the takeover.
 *
 * @return array 'homes' and 'roles' written
 */
function community_plus_import_run()
{
  global $conf;

  $plan = community_plus_import_current_plan();

  foreach ($plan['home'] as $home)
  {
    pwg_query('
INSERT IGNORE INTO '.COMMUNITY_PLUS_USER_ALBUM_TABLE.' (user_id, home_cat_id)
  VALUES ('.(int)$home[0].', '.(int)$home[1].')
;');
  }
  foreach ($plan['acl'] as $entry)
  {
    community_plus_write_acl($entry[0], $entry[1], $entry[2]);
  }

  $settings = $conf['community_plus'];
  if (null !== $plan['settings'])
  {
    $settings = array_merge($settings, $plan['settings']);
  }
  if (!empty($plan['home']) or !empty($plan['acl']) or '' === $settings['imported_on'])
  {
    list($now) = pwg_db_fetch_row(pwg_query('SELECT NOW();'));
    $settings['imported_on'] = $now;
  }
  conf_update_param('community_plus', community_plus_normalize_conf($settings), true);
  $conf['community_plus'] = community_plus_normalize_conf($settings);

  return array('homes' => count($plan['home']), 'roles' => count($plan['acl']));
}
