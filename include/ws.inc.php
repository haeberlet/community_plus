<?php
defined('PHPWG_ROOT_PATH') or die('Hacking attempt!');

include_once(COMMUNITY_PLUS_PATH . 'include/albums.inc.php');
include_once(COMMUNITY_PLUS_PATH . 'include/upload.inc.php');
include_once(COMMUNITY_PLUS_PATH . 'include/ws_photos.inc.php');
include_once(COMMUNITY_PLUS_PATH . 'include/ws_picture.inc.php');
include_once(COMMUNITY_PLUS_PATH . 'include/ws_album.inc.php');

/**
 * Event handler: registers the web service methods of the plugin.
 *
 * @param array $arr the service, by reference in the first element
 */
function community_plus_ws_add_methods($arr)
{
  $service = &$arr[0];

  $service->addMethod(
    'communityPlus.rights.get',
    'community_plus_ws_rights_get',
    array(
      'cat_id' => array('type' => WS_TYPE_ID),
      ),
    'Returns the roles at an album for the rights dialog: own entries, inherited entries and the members and groups that can be added. Owners of the album and admins only.'
    );

  $service->addMethod(
    'communityPlus.rights.set',
    'community_plus_ws_rights_set',
    array(
      'cat_id' => array('type' => WS_TYPE_ID),
      'subject' => array('info' => 'u:<user id>, g:<group id> or all'),
      'role' => array('type' => WS_TYPE_INT, 'info' => '0 removes the entry, 1 contribute, 2 edit, 3 manage, 4 owner'),
      'pwg_token' => array(),
      ),
    'Sets, changes or removes the role of a member, a group or all members at an album. Owners of the album and admins only.',
    null,
    array('post_only' => true)
    );

  $service->addMethod(
    'communityPlus.albums.create',
    'community_plus_ws_albums_create',
    array(
      'parent_id' => array('type' => WS_TYPE_INT | WS_TYPE_POSITIVE, 'info' => '0 for an album on the home page'),
      'name' => array(),
      'pwg_token' => array(),
      ),
    'Creates a sub-album; the current user becomes its owner. Needs at least the role "contribute" at the parent album; an album on the home page only for admins.',
    null,
    array('post_only' => true)
    );

  $service->addMethod(
    'communityPlus.images.upload',
    'community_plus_ws_images_upload',
    array(
      'cat_id' => array('type' => WS_TYPE_ID),
      'name' => array('info' => 'original file name'),
      'upload_id' => array('info' => 'identifier of the file, 16 to 40 characters a-z and 0-9'),
      'chunk' => array('type' => WS_TYPE_INT | WS_TYPE_POSITIVE, 'default' => 0),
      'chunks' => array('type' => WS_TYPE_INT | WS_TYPE_POSITIVE, 'default' => 1),
      'pwg_token' => array(),
      ),
    'Uploads a photo into an album, in chunks (field "file"). Needs at least the role "contribute". A file already in the gallery is added to the album if allowed.',
    null,
    array('post_only' => true)
    );

  community_plus_ws_photo_methods($service);
  community_plus_ws_picture_methods($service);
  community_plus_ws_album_methods($service);
}

/**
 * API method
 * @param mixed[] $params
 *    @option int parent_id
 *    @option string name
 *    @option string pwg_token
 */
function community_plus_ws_albums_create($params, &$service)
{
  global $user;

  if (get_pwg_token() != $params['pwg_token'])
  {
    return new PwgError(403, 'Invalid security token');
  }
  if (is_a_guest() or 'generic' == $user['status'])
  {
    return new PwgError(401, 'Access denied');
  }

  $parent_id = (int)$params['parent_id'];
  if (0 == $parent_id)
  {
    // an album on the home page (12.12)
    if (!is_admin())
    {
      return new PwgError(403, 'Access denied');
    }
  }
  elseif (empty(community_plus_albums(array($parent_id))))
  {
    return new PwgError(404, 'Invalid album');
  }
  elseif ($parent_id == community_plus_storage_album()
    or !community_plus_can('create_subalbum', community_plus_current_role($parent_id)))
  {
    return new PwgError(403, 'Access denied');
  }

  // Piwigo adds slashes to request variables
  $name = community_plus_clean_album_name(stripslashes($params['name']));
  if ('' === $name)
  {
    return new PwgError(WS_ERR_INVALID_PARAM, l10n('The name must not be empty.'));
  }

  $album = community_plus_create_album($name, $parent_id, $user['id']);
  if (!is_array($album))
  {
    return new PwgError(500, $album);
  }

  return array(
    'id' => $album['id'],
    'url' => make_index_url(array('category' => $album)),
    );
}

/**
 * Album the current user may manage the rights of, or an error.
 *
 * @param int $cat_id
 * @return array|PwgError
 */
function community_plus_ws_rights_album($cat_id)
{
  if (is_a_guest())
  {
    return new PwgError(401, 'Access denied');
  }
  $albums = community_plus_albums(array($cat_id));
  if (empty($albums))
  {
    return new PwgError(404, 'Invalid album');
  }
  if ((int)$cat_id == community_plus_storage_album())
  {
    return new PwgError(403, 'Access denied');
  }
  if (!community_plus_can('manage_rights', community_plus_current_role($cat_id)))
  {
    return new PwgError(403, 'Access denied');
  }
  return $albums[(int)$cat_id];
}

/**
 * Name and size of a subject for the dialog.
 *
 * @param string $key
 * @param array $members user_id => name
 * @param array $groups group_id => ('name', 'count')
 * @return array 'type', 'name', 'count' (groups only)
 */
function community_plus_ws_describe($key, $members, $groups)
{
  $subject = community_plus_parse_subject($key);
  $out = array('subject' => $key, 'type' => $subject['type'], 'name' => '', 'count' => null);
  if ('all' == $subject['type'])
  {
    $out['name'] = l10n('All members');
  }
  elseif ('group' == $subject['type'])
  {
    if (isset($groups[$subject['id']]))
    {
      $out['name'] = $groups[$subject['id']]['name'];
      $out['count'] = $groups[$subject['id']]['count'];
    }
  }
  elseif (isset($members[$subject['id']]))
  {
    $out['name'] = $members[$subject['id']];
  }
  else
  {
    // a user who is no member (any more) can still have an entry
    global $conf;
    $query = '
SELECT '.$conf['user_fields']['username'].' AS name
  FROM '.USERS_TABLE.'
  WHERE '.$conf['user_fields']['id'].' = '.(int)$subject['id'].'
;';
    $rows = query2array($query, null, 'name');
    $out['name'] = empty($rows) ? '#'.$subject['id'] : $rows[0];
  }
  return $out;
}

/**
 * Group entries for "Rights" and "View rights" (question 17): 'mine' whether
 * the current user belongs to it; 'people' the names, the current user
 * first, when the settings show them (admins always), else null.
 *
 * @param array[] $entries with 'subject' (subject key) and 'type'
 * @return array[]
 */
function community_plus_ws_group_people($entries)
{
  global $conf, $user;

  $ids = array();
  foreach ($entries as $e)
  {
    if ('group' == $e['type'])
    {
      $subject = community_plus_parse_subject($e['subject']);
      $ids[] = $subject['id'];
    }
  }
  if (empty($ids))
  {
    return $entries;
  }
  $people = community_plus_group_people($ids);
  $show = (is_admin() or !empty($conf['community_plus']['group_members_visible']));
  foreach ($entries as $i => $e)
  {
    if ('group' != $e['type'])
    {
      continue;
    }
    $subject = community_plus_parse_subject($e['subject']);
    $names = isset($people[$subject['id']]) ? $people[$subject['id']] : array();
    $entries[$i]['mine'] = isset($names[(int)$user['id']]);
    $entries[$i]['people'] = null;
    if ($show)
    {
      $list = array();
      if ($entries[$i]['mine'])
      {
        $list[] = array('name' => $names[(int)$user['id']], 'me' => true);
      }
      foreach ($names as $id => $name)
      {
        if ($id != $user['id'])
        {
          $list[] = array('name' => $name, 'me' => false);
        }
      }
      $entries[$i]['people'] = $list;
    }
  }
  return $entries;
}

/**
 * Whether a subject sees the album (warning ⚠ in the dialog).
 *
 * @param string $key
 * @param array $chain_infos
 * @return bool
 */
function community_plus_ws_sees($key, $chain_infos)
{
  $subject = community_plus_parse_subject($key);
  if ('all' == $subject['type'])
  {
    return community_plus_sees_album($chain_infos, array());
  }
  if ('group' == $subject['type'])
  {
    return community_plus_sees_album($chain_infos, community_plus_granted_to_group($subject['id']));
  }
  return community_plus_sees_album(
    $chain_infos,
    community_plus_granted_to_user($subject['id']),
    is_admin(community_plus_user_status($subject['id']))
    );
}

/**
 * Data of the rights dialog for an album.
 *
 * @param array $album
 * @return array
 */
function community_plus_ws_rights_data($album)
{
  global $user;

  $chain = array_map('intval', explode(',', $album['uppercats']));
  $albums = community_plus_albums($chain);
  $chain_infos = array();
  foreach ($chain as $cat_id)
  {
    $chain_infos[] = $albums[$cat_id];
  }

  $acl = community_plus_acl($chain);
  $own = isset($acl[$album['id']]) ? $acl[$album['id']] : array();
  $inherited = community_plus_inherited_entries($chain, $acl);
  $members = community_plus_members();
  $groups = community_plus_groups();
  $is_admin = is_admin();
  $user_subjects = $is_admin ? array() : community_plus_subjects_of($user['id']);

  $direct = array();
  foreach ($own as $key => $role)
  {
    $inherited_role = isset($inherited[$key]) ? $inherited[$key]['role'] : 0;
    $entry = community_plus_ws_describe($key, $members, $groups);
    $entry['role'] = $role;
    $entry['inherited'] = $inherited_role;
    $entry['selectable'] = community_plus_selectable_roles($role, $inherited_role);
    $entry['protected'] = community_plus_change_protected($album['id'], $key, 0, $chain, $acl, $user_subjects, $is_admin);
    $entry['sees'] = community_plus_ws_sees($key, $chain_infos);
    $entry['me'] = (!$is_admin and in_array($key, array(community_plus_subject_key('user', $user['id']))));
    $direct[] = $entry;
  }

  $by_source = array();
  foreach ($inherited as $key => $info)
  {
    $entry = community_plus_ws_describe($key, $members, $groups);
    $entry['role'] = $info['role'];
    $entry['sees'] = community_plus_ws_sees($key, $chain_infos);
    $by_source[$info['source']][] = $entry;
  }
  $inherited_out = array();
  foreach (array_reverse($chain) as $cat_id)
  {
    if (isset($by_source[$cat_id]))
    {
      $inherited_out[] = array(
        'album_id' => $cat_id,
        'album_name' => trigger_change('render_category_name', $albums[$cat_id]['name'], 'community_plus_rights'),
        'entries' => $by_source[$cat_id],
        );
    }
  }

  // candidates for the search field: all members, groups, members one by one
  $candidates = array();
  $keys = array(COMMUNITY_PLUS_SUBJECT_ALL);
  foreach ($groups as $group_id => $group)
  {
    $keys[] = community_plus_subject_key('group', $group_id);
  }
  foreach ($members as $user_id => $name)
  {
    if ($is_admin or $user_id != $user['id'])
    {
      $keys[] = community_plus_subject_key('user', $user_id);
    }
  }
  foreach ($keys as $key)
  {
    $entry = community_plus_ws_describe($key, $members, $groups);
    $inherited_role = isset($inherited[$key]) ? $inherited[$key]['role'] : 0;
    $entry['inherited'] = $inherited_role;
    $entry['there'] = isset($own[$key]);
    $entry['start_role'] = community_plus_default_new_role($inherited_role);
    $candidates[] = $entry;
  }

  $direct = community_plus_ws_group_people($direct);
  foreach ($inherited_out as $i => $g)
  {
    $inherited_out[$i]['entries'] = community_plus_ws_group_people($g['entries']);
  }
  $candidates = community_plus_ws_group_people($candidates);

  return array(
    'album' => array(
      'id' => (int)$album['id'],
      'name' => trigger_change('render_category_name', $album['name'], 'community_plus_rights'),
      ),
    'is_admin' => $is_admin,
    'direct' => $direct,
    'inherited' => $inherited_out,
    'candidates' => $candidates,
    );
}

/**
 * API method
 * @param mixed[] $params
 *    @option int cat_id
 */
function community_plus_ws_rights_get($params, &$service)
{
  $album = community_plus_ws_rights_album($params['cat_id']);
  if ($album instanceof PwgError)
  {
    return $album;
  }
  return community_plus_ws_rights_data($album);
}

/**
 * API method
 * @param mixed[] $params
 *    @option int cat_id
 *    @option string subject
 *    @option int role
 *    @option string pwg_token
 */
function community_plus_ws_rights_set($params, &$service)
{
  global $user;

  if (get_pwg_token() != $params['pwg_token'])
  {
    return new PwgError(403, 'Invalid security token');
  }

  $album = community_plus_ws_rights_album($params['cat_id']);
  if ($album instanceof PwgError)
  {
    return $album;
  }

  $key = (string)$params['subject'];
  $subject = community_plus_parse_subject($key);
  $role = (int)$params['role'];
  if (null === $subject or ($role !== 0 and !community_plus_valid_role($role)))
  {
    return new PwgError(WS_ERR_INVALID_PARAM, 'Invalid subject or role');
  }

  // users must be members, groups must exist
  if ('user' == $subject['type'] and $role > 0 and !isset(community_plus_members()[$subject['id']]))
  {
    return new PwgError(WS_ERR_INVALID_PARAM, 'Invalid subject or role');
  }
  if ('group' == $subject['type'] and $role > 0 and !isset(community_plus_groups()[$subject['id']]))
  {
    return new PwgError(WS_ERR_INVALID_PARAM, 'Invalid subject or role');
  }

  $chain = array_map('intval', explode(',', $album['uppercats']));
  $acl = community_plus_acl($chain);
  $inherited = community_plus_inherited_entries($chain, $acl);
  $inherited_role = isset($inherited[$key]) ? $inherited[$key]['role'] : 0;
  $current = isset($acl[$album['id']][$key]) ? $acl[$album['id']][$key] : 0;

  // roles at or below the inherited one have no effect (no denials)
  if ($role > 0 and $role != $current and $role <= $inherited_role)
  {
    return new PwgError(WS_ERR_INVALID_PARAM, l10n('This role has no effect here, a higher one is inherited.'));
  }

  // protection rule (KONZEPT.md 5.1)
  $is_admin = is_admin();
  $user_subjects = $is_admin ? array() : community_plus_subjects_of($user['id']);
  if ($current > 0 and community_plus_change_protected($album['id'], $key, $role, $chain, $acl, $user_subjects, $is_admin))
  {
    return new PwgError(403, l10n('You are owner here only through this entry. Another owner or an admin can change it.'));
  }

  community_plus_write_acl($album['id'], $key, $role);

  return community_plus_ws_rights_data($album);
}
